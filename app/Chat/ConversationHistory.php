<?php

namespace App\Chat;

use App\Files\PlanReport;
use App\Models\Command;
use App\Models\FilePlan;
use App\Pc\CommandReport;
use Illuminate\Support\Collection;
use Laravel\Ai\Contracts\ConversationStore;
use Laravel\Ai\Files\File;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\ToolResultMessage;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Models\ConversationMessage;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Responses\Data\ToolResult;

/**
 * Menyusun riwayat percakapan untuk model. Hasil alat yang membaca tidak ikut, supaya kutipan dan isi file
 * dari model lokal tidak terkirim saat pengguna berganti ke model online.
 *
 * Rencana file dan perintah ikut sebagai panggilan alat yang sebenarnya. Tanpa itu, model meniru jawaban lamanya
 * dan mengaku sudah memindahkan file tanpa mengajukan apa pun.
 */
class ConversationHistory
{
    /** Isi file yang ditulis model bisa panjang, dan sudah ada di filenya. */
    private const MAX_ARGUMENT_LENGTH = 2_000;

    private const WITHHELD = '(Jawaban ini memakai data yang hanya boleh dibaca model lokal, jadi isinya tidak dikirim ke model ini.)';

    public function __construct(private readonly ConversationStore $store) {}

    /**
     * @param  bool  $canChangeFiles  salah kalau model ini tidak menerima alat perubahan. Sebagian provider menolak riwayatnya
     * @param  bool  $canRunCommands  sama, untuk alat perintah
     * @param  bool  $isResuming  benar kalau jawaban terakhir dijeda dan sekarang dilanjutkan
     * @return list<Message>
     */
    public function messages(string $conversationId, int $limit, bool $isLocal, bool $canChangeFiles = false, bool $canRunCommands = false, bool $isResuming = false): array
    {
        $rows = $this->rows($conversationId, $limit);
        // Jawaban yang dilanjutkan membutuhkan panggilan alatnya sendiri. Modelnya selalu sama dengan yang menjeda.
        $unfinished = $isResuming ? $this->store->getLatestConversationMessages($conversationId, 1) : [];
        $rows = $isResuming ? $rows->slice(0, -1) : $rows;
        $proposals = collect([
            ...$canChangeFiles ? FilePlan::query()->whereIn('message_id', $rows->pluck('id'))->with('items')->orderBy('id')->get() : [],
            ...$canRunCommands ? Command::query()->whereIn('message_id', $rows->pluck('id'))->orderBy('id')->get() : [],
        ])->sortBy('created_at')->groupBy('message_id');

        return [
            ...$rows->flatMap(fn (ConversationMessage $row): array => $row->role === 'user'
                ? [$this->question($row)]
                : $this->answer($row, $isLocal, $proposals->get($row->id, collect()))),
            ...$unfinished,
        ];
    }

    /**
     * @return Collection<int, ConversationMessage>
     */
    private function rows(string $conversationId, int $limit): Collection
    {
        return ConversationMessage::query()
            ->where('conversation_id', $conversationId)
            ->orderByDesc('id')->limit($limit)->get()
            ->reverse()->values();
    }

    private function question(ConversationMessage $row): UserMessage
    {
        return new UserMessage((string) $row->content, collect($row->attachments ?? [])->map(File::fromArray(...))->filter()->values());
    }

    /**
     * @param  Collection<int, FilePlan|Command>  $proposals
     * @return list<Message>
     */
    private function answer(ConversationMessage $row, bool $isLocal, Collection $proposals): array
    {
        if (! $isLocal && ($row->meta['secret'] ?? false)) {
            return [new AssistantMessage(self::WITHHELD)];
        }

        $text = (string) $row->content;

        if ($proposals->isEmpty()) {
            return $text === '' ? [] : [new AssistantMessage($text)];
        }

        $results = $proposals->map($this->result(...))->values();

        return [
            new AssistantMessage('', $results->map(fn (ToolResult $result): ToolCall => new ToolCall($result->id, $result->name, $result->arguments))),
            new ToolResultMessage($results),
            // Sebagian model lokal menolak pesan pengguna yang langsung mengikuti hasil alat.
            new AssistantMessage($text === '' ? 'Baik.' : $text),
        ];
    }

    /** Nomornya dibuat sendiri, karena bentuk nomor dari satu provider bisa ditolak provider lain. */
    private function result(FilePlan|Command $proposal): ToolResult
    {
        $arguments = array_map(
            fn (mixed $value): mixed => is_string($value) && mb_strlen($value) > self::MAX_ARGUMENT_LENGTH
                ? mb_substr($value, 0, self::MAX_ARGUMENT_LENGTH).' [dipotong di riwayat ini]'
                : $value,
            $proposal->arguments,
        );

        return $proposal instanceof Command
            ? new ToolResult("perintah-{$proposal->id}", 'jalankan_perintah', $arguments, CommandReport::for($proposal, (int) config('chat.commands.output_in_history')))
            : new ToolResult("rencana-{$proposal->id}", $proposal->tool, $arguments, PlanReport::for($proposal));
    }
}
