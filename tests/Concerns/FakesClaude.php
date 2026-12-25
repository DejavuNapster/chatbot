<?php

namespace Tests\Concerns;

use App\Ai\ProviderDriver;
use App\Models\Provider;
use App\Models\ProviderModel;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Mengganti Claude Code dengan program tiruan, supaya tes tidak pernah memakai akun pengguna.
 */
trait FakesClaude
{
    private const SIGNED_IN = ['loggedIn' => true, 'authMethod' => 'claude.ai', 'subscriptionType' => 'pro'];

    private string $claudeFolder;

    /**
     * @param  array<string, mixed>  $script  lihat tests/Fixtures/claude-tiruan.php
     */
    protected function fakeClaude(array $script = []): void
    {
        $this->claudeFolder = sys_get_temp_dir().DIRECTORY_SEPARATOR.'claude-tiruan-'.Str::random(8);
        File::ensureDirectoryExists($this->claudeFolder);
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($this->claudeFolder));

        File::put($this->claudeFolder.'/naskah.json', json_encode([
            'status' => self::SIGNED_IN,
            'akun' => ['subscriptionType' => 'Claude Pro'],
            'model' => [['value' => 'default', 'resolvedModel' => 'claude-a'], ['value' => 'opus', 'resolvedModel' => 'claude-a'], ['value' => 'haiku', 'resolvedModel' => 'claude-b']],
            ...$script,
        ]));

        config([
            'chat.claude.command' => [PHP_BINARY, base_path('tests/Fixtures/claude-tiruan.php')],
            'chat.claude.folder' => $this->claudeFolder,
        ]);
    }

    protected function claudeModel(): ProviderModel
    {
        $provider = Provider::factory()->cloud(ProviderDriver::ClaudeSubscription)->create(['api_key' => null]);

        return ProviderModel::factory()->for($provider)->vision()->create(['model' => 'claude-a', 'supports_tools' => true]);
    }

    /**
     * Yang diterima program tiruan, dari yang paling awal.
     *
     * @param  string  $key  hanya catatan yang memuat bagian ini, dan hanya bagian itu
     * @return Collection<int, mixed>
     */
    protected function claudeReceived(string $key): Collection
    {
        $file = $this->claudeFolder.'/catatan.jsonl';

        return collect(is_file($file) ? file($file) : [])
            ->map(fn (string $line): array => json_decode($line, true))
            ->filter(fn (array $entry): bool => array_key_exists($key, $entry))
            ->pluck($key)->values();
    }

    /**
     * Teks pertanyaan yang diterima di setiap proses, dengan blok-bloknya digabung.
     *
     * @return list<string>
     */
    protected function claudeQuestions(): array
    {
        return $this->claudeReceived('pesan')->map(fn (array $content): string => implode("\n---\n", array_column($content, 'text')))->all();
    }

    /** Benar kalau tidak ada proses dan file petunjuk yang tertinggal. */
    protected function assertClaudeCleanedUp(): void
    {
        $this->assertSame([], File::glob($this->claudeFolder.'/petunjuk-*.txt'));

        foreach ($this->claudeReceived('pid') as $pid) {
            exec("tasklist /FI \"PID eq {$pid}\" /NH", $output);
            $this->assertStringNotContainsString(" {$pid} ", implode("\n", $output));
        }
    }
}
