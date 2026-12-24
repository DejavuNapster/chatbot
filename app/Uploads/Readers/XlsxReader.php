<?php

namespace App\Uploads\Readers;

use DateInterval;
use DateTimeInterface;
use OpenSpout\Reader\XLSX\Reader;

class XlsxReader implements DocumentReader
{
    public function read(string $path): iterable
    {
        $reader = new Reader;
        $reader->open($path);

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                yield "## Lembar: {$sheet->getName()}\n";

                foreach ($sheet->getRowIterator() as $row) {
                    $line = rtrim(implode("\t", array_map($this->format(...), $row->toArray())));

                    if ($line !== '') {
                        yield $line."\n";
                    }
                }

                yield "\n";
            }
        } finally {
            $reader->close();
        }
    }

    private function format(mixed $value): string
    {
        return match (true) {
            $value instanceof DateTimeInterface => $value->format($value->format('His') === '000000' ? 'Y-m-d' : 'Y-m-d H:i:s'),
            $value instanceof DateInterval => $value->format('%H:%I:%S'),
            is_bool($value) => $value ? 'TRUE' : 'FALSE',
            default => (string) $value,
        };
    }
}
