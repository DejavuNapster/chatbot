<?php

namespace Tests\Feature;

use App\Ai\PrepareMessagesForModel;
use App\Models\Upload;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\ToolResultMessage;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Responses\Data\ToolResult;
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

    public function test_pesan_yang_tidak_sempat_dijawab_diberi_penanda(): void
    {
        $prepared = (new PrepareMessagesForModel(supportsImages: false))->prepare([
            new Message('user', 'Pertama'),
            new Message('user', 'Kedua'),
            new AssistantMessage('Jawaban'),
            new UserMessage('Ketiga'),
        ]);

        $this->assertSame(
            ['Pertama', '(Pesan ini tidak sempat dijawab karena dihentikan atau gagal.)', 'Kedua', 'Jawaban', 'Ketiga'],
            array_column($prepared, 'content'),
        );
        $this->assertInstanceOf(AssistantMessage::class, $prepared[1]);
    }

    public function test_hasil_alat_dari_giliran_lama_dibuang_tetapi_yang_sedang_berjalan_dijaga(): void
    {
        $call = fn (string $id): AssistantMessage => new AssistantMessage('', collect([new ToolCall($id, 'cari_percakapan', ['kata_kunci' => 'pompa'])]));
        $result = fn (string $id, string $isi): ToolResultMessage => new ToolResultMessage(collect([new ToolResult($id, 'cari_percakapan', [], $isi)]));

        $prepared = (new PrepareMessagesForModel(supportsImages: false))->prepare([
            new Message('user', 'Merek pompa?'),
            new AssistantMessage('Saya cari dulu.', collect([new ToolCall('lama', 'cari_percakapan', [])])),
            $result('lama', 'Kutipan lama yang rahasia'),
            new AssistantMessage('Mereknya Tirtajaya.'),
            new Message('user', 'Harganya?'),
            $call('baru'),
            $result('baru', 'Kutipan baru'),
        ]);

        $this->assertSame(
            ['Merek pompa?', "Saya cari dulu.\n\nMereknya Tirtajaya.", 'Harganya?', '', null],
            array_column($prepared, 'content'),
        );
        $this->assertCount(0, $prepared[1]->toolCalls);
        $this->assertCount(1, $prepared[3]->toolCalls);
        $this->assertSame('Kutipan baru', $prepared[4]->toolResults->sole()->result);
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
