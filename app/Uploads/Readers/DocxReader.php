<?php

namespace App\Uploads\Readers;

use App\Uploads\UnreadableDocument;
use DOMDocument;
use DOMElement;
use ZipArchive;

class DocxReader implements DocumentReader
{
    public function read(string $path): iterable
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new UnreadableDocument('Dokumen Word ini tidak bisa dibuka. Mungkin rusak atau dikunci kata sandi.');
        }

        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        $document = new DOMDocument;

        if ($xml === false || ! $document->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            throw new UnreadableDocument('Dokumen Word ini tidak bisa dibaca.');
        }

        $body = $document->getElementsByTagName('body')->item(0);

        if ($body instanceof DOMElement) {
            yield from $this->blocks($body);
        }
    }

    /**
     * @return iterable<int, string>
     */
    private function blocks(DOMElement $parent): iterable
    {
        foreach ($parent->childNodes as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }

            if ($node->localName === 'p') {
                yield $this->text($node)."\n";
            } elseif ($node->localName === 'tbl') {
                foreach ($node->getElementsByTagName('tr') as $row) {
                    $cells = [];

                    foreach ($row->getElementsByTagName('tc') as $cell) {
                        $cells[] = trim($this->text($cell));
                    }

                    yield implode("\t", $cells)."\n";
                }
            } elseif (in_array($node->localName, ['sdt', 'sdtContent'], true)) {
                yield from $this->blocks($node);
            }
        }
    }

    private function text(DOMElement $element): string
    {
        $text = '';

        foreach ($element->childNodes as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }

            $text .= match ($node->localName) {
                't' => $node->textContent,
                'tab' => "\t",
                'br', 'cr' => "\n",
                'p' => $this->text($node).' ',
                default => $this->text($node),
            };
        }

        return $text;
    }
}
