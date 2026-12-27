<?php

namespace App\Browser;

/**
 * Alamat web yang boleh dibuka model. PC ini dan jaringan rumah selalu ditolak.
 */
final readonly class SiteAddress
{
    private const MAX_LENGTH = 2_000;

    private function __construct(public string $url, public string $host) {}

    /**
     * @throws BrowserProblem
     */
    public static function from(string $text): self
    {
        $text = trim($text);
        $url = preg_match('~^[a-z][a-z0-9+.-]*:(?!\d)~i', $text) === 1 ? $text : "https://{$text}";

        // Browser dan PHP bisa membaca alamat yang aneh dengan cara berbeda, jadi yang aneh ditolak saja.
        if ($text === '' || strlen($url) > self::MAX_LENGTH || preg_match('~[\s\\\\\x00-\x1F]~u', $url) !== 0) {
            throw new BrowserProblem('Alamatnya tidak bisa dibaca. Tulis alamat lengkap, misalnya https://contoh.com.');
        }

        $parts = parse_url($url) ?: [];

        if (! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
            throw new BrowserProblem('Hanya alamat http dan https yang bisa dibuka.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new BrowserProblem('Alamat yang memuat nama pengguna atau kata sandi tidak bisa dibuka.');
        }

        $host = self::host($url) ?? throw new BrowserProblem('Nama situsnya tidak bisa dibaca. Tulis alamat lengkap, misalnya https://contoh.com.');

        if (! self::isPublicName($host)) {
            throw new BrowserProblem('Alamat di PC ini atau jaringan rumah tidak bisa dibuka model.');
        }

        return new self($url, $host);
    }

    /** Nama situs yang dipakai untuk izin. Tidak ada kalau alamatnya bukan halaman web biasa. */
    public static function host(string $url): ?string
    {
        if (preg_match('~^https?://~i', $url) !== 1) {
            return null;
        }

        $host = rtrim(strtolower((string) parse_url($url, PHP_URL_HOST)), '.');
        $isAddress = filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false;

        // Angka seperti 2130706433 atau 0x7f.1 dibaca browser sebagai alamat IP.
        if (! $isAddress && preg_match('~^(?:[a-z0-9_](?:[a-z0-9_-]*[a-z0-9])?\.)+(?:[a-z][a-z0-9-]*[a-z0-9])$~D', $host) !== 1) {
            return null;
        }

        return preg_replace('~^www\.(?=.+\.)~', '', $host);
    }

    /** Nama yang tampak umum bisa diarahkan ke PC ini, jadi alamat IP-nya juga diperiksa. */
    public function isPublic(): bool
    {
        $addresses = filter_var(trim($this->host, '[]'), FILTER_VALIDATE_IP) !== false
            ? [trim($this->host, '[]')]
            : [...gethostbynamel($this->host) ?: [], ...array_column(@dns_get_record($this->host, DNS_AAAA) ?: [], 'ipv6')];

        return array_all($addresses, self::isPublicAddress(...));
    }

    public static function isPublicName(string $host): bool
    {
        $address = trim($host, '[]');

        if (filter_var($address, FILTER_VALIDATE_IP) !== false) {
            return self::isPublicAddress($address);
        }

        return preg_match('~(?:^|\.)(?:localhost|local|lan|home|internal|intranet|corp|test|invalid|home\.arpa)$~D', $host) !== 1;
    }

    private static function isPublicAddress(string $address): bool
    {
        // IPv4 yang dibungkus IPv6, misalnya ::ffff:127.0.0.1.
        $packed = (string) inet_pton($address);
        $address = str_starts_with($packed, str_repeat("\0", 10)."\xFF\xFF") ? (string) inet_ntop(substr($packed, 12)) : $address;

        return filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) !== false;
    }
}
