<?php

namespace App\Browser;

use Illuminate\Support\Str;

/**
 * Menilai apakah sebuah tindakan di halaman web harus ditanyakan dulu ke pengguna.
 */
class ActionRisk
{
    /** Kata di nama tombol yang bisa berarti membeli, mengirim, menghapus, atau menyetujui sesuatu. */
    private const WORDS = '~\b(?:beli|dibeli|bayar|pembayaran|pesan|order|checkout|check out|buy|purchase|pay|payment|donasi|donate|transfer|top ?up|langganan|berlangganan|subscribe|unsubscribe|kirim|kirimkan|send|submit|post|posting|publish|terbitkan|unggah|upload|tweet|bagikan|share|balas|reply|komentari|comment|hapus|delete|remove|buang|setuju|setujui|agree|accept|terima|izinkan|allow|authorize|grant|konfirmasi|confirm|daftar|sign ?up|register|gabung|join|keluar|log ?out|sign ?out|simpan|save|apply|lamar|book|booking|reservasi|ikuti|follow|suka|like|vote|laporkan|report|nonaktifkan|deactivate|unduh|download|install|pasang|get|dapatkan|klaim|claim|redeem|tukarkan|batalkan|cancel \w)\b~iu';

    /** Tautan biasanya hanya membuka halaman, jadi hanya bagian alamat yang jelas mengubah sesuatu yang dihitung. */
    private const PATHS = '~[/?&=_-](?:log-?out|sign-?out|delete|remove|hapus|unsubscribe|checkout|confirm|keluar)(?:$|[/?&=_.-])~i';

    /** Judul berita bisa memuat kata yang sama, sedangkan nama tombol selalu pendek. */
    private const LINK_WORDS = 4;

    /**
     * @return ?string alasan untuk kartunya, atau kosong kalau boleh langsung
     */
    public static function ofClick(PageElement $element): ?string
    {
        $label = Str::squish($element->label);

        if ($element->kind === 'link') {
            $isRisky = (self::isRiskyName($label) && Str::wordCount($label) <= self::LINK_WORDS)
                || preg_match(self::PATHS, (string) parse_url((string) $element->target, PHP_URL_PATH).'?'.parse_url((string) $element->target, PHP_URL_QUERY)) === 1;

            return $isRisky ? 'Tautan ini bisa mengubah sesuatu di akun Anda.' : null;
        }

        return match (true) {
            in_array($element->kind, ['text', 'choice', 'toggle'], true) => null,
            self::isRiskyName($label) => 'Tombol ini bisa membeli, mengirim, menghapus, atau menyetujui sesuatu.',
            $element->isSearch => null,
            $element->kind === 'submit' => 'Tombol ini mengirim formulir.',
            $label === '' => 'Tombol ini tidak punya nama, jadi kegunaannya tidak bisa diperiksa.',
            default => null,
        };
    }

    /** Nama ini bisa berarti membeli, mengirim, menghapus, atau menyetujui sesuatu. Dipakai juga untuk tombol di aplikasi. */
    public static function isRiskyName(string $name): bool
    {
        return preg_match(self::WORDS, $name) === 1;
    }

    /** Menekan Enter sesudah mengetik. */
    public static function ofEnter(PageElement $element): ?string
    {
        return match (true) {
            $element->isSearch => null,
            $element->hasForm => 'Menekan Enter di kolom ini mengirim formulir.',
            default => 'Menekan Enter di kolom ini bisa mengirim pesan.',
        };
    }
}
