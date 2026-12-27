<?php

namespace App\Backup;

use Illuminate\Encryption\Encrypter;
use SensitiveParameter;

/**
 * Kunci yang diturunkan dari kata sandi cadangan. Kata sandinya sendiri tidak disimpan.
 */
readonly class BackupKey
{
    /**
     * @param  string  $file  kunci seluruh filenya
     * @param  Encrypter  $secrets  pengunci API key di dalamnya, supaya tidak pernah tertulis terbuka di file sementara
     */
    private function __construct(
        public string $salt,
        #[SensitiveParameter] public string $file,
        public Encrypter $secrets,
    ) {}

    public static function fresh(#[SensitiveParameter] string $password): self
    {
        return self::of($password, random_bytes(SODIUM_CRYPTO_PWHASH_SALTBYTES));
    }

    public static function of(#[SensitiveParameter] string $password, string $salt): self
    {
        $length = SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES;
        // Mengubah batasnya membuat cadangan lama tidak bisa dibuka, jadi nomor format di BackupFile harus ikut naik.
        $keys = sodium_crypto_pwhash($length + 32, $password, $salt, SODIUM_CRYPTO_PWHASH_OPSLIMIT_MODERATE, SODIUM_CRYPTO_PWHASH_MEMLIMIT_MODERATE, SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13);

        return new self($salt, substr($keys, 0, $length), new Encrypter(substr($keys, $length), 'AES-256-CBC'));
    }
}
