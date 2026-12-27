<?php

namespace App\Skills;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Mengambil skill dari repo publik di GitHub untuk diperiksa pengguna. Hanya dua alamat milik GitHub yang dihubungi,
 * dan pengalihan ke alamat lain tidak diikuti.
 *
 * @phpstan-import-type ImportedSkill from SkillImport
 */
class SkillDownload
{
    private const NAME = '([A-Za-z0-9_.-]+)';

    private const SECONDS = 30;

    /** Berkas yang diunduh bersamaan. */
    private const AT_ONCE = 6;

    /** Satu huruf paling banyak empat byte, jadi yang lebih besar dari ini pasti melewati batas huruf. */
    private const BYTES_PER_CHARACTER = 4;

    /**
     * @param  string  $folder  diakhiri garis miring, atau kosong untuk seluruh repo
     */
    private function __construct(private readonly string $owner, private readonly string $repository, private readonly string $ref, private readonly string $folder) {}

    /**
     * @return array{skills: list<ImportedSkill>, choices: list<array{name: string, url: string}>}
     *
     * @throws UnreadableSkill
     */
    public static function from(string $url): array
    {
        $download = self::parse(trim($url)) ?? throw new UnreadableSkill('Tautannya harus menuju repo, folder, atau SKILL.md di GitHub.');

        return $download->fetch();
    }

    private static function parse(string $url): ?self
    {
        $name = self::NAME;
        $link = preg_replace('~[?#].*$~s', '', $url);

        if (preg_match("~^https://raw\.githubusercontent\.com/{$name}/{$name}/(?:refs/heads/)?([^/]+)/(.+)$~D", $link, $parts) === 1) {
            [, $owner, $repository, $ref, $path] = $parts;
            $isFile = true;
        } elseif (preg_match("~^https://(?:www\.)?github\.com/{$name}/{$name}(?:/(tree|blob)/([^/]+)(?:/(.+))?)?/?$~D", $link, $parts) === 1) {
            [, $owner, $repository, $kind, $ref, $path] = [...$parts, ...array_fill(0, 6 - count($parts), '')];
            $isFile = $kind === 'blob';
        } else {
            return null;
        }

        $repository = preg_replace('/\.git$/', '', $repository);
        $path = trim(rawurldecode($path), '/');

        if (array_intersect([$owner, $repository], ['', '.', '..']) !== [] || ($isFile && ! SkillImport::isMain($path))) {
            return null;
        }

        return new self($owner, $repository, $ref === '' ? 'HEAD' : rawurldecode($ref), match (true) {
            $isFile => SkillImport::folder($path),
            $path === '' => '',
            default => "{$path}/",
        });
    }

    /**
     * @return array{skills: list<ImportedSkill>, choices: list<array{name: string, url: string}>}
     *
     * @throws UnreadableSkill
     */
    private function fetch(): array
    {
        $sizes = $this->sizes();
        $entries = array_map(strval(...), array_keys($sizes));
        $folders = array_values(array_map(SkillImport::folder(...), array_filter($entries, SkillImport::isMain(...))));

        // Tautan ke satu skill tidak menawarkan skill lain di dalamnya.
        $found = in_array($this->folder, $folders, true) ? [$this->folder] : $folders;

        return match (count($found)) {
            0 => throw new UnreadableSkill('Tidak ada SKILL.md di tautan ini.'),
            1 => ['skills' => [$this->skill(SkillImport::belongingTo($found[0], $entries, $folders), $found[0], $sizes)], 'choices' => []],
            default => ['skills' => [], 'choices' => array_map(fn (string $folder): array => [
                'name' => basename($folder) ?: $this->repository,
                'url' => "https://github.com/{$this->owner}/{$this->repository}/tree/".rawurlencode($this->ref).'/'.self::encode(rtrim($folder, '/')),
            ], $found)],
        };
    }

