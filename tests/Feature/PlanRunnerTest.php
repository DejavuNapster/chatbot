<?php

namespace Tests\Feature;

use App\Files\PlanLock;
use App\Files\PlanRunner;
use App\Files\PlanStatus;
use App\Files\PlanStore;
use App\Files\RecycleBin;
use App\Files\TextChange;
use App\Files\TurnFiles;
use App\Models\FilePlan;
use App\Models\FilePlanItem;
use App\Pc\PowerShell;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesPlans;
use Tests\Concerns\RunsTurns;
use Tests\Concerns\UsesFolders;
use Tests\TestCase;

class PlanRunnerTest extends TestCase
{
    use MakesPlans;
    use RunsTurns;
    use UsesFolders;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_rencana_dijalankan_lalu_diurungkan_sampai_seperti_semula(): void
    {
        $this->folder('Unduhan', $before = [
            'Arsip/lama.txt' => 'lama', 'a.pdf' => 'a', 'b 日本.pdf' => 'b', 'foto.jpg' => 'foto', 'setup.exe' => 'setup', 'tua/x.txt' => 'x',
        ]);
        ksort($before);
        $plan = $this->plan([
            ['aksi' => 'pindah', 'dari' => 'Unduhan/*.pdf', 'ke' => 'Unduhan/Dokumen/PDF/'],
            ['aksi' => 'pindah', 'dari' => 'Unduhan/foto.jpg', 'ke' => 'Unduhan/liburan.jpg'],
            ['aksi' => 'salin', 'dari' => 'Unduhan/Arsip/lama.txt', 'ke' => 'Unduhan/salinan.txt'],
            ['aksi' => 'pindah', 'dari' => 'Unduhan/Arsip', 'ke' => 'Unduhan/ARSIP 2025'],
            ['aksi' => 'buat_folder', 'ke' => 'Unduhan/Kosong'],
            ['aksi' => 'hapus', 'dari' => 'Unduhan/*.exe'],
            ['aksi' => 'hapus', 'dari' => 'Unduhan/tua'],
        ]);
        $this->assertSame($before, $this->files('Unduhan'));

        $this->approve($plan);

        $this->assertSame(['ARSIP 2025/lama.txt', 'Dokumen/PDF/a.pdf', 'Dokumen/PDF/b 日本.pdf', 'liburan.jpg', 'salinan.txt'], array_keys($this->files('Unduhan')));
        $this->assertDirectoryExists($this->disk.'\Unduhan\Kosong');
        $this->assertSame([PlanStatus::Applied, array_fill(0, 8, 'done')], [$plan->status, $this->outcomes($plan)]);

        $this->postJson("/file-plans/{$plan->id}/undo")->assertNoContent();

        $this->assertSame($before, $this->files('Unduhan'));
        $this->assertDirectoryDoesNotExist($this->disk.'\Unduhan\Dokumen');
        $this->assertDirectoryDoesNotExist($this->disk.'\Unduhan\Kosong');
        $this->assertSame([PlanStatus::Undone, array_fill(0, 8, 'undone')], [$plan->refresh()->status, $this->outcomes($plan)]);
    }

    public function test_hanya_huruf_besar_yang_diganti_dan_dikembalikan(): void
    {
        $this->folder('Unduhan', ['IMG_1.JPG' => 'x']);

        $plan = $this->approve($this->plan([['aksi' => 'pindah', 'dari' => 'Unduhan/IMG_1.JPG', 'ke' => 'Unduhan/img_1.jpg']]));
        $this->assertSame(['img_1.jpg' => 'x'], $this->files('Unduhan'));

        app(PlanRunner::class)->undo($plan);
        $this->assertSame(['IMG_1.JPG' => 'x'], $this->files('Unduhan'));
    }

    public function test_file_yang_centangnya_dilepas_tidak_disentuh(): void
    {
        $this->folder('Unduhan', ['a.txt' => 'a', 'b.txt' => 'b', 'c.exe' => 'c']);

        $plan = $this->approve($this->plan([
            ['aksi' => 'pindah', 'dari' => 'Unduhan/*.txt', 'ke' => 'Unduhan/Teks/'],
            ['aksi' => 'hapus', 'dari' => 'Unduhan/c.exe'],
        ]), except: ['Unduhan/b.txt', 'Unduhan/c.exe']);

        $this->assertSame(['Teks/a.txt', 'b.txt', 'c.exe'], array_keys($this->files('Unduhan')));
        $this->assertSame(['done', 'skipped: tidak dipilih', 'skipped: tidak dipilih'], $this->outcomes($plan));
    }

