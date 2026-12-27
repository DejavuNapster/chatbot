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
            $folders = array_map(self::folder(...), array_filter($entries, self::isMain(...)));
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

            if (! self::isReadable($path)) {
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
        $contents = [];

        foreach (self::belongingTo($folder, $entries, $folders) as $index => $entry) {
            if ($index !== $main) {
                $contents[$entry] = self::read($zip, $index);
            }
        }

        return self::assemble(self::read($zip, $main), $folder, $contents);
    }

    /**
     * Berkas milik skill di folder ini. Skill bisa berada di dalam folder skill lain, dan berkasnya milik yang paling dekat.
     *
     * @param  array<int, string>  $entries
     * @param  array<int, string>  $folders  folder semua skill
     * @return array<int, string>
     */
    public static function belongingTo(string $folder, array $entries, array $folders): array
    {
        return array_filter($entries, fn (string $entry): bool => $folder === collect($folders)
            ->filter(fn (string $other): bool => str_starts_with($entry, $other))->sortByDesc(fn (string $other): int => strlen($other))->first());
    }

    /**
     * Susun skill dari isi mentah berkasnya.
     *
     * @param  string  $main  isi SKILL.md
     * @param  array<string, ?string>  $contents  isi berkas pendukung menurut jalur lengkapnya. Kosong kalau tidak diambil karena terlalu panjang
     * @return ImportedSkill
     *
     * @throws UnreadableSkill
     */
    public static function assemble(string $main, string $folder, array $contents): array
    {
        $limits = config('chat.skills');
        $files = [];
        $skipped = [];

        foreach ($contents as $entry => $raw) {
            $path = substr((string) $entry, strlen($folder));
            $content = $raw === null ? null : self::text($raw);
            $problem = match (true) {
                $raw === null => 'terlalu panjang',
                $content === null => 'bukan teks',
                mb_strlen($content) > $limits['max_file_length'] => 'terlalu panjang',
                count($files) >= $limits['max_files'] => "lebih dari {$limits['max_files']} berkas",
                default => null,
            };

            if ($problem === null) {
                $files[] = ['path' => $path, 'content' => $content];
            } else {
                $skipped[] = "{$path} ({$problem})";
            }
        }

        $text = self::text($main) ?? throw new UnreadableSkill("{$folder}SKILL.md bukan teks.");
        $skill = self::skill($text, basename($folder));

        return [
            ...$skill,
            'files' => $files,
            'notes' => [...$skill['notes'], ...$skipped === [] ? [] : ['Tidak ikut diimpor: '.implode(', ', $skipped).'.']],
        ];
    }

    /** Salah untuk folder, berkas tersembunyi, dan jalur ke luar foldernya. */
    public static function isReadable(string $path): bool
    {
        return $path !== '' && ! str_ends_with($path, '/') && preg_match('~(^|/)(\.|__MACOSX/)|^/|:~', $path) !== 1 && preg_match('//u', $path) === 1;
    }

    public static function isMain(string $path): bool
    {
        return mb_strtolower(basename($path)) === self::MAIN_FILE;
    }

    /** Ukuran di daftar isi zip bisa dipalsukan, jadi yang dibaca tetap dibatasi. */
    private static function read(ZipArchive $zip, int $index): string
    {
        return (string) $zip->getFromIndex($index, (int) config('chat.skills.max_unpacked_bytes'));
    }

    /** Diakhiri garis miring, atau kosong. */
    public static function folder(string $entry): string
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
