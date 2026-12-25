<?php

namespace Tests\Feature;

use App\Files\LineDiff;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LineDiffTest extends TestCase
{
    /**
     * @param  list<string>  $expected
     */
    #[DataProvider('texts')]
    public function test_hanya_baris_yang_berubah_dan_sekitarnya_yang_tampil(string $before, string $after, array $expected): void
    {
        $signs = ['same' => ' ', 'add' => '+', 'remove' => '-', 'gap' => '…'];

        $this->assertSame($expected, array_map(fn (array $row): string => $signs[$row['type']].$row['text'], LineDiff::between($before, $after)));
    }

    /**
     * @return array<string, array{string, string, list<string>}>
     */
    public static function texts(): array
    {
        $lines = fn (int $from, int $to): string => implode("\n", range($from, $to));

        return [
            'file baru' => ['', "a\nb", ['+a', '+b']],
            'baris disisipkan' => ["a\nb", "a\nx\nb", [' a', '+x', ' b']],
            'baris berulang' => ["a\nb\na", "b\na\nb", ['-a', ' b', ' a', '+b']],
            'dikosongkan' => ['a', '', ['-a']],
            'jauh di tengah' => [$lines(1, 20), str_replace("\n10\n", "\nX\n", $lines(1, 20)), ['…6 baris lain', ' 7', ' 8', ' 9', '-10', '+X', ' 11', ' 12', ' 13', '…7 baris lain']],
        ];
    }

    public function test_perubahan_yang_sangat_panjang_dibatasi(): void
    {
        $rows = LineDiff::between(implode("\n", range(1, 3000)), implode("\n", range(5001, 8000)));

        $this->assertCount(401, $rows);
        $this->assertSame(['type' => 'gap', 'text' => '5600 baris lain'], end($rows));
    }
}