    public function test_keadaan_yang_berubah_sejak_pratinjau_dilewati(): void
    {
        $this->folder('Unduhan', ['a.txt' => 'a', 'b.txt' => 'b', 'c.txt' => 'c', 'd.txt' => 'd', 'e.txt' => 'e', 'Lama/x.txt' => 'x', 'Tetap/y.txt' => 'y']);
        $plan = $this->plan([
            ['aksi' => 'pindah', 'dari' => 'Unduhan/*.txt', 'ke' => 'Unduhan/Teks/'],
            ['aksi' => 'hapus', 'dari' => 'Unduhan/Lama'],
            ['aksi' => 'hapus', 'dari' => 'Unduhan/Tetap'],
        ]);
        file_put_contents($this->disk.'\Unduhan\a.txt', 'isi baru');
        touch($this->disk.'\Unduhan\b.txt', time() + 60);
        unlink($this->disk.'\Unduhan\c.txt');
        mkdir($this->disk.'\Unduhan\Teks');
        file_put_contents($this->disk.'\Unduhan\Teks\d.txt', 'milik orang lain');
        file_put_contents($this->disk.'\Unduhan\Lama\penting.txt', 'baru');

        $this->approve($plan);

        $this->assertSame([
            'skipped: berubah sejak pratinjau',
            'skipped: berubah sejak pratinjau',
            'skipped: sudah tidak ada',
            'skipped: sudah ada file bernama sama di tujuan',
            'done',
            'skipped: isinya berubah sejak pratinjau',
            'done',
        ], $this->outcomes($plan));
        $this->assertSame('milik orang lain', $this->files('Unduhan')['Teks/d.txt']);
        $this->assertArrayHasKey('Lama/penting.txt', $this->files('Unduhan'));
    }

    public function test_akses_yang_dicabut_setelah_pratinjau_dihormati(): void
    {
        $brankas = $this->folder('Brankas', ['a.txt' => 'a']);
        $catatan = $this->folder('Catatan', ['b.txt' => 'b']);
        $unduhan = $this->folder('Unduhan', ['c.txt' => 'c']);
        $turn = TurnFiles::for($this->pendingTurn(model: $this->onlineModel()));
        $items = [];

        foreach (['Brankas/a', 'Catatan/b', 'Unduhan/c'] as $name) {
            $items = [...$items, ...app(TextChange::class, ['turn' => $turn])->write("{$name}.txt", 'x', append: true)];
        }

        $plan = $this->propose($turn, $items);
        $brankas->update(['local_only' => true]);
        $catatan->update(['can_write' => false]);
        $unduhan->delete();

        $this->approve($plan);

        $this->assertSame([
            'skipped: foldernya tidak bisa diakses lagi',
            'skipped: foldernya sekarang hanya boleh dibaca',
            'skipped: foldernya tidak bisa diakses lagi',
        ], $this->outcomes($plan));
        $this->assertSame(['a.txt' => 'a'], $this->files('Brankas'));
    }

    public function test_file_yang_sedang_dipakai_tidak_menghentikan_yang_lain(): void
    {
        $this->folder('Unduhan', ['a.txt' => 'a', 'b.txt' => 'b', 'c.exe' => 'c', 'd.exe' => 'd']);
        $plan = $this->plan([
            ['aksi' => 'pindah', 'dari' => 'Unduhan/*.txt', 'ke' => 'Unduhan/Teks/'],
            ['aksi' => 'hapus', 'dari' => 'Unduhan/*.exe'],
        ]);
        app(RecycleBin::class)->refuses = 'c.exe';
        $lock = $this->lock($this->disk.'\Unduhan\a.txt');

        $this->approve($plan);
        proc_terminate($lock);
        proc_close($lock);

        $this->assertSame(['failed: sedang dipakai program lain, atau Windows menolaknya', 'done', 'failed: Recycle Bin dimatikan', 'done'], $this->outcomes($plan));
        $this->assertSame(['Teks/b.txt', 'a.txt', 'c.exe'], array_keys($this->files('Unduhan')));
    }

    public function test_teks_ditulis_dengan_gaya_lama_lalu_dikembalikan(): void
    {
        $this->folder('Catatan', ['a.md' => $before = "\xEF\xBB\xBFsatu\r\ndua\r\n"]);
        $turn = TurnFiles::for($this->pendingTurn());
        $text = new TextChange($turn);
        $plan = $this->propose($turn, [...$text->replace('Catatan/a.md', 'dua', "DUA\ntiga"), ...$text->write('Catatan/Baru/b.md', "halo\n", append: false)]);

        $this->approve($plan);
        $this->assertSame(['Baru/b.md' => "halo\n", 'a.md' => "\xEF\xBB\xBFsatu\r\nDUA\r\ntiga\r\n"], $this->files('Catatan'));

        app(PlanRunner::class)->undo($plan);
        $this->assertSame(['a.md' => $before], $this->files('Catatan'));
        $this->assertDirectoryDoesNotExist($this->disk.'\Catatan\Baru');
        $this->assertSame(['undone', 'undone'], $this->outcomes($plan));
    }

