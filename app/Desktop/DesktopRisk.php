<?php

namespace App\Desktop;

use App\Browser\ActionRisk;
use Illuminate\Support\Str;

/**
 * Menilai apakah sebuah tindakan di jendela aplikasi harus ditanyakan dulu ke pengguna.
 */
class DesktopRisk
{
    /** Tambahan untuk kata yang sudah dihitung di halaman web. */
    private const WORDS = '~\b(?:tutup|close|exit|quit|cetak|print|kosongkan|empty|bersihkan|clean|reset|atur ulang|format|uninstall|copot|jalankan|run|execute|macro|makro|timpa|overwrite|replace|ganti semua|ekspor|export|impor|import|don.?t|jangan|panggil|telepon|call|meet|rekam|record|matikan|shut ?down|restart|putuskan|disconnect|masuk|log ?in|undang|invite|pindahkan|move|ya|yes|ok|oke|buka file|open file|aktifkan|enable|konten|content|perbarui|update)\b~iu';

    /** Isi daftar bisa berupa judul dokumen atau pesan yang memuat kata yang sama. */
    private const ITEM_WORDS = 4;

    /** Isian biasa boleh diganti langsung. Yang lebih panjang mungkin tulisan pengguna. */
    private const SHORT_TEXT = 100;

    private const ITEMS = ['ListItem', 'TreeItem', 'DataItem', 'TabItem', 'HeaderItem'];

    private const SETTINGS = 'Ini bisa mengubah pengaturan Windows.';

    /**
     * @return ?string alasan untuk kartunya, atau kosong kalau boleh langsung
     */
    public static function ofClick(string $app, WindowElement $element): ?string
    {
        $name = Str::squish($element->name);
        $isItem = in_array($element->type, self::ITEMS, true);

        return match (true) {
            $element->isText() => null,
            // Dialog Buka dan Simpan menjangkau file di luar folder yang terdaftar.
            $element->inside === 'dialog' && ! $isItem => preg_match('~^(?:batal|cancel)$~iu', $name) === 1 ? null : 'Tombol di kotak dialog bisa menyimpan, membuka file, atau menyetujui sesuatu.',
            // Isi daftar di Pengaturan adalah menu di sebelah kiri.
            AppGuard::isSettings($app) && $element->type !== 'ListItem' => self::SETTINGS,
            self::isRiskyName($name) && (! $isItem || Str::wordCount($name) <= self::ITEM_WORDS) => 'Ini bisa menyimpan, mengirim, membeli, menghapus, menutup, atau menyetujui sesuatu.',
            $name === '' && ! $isItem => 'Tombol ini tidak punya nama, jadi kegunaannya tidak bisa diperiksa.',
            default => null,
        };
    }

    /** Mengetik atau memilih, tanpa menekan Enter. */
    public static function ofFilling(string $app, WindowElement $element): ?string
    {
        $existing = trim((string) $element->value);

        return match (true) {
            AppGuard::isSettings($app) && ! $element->isSearch() => self::SETTINGS,
            $element->isText() && (mb_strlen($existing) > self::SHORT_TEXT || str_contains($existing, chr(10)) || str_contains($existing, chr(13))) => 'Seluruh tulisan yang sudah ada di kolom ini akan diganti.',
            default => null,
        };
    }

    /** Menekan Enter sesudah mengetik. */
    public static function ofEnter(WindowElement $element): ?string
    {
        return $element->isSearch() && $element->inside !== 'dialog' ? null : 'Menekan Enter di sini bisa mengirim pesan atau menjalankan sesuatu.';
    }

    private static function isRiskyName(string $name): bool
    {
        return ActionRisk::isRiskyName($name) || preg_match(self::WORDS, $name) === 1;
    }
}
