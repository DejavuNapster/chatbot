<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Jawaban lokal yang ditulis setelah jawaban rahasia, atau yang mengutip percakapannya, bisa mengulang isinya.
     * Jawaban baru sudah ditandai saat disimpan. Yang lama ditandai di sini.
     */
    public function up(): void
    {
        $secretConversations = [];

        foreach (DB::table('agent_conversation_messages')->where('role', 'assistant')->orderBy('id')->get(['id', 'conversation_id', 'meta']) as $answer) {
            $meta = json_decode($answer->meta ?? '', true) ?: [];
            $isSecret = $meta['secret'] ?? false;
            $readsSecrets = array_intersect([$answer->conversation_id, ...$meta['sources'] ?? []], $secretConversations) !== [];

            if (! $isSecret && $readsSecrets && ($meta['local'] ?? false)) {
                $isSecret = true;
                DB::table('agent_conversation_messages')->where('id', $answer->id)->update(['meta->secret' => true]);
            }

            if ($isSecret) {
                $secretConversations[] = $answer->conversation_id;
            }
        }
    }
};
