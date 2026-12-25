<?php

namespace Tests\Feature;

use App\Chat\ConversationHistory;
use App\Models\Upload;
use Laravel\Ai\Messages\AssistantMessage;
use Tests\Concerns\RunsTurns;
use Tests\TestCase;

class ConversationHistoryTest extends TestCase
{
    use RunsTurns;

    public function test_riwayat_berisi_teks_tanpa_panggilan_dan_hasil_alat(): void
    {
        $upload = Upload::factory()->create();
        $this->fakeSteps(['Pompanya merek Tirtajaya.', ['Saya cari dulu.', ['cari_percakapan', ['kata_kunci' => 'pompa']]], 'Tirtajaya.']);
        $this->send('Merek pompa?');
        $percakapan = $this->send('Pompa yang kemarin?', ['upload_ids' => [$upload->id]])[0]['conversation_id'];

        $messages = app(ConversationHistory::class)->messages($percakapan, 100, isLocal: false);

        $this->assertSame(['Pompa yang kemarin?', "Saya cari dulu.\n\nTirtajaya."], array_column($messages, 'content'));
        $this->assertCount(1, $messages[0]->attachments);
        $this->assertInstanceOf(AssistantMessage::class, $messages[1]);
        $this->assertCount(0, $messages[1]->toolCalls);
    }

    public function test_hanya_pesan_terbaru_yang_dikirim(): void
    {
        $this->fakeSteps(['Satu.', 'Dua.']);
        $percakapan = $this->send('Pertama')[0]['conversation_id'];
        $this->send('Kedua', ['conversation_id' => $percakapan]);

        $messages = app(ConversationHistory::class)->messages($percakapan, 3, isLocal: true);

        $this->assertSame(['Satu.', 'Kedua', 'Dua.'], array_column($messages, 'content'));
    }
}
