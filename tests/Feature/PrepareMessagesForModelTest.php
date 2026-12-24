<?php

namespace Tests\Feature;

use App\Ai\PrepareMessagesForModel;
use App\Models\Upload;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\UserMessage;
use Tests\TestCase;

class PrepareMessagesForModelTest extends TestCase
{
    public function test_gambar_lama_diganti_keterangan_kalau_model_tidak_mendukung(): void
    {
        $gambar = Upload::factory()->image('panel.png')->create();
        $messages = [new UserMessage('Apa ini?', [$gambar->toAttachment()])];

        [$tanpaGambar] = (new PrepareMessagesForModel(supportsImages: false))->prepare($messages);
        [$denganGambar] = (new PrepareMessagesForModel(supportsImages: true))->prepare($messages);

        $this->assertSame("[gambar: panel.png]\n\nApa ini?", $tanpaGambar->content);
        $this->assertCount(0, $tanpaGambar->attachments);
        $this->assertSame('Apa ini?', $denganGambar->content);
        $this->assertCount(1, $denganGambar->attachments);
    }

    public function test_pesan_pengguna_yang_berurutan_digabung(): void
    {
        $prepared = (new PrepareMessagesForModel(supportsImages: false))->prepare([
            new Message('user', 'Pertama'),
            new Message('user', 'Kedua'),
            new AssistantMessage('Jawaban'),
            new UserMessage('Ketiga'),
        ]);

        $this->assertSame(['Pertama'."\n\n".'Kedua', 'Jawaban', 'Ketiga'], array_column($prepared, 'content'));
    }

    public function test_dokumen_yang_sudah_dihapus_tidak_menggagalkan_obrolan(): void
    {
        $upload = Upload::factory()->create(['original_name' => 'lama.txt']);
        $attachment = $upload->toAttachment();
        $upload->delete();

        [$message] = (new PrepareMessagesForModel(supportsImages: false))->prepare([new UserMessage('Ringkas', [$attachment])]);

        $this->assertStringContainsString('(isi dokumen tidak tersedia)', $message->content);
    }
}