    public function test_urungkan_tidak_menyentuh_yang_sudah_berubah(): void
    {
        $this->folder('Unduhan', ['a.txt' => 'a', 'b.txt' => 'b', 'c.txt' => 'c', 'd.txt' => 'd', 'e.exe' => 'e', 'f.exe' => 'f']);
        $turn = TurnFiles::for($this->pendingTurn());
        $moves = $this->plan([
            ['aksi' => 'pindah', 'dari' => 'Unduhan/*.txt', 'ke' => 'Unduhan/Teks/'],
            ['aksi' => 'buat_folder', 'ke' => 'Unduhan/Baru'],
            ['aksi' => 'hapus', 'dari' => 'Unduhan/*.exe'],
        ]);
        $this->approve($moves);
        file_put_contents($this->disk.'\Unduhan\Teks\a.txt', 'sudah diedit');
        file_put_contents($this->disk.'\Unduhan\b.txt', 'file lain');
        unlink($this->disk.'\Unduhan\Teks\c.txt');
        file_put_contents($this->disk.'\Unduhan\Baru\isi.txt', 'isi');
        unlink($moves->items->last()->undo['bin']);

        app(PlanRunner::class)->undo($moves);

        $this->assertSame([
            'done: sudah diubah setelah rencana dijalankan',
            'done: sudah ada file lain di tempat asalnya',
            'done: sudah dipindahkan atau dihapus',
            'undone',
            'done: sudah berisi hal lain',
            'undone',
            'done: sudah tidak ada di Recycle Bin',
        ], $this->outcomes($moves));
        $this->assertSame(['Baru/isi.txt', 'Teks/a.txt', 'Teks/b.txt', 'b.txt', 'd.txt', 'e.exe'], array_keys($this->files('Unduhan')));

        $edit = $this->approve($this->propose($turn, (new TextChange($turn))->write('Unduhan/d.txt', 'baru', append: false)));
        $this->travel(31)->days();
        touch(Storage::disk('local')->path("file-backups/{$edit->items->sole()->id}.txt"), now()->subDays(31)->getTimestamp());
        app(PlanRunner::class)->run($this->plan([['aksi' => 'buat_folder', 'ke' => 'Unduhan/Lagi']]), []);
        app(PlanRunner::class)->undo($edit);
        $this->assertSame(['done: isi lamanya sudah tidak disimpan'], $this->outcomes($edit));
    }

    public function test_rencana_hanya_bisa_diputuskan_sekali(): void
    {
        $this->folder('Unduhan', ['a.txt' => 'a']);
        $plan = $this->plan([['aksi' => 'pindah', 'dari' => 'Unduhan/a.txt', 'ke' => 'Unduhan/b.txt']]);
        $chosen = $plan->items->modelKeys();

        $this->assertFalse(app(PlanRunner::class)->undo($plan));
        $this->postJson("/file-plans/{$plan->id}/decline")->assertNoContent();
        $this->assertFalse(app(PlanRunner::class)->run($plan, $chosen));
        $this->assertSame([PlanStatus::Declined, ['a.txt' => 'a']], [$plan->refresh()->status, $this->files('Unduhan')]);

        $second = $this->plan([['aksi' => 'pindah', 'dari' => 'Unduhan/a.txt', 'ke' => 'Unduhan/b.txt']]);
        $this->assertTrue(app(PlanRunner::class)->run($second, $second->items->modelKeys()));
        $this->assertFalse(app(PlanRunner::class)->run(FilePlan::query()->find($second->id), $second->items->modelKeys()));
        $this->postJson("/file-plans/{$second->id}/decline")->assertNoContent();
        $this->assertSame(PlanStatus::Applied, $second->refresh()->status);
    }

    public function test_item_yang_tidak_boleh_dipilih_ditolak(): void
    {
        $this->folder('Unduhan', ['a.txt' => 'a', 'b.txt' => 'b', 'Teks/a.txt' => 'x']);
        $plan = $this->plan([['aksi' => 'pindah', 'dari' => 'Unduhan/*.txt', 'ke' => 'Unduhan/Teks/']]);
        $other = $this->plan([['aksi' => 'hapus', 'dari' => 'Unduhan/b.txt']]);

        foreach ([[], [$plan->items[0]->id], $other->items->modelKeys()] as $items) {
            $this->postJson("/file-plans/{$plan->id}/run", ['items' => $items])->assertUnprocessable();
        }

        $this->assertSame(PlanStatus::Pending, $plan->refresh()->status);
    }

