<?php

namespace App\Files;

use App\Models\Folder;
use App\Uploads\DocumentTextExtractor;
use App\Uploads\UnreadableDocument;
use FilesystemIterator;
use Generator;
use SplFileInfo;
use UnexpectedValueException;

/**
 * Melihat isi folder dan mencari file di folder yang boleh dipakai model.
 *
 * @phpstan-type Entry array{path: string, is_folder: bool, size: int, modified_at: int}
 */
class FolderBrowser
{
    /** Folder milik alat pemrograman, berisi puluhan ribu file yang bukan buatan pengguna. */
    private const SKIPPED = ['node_modules', 'vendor'];

    private const DOCUMENTS = ['pdf', 'docx', 'xlsx'];

    private const MAX_TEXT_BYTES = 5_000_000;

    private const MAX_WORDS = 8;

    private const EXCERPT_LENGTH = 200;

    public function __construct(
        private readonly DocumentTextExtractor $extractor,
        private readonly OnlineOnlyFiles $onlineOnly,
    ) {}

    /**
     * @return array{entries: list<Entry>, total: int, types: array<string, int>}
     */
    public function list(FolderAccess $access, FilePath $folder): array
    {
        $entries = [];
        $types = [];

        foreach ($this->children($folder->real) as $item) {
            if ($access->allows($item->getPathname())) {
                $entries[] = $entry = $this->entry($item, $folder->path.'/'.$item->getFilename());
                $type = $entry['is_folder'] ? 'folder' : ('.'.mb_strtolower($item->getExtension()));
                $types[$type] = ($types[$type] ?? 0) + 1;
            }
        }

        usort($entries, fn (array $a, array $b): int => $b['is_folder'] <=> $a['is_folder'] ?: strnatcasecmp($a['path'], $b['path']));
        ksort($types);
        arsort($types);

        return ['entries' => array_slice($entries, 0, (int) config('chat.files.max_entries')), 'total' => count($entries), 'types' => $types];
    }

    /**
     * Cocokkan nama lebih dulu, lalu isi file sampai waktunya habis.
     *
     * @param  list<string>  $words  kata kunci dengan huruf kecil
     * @return array{matches: list<Entry&array{excerpt: ?string}>, is_complete: bool}
     */
    public function search(FolderAccess $access, array $words, ?FilePath $within = null): array
    {
        $words = array_slice($words, 0, self::MAX_WORDS);
        $needed = (int) ceil(count($words) / 2);
        $deadline = microtime(true) + (int) config('chat.files.search_seconds');
        $matches = $readable = [];

        foreach ($this->startingPoints($access, $within) as [$name, $root]) {
            foreach ($this->walk($access, $root, $deadline) as $item) {
                $entry = $this->entry($item, $name.str_replace('\\', '/', substr($item->getPathname(), strlen(rtrim($root, '\\')))));
                $score = $this->score($item->getFilename(), $words);

                if ($score >= $needed) {
                    $matches[$item->getPathname()] = [...$entry, 'excerpt' => null, 'score' => $score + 0.5];
                } elseif ($this->isReadable($item)) {
                    $readable[$item->getPathname()] = $entry;
                }
            }
        }

        // Yang terbaru dibaca lebih dulu, karena paling mungkin dicari dan waktunya terbatas.
        uasort($readable, fn (array $a, array $b): int => $b['modified_at'] <=> $a['modified_at']);

        foreach ($this->onlineOnly->without(array_keys($readable)) as $real) {
            if (microtime(true) >= $deadline) {
                break;
            }

            $text = $this->text($real);
            $score = $this->score($text, $words);

            if ($score >= $needed) {
                $matches[$real] = [...$readable[$real], 'excerpt' => $this->excerpt($text, $words), 'score' => $score];
            }
        }

        usort($matches, fn (array $a, array $b): int => [$b['score'], $b['modified_at']] <=> [$a['score'], $a['modified_at']]);

        return [
            'matches' => array_map(
                fn (array $match): array => array_diff_key($match, ['score' => true]),
                array_slice($matches, 0, (int) config('chat.files.max_matches')),
            ),
            'is_complete' => microtime(true) < $deadline,
        ];
    }

