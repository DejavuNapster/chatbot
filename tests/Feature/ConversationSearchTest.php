<?php

namespace Tests\Feature;

use App\Ai\ChatAgent;
use App\Ai\ProviderDriver;
use App\Memory\ConversationSearch;
use App\Models\Provider;
use App\Models\ProviderModel;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Models\ConversationMessage;
use Tests\Concerns\RunsTurns;
use Tests\TestCase;

class ConversationSearchTest extends TestCase
{
    use RunsTurns;

    public function test_kutipan_berisi_pertanyaan_dan_jawabannya(): void
    {
        $this->travelTo('2026-12-12 10:00:00');
        $pompa = $this->conversation([['Pompa air untuk sumur 9 meter?', 'Saya sarankan Tirtajaya TJ-250.', true]]);
        $this->conversation([['Resep rendang?', 'Santan, daging, dan cabai.', true]]);

        $this->assertSame([[
            'conversation_id' => $pompa,
            'title' => 'Pompa air untuk sumur 9 meter?',
            'date' => '12 Desember 2026',
            'question' => 'Pompa air untuk sumur 9 meter?',
            'answer' => 'Saya sarankan Tirtajaya TJ-250.',
            'secret' => false,
        ]], $this->search('merek pompa air'));
        $this->assertSame([$pompa], array_column($this->search('tirtajaya'), 'conversation_id'));
    }

    public function test_yang_paling_banyak_cocok_lalu_yang_terbaru_didahulukan(): void
    {
        $sebagian = $this->conversation([['Pompa kolam', 'Baik', true]]);
        $lengkap = $this->conversation([['Pompa air kolam', 'Baik', true]]);
        $terbaru = $this->conversation([['Pompa taman', 'Baik', true]]);
        $this->conversation([['Resep rendang', 'Santan', true]]);

        $this->assertSame([$lengkap, $terbaru, $sebagian], array_column($this->search('pompa air'), 'conversation_id'));
        $this->assertSame([], $this->search('pompa genset solar diesel'));
        $this->assertSame([], $this->search('yang itu'));
    }

    public function test_percakapan_yang_sedang_dibuka_tidak_ikut_dicari(): void
    {
        $dibuka = $this->conversation([['Pompa air', 'Baik', true]]);

        $this->assertSame([], app(ConversationSearch::class)->search('pompa', except: $dibuka, isLocal: true));
    }

    public function test_model_online_hanya_menemukan_bagian_yang_pernah_terkirim_ke_model_online(): void
    {
        $this->conversation([['Gaji lokal', 'Rahasia lokal', true]]);
        $campuran = $this->conversation([
            ['Gaji pertama', 'Dijawab lokal', true],
            ['Gaji kedua', 'Dijawab online', false],
            ['Gaji ketiga', 'Dijawab lokal lagi', true],
        ]);

        $online = $this->search('gaji', isLocal: false);

        $this->assertSame(['Gaji kedua', 'Gaji pertama'], array_column($online, 'question'));
        $this->assertSame([$campuran], array_values(array_unique(array_column($online, 'conversation_id'))));
        $this->assertCount(4, $this->search('gaji', isLocal: true));
        $this->assertSame([], $this->search('rahasia', isLocal: false));
    }

    public function test_jawaban_tahap_1_tanpa_catatan_lokal_hanya_ditemukan_model_lokal(): void
    {
        $this->conversation([['Pompa lama', 'Baik', false]]);
        ConversationMessage::query()->where('role', 'assistant')->update(['meta' => ['model' => 'lama']]);

        $this->assertSame([], $this->search('pompa', isLocal: false));
        $this->assertCount(1, $this->search('pompa', isLocal: true));
    }

    public function test_teks_panjang_dipotong_di_sekitar_kata_yang_dicari(): void
    {
        $this->conversation([['Laporan', str_repeat('awal ', 400).'gardu bermasalah '.str_repeat('akhir ', 400), true]]);

        $answer = $this->search('gardu')[0]['answer'];

        $this->assertStringContainsString('gardu bermasalah', $answer);
        $this->assertStringStartsWith('…', $answer);
        $this->assertStringEndsWith('…', $answer);
        $this->assertLessThanOrEqual(702, mb_strlen($answer));
    }

    public function test_asal_jawaban_dicatat_saat_menjawab(): void
    {
        ChatAgent::fake(['Satu', 'Dua']);
        $lokal = ProviderModel::factory()->create();
        $online = ProviderModel::factory()->for(Provider::factory()->cloud(ProviderDriver::OpenAi))->create();

        $this->events($this->postJson('/turns', ['model_id' => $lokal->id, 'text' => 'Halo']));
        $this->events($this->postJson('/turns', ['model_id' => $online->id, 'text' => 'Halo']));

        $this->assertSame([true, false], ConversationMessage::query()->where('role', 'assistant')->orderBy('id')->get()->pluck('meta.local')->all());
    }

    /**
     * @return list<array<string, string>>
     */
    private function search(string $keywords, bool $isLocal = true): array
    {
        return app(ConversationSearch::class)->search($keywords, except: 'percakapan-ini', isLocal: $isLocal);
    }

    /**
     * @param  list<array{string, string, bool}>  $turns  pertanyaan, jawaban, dan apakah dijawab model lokal
     */
    private function conversation(array $turns): string
    {
        $id = $this->pendingTurn($turns[0][0])->conversationId;

        foreach ($turns as [$question, $answer, $isLocal]) {
            foreach ([['user', $question, []], ['assistant', $answer, ['local' => $isLocal]]] as [$role, $content, $meta]) {
                ConversationMessage::query()->create([
                    'id' => (string) str()->uuid7(), 'conversation_id' => $id, 'agent' => ChatAgent::class, 'role' => $role, 'content' => $content,
                    'attachments' => [], 'steps' => [], 'usage' => [], 'meta' => $meta, 'status' => 'completed',
                ]);
            }
        }

        return Conversation::query()->findOrFail($id)->id;
    }
}
