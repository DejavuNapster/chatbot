<?php

namespace App\Files;

use App\Models\Folder;
use Illuminate\Support\Collection;

/**
 * Satu-satunya jalan dari jalur yang ditulis model ke alamat asli di PC.
 */
class FolderAccess
{
    /** @var Collection<int, Folder> semua folder terdaftar, yang paling dalam lebih dulu */
    private readonly Collection $folders;

    public function __construct(private readonly ProtectedPlaces $protected, private readonly bool $isLocal)
    {
        $this->folders = Folder::query()->get()->sortByDesc(fn (Folder $folder): int => mb_strlen($folder->path))->values();
    }

    public static function forModel(bool $isLocal): self
    {
        return new self(app(ProtectedPlaces::class), $isLocal);
    }

    /**
     * @return Collection<int, Folder>
     */
    public function folders(): Collection
    {
        return $this->folders->filter($this->isVisible(...))->sortBy('name')->values();
    }

    /**
     * @throws PathNotAllowed
     */
    public function resolve(string $path): FilePath
    {
        clearstatcache(true);

        [$folder, $names] = $this->split($path);
        $root = realpath($folder->path);

        if ($root === false) {
            throw new PathNotAllowed("Folder {$folder->name} tidak ditemukan di PC ini. Mungkin sudah dipindahkan, atau drive-nya dilepas.");
        }

        foreach ($names as $name) {
            if (! WindowsPath::isValidName($name)) {
                throw new PathNotAllowed("Jalur \"{$path}\" tidak bisa dipakai. Tulis nama folder dan file apa adanya, tanpa .. dan tanpa tanda khusus.");
            }
        }

        $real = $this->withoutLinks(rtrim($root, '\\').($names === [] ? '\\' : '\\'.implode('\\', $names)));
        $owner = $this->ownerOf($real);

        if ($owner === null || ! $this->isVisible($owner) || $this->protected->covers($real)) {
            throw new PathNotAllowed("\"{$path}\" dilindungi dan tidak bisa diakses.");
        }

        $inside = WindowsPath::isInside($real, $root) ? substr($real, strlen(rtrim($root, '\\')) + 1) : implode('\\', $names);

        return new FilePath(implode('/', array_filter([$folder->name, str_replace('\\', '/', $inside)], filled(...))), $real, $owner);
    }

    /**
     * Isi folder yang boleh dilihat. Dipakai saat menelusuri, jadi alamatnya harus sudah tanpa tautan.
     */
    public function allows(string $real): bool
    {
        $owner = $this->ownerOf($real);

        return $owner !== null && $this->isVisible($owner) && ! $this->protected->covers($real);
    }

    /** Benar kalau alamat ini berada di folder yang tidak boleh diketahui model ini. */
    public function hides(string $real): bool
    {
        $owner = $this->ownerOf($real);

        return $owner !== null && ! $this->isVisible($owner);
    }

    /**
     * Benar kalau alamat ini memuat, atau adalah, tempat terlindungi atau folder terdaftar, sehingga tidak boleh dipindahkan atau dihapus.
     */
    public function holdsOthers(string $real): bool
    {
        return $this->protected->isInside($real)
            || $this->folders->contains(fn (Folder $folder): bool => WindowsPath::isInside($folder->path, $real));
    }

    private function isVisible(Folder $folder): bool
    {
        return $this->isLocal || ! $folder->local_only;
    }

    /**
     * Kalau folder terdaftar berada di dalam folder terdaftar lain, aturan yang paling dalam yang berlaku.
     */
    private function ownerOf(string $real): ?Folder
    {
        return $this->folders->first(fn (Folder $folder): bool => WindowsPath::isInside($real, $folder->path));
    }

    /**
     * @return array{Folder, list<string>}
     *
     * @throws PathNotAllowed
     */
    private function split(string $path): array
    {
        $clean = str_replace('\\', '/', trim($path));

        // Pengguna sering menempel alamat asli dari File Explorer.
        if (preg_match('/^[a-z]:\//i', $clean) === 1) {
            $folder = $this->folders->first(fn (Folder $folder): bool => $this->isVisible($folder) && WindowsPath::isInside($clean, $folder->path));
            $rest = $folder === null ? '' : substr($clean, strlen(WindowsPath::normalize($folder->path)));
        } else {
            [$name, $rest] = [...explode('/', preg_replace('/^(\.?\/)+/', '', $clean), 2), ''];
            $folder = $this->folders->first(fn (Folder $folder): bool => $this->isVisible($folder) && mb_strtolower($folder->name) === mb_strtolower($name));
        }

        if ($folder === null) {
            throw new PathNotAllowed($this->unknownFolder($path));
        }

        return [$folder, array_values(array_filter(explode('/', $rest), fn (string $name): bool => $name !== '' && $name !== '.'))];
    }

    private function unknownFolder(string $path): string
    {
        $names = $this->folders()->pluck('name');

        if ($names->isEmpty()) {
            return 'Belum ada folder yang bisa diakses. Pengguna bisa menambahkannya di halaman Folder dan PC.';
        }

        $example = $names->first().'/'.basename(str_replace('\\', '/', trim($path, ' /\\')));

        return "\"{$path}\" berada di luar folder yang bisa diakses. Awali jalurnya dengan salah satu nama ini: {$names->implode(', ')}. Contoh: {$example}";
    }

    /**
     * Alamat sebenarnya setelah semua tautan ditelusuri. Bagian yang belum ada dibiarkan apa adanya.
     */
    private function withoutLinks(string $path): string
    {
        $missing = [];

        for ($existing = $path; realpath($existing) === false; $existing = dirname($existing)) {
            array_unshift($missing, basename($existing));

            if (dirname($existing) === $existing) {
                return $path;
            }
        }

        return WindowsPath::normalize(implode('\\', [rtrim(realpath($existing), '\\'), ...$missing]));
    }
}
