<?php

namespace App\Desktop;

use Illuminate\Support\Str;

/**
 * Satu elemen jendela, menurut keterangan yang diberikan aplikasinya kepada Windows.
 */
final readonly class WindowElement
{
    /** Kata sandi, OTP, dan kartu. Sebagian aplikasi tidak menandainya, jadi namanya ikut diperiksa. */
    private const PRIVATE_NAMES = '~\b(?:kata ?sandi|password|passcode|passphrase|pin|otp|kode (?:verifikasi|keamanan)|(?:verification|security) code|cvv|cvc|(?:nomor|no\.?) kartu|card number|credit card|kunci (?:api|rahasia)|api key|secret key|recovery key|token)\b~iu';

    private const TEXTS = ['Edit', 'Document', 'Spinner'];

    /**
     * @param  string  $id  nomor dari Windows, tetap sama selama elemennya ada
     * @param  string  $key  nama tetap dari pembuat aplikasinya
     * @param  string  $inside  'dialog' kalau berada di kotak dialog bawaan Windows
     * @param  string  $near  tulisan di dekatnya, untuk elemen yang ditemukan di tangkapan jendela
     * @param  ?array{x: int, y: int, w: int, h: int}  $spot  letaknya terhadap sudut jendela, kalau ditemukan di tangkapannya
     * @param  string  $look  tampilan tempat itu saat dibaca
     */
    public function __construct(
        public int $number,
        public string $id,
        public string $type,
        public string $name,
        public string $key = '',
        public string $inside = '',
        public ?string $value = null,
        public ?string $state = null,
        public bool $isPassword = false,
        public bool $isEnabled = true,
        public bool $isReadOnly = false,
        public string $near = '',
        public ?array $spot = null,
        public string $look = '',
    ) {}

    public function isPrivate(): bool
    {
        // PasswordBox dan card_number dipisah dulu menjadi kata.
        $key = (string) preg_replace('~(?<=[a-z])(?=[A-Z])|[_-]~', ' ', $this->key);

        return $this->isPassword || (($this->isText() || $this->isFromPicture()) && preg_match(self::PRIVATE_NAMES, "{$this->name} {$key} {$this->near}") === 1);
    }

    /** Hanya dikenali dari tangkapan jendelanya, jadi jenis dan kegunaannya tidak pasti. */
    public function isFromPicture(): bool
    {
        return $this->spot !== null;
    }

    /** Sebutannya untuk pengguna. */
    public function label(): string
    {
        return match (true) {
            $this->type === WindowPicture::ICON => "ikon nomor {$this->number}",
            $this->type === WindowPicture::BOX => $this->near === '' ? "kotak nomor {$this->number}" : "kotak dekat {$this->near}",
            default => Str::squish($this->name),
        };
    }

    public function isText(): bool
    {
        return in_array($this->type, self::TEXTS, true);
    }

    /** Kolom teks, daftar yang bisa diketik, dan sel tabel. */
    public function canBeTyped(): bool
    {
        return ($this->isText() || $this->isFromPicture() || in_array($this->type, ['ComboBox', 'DataItem', 'Custom'], true)) && ! $this->isReadOnly;
    }

    public function isSearch(): bool
    {
        return $this->type === 'Edit' && preg_match('~(?:\b(?:cari|telusuri|find)\b|pencarian|search)~iu', "{$this->name} {$this->key}") === 1;
    }

    /**
     * Penanda untuk menemukannya lagi. Skripnya menolak kalau jenis atau namanya sudah lain.
     *
     * @return array{id: string, type: string, name: string, spot?: array{x: int, y: int, w: int, h: int}}
     */
    public function target(): array
    {
        return ['id' => $this->id, 'type' => $this->type, 'name' => $this->name, ...$this->spot === null ? [] : ['spot' => $this->spot]];
    }
}
