<?php

namespace App\Files;

/**
 * Isi file teks, beserta penyandian dan gaya barisnya supaya keduanya tidak berubah saat ditulis lagi.
 */
final readonly class TextFile
{
    /** Jenis file yang boleh ditulis model. Skrip Windows sengaja tidak termasuk. */
    public const EXTENSIONS = ['txt', 'md', 'csv', 'tsv', 'json', 'xml', 'yaml', 'yml', 'ini', 'log', 'html', 'css', 'js', 'ts', 'vue', 'php', 'py', 'sql'];

    private const BYTE_ORDER_MARKS = ['UTF-8' => "\xEF\xBB\xBF", 'UTF-16LE' => "\xFF\xFE", 'UTF-16BE' => "\xFE\xFF"];

    /**
     * @param  string  $text  UTF-8, dengan \n sebagai akhir baris
     */
    private function __construct(public string $text, private string $encoding, private string $mark, private string $lineEnd) {}

    public static function parse(string $bytes): self
    {
        foreach (self::BYTE_ORDER_MARKS as $encoding => $mark) {
            if (str_starts_with($bytes, $mark)) {
                return self::decode(substr($bytes, strlen($mark)), $encoding, $mark);
            }
        }

        return self::decode($bytes, mb_check_encoding($bytes, 'UTF-8') ? 'UTF-8' : 'Windows-1252', '');
    }

    /**
     * Isi baru dalam bentuk byte, dengan penyandian dan gaya baris file ini.
     */
    public function encode(string $text): string
    {
        $text = str_replace("\n", $this->lineEnd, self::unixLines($text));
        $encoded = mb_convert_encoding($text, $this->encoding, 'UTF-8');

        // Huruf yang tidak dikenal penyandian lama akan hilang, jadi file itu dipindahkan ke UTF-8.
        return mb_convert_encoding($encoded, 'UTF-8', $this->encoding) === $text ? $this->mark.$encoded : $text;
    }

    public static function unixLines(string $text): string
    {
        return str_replace(["\r\n", "\r"], "\n", $text);
    }

    private static function decode(string $bytes, string $encoding, string $mark): self
    {
        $text = mb_convert_encoding($bytes, 'UTF-8', $encoding);

        return new self(self::unixLines($text), $encoding, $mark, str_contains($text, "\r\n") ? "\r\n" : "\n");
    }
}
