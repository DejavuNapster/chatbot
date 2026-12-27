<?php

namespace App\Skills;

use Illuminate\Support\Str;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;
use ZipArchive;

/**
 * Membaca skill berformat Agent Skills (SKILL.md) dari teks atau zip. Tidak ada yang disimpan atau diekstrak ke disk.
 *
 * @phpstan-type ImportedSkill array{name: string, when_to_use: string, steps: string, files: list<array{path: string, content: string}>, notes: list<string>}
 */
class SkillImport
{
    private const MAIN_FILE = 'skill.md';

    /**
     * @param  string  $name  nama berkas yang dipilih pengguna
     * @return list<ImportedSkill>
     *
     * @throws UnreadableSkill
     */
    public static function fromFile(string $path, string $name): array
    {
        $content = (string) file_get_contents($path);

        if (str_starts_with($content, "PK\x03\x04")) {
            return self::fromZip($path);
        }

        $text = self::text($content) ?? throw new UnreadableSkill('Berkas ini bukan teks atau zip.');
        $title = pathinfo($name, PATHINFO_FILENAME);

        return [self::skill($text, mb_strtolower($title) === 'skill' ? '' : $title)];
    }

    /**
     * @return list<ImportedSkill>
     */
    public static function fromText(string $text): array
    {
        return [self::skill((string) self::text($text), '')];
    }

    /**
     * @return list<ImportedSkill>
     *
     * @throws UnreadableSkill
     */
    private static function fromZip(string $path): array
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new UnreadableSkill('Berkas zip ini tidak bisa dibuka.');
        }

        try {
            $entries = self::entries($zip);
            $folders = array_map(self::folder(...), array_filter($entries, fn (string $entry): bool => mb_strtolower(basename($entry)) === self::MAIN_FILE));
            $limit = (int) config('chat.skills.max_import');

            if ($folders === []) {
                throw new UnreadableSkill('Tidak ada SKILL.md di dalam zip ini.');
            }

            if (count($folders) > $limit) {
                throw new UnreadableSkill('Zip ini berisi '.count($folders)." skill. Maksimal {$limit} sekali impor.");
            }

            return array_values(array_map(fn (int $main, string $folder): array => self::fromFolder($zip, $entries, $main, $folder, $folders), array_keys($folders), $folders));
        } finally {
            $zip->close();
        }
    }

    /**
     * Berkas di dalam zip yang boleh dibaca, menurut nomornya.
     *
     * @return array<int, string>
     *
     * @throws UnreadableSkill
     */
    private static function entries(ZipArchive $zip): array
    {
        $entries = [];
        $bytes = 0;

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $details = $zip->statIndex($index);
            $path = str_replace('\\', '/', (string) ($details['name'] ?? ''));
            $bytes += (int) ($details['size'] ?? 0);

            // Folder, berkas tersembunyi, dan jalur ke luar zip.
            if ($path === '' || str_ends_with($path, '/') || preg_match('~(^|/)(\.|__MACOSX/)|^/|:~', $path) === 1 || preg_match('//u', $path) !== 1) {
                continue;
            }

            $entries[$index] = $path;
        }

        if ($bytes > (int) config('chat.skills.max_unpacked_bytes')) {
            throw new UnreadableSkill('Isi zip ini terlalu besar.');
        }

        return $entries;
    }

    /**
     * @param  array<int, string>  $entries
     * @param  int  $main  nomor SKILL.md di zip
     * @param  array<int, string>  $folders  folder semua skill di zip ini
     * @return ImportedSkill
     *
     * @throws UnreadableSkill
     */
    private static function fromFolder(ZipArchive $zip, array $entries, int $main, string $folder, array $folders): array
    {
        $limits = config('chat.skills');
        $files = [];
        $skipped = [];

        foreach ($entries as $index => $entry) {
            // Skill bisa berada di dalam folder skill lain. Berkasnya milik folder yang paling dekat.
            $owner = collect($folders)->filter(fn (string $other): bool => str_starts_with($entry, $other))->sortByDesc(fn (string $other): int => strlen($other))->first();

            if ($index === $main || $owner !== $folder) {
                continue;
            }

            $path = substr($entry, strlen($folder));
            $content = self::text(self::read($zip, $index));

            if ($content === null || mb_strlen($content) > $limits['max_file_length'] || count($files) >= $limits['max_files']) {
                $skipped[] = $path.' ('.match (true) {
                    $content === null => 'bukan teks',
                    mb_strlen($content) > $limits['max_file_length'] => 'terlalu panjang',
                    default => "lebih dari {$limits['max_files']} berkas",
                }.')';

                continue;
            }

            $files[] = ['path' => $path, 'content' => $content];
        }

        $text = self::text(self::read($zip, $main)) ?? throw new UnreadableSkill("{$entries[$main]} bukan teks.");
        $skill = self::skill($text, basename($folder));

        return [
            ...$skill,
            'files' => $files,
            'notes' => [...$skill['notes'], ...$skipped === [] ? [] : ['Tidak ikut diimpor: '.implode(', ', $skipped).'.']],
        ];
    }

    /** Ukuran di daftar isi zip bisa dipalsukan, jadi yang dibaca tetap dibatasi. */
    private static function read(ZipArchive $zip, int $index): string
    {
        return (string) $zip->getFromIndex($index, (int) config('chat.skills.max_unpacked_bytes'));
    }

    private static function folder(string $entry): string
    {
        return substr($entry, 0, strlen($entry) - strlen(basename($entry)));
    }

    /** Kosong kalau isinya bukan teks. */
    private static function text(string $content): ?string
    {
        if (preg_match('//u', $content) !== 1 || str_contains($content, "\0")) {
            return null;
        }

        return str_replace(["\r\n", "\r"], "\n", preg_replace('/^\x{FEFF}/u', '', $content));
    }

    /**
     * @return ImportedSkill
     */
    private static function skill(string $text, string $fallbackName): array
    {
        [$header, $steps] = preg_match('/\A\s*---[ \t]*\n(.*?)\n---[ \t]*(?:\n(.*))?\z/s', $text, $parts) === 1
            ? [self::header($parts[1]), $parts[2] ?? '']
            : [[], $text];
        $value = fn (string $key): string => is_scalar($header[$key] ?? null) ? Str::squish((string) $header[$key]) : '';
        $heading = preg_match('/^#[ \t]+(.+)$/m', $steps, $found) === 1 ? $found[1] : '';
        $tools = is_array($header['allowed-tools'] ?? null) ? implode(' ', array_filter($header['allowed-tools'], is_string(...))) : $value('allowed-tools');

        return [
            ...SkillRules::tidy([
                'name' => $value('name') ?: $fallbackName ?: $heading,
                'when_to_use' => $value('description'),
                'steps' => $steps,
            ]),
            'files' => [],
            'notes' => [
                ...$value('compatibility') === '' ? [] : ["Catatan dari pembuatnya: {$value('compatibility')}"],
                ...$tools === '' ? [] : ["Skill ini meminta izin alat ({$tools}). Permintaan itu diabaikan: perubahan dan perintah tetap menunggu persetujuan Anda."],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function header(string $yaml): array
    {
        try {
            $header = Yaml::parse($yaml);

            return is_array($header) ? $header : [];
        } catch (ParseException) {
            // Banyak skill menulis titik dua di penjelasannya tanpa tanda kutip.
            preg_match_all('/^([a-z-]+):[ \t]*(.*)$/m', $yaml, $lines, PREG_SET_ORDER);

            return array_column(array_map(fn (array $line): array => [$line[1], trim($line[2], " \t\"'")], $lines), 1, 0);
        }
    }
}
