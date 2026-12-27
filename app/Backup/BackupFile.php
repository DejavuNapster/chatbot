<?php

namespace App\Backup;

use SensitiveParameter;

/**
 * File cadangan yang terkunci: penanda, nomor format, garam, kepala aliran, lalu isinya per potongan.
 * Setiap potongan terikat pada urutannya, jadi file yang diubah, ditukar, atau dipotong ketahuan.
 */
class BackupFile
{
    public const CHUNK = 1_048_576;

    public const HEADER = 8 + SODIUM_CRYPTO_PWHASH_SALTBYTES + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES;

    private const MARK = 'CHATBOT';

    private const FORMAT = 1;

    private const LAST = SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL;

    /**
     * @throws BackupProblem
     */
    public static function lock(string $source, string $target, BackupKey $key): void
    {
        [$state, $start] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key->file);
        $left = (int) filesize($source);
        $in = fopen($source, 'rb');
        $out = fopen($target, 'wb');

        try {
            self::write($out, self::MARK.chr(self::FORMAT).$key->salt.$start);

            do {
                $chunk = (string) stream_get_contents($in, min(self::CHUNK, $left));
                $left = $chunk === '' ? 0 : $left - strlen($chunk);
                self::write($out, sodium_crypto_secretstream_xchacha20poly1305_push($state, $chunk, '', $left === 0 ? self::LAST : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE));
            } while ($left > 0);
        } finally {
            fclose($in);
            fclose($out);
        }
    }

    /**
     * @throws BackupProblem
     */
    public static function unlock(string $source, string $target, #[SensitiveParameter] string $password): BackupKey
    {
        $in = fopen($source, 'rb');
        $out = fopen($target, 'wb');

        try {
            $header = (string) stream_get_contents($in, self::HEADER);

            if (! str_starts_with($header, self::MARK) || strlen($header) < self::HEADER) {
                throw new BackupProblem('Ini bukan file cadangan Chatbot.');
            }

            if (ord($header[strlen(self::MARK)]) !== self::FORMAT) {
                throw BackupProblem::newer();
            }

            $key = BackupKey::of($password, substr($header, 8, SODIUM_CRYPTO_PWHASH_SALTBYTES));
            $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull(substr($header, 8 + SODIUM_CRYPTO_PWHASH_SALTBYTES), $key->file);

            for ($number = 0, $tag = null; $tag !== self::LAST; $number++) {
                $chunk = (string) stream_get_contents($in, self::CHUNK + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES);
                $opened = strlen($chunk) < SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES ? false : sodium_crypto_secretstream_xchacha20poly1305_pull($state, $chunk);

                if ($opened === false) {
                    // Kata sandi yang salah selalu ketahuan di potongan pertama.
                    throw $number === 0
                        ? new BackupProblem('Kata sandinya salah, atau file cadangannya rusak.')
                        : BackupProblem::damaged();
                }

                [$text, $tag] = $opened;
                self::write($out, $text);
            }

            return $key;
        } finally {
            fclose($in);
            fclose($out);
        }
    }

    /**
     * @param  resource  $file
     */
    private static function write($file, string $bytes): void
    {
        if (@fwrite($file, $bytes) !== strlen($bytes)) {
            throw BackupProblem::notSaved();
        }
    }
}