    /**
     * @param  array<int, string>  $files  semua berkas skill ini, termasuk SKILL.md
     * @param  array<string, int>  $sizes
     * @return ImportedSkill
     *
     * @throws UnreadableSkill
     */
    private function skill(array $files, string $folder, array $sizes): array
    {
        $limits = config('chat.skills');
        $main = array_find($files, SkillImport::isMain(...));
        $others = array_diff($files, [$main]);
        $fitting = array_filter($others, fn (string $path): bool => $sizes[$path] <= $limits['max_file_length'] * self::BYTES_PER_CHARACTER);
        // Sebagian bisa bukan teks, jadi yang diunduh boleh lebih banyak daripada yang disimpan.
        $wanted = [$main, ...array_slice($fitting, 0, $limits['max_files'] * 2)];

        if (array_sum(array_map(fn (string $path): int => $sizes[$path], $wanted)) > $limits['max_import_kilobytes'] * 1024) {
            throw new UnreadableSkill('Skill ini terlalu besar.');
        }

        $contents = $this->download($wanted);
        $rest = [];

        foreach ($others as $path) {
            // Yang tidak diunduh karena terlalu banyak tetap disebutkan alasannya oleh SkillImport.
            $rest[$path] = $contents[$path] ?? (in_array($path, $fitting, true) ? '' : null);
        }

        return SkillImport::assemble($contents[$main], $folder, $rest);
    }

    /**
     * Semua berkas di bawah folder ini yang boleh dibaca, beserta ukurannya.
     *
     * @return array<string, int>
     *
     * @throws UnreadableSkill
     */
    private function sizes(): array
    {
        try {
            $response = self::prepare(Http::createPendingRequest())
                ->get("https://api.github.com/repos/{$this->owner}/{$this->repository}/git/trees/".rawurlencode($this->ref), ['recursive' => 1]);
        } catch (ConnectionException) {
            throw new UnreadableSkill('GitHub tidak bisa dihubungi. Periksa sambungan internetnya.');
        }

        if (! $response->successful()) {
            throw new UnreadableSkill(match (true) {
                in_array($response->status(), [403, 429], true) => 'GitHub sedang membatasi permintaan. Coba lagi nanti, atau unduh skill-nya sebagai ZIP.',
                $response->status() >= 500 => 'GitHub sedang bermasalah. Coba lagi nanti.',
                default => 'Repo atau cabang ini tidak ditemukan, atau bersifat privat.',
            });
        }

        if ($response->json('truncated') === true) {
            throw new UnreadableSkill('Repo ini terlalu besar. Unduh skill-nya sebagai ZIP, lalu lampirkan.');
        }

        // Mode 120000 adalah tautan simbolis. Submodul bukan "blob".
        return collect($response->json('tree'))
            ->filter(fn (mixed $entry): bool => is_array($entry) && ($entry['type'] ?? '') === 'blob' && ($entry['mode'] ?? '') !== '120000')
            ->filter(fn (array $entry): bool => str_starts_with($entry['path'], $this->folder) && SkillImport::isReadable($entry['path']))
            ->mapWithKeys(fn (array $entry): array => [$entry['path'] => (int) ($entry['size'] ?? 0)])
            ->all();
    }

    /**
     * @param  list<string>  $paths
     * @return array<string, string>
     *
     * @throws UnreadableSkill
     */
    private function download(array $paths): array
    {
        $base = "https://raw.githubusercontent.com/{$this->owner}/{$this->repository}/".rawurlencode($this->ref).'/';
        $responses = Http::pool(fn (Pool $pool): array => array_map(
            fn (string $path) => self::prepare($pool->as($path))->get($base.self::encode($path)),
            $paths,
        ), concurrency: self::AT_ONCE);

        return array_map(
            fn (mixed $response): string => $response instanceof Response && $response->successful()
                ? $response->body()
                : throw new UnreadableSkill('Sebagian berkasnya gagal diunduh. Coba lagi.'),
            $responses,
        );
    }

    private static function prepare(PendingRequest $request): PendingRequest
    {
        return $request->withUserAgent('Chatbot')->connectTimeout(10)->timeout(self::SECONDS)->withoutRedirecting();
    }

    private static function encode(string $path): string
    {
        return implode('/', array_map(rawurlencode(...), explode('/', $path)));
    }
}
