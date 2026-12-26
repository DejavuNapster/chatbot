<?php

namespace Tests\Feature;

use App\Chat\ConversationHistory;
use App\Models\ConversationSummary;
use App\Models\Upload;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Models\ConversationMessage;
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

        $messages = app(ConversationHistory::class)->messages($percakapan, isLocal: false);

        $this->assertSame(['Pompa yang kemarin?', "Saya cari dulu.\n\nTirtajaya."], array_column($messages, 'content'));
        $this->assertCount(1, $messages[0]->attachments);
        $this->assertInstanceOf(AssistantMessage::class, $messages[1]);
        $this->assertCount(0, $messages[1]->toolCalls);
    }

    public function test_pesan_yang_sudah_diringkas_diganti_ringkasannya(): void
    {
        $this->fakeSteps(['Satu.', 'Dua.', 'Tiga.']);
        $percakapan = $this->send('Pertama')[0]['conversation_id'];
        $this->summarize($percakapan, 'Ringkasan lokal.', isLocal: true);
        $this->send('Kedua', ['conversation_id' => $percakapan]);

        $lokal = array_column(app(ConversationHistory::class)->messages($percakapan, isLocal: true), 'content');
        $online = array_column(app(ConversationHistory::class)->messages($percakapan, isLocal: false), 'content');

        $this->assertStringContainsString('Ringkasan lokal.', $lokal[0]);
        $this->assertSame(['Kedua', 'Dua.'], array_slice($lokal, 2));
        // Ringkasan dari model lokal bisa memuat data yang tidak boleh keluar dari PC ini.
        $this->assertSame(['Pertama', 'Satu.', 'Kedua', 'Dua.'], $online);
    }

    public function test_ringkasan_yang_menggantikan_bagian_terpanjang_yang_dipakai(): void
    {
        $this->fakeSteps(['Satu.', 'Dua.']);
        $percakapan = $this->send('Pertama')[0]['conversation_id'];
        $this->summarize($percakapan, 'Ringkasan lama.', isLocal: false);
        $this->send('Kedua', ['conversation_id' => $percakapan]);
        $this->summarize($percakapan, 'Ringkasan baru.', isLocal: false);

        $isi = implode(' ', array_column(app(ConversationHistory::class)->messages($percakapan, isLocal: false), 'content'));

        $this->assertStringContainsString('Ringkasan baru.', $isi);
        $this->assertStringNotContainsString('Ringkasan lama.', $isi);
        $this->assertStringNotContainsString('Kedua', $isi);
    }

    private function summarize(string $conversationId, string $text, bool $isLocal): void
    {
        ConversationSummary::query()->create([
            'conversation_id' => $conversationId,
            'through_message_id' => ConversationMessage::query()->where('conversation_id', $conversationId)->max('id'),
            'model' => 'model-a', 'is_local' => $isLocal, 'text' => $text, 'tokens_before' => 100, 'tokens_after' => 10,
        ]);
    }
}