    /**
     * @return list<array{string, string}> nama yang ditampilkan dan alamat aslinya
     */
    private function startingPoints(FolderAccess $access, ?FilePath $within): array
    {
        if ($within !== null) {
            return [[$within->path, $within->real]];
        }

        $folders = $access->folders();

        return $folders
            // Folder terdaftar di dalam folder lain sudah ikut ditelusuri lewat induknya.
            ->reject(fn (Folder $folder): bool => $folders->contains(fn (Folder $other): bool => $other->isNot($folder) && WindowsPath::isInside($folder->path, $other->path)))
            ->map(fn (Folder $folder): array => [$folder->name, $folder->path])
            ->values()->all();
    }

    /**
     * @return Generator<int, SplFileInfo>
     */
    private function walk(FolderAccess $access, string $root, float $deadline): Generator
    {
        $pending = [$root];

        while ($pending !== []) {
            foreach ($this->children(array_shift($pending)) as $item) {
                if (microtime(true) >= $deadline) {
                    return;
                }

                $real = $item->getPathname();

                if (str_starts_with($item->getFilename(), '.') || ! $access->allows($real)) {
                    continue;
                }

                if ($item->isDir()) {
                    // Tautan tidak diikuti, supaya penelusuran tidak keluar dari folder atau berputar.
                    if (in_array(mb_strtolower($item->getFilename()), self::SKIPPED, true) || ! WindowsPath::same((string) realpath($real), $real)) {
                        continue;
                    }

                    $pending[] = $real;
                }

                yield $item;
            }
        }
    }

    /**
     * @return iterable<SplFileInfo>
     */
    private function children(string $real): iterable
    {
        try {
            return new FilesystemIterator($real, FilesystemIterator::SKIP_DOTS | FilesystemIterator::CURRENT_AS_FILEINFO);
        } catch (UnexpectedValueException) {
            // Folder yang tidak diizinkan Windows dilewati.
            return [];
        }
    }

    /**
     * @return Entry
     */
    private function entry(SplFileInfo $item, string $path): array
    {
        $isFolder = $item->isDir();

        return [
            'path' => $path,
            'is_folder' => $isFolder,
            'size' => $isFolder ? 0 : (int) @$item->getSize(),
            'modified_at' => (int) @$item->getMTime(),
        ];
    }

    private function isReadable(SplFileInfo $item): bool
    {
        $extension = mb_strtolower($item->getExtension());

        return $item->isFile() && (in_array($extension, TextFile::EXTENSIONS, true)
            ? $item->getSize() <= self::MAX_TEXT_BYTES
            : in_array($extension, self::DOCUMENTS, true) && $item->getSize() <= config('chat.uploads.max_kilobytes') * 1024);
    }

    private function text(string $real): string
    {
        try {
            return $this->extractor->extract($real, mb_strtolower(pathinfo($real, PATHINFO_EXTENSION)))->text;
        } catch (UnreadableDocument) {
            return '';
        }
    }

    /**
     * @param  list<string>  $words
     */
    private function score(string $text, array $words): int
    {
        return count(array_filter($words, fn (string $word): bool => $this->position($text, $word) !== false));
    }

    private function position(string $text, string $word): int|false
    {
        // stripos puluhan kali lebih cepat daripada mb_stripos, tetapi hanya mengenal huruf biasa.
        return mb_check_encoding($word, 'ASCII') ? stripos($text, $word) : mb_stripos($text, $word);
    }

    /**
     * @param  list<string>  $words
     */
    private function excerpt(string $text, array $words): string
    {
        $positions = array_filter(array_map(fn (string $word): int|false => mb_stripos($text, $word), $words), is_int(...));
        $start = max(0, ($positions === [] ? 0 : min($positions)) - intdiv(self::EXCERPT_LENGTH, 3));

        return trim((string) preg_replace('/\s+/u', ' ', mb_substr($text, $start, self::EXCERPT_LENGTH)));
    }
}