    public function test_menghapus_percakapan_ikut_menghapus_rencana_dan_cadangannya(): void
    {
        $this->folder('Catatan', ['a.md' => 'lama']);
        $turn = TurnFiles::for($this->pendingTurn());
        $plan = $this->approve($this->propose($turn, (new TextChange($turn))->write('Catatan/a.md', 'baru', append: false)));
        $this->assertCount(1, Storage::disk('local')->files('file-backups'));

        $this->delete("/c/{$plan->conversation_id}");

        $this->assertSame([[], 0, ['a.md' => 'baru']], [Storage::disk('local')->files('file-backups'), FilePlanItem::query()->count(), $this->files('Catatan')]);
    }

    public function test_file_sungguhan_masuk_recycle_bin_dan_kembali(): void
    {
        $this->app->instance(RecycleBin::class, new RecycleBin(app(PowerShell::class)));
        $this->folder('Unduhan', $before = ["kutip 'satu' [x] 日本.txt" => 'isi', 'tua/dalam.txt' => 'dalam']);

        $plan = $this->approve($this->plan([['aksi' => 'hapus', 'dari' => 'Unduhan/*'], ['aksi' => 'hapus', 'dari' => 'Unduhan/tua']]));
        $this->assertSame([], $this->files('Unduhan'));
        $this->assertStringContainsString('$Recycle.Bin', $plan->items[0]->undo['bin']);

        app(PlanRunner::class)->undo($plan);
        $this->assertSame($before, $this->files('Unduhan'));
        $this->assertFileDoesNotExist($plan->items[0]->undo['bin']);
    }

    public function test_file_dianggap_selamat_kalau_skrip_recycle_bin_gagal(): void
    {
        Process::fake(['*' => Process::result(errorOutput: 'gagal', exitCode: 1)]);
        $this->app->instance(RecycleBin::class, new RecycleBin(app(PowerShell::class)));
        $this->folder('Unduhan', ['a.txt' => 'a']);

        $plan = $this->approve($this->plan([['aksi' => 'hapus', 'dari' => 'Unduhan/a.txt']]));

        $this->assertSame(['failed: Windows tidak menjawab dengan benar. Coba lagi.'], $this->outcomes($plan));
        $this->assertSame(['a.txt' => 'a'], $this->files('Unduhan'));
    }

    public function test_rencana_yang_terhenti_di_tengah_jalan_bisa_diurungkan(): void
    {
        $this->folder('Unduhan', ['a.txt' => 'a', 'b.txt' => 'b']);
        $plan = $this->approve($this->plan([['aksi' => 'pindah', 'dari' => 'Unduhan/*.txt', 'ke' => 'Unduhan/Teks/']]), except: ['Unduhan/b.txt']);
        $plan->update(['status' => PlanStatus::Running]);
        $plan->items[1]->update(['status' => 'pending', 'note' => null]);

        app(PlanLock::class)->during(fn () => $this->get("/c/{$plan->conversation_id}"));
        $this->assertSame(PlanStatus::Running, $plan->refresh()->status);

        $this->get("/c/{$plan->conversation_id}");
        $this->assertSame([PlanStatus::Applied, ['done', 'failed: terhenti di tengah jalan, jadi periksa filenya']], [$plan->refresh()->status, $this->outcomes($plan)]);

        $this->assertTrue(app(PlanRunner::class)->undo($plan));
        $this->assertSame(['a.txt', 'b.txt'], array_keys($this->files('Unduhan')));
    }

    public function test_pesan_baru_membatalkan_rencana_yang_menunggu(): void
    {
        $this->folder('Unduhan', ['a.txt' => 'a']);
        $plan = $this->plan([['aksi' => 'hapus', 'dari' => 'Unduhan/a.txt']]);

        app(PlanStore::class)->cancelPending($plan->conversation_id);

        $this->assertSame(PlanStatus::Cancelled, $plan->refresh()->status);
    }

    /**
     * Buka file dengan cara yang melarang program lain memakainya, seperti Word.
     *
     * @return resource
     */
    private function lock(string $path)
    {
        $script = "\$file = [IO.File]::Open('{$path}', 'Open', 'Read', 'None'); 'siap'; Start-Sleep 30";
        $process = proc_open(['powershell.exe', '-NoProfile', '-Command', $script], [1 => ['pipe', 'w']], $pipes);
        fgets($pipes[1]);

        return $process;
    }
}
