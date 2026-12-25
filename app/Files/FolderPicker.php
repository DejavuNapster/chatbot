<?php

namespace App\Files;

/**
 * Isi jendela pemilih folder di halaman Folder dan PC. Hanya menampilkan nama folder, bukan file.
 */
class FolderPicker
{
    public function __construct(private readonly ProtectedPlaces $protected) {}

    /**
     * @param  string  $path  kosong berarti daftar awal: folder umum dan semua drive
     * @return array{path: string, parent: ?string, folders: list<array{name: string, path: string}>}
     */
    public function open(string $path): array
    {
        $real = $path === '' ? false : realpath($path);

        if ($real === false || ! is_dir($real) || $this->protected->covers($real)) {
            return ['path' => '', 'parent' => null, 'folders' => [...$this->common(), ...$this->drives()]];
        }

        $isDrive = dirname($real) === $real;

        return ['path' => $real, 'parent' => $isDrive ? '' : dirname($real), 'folders' => $this->inside($real)];
    }

    /**
     * @return list<array{name: string, path: string}>
     */
    private function inside(string $real): array
    {
        $names = array_filter(@scandir($real) ?: [], fn (string $name): bool => $name !== '.' && $name !== '..'
            && is_dir(rtrim($real, '\\').'\\'.$name)
            && ! $this->protected->covers(rtrim($real, '\\').'\\'.$name));

        natcasesort($names);

        return array_map(fn (string $name): array => ['name' => $name, 'path' => rtrim($real, '\\').'\\'.$name], array_values($names));
    }

    /**
     * @return list<array{name: string, path: string}>
     */
    private function common(): array
    {
        $home = (string) getenv('USERPROFILE');
        $oneDrive = (string) getenv('OneDrive');
        $found = [];

        foreach (['Desktop', 'Documents', 'Downloads', 'Pictures'] as $name) {
            // OneDrive bisa memindahkan folder ini ke dalamnya, dan folder lamanya kadang tertinggal kosong.
            foreach (array_filter([$oneDrive, $home]) as $base) {
                if (is_dir("{$base}\\{$name}")) {
                    $found[] = ['name' => $name, 'path' => "{$base}\\{$name}"];

                    break;
                }
            }
        }

        return $found;
    }

    /**
     * @return list<array{name: string, path: string}>
     */
    private function drives(): array
    {
        $drives = array_filter(array_map(fn (string $letter): string => $letter.':\\', range('C', 'Z')), is_dir(...));

        return array_map(fn (string $drive): array => ['name' => $drive, 'path' => $drive], array_values($drives));
    }
}
