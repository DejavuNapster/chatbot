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

    /** Tulisan di gambar bisa salah baca. Kata yang lebih pendek terlalu mirip dengan kata lain. */
    private const SHORTEST_BLURRED = 4;

    private const SETTINGS = 'Ini bisa mengubah pengaturan Windows.';

    /**
     * @return ?string alasan untuk kartunya, atau kosong kalau boleh langsung
     */
    public static function ofClick(string $app, WindowElement $element): ?string
    {
        $name = Str::squish($element->name);
        $isItem = in_array($element->type, self::ITEMS, true);

        return match (true) {
            AppGuard::isStore($app) && ! $element->isText() => 'Di toko aplikasi, satu klik bisa memasang, membeli, atau menjalankan program.',
            $element->isFromPicture() => self::ofPicturedClick($app, $element),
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
            $element->isFromPicture() => 'AI hanya melihat tempat ini di tangkapan layar, jadi jenis kolomnya tidak bisa dipastikan. Pastikan ini bukan kolom kata sandi.',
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

    private static function ofPicturedClick(string $app, WindowElement $element): ?string
    {
        return match (true) {
            $element->type !== WindowPicture::TEXT => 'AI hanya mengenalinya dari gambar, jadi kegunaannya tidak bisa diperiksa.',
            AppGuard::isSettings($app) => self::SETTINGS,
            self::isRiskyWhenMisread($element->name) => 'Ini bisa menyimpan, mengirim, membeli, menghapus, menutup, atau menyetujui sesuatu.',
            default => null,
        };
    }

    /** Benar juga kalau namanya baru berbahaya setelah satu huruf diganti, ditambah, atau dibuang, misalnya Slmpan. */
    private static function isRiskyWhenMisread(string $name): bool
    {
        $name = Str::lower($name);
        $variants = [$name, str_replace(' ', '', $name), str_replace(['rn', 'vv'], ['m', 'w'], $name)];

        foreach (preg_split('~[^\p{L}\p{N}]+~u', implode(' ', $variants), flags: PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $letters = mb_str_split($word);

            if (count($letters) < self::SHORTEST_BLURRED) {
                continue;
            }

            for ($at = 0; $at <= count($letters); $at++) {
                $before = implode('', array_slice($letters, 0, $at));
                $rest = array_slice($letters, $at);
                $after = implode('', array_slice($rest, 1));

                foreach (range('a', 'z') as $letter) {
                    array_push($variants, $before.$letter.implode('', $rest), ...$rest === [] ? [] : [$before.$letter.$after]);
                }

                if ($rest !== [] && count($letters) > self::SHORTEST_BLURRED) {
                    $variants[] = $before.$after;
                }
            }
        }

        return self::isRiskyName(implode("\n", $variants));
    }

    private static function isRiskyName(string $name): bool
    {
        return ActionRisk::isRiskyName($name) || preg_match(self::WORDS, $name) === 1;
    }
}
