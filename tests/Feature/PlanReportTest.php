<?php

namespace Tests\Feature;

use App\Files\PlanReport;
use App\Files\PlanRunner;
use App\Files\PlanStore;
use Tests\Concerns\MakesPlans;
use Tests\Concerns\RunsTurns;
use Tests\Concerns\UsesFolders;
use Tests\TestCase;

class PlanReportTest extends TestCase
{
    use MakesPlans;
    use RunsTurns;
    use UsesFolders;

    public function test_hasil_dijelaskan_kepada_model(): void
    {
        $this->folder('Unduhan', ['a.txt' => 'a', 'b.txt' => 'b', 'c.txt' => 'c', 'Teks/b.txt' => 'x', 'd.exe' => 'd']);
        $plan = $this->plan([
            ['aksi' => 'pindah', 'dari' => 'Unduhan/*.txt', 'ke' => 'Unduhan/Teks/'],
            ['aksi' => 'hapus', 'dari' => 'Unduhan/d.exe'],
        ]);

        $this->approve($plan, except: ['Unduhan/c.txt']);

        $this->assertSame(implode("\n", [
            'Rencana ini hanya dijalankan sebagian, jadi jangan bilang semuanya sudah dikerjakan: 2 berhasil, 1 tidak bisa dijalankan, 1 dilewati.',
            '- tidak bisa dijalankan: Unduhan/b.txt (sudah ada file bernama sama di tujuan)',
            'Pengguna sengaja tidak memilih: Unduhan/c.txt. Biarkan apa adanya, dan jangan mengajukannya lagi kecuali diminta.',
        ]), PlanReport::for($plan));

        unlink($this->disk.'\Unduhan\Teks\a.txt');
        app(PlanRunner::class)->undo($plan);

        $this->assertStringContainsString('lalu mengurungkannya: 1 tidak bisa dikembalikan, 1 tidak bisa dijalankan, 1 dilewati, 1 diurungkan.', PlanReport::for($plan->refresh()));
        $this->assertStringContainsString('- tidak bisa dikembalikan: Unduhan/a.txt (sudah dipindahkan atau dihapus)', PlanReport::for($plan));
    }

    public function test_penolakan_dijelaskan_kepada_model(): void
    {
        $this->folder('Unduhan', ['a.txt' => 'a']);
        $plan = $this->plan([['aksi' => 'pindah', 'dari' => 'Unduhan/a.txt', 'ke' => 'Unduhan/b.txt']]);

        app(PlanStore::class)->decline($plan);

        $this->assertStringContainsString('Tidak ada yang diubah.', PlanReport::for($plan->refresh()));
    }
}
