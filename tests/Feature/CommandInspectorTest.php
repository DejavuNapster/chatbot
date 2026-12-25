<?php

namespace Tests\Feature;

use App\Pc\CommandInspector;
use App\Pc\CommandRisk;
use App\Pc\InvalidCommand;
use Illuminate\Support\Facades\Process;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CommandInspectorTest extends TestCase
{
    /**
     * @param  list<CommandRisk>  $risks
     */
    #[DataProvider('commands')]
    public function test_tanda_risiko_ditentukan_dari_isi_perintah(string $command, array $risks): void
    {
        $this->assertSame($risks, app(CommandInspector::class)->inspect($command));
    }

    /**
     * @return array<string, array{string, list<CommandRisk>}>
     */
    public static function commands(): array
    {
        return [
            'hanya melihat' => ["Get-ChildItem C:\\ | ? Name -like 'a*' | Sort-Object Length 2>\$null; reg query HKCU\\Software; \"rm -Recurse\"", []],
            'nama singkat' => ['gci *.tmp | rm -Recurse', [CommandRisk::Delete]],
            'lewat .NET' => ["[IO.File]::Delete('a.txt'); gci | % Delete", [CommandRisk::Delete]],
            'menulis file' => ['Get-Process > daftar.txt', [CommandRisk::ChangeFiles]],
            'program dengan alamat lengkap' => ['& "C:\Windows\System32\taskkill.exe" /IM notepad.exe', [CommandRisk::Stop]],
            'internet' => ["(New-Object Net.WebClient).DownloadString('https://contoh.id'); curl.exe https://contoh.id", [CommandRisk::Network]],
            'registry' => ['Set-ItemProperty HKCU:\\Software\\Contoh -Name a -Value 1; reg add HKCU\\Contoh', [CommandRisk::Settings]],
            'isi tersamar' => ['& $perintah; powershell -EncodedCommand ZABpAHIA', [CommandRisk::Hidden]],
            'file kunci' => ['Get-Content D:\proyek\.env', [CommandRisk::Secrets]],
            'gabungan' => ['iex (iwr https://contoh.id/a.ps1)', [CommandRisk::Network, CommandRisk::Hidden]],
        ];
    }

    public function test_data_aplikasi_ini_ditandai(): void
    {
        $this->assertSame([CommandRisk::Secrets], app(CommandInspector::class)->inspect('Get-ChildItem "'.mb_strtoupper(str_replace('\\', '/', base_path())).'/database"'));
    }

    #[DataProvider('invalidCommands')]
    public function test_perintah_yang_tidak_bisa_diajukan_dijelaskan(string $command, string $message): void
    {
        $this->expectException(InvalidCommand::class);
        $this->expectExceptionMessage($message);

        app(CommandInspector::class)->inspect($command);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidCommands(): array
    {
        return [
            'kosong' => ['', 'belum ada'],
            'terlalu panjang' => [str_repeat('a', 4001), 'Maksimal 4000 huruf'],
            'salah tulis' => ["Get-Date\nGet-Item \"a", 'Baris 2: '],
            'meminta administrator' => ["saps notepad -Verb 'RunAs'", 'hak administrator'],
            'lewat runas' => ['runas.exe /user:admin cmd', 'hak administrator'],
        ];
    }

    public function test_ditolak_kalau_aplikasi_berjalan_sebagai_administrator(): void
    {
        Process::fake(['*' => Process::result(json_encode(['problems' => [], 'elevated' => true, 'commands' => [], 'members' => [], 'redirects' => false]))]);

        $this->expectExceptionMessage('sedang berjalan sebagai administrator');

        app(CommandInspector::class)->inspect('Get-Date');
    }

    public function test_tidak_diajukan_kalau_pemeriksaannya_gagal(): void
    {
        Process::fake(['*' => Process::result(errorOutput: 'gagal', exitCode: 1)]);

        $this->expectExceptionMessage('tidak bisa diperiksa');

        app(CommandInspector::class)->inspect('Get-Date');
    }
}
