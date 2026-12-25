<?php

namespace App\Pc;

/**
 * Hasil perintah selama berjalan, setelah dibersihkan dari hal yang hanya berguna di layar terminal.
 */
class CommandOutput
{
    /** Baris yang belum selesai. Lebih panjang dari ini langsung diolah, walaupun belum ada akhir barisnya. */
    private const MAX_UNFINISHED_BYTES = 65_536;

    private const CUT = "\n[… bagian tengahnya dipotong karena terlalu panjang …]\n";

    private string $text = '';

    private string $unfinished = '';

    private int $bytes = 0;

    public function add(string $chunk): void
    {
        $this->bytes += strlen($chunk);
        $this->unfinished .= $chunk;

        // Potongannya bisa terputus di tengah satu huruf, jadi yang diolah hanya baris yang sudah lengkap.
        $end = strrpos($this->unfinished, "\n");
        $length = $end === false ? 0 : $end + 1;

        if (strlen($this->unfinished) - $length > self::MAX_UNFINISHED_BYTES) {
            $length = strlen(mb_strcut($this->unfinished, 0, strlen($this->unfinished) - 4));
        }

        $this->text .= self::clean(substr($this->unfinished, 0, $length));
        $this->unfinished = substr($this->unfinished, $length);
    }

    /** Jumlah byte asli yang sudah ditulis perintah. */
    public function bytes(): int
    {
        return $this->bytes;
    }

    public function text(int $limit): string
    {
        $text = $this->text.self::clean($this->unfinished);

        // Kemajuan unduhan digambar berulang-ulang. Yang berguna hanya gambar terakhirnya.
        $text = preg_replace(['/^\h*[-\\\\|\/]\h*\n/m', '/^\h*[█▒][^\n]*\n+(?=\h*[█▒])/mu', '/\n{3,}/'], ['', '', "\n\n"], $text);

        return self::shorten(trim($text, "\n"), $limit);
    }

    /** Awal dan akhir hasil biasanya paling penting, jadi yang dipotong bagian tengahnya. */
    public static function shorten(string $text, int $limit): string
    {
        return mb_strlen($text) <= $limit ? $text : mb_substr($text, 0, intdiv($limit, 2)).self::CUT.mb_substr($text, -intdiv($limit, 2));
    }

    private static function clean(string $text): string
    {
        return preg_replace([
            '/\r+\n/',
            // Kode warna dan pengatur layar.
            '/\e(?:\[[0-?]*[ -\/]*[@-~]|\][^\x07\e]*(?:\x07|\e\\\\)|[@-Z\\\\-_])/',
            // Baris yang ditulis ulang: yang terlihat di layar hanya tulisan terakhirnya.
            '/^[^\n]*\r/m',
            '/[\x00-\x08\x0B-\x1F\x7F]/',
            '/(?<![ \t])[ \t]++$/m',
        ], ["\n", '', '', '', ''], mb_scrub($text));
    }
}
