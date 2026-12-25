<?php

namespace Tests\Feature;

use App\Files\FolderAccess;
use App\Files\PathNotAllowed;
use App\Files\ProtectedPlaces;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\UsesFolders;
use Tests\TestCase;

class FolderAccessTest extends TestCase
{
    use UsesFolders;

    public function test_jalur_diawali_nama_folder_terdaftar(): void
    {
        $this->folder('Unduhan', ['2025/Laporan.pdf' => 'x']);
        $access = FolderAccess::forModel(isLocal: true);

        foreach (['Unduhan/2025/Laporan.pdf', 'unduhan\2025\laporan.pdf', './Unduhan//2025/Laporan.pdf', $this->disk.'\Unduhan\2025\Laporan.pdf'] as $path) {
            $found = $access->resolve($path);

            $this->assertSame('Unduhan/2025/Laporan.pdf', $found->path);
            $this->assertSame($this->disk.'\Unduhan\2025\Laporan.pdf', $found->real);
            $this->assertTrue($found->isFile());
        }
    }

    public function test_jalur_boleh_menunjuk_yang_belum_ada(): void
    {
        $this->folder('Unduhan');

        $found = FolderAccess::forModel(isLocal: true)->resolve('Unduhan/Baru/Sekali/a.txt');

        $this->assertSame('Unduhan/Baru/Sekali/a.txt', $found->path);
        $this->assertSame($this->disk.'\Unduhan\Baru\Sekali\a.txt', $found->real);
        $this->assertFalse($found->exists());
    }

    public function test_folder_yang_tidak_dikenal_dijelaskan_dengan_contoh(): void
    {
        $this->folder('Unduhan');

        $this->expectExceptionObject(new PathNotAllowed('"Keuangan/" berada di luar folder yang bisa diakses. Awali jalurnya dengan salah satu nama ini: Unduhan. Contoh: Unduhan/Keuangan'));

        FolderAccess::forModel(isLocal: true)->resolve('Keuangan/');
    }

    #[DataProvider('pathsThatEscape')]
    public function test_jalur_tidak_bisa_keluar_dari_folder(string $path): void
    {
        $this->folder('Unduhan', ['a.txt' => 'x']);
        file_put_contents($this->disk.'\rahasia.txt', 'x');

        $this->expectException(PathNotAllowed::class);

        FolderAccess::forModel(isLocal: true)->resolve($path);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function pathsThatEscape(): array
    {
        return [
            'naik satu tingkat' => ['Unduhan/../rahasia.txt'],
            'naik dengan garis miring terbalik' => ['Unduhan\..\rahasia.txt'],
            'alamat Windows di luar folder' => ['C:\Windows\win.ini'],
            'alamat jaringan' => ['\\\\server\berbagi\a.txt'],
            'nama khusus Windows' => ['Unduhan/CON'],
            'nama khusus dengan ekstensi' => ['Unduhan/nul.txt'],
            'aliran data tersembunyi' => ['Unduhan/a.txt:rahasia'],
            'titik di akhir nama' => ['Unduhan/a.txt.'],
            'tanda bintang' => ['Unduhan/*.txt'],
            'kosong' => [''],
        ];
    }

    public function test_tautan_yang_menunjuk_keluar_ditolak(): void
    {
        $this->folder('Unduhan');
        mkdir($this->disk.'\luar');
        file_put_contents($this->disk.'\luar\a.txt', 'x');
        $this->link('Unduhan\tautan', 'luar');

        $this->expectException(PathNotAllowed::class);

        FolderAccess::forModel(isLocal: true)->resolve('Unduhan/tautan/a.txt');
    }

    public function test_aturan_folder_yang_paling_dalam_yang_berlaku(): void
    {
        $this->folder('Dokumen', ['Rahasia/gaji.txt' => 'x', 'umum.txt' => 'x']);
        $this->folder('Dokumen/Rahasia', [], ['name' => 'Rahasia', 'local_only' => true, 'can_write' => false]);

        $local = FolderAccess::forModel(isLocal: true);
        $online = FolderAccess::forModel(isLocal: false);

        $this->assertTrue($local->resolve('Dokumen/umum.txt')->folder->can_write);
        $this->assertFalse($local->resolve('Dokumen/Rahasia/gaji.txt')->folder->can_write);
        $this->assertSame(['Dokumen', 'Rahasia'], $local->folders()->pluck('name')->all());

        $this->assertSame(['Dokumen'], $online->folders()->pluck('name')->all());
        $this->assertFalse($online->allows($this->disk.'\Dokumen\Rahasia\gaji.txt'));

        $this->expectExceptionObject(new PathNotAllowed('"Dokumen/Rahasia/gaji.txt" dilindungi dan tidak bisa diakses.'));
        $online->resolve('Dokumen/Rahasia/gaji.txt');
    }

    public function test_nama_folder_khusus_lokal_tidak_disebut_ke_model_online(): void
    {
        $this->folder('Unduhan');
        $this->folder('Brankas', [], ['local_only' => true]);

        try {
            FolderAccess::forModel(isLocal: false)->resolve('Brankas/a.txt');
            $this->fail('Seharusnya ditolak.');
        } catch (PathNotAllowed $exception) {
            $this->assertStringContainsString('salah satu nama ini: Unduhan.', $exception->getMessage());
        }
    }

    #[DataProvider('protectedPaths')]
    public function test_tempat_terlindungi_dan_file_kunci_tidak_bisa_diakses(string $path): void
    {
        $this->folder('Semua', ['proyek/.env' => 'x', 'proyek/.git/config' => 'x', 'kunci.PEM' => 'x']);
        $this->app->instance(ProtectedPlaces::class, new ProtectedPlaces([$this->disk.'\Semua\aplikasi']));

        $this->expectExceptionObject(new PathNotAllowed("\"{$path}\" dilindungi dan tidak bisa diakses."));

        FolderAccess::forModel(isLocal: true)->resolve($path);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function protectedPaths(): array
    {
        return [
            'folder terlindungi' => ['Semua/aplikasi'],
            'isi folder terlindungi' => ['Semua/APLIKASI/database.sqlite'],
            'file .env' => ['Semua/proyek/.env'],
            'variasi .env' => ['Semua/proyek/.env.local'],
            'folder .git' => ['Semua/proyek/.git/config'],
            'kunci' => ['Semua/kunci.PEM'],
            'kunci ssh' => ['Semua/id_ed25519'],
        ];
    }

    public function test_windows_dan_aplikasi_ini_terlindungi_sejak_awal(): void
    {
        $places = new ProtectedPlaces;

        foreach (['C:\Windows\win.ini', 'C:\Program Files\a', 'C:\ProgramData\a', dirname(getenv('APPDATA')).'\Local\a', base_path('database\database.sqlite')] as $path) {
            $this->assertTrue($places->covers($path), $path);
        }

        $this->assertFalse($places->covers('D:\Kerja\a.txt'));
        $this->assertTrue($places->isInside(dirname(base_path())));
    }

    public function test_folder_yang_hilang_diberitahukan(): void
    {
        $this->folder('Unduhan');
        rmdir($this->disk.'\Unduhan');

        $this->expectExceptionObject(new PathNotAllowed('Folder Unduhan tidak ditemukan di PC ini. Mungkin sudah dipindahkan, atau drive-nya dilepas.'));

        FolderAccess::forModel(isLocal: true)->resolve('Unduhan/a.txt');
    }
}
