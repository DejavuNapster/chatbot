<?php

namespace Tests\Concerns;

use App\Ai\ProviderDriver;
use App\Models\Provider;
use App\Models\ProviderModel;
use App\Models\Setting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Mengganti Antigravity dengan program tiruan, supaya tes tidak pernah memakai akun pengguna.
 */
trait FakesAntigravity
{
    private string $antigravityFolder;

    /**
     * @param  array<string, mixed>  $script  lihat tests/Fixtures/agy-tiruan.php
     * @param  bool  $isChecked  benar kalau versi ini sudah pernah diperiksa
     */
    protected function fakeAntigravity(array $script = [], bool $isChecked = true): void
    {
        $this->antigravityFolder = sys_get_temp_dir().DIRECTORY_SEPARATOR.'agy-tiruan-'.Str::random(8);
        File::ensureDirectoryExists($this->antigravityFolder.'/data/brain');
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($this->antigravityFolder));

        File::put($this->antigravityFolder.'/naskah.json', json_encode([
            'versi' => '1.6.4',
            'status' => 'Signed in as orang@contoh.test (Google OAuth).',
            'kuota' => [[0.9, '2027-01-01T09:00:00Z']],
            'model' => ['gemini-a-high', 'gemini-a-low'],
            'paket' => 'g1-plus-tier',
            ...$script,
        ]));

        config([
            'chat.antigravity.command' => [PHP_BINARY, base_path('tests/Fixtures/agy-tiruan.php'), $this->antigravityFolder],
            'chat.antigravity.folder' => $this->antigravityFolder.DIRECTORY_SEPARATOR.'app',
            'chat.antigravity.data_folder' => $this->antigravityFolder.DIRECTORY_SEPARATOR.'data',
        ]);

        if ($isChecked) {
            Setting::setCheckedAntigravity('1.6.4');
        }
    }

    protected function geminiModel(): ProviderModel
    {
        $provider = Provider::factory()->cloud(ProviderDriver::GeminiSubscription)->create(['api_key' => null]);

        return ProviderModel::factory()->for($provider)->vision()->create(['model' => 'gemini-a-high', 'supports_tools' => true]);
    }

    /**
     * Yang diterima program tiruan, dari yang paling awal.
     *
     * @param  string  $key  hanya catatan yang memuat bagian ini, dan hanya bagian itu
     * @return Collection<int, mixed>
     */
    protected function antigravityReceived(string $key): Collection
    {
        $file = $this->antigravityFolder.'/catatan.jsonl';

        return collect(is_file($file) ? file($file) : [])
            ->map(fn (string $line): array => json_decode($line, true))
            ->filter(fn (array $entry): bool => array_key_exists($key, $entry))
            ->pluck($key)->values();
    }

    /**
     * Teks pertanyaan yang diterima di setiap proses, tanpa pembuka dari aplikasi.
     *
     * @return list<string>
     */
    protected function antigravityQuestions(): array
    {
        return $this->antigravityReceived('pesan')->map(fn (array $content): string => implode("\n---\n", array_column(array_slice($content, 1), 'text')))->all();
    }

    /** Benar kalau tidak ada proses, sesi, dan titipan yang tertinggal. */
    protected function assertAntigravityCleanedUp(): void
    {
        $this->assertSame([], [
            ...File::glob($this->antigravityFolder.'/app/jawaban-*'), ...File::glob($this->antigravityFolder.'/app/sesi-*'),
            ...File::glob($this->antigravityFolder.'/data/*.db'), ...File::glob($this->antigravityFolder.'/data/brain/*'),
        ]);

        foreach ($this->antigravityReceived('pid') as $pid) {
            exec("tasklist /FI \"PID eq {$pid}\" /NH", $output);
            $this->assertStringNotContainsString(" {$pid} ", implode("\n", $output));
        }
    }
}
