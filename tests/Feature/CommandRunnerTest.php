<?php

namespace Tests\Feature;

use App\Models\Command;
use App\Pc\CommandLock;
use App\Pc\CommandOutput;
use App\Pc\CommandRunner;
use App\Pc\CommandStatus;
use App\Pc\CommandStore;
use App\Pc\PcAccess;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\MakesCommands;
use Tests\TestCase;

/**
 * Sebagian besar tes ini memakai PowerShell sungguhan dengan perintah yang tidak mengubah apa pun.
 */
class CommandRunnerTest extends TestCase
{
    use MakesCommands;

    public function test_hasil_dicatat_berurutan_dengan_huruf_dan_folder_yang_benar(): void
    {
        $command = $this->execute("\"é 日本 ✓\"\nWrite-Host 'lewat host'\nWrite-Warning 'hati-hati'\nGet-Item C:\\tidak-ada-berkas\ncmd /c 'echo dari cmd & echo ke stderr 1>&2'\n(Get-Location).Path");

        $lines = explode("\n", $command->output);
        $this->assertSame(['é 日本 ✓', 'lewat host', 'Peringatan: hati-hati'], array_slice($lines, 0, 3));
        $this->assertStringStartsWith('Kesalahan: ', $lines[3]);
        $this->assertStringContainsString('tidak-ada-berkas', $lines[3]);
        $this->assertSame(['dari cmd', 'ke stderr', realpath(sys_get_temp_dir())], array_slice($lines, 4));
        $this->assertSame([CommandStatus::Finished, 1], [$command->status, $command->exit_code]);
        $this->assertNotNull($command->finished_at);
    }

    #[DataProvider('exitCodes')]
    public function test_kode_keluar_menurut_hasilnya(string $text, int $code, string $output): void
    {
        $command = $this->execute($text);

        $this->assertSame([CommandStatus::Finished, $code, $output], [$command->status, $command->exit_code, $command->output]);
    }

    /**
     * @return array<string, array{string, int, string}>
     */
    public static function exitCodes(): array
    {
        return [
            'berhasil' => ['$null = Get-Date', 0, ''],
            'dari program' => ["'sebelum'; cmd /c exit 7", 7, 'sebelum'],
            'dari exit' => ["'sebelum'; exit 5", 5, 'sebelum'],
            'dihentikan kesalahan' => ["'sebelum'; throw 'rusak'; 'sesudah'", 1, "sebelum\nKesalahan: rusak"],
            'meminta ketikan' => ["\$null = Read-Host 'nama'", 1, 'Kesalahan: Windows PowerShell is in NonInteractive mode. Read and Prompt functionality is not available.'],
        ];
    }

    public function test_perintah_tidak_bisa_melihat_isi_env(): void
    {
        $file = app()->environmentFilePath();
        $folder = sys_get_temp_dir().'\chatbot-env-'.bin2hex(random_bytes(6));
        mkdir($folder);
        file_put_contents($folder.'\.env', "APP_KEY=kunci-rahasia\nCHATBOT_TES=satu\n");
        app()->useEnvironmentPath($folder);
        putenv('APP_KEY=kunci-rahasia');
        putenv('CHATBOT_TES=satu');

        try {
            $output = $this->execute('Get-ChildItem env: | ForEach-Object { "$($_.Name)=$($_.Value)" }')->output;
        } finally {
            putenv('CHATBOT_TES');
            app()->useEnvironmentPath(dirname($file));
            unlink($folder.'\.env');
            rmdir($folder);
        }

        $this->assertStringNotContainsString('kunci-rahasia', $output);
        $this->assertStringNotContainsString('CHATBOT_TES', $output);
        $this->assertStringContainsStringIgnoringCase('SystemRoot=', $output);
    }

    public function test_hasil_terlihat_selama_berjalan_dan_stop_menghentikan_programnya(): void
    {
        $command = $this->command("'mulai'; ping -n 30 127.0.0.1 | Out-Null; 'selesai'");
        $start = microtime(true);

        $this->whenSaved('mulai', fn () => $this->post("/commands/{$command->id}/stop")->assertNoContent());
        app(CommandRunner::class)->run($command);

        $this->assertSame([CommandStatus::Stopped, 'mulai', null], [$command->refresh()->status, $command->output, $command->exit_code]);
        $this->assertLessThan(15, microtime(true) - $start);
    }

    public function test_menghapus_percakapan_menghentikan_perintahnya(): void
    {
        $command = $this->command("'mulai'; ping -n 30 127.0.0.1 | Out-Null; 'selesai'");
        $start = microtime(true);

        $this->whenSaved('mulai', fn () => app(CommandStore::class)->deleteForConversation($command->conversation_id));
        app(CommandRunner::class)->run($command);

        $this->assertDatabaseEmpty('commands');
        $this->assertLessThan(15, microtime(true) - $start);
    }

    /**
     * @param  array<string, int>  $limits
     */
    #[DataProvider('limits')]
    public function test_perintah_yang_melewati_batas_dihentikan(array $limits, string $text, CommandStatus $status): void
    {
        config($limits);
        $start = microtime(true);

        $command = $this->execute($text);

        $this->assertSame($status, $command->status);
        $this->assertStringStartsWith('mulai', $command->output);
        $this->assertLessThan(15, microtime(true) - $start);
    }

