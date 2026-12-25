<?php

namespace Tests\Feature;

use App\Models\ProviderModel;
use App\Models\Upload;
use App\Uploads\UploadStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\RunsTurns;
use Tests\TestCase;

class DeletedUploadTest extends TestCase
{
    use RunsTurns;

    public function test_percakapan_tetap_bisa_dilanjutkan_setelah_filenya_dihapus(): void
    {
        Storage::fake(Upload::DISK);
        $image = $this->post('/uploads', ['file' => UploadedFile::fake()->image('panel.png')])->json('id');
        $document = $this->post('/uploads', ['file' => UploadedFile::fake()->createWithContent('daftar.txt', 'isi rahasia')])->json('id');
        $paths = Upload::query()->pluck('path');
        $this->fakeSteps(['Sudah saya lihat.', 'Filenya sudah tidak ada.']);
        $model = ProviderModel::factory()->vision()->create();
        $conversation = $this->send('Lihat ini', ['upload_ids' => [$image, $document]], $model)[0]['conversation_id'];

        app(UploadStore::class)->deleteMany([$image, $document]);

        Storage::disk(Upload::DISK)->assertMissing($paths->all());
        $this->get("/uploads/{$image}")->assertNotFound();
        $this->get("/c/{$conversation}")->assertInertia(fn (Assert $page) => $page
            ->where('messages.0.attachments', array_map(Upload::missingSummary(...), ['panel.png', 'daftar.txt'])));

        $events = $this->send('Apa isinya?', ['conversation_id' => $conversation], $model);

        $this->assertSame('done', last($events)['type']);
        $messages = json_encode($this->sent()->last()['messages']);
        $this->assertStringContainsString('[gambar: panel.png, sudah dihapus pengguna]', $messages);
        $this->assertStringContainsString('(isi dokumen tidak tersedia)', $messages);
        $this->assertStringNotContainsString('isi rahasia', $messages);
    }
}
