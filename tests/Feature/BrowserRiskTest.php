<?php

namespace Tests\Feature;

use App\Browser\ActionRisk;
use App\Browser\PageElement;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BrowserRiskTest extends TestCase
{
    #[DataProvider('clicks')]
    public function test_klik_yang_penting_ditanyakan(bool $asks, string $kind, string $label, ?string $target = null, bool $isSearch = false): void
    {
        $element = new PageElement(1, 'https://toko.com/', 'Toko', $kind, $label, $target, isSearch: $isSearch, hasForm: $kind === 'submit');

        $this->assertSame($asks, ActionRisk::ofClick($element) !== null);
    }

    /**
     * @return array<string, array{0: bool, 1: string, 2: string, 3?: ?string, 4?: bool}>
     */
    public static function clicks(): array
    {
        return [
            'membeli' => [true, 'button', 'Beli Sekarang'],
            'membayar' => [true, 'button', 'Pay $20'],
            'mengirim' => [true, 'button', 'Kirim pesan'],
            'menghapus' => [true, 'button', 'Delete account'],
            'menyetujui' => [true, 'button', 'Saya setuju'],
            'mendaftar' => [true, 'button', 'Sign up'],
            'tanpa nama' => [true, 'button', ''],
            'formulir apa pun' => [true, 'submit', 'Lanjut'],
            'tautan keluar' => [true, 'link', 'Akun', 'https://toko.com/logout'],
            'tautan menghapus' => [true, 'link', 'Hapus', 'https://toko.com/item/3'],
            'tombol cari yang bernama hapus' => [true, 'submit', 'Hapus', null, true],
            'membuka menu' => [false, 'button', 'Menu'],
            'mencari' => [false, 'submit', 'Cari', null, true],
            'tautan biasa' => [false, 'link', 'SSD 1 TB', 'https://toko.com/ssd'],
            'judul berita' => [false, 'link', 'Pemerintah hapus pajak untuk beli mobil listrik', 'https://toko.com/berita/1'],
            'centang' => [false, 'toggle', 'Kirim lewat kurir'],
        ];
    }

    public function test_enter_hanya_langsung_di_kolom_pencarian(): void
    {
        $field = fn (bool $isSearch, bool $hasForm): PageElement => new PageElement(1, 'https://toko.com/', 'Toko', 'text', 'Kolom', isSearch: $isSearch, hasForm: $hasForm);

        $this->assertNull(ActionRisk::ofEnter($field(true, true)));
        $this->assertNotNull(ActionRisk::ofEnter($field(false, true)));
        $this->assertNotNull(ActionRisk::ofEnter($field(false, false)));
    }
}
