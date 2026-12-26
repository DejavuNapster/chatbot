<?php

namespace App\Chat;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Str;

/**
 * Mencatat giliran yang sedang dijawab, supaya bisa dihentikan dari permintaan lain
 * dan tetap terlihat kalau halaman dimuat ulang.
 */
class TurnRegistry
{
    private const LIFETIME_SECONDS = 3600;

    public function __construct(private readonly Repository $cache) {}

    public function start(PendingTurn $turn): string
    {
        $turnId = (string) Str::uuid();

        $this->cache->put($this->activeKey($turn->conversationId), [
            'turn_id' => $turnId,
            // Kosong kalau melanjutkan jawaban atau hanya meringkas, karena tidak ada pertanyaan baru.
            'text' => $turn->text === '' ? null : $turn->text,
            'model' => $turn->model->displayName(),
            'attachments' => $turn->uploads->map->summary()->values()->all(),
        ], self::LIFETIME_SECONDS);

        return $turnId;
    }

    public function requestStop(string $turnId): void
    {
        $this->cache->put($this->stopKey($turnId), true, self::LIFETIME_SECONDS);
    }

    public function stopRequested(string $turnId): bool
    {
        return $this->cache->has($this->stopKey($turnId));
    }

    public function finish(string $conversationId, string $turnId): void
    {
        if (($this->cache->get($this->activeKey($conversationId))['turn_id'] ?? null) === $turnId) {
            $this->cache->forget($this->activeKey($conversationId));
        }

        $this->cache->forget($this->stopKey($turnId));
    }

    /**
     * @return array{turn_id: string, text: ?string, model: string, attachments: array<int, array<string, mixed>>}|null
     */
    public function active(string $conversationId): ?array
    {
        $active = $this->cache->get($this->activeKey($conversationId));

        // Giliran yang sudah diminta berhenti tidak lagi mengunci halaman, walaupun prosesnya mati di tengah jalan.
        return $active === null || $this->stopRequested($active['turn_id']) ? null : $active;
    }

    private function activeKey(string $conversationId): string
    {
        return 'chat.active.'.$conversationId;
    }

    private function stopKey(string $turnId): string
    {
        return 'chat.stop.'.$turnId;
    }
}
