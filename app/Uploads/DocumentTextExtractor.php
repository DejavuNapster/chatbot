<?php

namespace App\Uploads;

use App\Uploads\Readers\DocumentReader;
use App\Uploads\Readers\DocxReader;
use App\Uploads\Readers\PdfReader;
use App\Uploads\Readers\PlainTextReader;
use App\Uploads\Readers\XlsxReader;
use Throwable;

class DocumentTextExtractor
{
    public function extract(string $path, string $extension): ExtractedText
    {
        $limit = (int) config('chat.uploads.max_document_characters');
        $text = '';

        try {
            foreach ($this->readerFor($extension)->read($path) as $part) {
                $text .= mb_scrub($part, 'UTF-8');

                if (mb_strlen($text) > $limit) {
                    break;
                }
            }
        } catch (UnreadableDocument $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new UnreadableDocument('Dokumen ini tidak bisa dibaca. Mungkin rusak atau dikunci kata sandi.', previous: $exception);
        }

        $text = trim($text);

        if ($text === '') {
            throw new UnreadableDocument($extension === 'pdf'
                ? 'PDF ini tidak berisi teks, kemungkinan hasil scan. Unggah sebagai gambar (JPG atau PNG) supaya bisa dibaca.'
                : 'Dokumen ini kosong.');
        }

        return new ExtractedText(mb_substr($text, 0, $limit), mb_strlen($text) > $limit);
    }

    private function readerFor(string $extension): DocumentReader
    {
        return match ($extension) {
            'pdf' => new PdfReader,
            'docx' => new DocxReader,
            'xlsx' => new XlsxReader,
            default => new PlainTextReader,
        };
    }
}
