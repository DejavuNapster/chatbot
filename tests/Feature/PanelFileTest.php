<?php

namespace Tests\Feature;

use App\Models\Upload;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\RunsTurns;
use Tests\TestCase;

class PanelFileTest extends TestCase
{
    use RunsTurns;

    public function test_file_ditampilkan_dengan_percakapannya_dan_bisa_dicari(): void
    {
        $conversation = $this->pendingTurn('Rapat')->conversationId;
        $sent = Upload::factory()->create(['original_name' => 'catatan_rapat.txt', 'conversation_id' => $conversation]);
        $this->travel(1)->minutes();
        Upload::factory()->create(['original_name' => 'catatan rapat.txt']);

        $this->get('/panel/files')->assertInertia(fn (Assert $page) => $page
            ->component('Panel/Files')
            ->has('files.data', 2)
            ->where('files.data.0.conversation', null)
            ->where('files.data.1.id', $sent->id)
            ->where('files.data.1.conversation.id', $conversation)
            ->missing('files.data.1.path')
            ->missing('files.data.1.extracted_text'));
        $this->get('/panel/files?search=CATATAN_')->assertInertia(fn (Assert $page) => $page->has('files.data', 1)->where('files.data.0.id', $sent->id));
    }

    public function test_file_yang_dipilih_dihapus_dari_daftar_dan_penyimpanan(): void
    {
        Storage::fake(Upload::DISK);
        [$first, $second, $kept] = Upload::factory()->count(3)->create()->each(fn (Upload $upload) => Storage::disk(Upload::DISK)->put($upload->path, 'isi'))->all();

        $this->delete('/panel/files', ['ids' => [$first->id, $second->id]])->assertSessionHas('notice', '2 file dihapus.');

        $this->assertSame([$kept->id], Upload::query()->pluck('id')->all());
        $this->assertSame([$kept->path], Storage::disk(Upload::DISK)->allFiles('uploads'));
    }

    public function test_penghapusan_tanpa_pilihan_ditolak(): void
    {
        Upload::factory()->create();

        $this->delete('/panel/files')->assertSessionHasErrors('ids');
        $this->delete('/panel/files', ['ids' => 'semua'])->assertSessionHasErrors('ids');

        $this->assertDatabaseCount('uploads', 1);
    }
}