    /**
     * @return array<string, array{array<string, int>, string, CommandStatus}>
     */
    public static function limits(): array
    {
        return [
            'waktu' => [['chat.commands.seconds' => 2], "'mulai'; Start-Sleep 30", CommandStatus::TimedOut],
            'ukuran' => [['chat.commands.max_output_bytes' => 5000], "'mulai'; while (\$true) { 'x' * 1000 }", CommandStatus::Overflowed],
        ];
    }

    public function test_program_yang_dilepas_tidak_menahan_perintahnya(): void
    {
        $command = $this->execute("(Start-Process ping -ArgumentList '-n 8 127.0.0.1' -WindowStyle Hidden -PassThru).Id");

        $this->assertSame(CommandStatus::Finished, $command->status);
        $this->assertTrue(app(CommandRunner::class)->run($this->command('$null')), 'Perintah berikutnya harus bisa langsung berjalan.');
        exec("taskkill /F /PID {$command->output} 2>&1", $lines, $exitCode);
        $this->assertSame(0, $exitCode, 'Program yang dilepas harus masih berjalan.');
    }

    public function test_folder_yang_hilang_dilaporkan(): void
    {
        $command = $this->command('Get-Date', ['folder' => 'Q:\tidak-ada']);

        $this->allowCommands();
        $this->post("/commands/{$command->id}/run")->assertNoContent();

        $this->assertSame(CommandStatus::Failed, $command->refresh()->status);
        $this->assertStringContainsString('foldernya sudah dipindahkan', $command->output);
    }

    public function test_hanya_dijalankan_sekali_dan_satu_per_satu(): void
    {
        $this->fakePowerShell('halo');
        $this->allowCommands();
        [$first, $second] = [$this->command('satu'), $this->command('dua')];

        $this->postJson("/commands/{$first->id}/run")->assertNoContent();
        $this->postJson("/commands/{$first->id}/run")->assertNoContent();
        app(CommandLock::class)->during(function () use ($second): void {
            // Permintaan yang ditolak tidak boleh ikut melepas kunci perintah yang sedang berjalan.
            for ($attempt = 1; $attempt <= 2; $attempt++) {
                $this->postJson("/commands/{$second->id}/run")->assertJsonValidationErrors(['command' => 'Masih ada perintah lain yang berjalan']);
            }
        });

        $this->assertSame(['satu'], $this->executed());
        $this->assertSame([CommandStatus::Finished, CommandStatus::Pending], [$first->refresh()->status, $second->refresh()->status]);
    }

    public function test_pengaturan_diperiksa_lagi_saat_dijalankan(): void
    {
        Process::fake();
        $online = $this->command('Get-Date', ['is_local' => false]);

        foreach ([PcAccess::Off, PcAccess::Local] as $access) {
            $this->allowCommands($access);
            $this->postJson("/commands/{$online->id}/run")->assertJsonValidationErrors(['command' => 'dimatikan di halaman Folder dan PC']);
        }

        Process::assertNothingRan();
        $this->assertSame(CommandStatus::Pending, $online->refresh()->status);
    }

    public function test_isi_yang_disimpan_tidak_ikut_di_pesan_kesalahan_database(): void
    {
        $this->expectExceptionMessage('values (?)');

        DB::table('tidak_ada')->insert(['output' => 'hasil-rahasia']);
    }

    #[DataProvider('rawOutputs')]
    public function test_hasil_dibersihkan_dari_hiasan_terminal(string $raw, string $clean): void
    {
        $output = new CommandOutput;

        // Dikirim per tiga byte, supaya hurufnya terputus di tengah.
        array_map($output->add(...), str_split($raw, 3));

        $this->assertSame($clean, $output->text(1000));
        $this->assertSame(strlen($raw), $output->bytes());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function rawOutputs(): array
    {
        return [
            'warna dan judul jendela' => ["\e[32mhijau\e[0m \e]0;judul\x07é\r\n", 'hijau é'],
            'baris yang ditulis ulang' => ["10%\r50%\r100%\r\nselesai\r\n", "100%\nselesai"],
            'animasi kemajuan' => ["   - \n   \\ \n   | \n██▒▒ 1 MB\n████ 2 MB\nselesai\n- butir\n", "████ 2 MB\nselesai\n- butir"],
            'spasi dan baris kosong' => ["\n\nNama   \n----   \n\n\n\nakhir", "Nama\n----\n\nakhir"],
            'huruf rusak dan tanda kendali' => ["a\x00b\xFFc\x08", 'ab?c'],
        ];
    }

    public function test_hasil_panjang_dipotong_di_tengah(): void
    {
        $output = new CommandOutput;
        $output->add('awal'.str_repeat('é', 200_000).'akhir');

        $text = $output->text(100);

        $this->assertStringStartsWith('awalé', $text);
        $this->assertStringEndsWith('éakhir', $text);
        $this->assertStringContainsString('bagian tengahnya dipotong', $text);
        $this->assertLessThan(200, mb_strlen($text));
    }

    /**
     * Tirukan permintaan lain yang datang begitu hasil ini tercatat selama perintah berjalan.
     */
    private function whenSaved(string $output, callable $then): void
    {
        DB::listen(function (QueryExecuted $query) use ($output, $then): void {
            if (str_starts_with($query->sql, 'update "commands" set "output"') && in_array($output, $query->bindings, true)) {
                $then();
            }
        });
    }

    private function execute(string $text): Command
    {
        $command = $this->command($text);

        $this->assertTrue(app(CommandRunner::class)->run($command));

        return $command->refresh();
    }
}
