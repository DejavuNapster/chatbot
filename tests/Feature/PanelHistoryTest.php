<?php

namespace Tests\Feature;

use App\Pc\CommandStatus;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\MakesCommands;
use Tests\Concerns\MakesPlans;
use Tests\Concerns\RunsTurns;
use Tests\Concerns\UsesFolders;
use Tests\TestCase;

class PanelHistoryTest extends TestCase
{
    use MakesCommands;
    use MakesPlans;
    use RunsTurns;
    use UsesFolders;

    public function test_perintah_dan_rencana_file_digabung_dari_yang_terbaru(): void
    {
        $this->folder('Kerja', ['a.txt' => 'isi']);
        $plan = $this->plan([['aksi' => 'pindah', 'dari' => 'Kerja/a.txt', 'ke' => 'Kerja/b.txt']]);
        $this->travel(1)->minutes();
        $command = $this->command('Get-Date', ['conversation_id' => $plan->conversation_id, 'status' => CommandStatus::Finished, 'output' => 'Senin', 'exit_code' => 0]);

        $this->get('/panel/history')->assertInertia(fn (Assert $page) => $page
            ->component('Panel/History')
            ->has('actions.data', 2)
            ->where('actions.data.0.kind', 'command')
            ->where('actions.data.0.conversation.id', $plan->conversation_id)
            ->where('actions.data.0.details.id', $command->id)
            ->where('actions.data.0.details.output', 'Senin')
            ->where('actions.data.1.kind', 'plan')
            ->where('actions.data.1.details.id', $plan->id)
            ->has('actions.data.1.details.items', 1));
    }

    public function test_riwayat_kosong_dan_percakapan_yang_sudah_hilang_tetap_bisa_dibuka(): void
    {
        $this->get('/panel/history')->assertInertia(fn (Assert $page) => $page->has('actions.data', 0));

        $this->command('Get-Date', ['conversation_id' => 'sudah-hilang']);

        $this->get('/panel/history')->assertInertia(fn (Assert $page) => $page->has('actions.data', 1)->where('actions.data.0.conversation', null));
    }
}
