<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\UserMessage;

/**
 * Ringkasan bagian awal sebuah percakapan. Pesan aslinya tetap tersimpan.
 *
 * @property int $id
 * @property string $conversation_id
 * @property string $through_message_id pesan terakhir yang ikut diringkas
 * @property string $model nama model yang menulisnya, untuk ditampilkan
 * @property bool $is_local ditulis model lokal, jadi bisa memuat data yang tidak boleh dibaca model online
 * @property string $text
 * @property int $tokens_before
 * @property int $tokens_after
 */
class ConversationSummary extends Model
{
    protected $fillable = ['conversation_id', 'through_message_id', 'model', 'is_local', 'text', 'tokens_before', 'tokens_after'];

    protected function casts(): array
    {
        return ['is_local' => 'boolean', 'tokens_before' => 'integer', 'tokens_after' => 'integer'];
    }

    /** Ringkasan yang menggantikan bagian terpanjang, di antara yang boleh dibaca model ini. */
    public static function latestFor(string $conversationId, bool $isLocal): ?self
    {
        return self::query()
            ->where('conversation_id', $conversationId)
            ->when(! $isLocal, fn (Builder $query) => $query->where('is_local', false))
            ->orderByDesc('through_message_id')->orderByDesc('id')
            ->first();
    }

    /**
     * @return list<Message>
     */
    public function messages(): array
    {
        return [
            new UserMessage("(Catatan aplikasi: Bagian awal percakapan ini sudah diringkas supaya muat. Pesan, dokumen, dan gambar aslinya tidak ikut dikirim lagi. Kalau butuh rincian yang tidak ada di sini, katakan terus terang atau minta pengguna mengirimnya lagi.)\n\n{$this->text}"),
            // Sebagian model lokal menolak dua pesan pengguna berturut-turut.
            new AssistantMessage('Baik, saya lanjutkan dari sana.'),
        ];
    }
}
