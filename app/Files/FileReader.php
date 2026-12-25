<?php

namespace App\Files;

use App\Uploads\DocumentTextExtractor;
use App\Uploads\FileContent;
use App\Uploads\UnreadableDocument;

/**
 * Membaca isi satu file bagian demi bagian.
 */
class FileReader
{
    public function __construct(private readonly DocumentTextExtractor $extractor) {}

    /**
     * @return array{text: string, part: int, parts: int, is_truncated: bool}
     *
     * @throws UnreadableDocument
     */
    public function read(FilePath $file, int $part = 1): array
    {
        $extension = $file->extension();

        if (isset(FileContent::IMAGE_MIMES[$extension]) || in_array($extension, ['gif', 'bmp', 'svg', 'heic'], true)) {
            throw new UnreadableDocument('Gambar belum bisa dibaca langsung dari folder. Pengguna bisa mengunggahnya ke obrolan.');
        }

        if ((int) filesize($file->real) > config('chat.uploads.max_kilobytes') * 1024) {
            throw new UnreadableDocument('File ini terlalu besar untuk dibaca. Batasnya '.intdiv((int) config('chat.uploads.max_kilobytes'), 1024).' MB.');
        }

        if (! FileContent::matches($file->real, $extension)) {
            throw new UnreadableDocument('File ini bukan teks atau dokumen yang bisa dibaca.');
        }

        $extracted = $this->extractor->extract($file->real, $extension);
        $length = (int) config('chat.files.characters_per_part');
        $parts = (int) ceil(mb_strlen($extracted->text) / $length);
        $part = min(max($part, 1), $parts);

        return [
            'text' => mb_substr($extracted->text, ($part - 1) * $length, $length),
            'part' => $part,
            'parts' => $parts,
            'is_truncated' => $extracted->isTruncated,
        ];
    }
}
