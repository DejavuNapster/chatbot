<?php

namespace Tests\Feature;

use App\Files\TextFile;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TextFileTest extends TestCase
{
    #[DataProvider('files')]
    public function test_penyandian_dan_gaya_baris_dipertahankan(string $before, string $after): void
    {
        $file = TextFile::parse($before);

        $this->assertSame("harga é\nlama", $file->text);
        $this->assertSame($after, $file->encode("harga é\nbaru"));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function files(): array
    {
        $utf16 = fn (string $text): string => "\xFF\xFE".mb_convert_encoding($text, 'UTF-16LE', 'UTF-8');

        return [
            'UTF-8' => ["harga é\nlama", "harga é\nbaru"],
            'UTF-8 dengan baris Windows' => ["harga é\r\nlama", "harga é\r\nbaru"],
            'UTF-8 dengan BOM' => ["\xEF\xBB\xBFharga é\nlama", "\xEF\xBB\xBFharga é\nbaru"],
            'UTF-16 dari Notepad' => [$utf16("harga é\r\nlama"), $utf16("harga é\r\nbaru")],
            'Windows-1252' => ["harga \xE9\r\nlama", "harga \xE9\r\nbaru"],
        ];
    }

    public function test_file_lama_pindah_ke_utf8_kalau_hurufnya_tidak_dikenal(): void
    {
        $file = TextFile::parse("harga \xE9");

        $this->assertSame('harga 日本', $file->encode('harga 日本'));
    }
}
