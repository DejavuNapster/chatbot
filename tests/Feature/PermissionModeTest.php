<?php

namespace Tests\Feature;

use App\Files\PlanStatus;
use App\Models\FilePlan;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Ai\Models\Conversation;
use Tests\Concerns\MakesCommands;
use Tests\Concerns\MakesPlans;
use Tests\Concerns\RunsTurns;
use Tests\Concerns\UsesFolders;
use Tests\TestCase;

class PermissionModeTest extends TestCase
{
    use MakesCommands;
    use MakesPlans;
    use RunsTurns;
    use UsesFolders;

    private const MOVE = ['ajukan_perubahan', ['langkah' => [['aksi' => 'pindah', 'dari' => 'Unduhan/a.txt', 'ke' => 'Unduhan/Teks/']]]];

    private const DELETE = ['ajukan_perubahan', ['langkah' => [
        ['aksi' => 'pindah', 'dari' => 'Unduhan/a.txt', 'ke' => 'Unduhan/Teks/'], ['aksi' => 'hapus', 'dari' => 'Unduhan/c.exe'],
    ]]];

    protected function setUp(): void
    {
        parent::setUp();

        $this->folder('Unduhan', ['a.txt' => 'a', 'b.txt' => 'b', 'c.exe' => 'c']);
    }

    public function test_perubahan_langsung_dijalankan_dan_bisa_diurungkan(): void
    {
        $this->fakeSteps([[self::MOVE], 'Sudah dipindahkan.']);

        $events = $this->send('Rapikan', ['is_automatic' => true]);

        $this->assertSame('Sudah dipindahkan.', collect($events)->where('type', 'text')->pluck('delta')->join(''));
        $this->assertFileExists($this->disk.'/Unduhan/Teks/a.txt');
        $this->assertStringContainsString('langsung dijalankan tanpa ditanyakan', $this->toolReplies()[0]);
        $this->assertStringContainsString('mode Otomatis', $this->sentInstructions()[0]);
        $plan = FilePlan::query()->sole();
        $this->assertSame(PlanStatus::Applied, $plan->status);
        $this->get("/c/{$events[0]['conversation_id']}")->assertInertia(fn (Assert $page) => $page
            ->where('conversation.is_automatic', true)
            ->where('messages.1.can_resume', false)
            ->where('messages.1.plans.0.is_automatic', true)
            ->where('messages.1.plans.0.status', 'applied'));

        $this->postJson("/file-plans/{$plan->id}/undo")->assertNoContent();
        $this->assertFileExists($this->disk.'/Unduhan/a.txt');
    }

    public function test_percakapan_baru_selalu_bertanya(): void
    {
        $this->fakeSteps([[self::MOVE]]);

        $this->send('Rapikan');

        $this->assertSame(PlanStatus::Pending, FilePlan::query()->sole()->status);
        $this->assertFileExists($this->disk.'/Unduhan/a.txt');
    }

    public function test_penghapusan_dan_rencana_besar_tetap_bertanya(): void
    {
        config(['chat.files.max_automatic_items' => 1]);
        $besar = ['ajukan_perubahan', ['langkah' => [['aksi' => 'pindah', 'dari' => 'Unduhan/*.txt', 'ke' => 'Unduhan/Teks/']]]];
        $this->fakeSteps([[self::DELETE], [$besar]]);

        $this->send('Bersihkan', ['is_automatic' => true]);
        $this->send('Rapikan', ['is_automatic' => true]);

        $this->assertSame([PlanStatus::Pending, PlanStatus::Pending], FilePlan::query()->pluck('status')->all());
        $this->assertSame([false, false], FilePlan::query()->pluck('is_automatic')->all());
        $this->assertCount(3, $this->files('Unduhan'));
        $this->assertFileExists($this->disk.'/Unduhan/a.txt');
    }

    public function test_folder_yang_hanya_boleh_dibaca_tetap_tidak_bisa_diubah(): void
    {
        $this->folder('Arsip', ['x.txt' => 'x'], ['can_write' => false]);
        $this->fakeSteps([[['ajukan_perubahan', ['langkah' => [['aksi' => 'pindah', 'dari' => 'Arsip/x.txt', 'ke' => 'Arsip/Baru/']]]]], 'Tidak bisa.']);

        $this->send('Pindahkan', ['is_automatic' => true]);

        $this->assertDatabaseCount('file_plans', 0);
        $this->assertFileExists($this->disk.'/Arsip/x.txt');
    }

    public function test_perintah_powershell_selalu_bertanya(): void
    {
        $this->fakePowerShell('tidak boleh jalan');
        $this->allowCommands();
        $this->fakeSteps([[['jalankan_perintah', ['perintah' => 'Get-Date', 'tujuan' => 'Melihat jam.']]]]);

        $this->send('Jam berapa?', ['is_automatic' => true]);

        $this->assertDatabaseHas('commands', ['status' => 'pending', 'started_at' => null]);
    }

    public function test_mode_yang_diganti_berlaku_mulai_usulan_berikutnya(): void
    {
        $this->fakeSteps([[self::MOVE], 'Baik.', [self::MOVE]]);
        $percakapan = $this->send('Rapikan')[0]['conversation_id'];
        $sebelumnya = Conversation::query()->sole()->updated_at;

        $this->travel(5)->minutes();
        $this->putJson("/c/{$percakapan}/mode", ['is_automatic' => true])->assertNoContent();

        $this->assertTrue((bool) Conversation::query()->sole()->is_automatic);
        $this->assertEquals($sebelumnya, Conversation::query()->sole()->updated_at);
        $this->assertSame(PlanStatus::Pending, FilePlan::query()->sole()->status);
        $this->putJson("/c/{$percakapan}/mode", ['is_automatic' => 'mungkin'])->assertUnprocessable();
    }
}
