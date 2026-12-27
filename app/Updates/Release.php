<?php

namespace App\Updates;

/**
 * Satu versi yang bisa dipasang dari repo rilis.
 */
final readonly class Release
{
    public function __construct(
        public string $version,
        public string $notes,
        public string $publishedAt,
        public string $url,
        public int $size,
        public string $sha256,
    ) {}

    /**
     * @param  array<string, mixed>  $data  rilis dari API GitHub
     * @return ?self kosong kalau rilisnya bukan versi resmi yang lengkap
     */
    public static function fromGitHub(array $data): ?self
    {
        if (($data['draft'] ?? true) || ($data['prerelease'] ?? true) || preg_match('/^v(\d+\.\d+\.\d+)$/D', (string) ($data['tag_name'] ?? ''), $tag) !== 1) {
            return null;
        }

        $asset = collect($data['assets'] ?? [])->firstWhere('name', SetupFolder::fileName($tag[1]));
        $size = (int) ($asset['size'] ?? 0);
        $url = (string) ($asset['browser_download_url'] ?? '');

        if ($size < 1 || $size > config('chat.updates.max_bytes')
            || ! str_starts_with($url, config('chat.updates.downloads'))
            || preg_match('/^sha256:([0-9a-f]{64})$/D', (string) ($asset['digest'] ?? ''), $digest) !== 1) {
            return null;
        }

        return new self($tag[1], (string) ($data['body'] ?? ''), (string) ($data['published_at'] ?? ''), $url, $size, $digest[1]);
    }

    /**
     * @param  array{version: string, notes: string, publishedAt: string, url: string, size: int, sha256: string}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(...$data);
    }

    /**
     * @return array{version: string, notes: string, publishedAt: string, url: string, size: int, sha256: string}
     */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    public function isNewer(): bool
    {
        return version_compare($this->version, config('app.version'), '>');
    }
}
