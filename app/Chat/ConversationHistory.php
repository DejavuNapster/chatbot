<?php

namespace App\Chat;

use App\Files\PlanReport;
use App\Models\Command;
use App\Models\FilePlan;
use App\Models\Skill;
use App\Models\SkillDraft;
use App\Pc\CommandReport;
use App\Skills\SkillCall;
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
 * Rencana file, perintah, dan jurus ikut sebagai panggilan alat yang sebenarnya. Tanpa itu, model meniru jawaban lamanya
 * dan mengaku sudah memindahkan file tanpa mengajukan apa pun.
 */
class ConversationHistory
{
    /** Isi file yang ditulis model bisa panjang, dan sudah ada di filenya. */
    private const MAX_ARGUMENT_LENGTH = 2_000;

    private const WITHHELD = '(Jawaban ini memakai data yang hanya boleh dibaca model lokal, jadi isinya tidak dikirim ke model ini.)';

    public function __construct(private readonly ConversationStore $store) {}

    /**
     * @param  list<string>  $tools  nama alat yang diterima model ini. Sebagian provider menolak riwayat yang memuat alat lain
     * @param  bool  $isResuming  benar kalau jawaban terakhir dijeda dan sekarang dilanjutkan
     * @return list<Message>
     */
    public function messages(string $conversationId, int $limit, bool $isLocal, array $tools = [], bool $isResuming = false): array
    {
        $rows = $this->rows($conversationId, $limit);
        // Jawaban yang dilanjutkan membutuhkan panggilan alatnya sendiri. Modelnya selalu sama dengan yang menjeda.
        $unfinished = $isResuming ? $this->store->getLatestConversationMessages($conversationId, 1) : [];
        $rows = $isResuming ? $rows->slice(0, -1) : $rows;
        $skills = $this->skills($rows, $isLocal);
        $canUseSkills = in_array('pakai_jurus', $tools, true);
        $proposals = collect([
            ...in_array('ajukan_perubahan', $tools, true) ? FilePlan::query()->whereIn('message_id', $rows->pluck('id'))->with('items')->orderBy('id')->get() : [],
            ...in_array('jalankan_perintah', $tools, true) ? Command::query()->whereIn('message_id', $rows->pluck('id'))->orderBy('id')->get() : [],
            ...in_array('ajukan_jurus', $tools, true) ? SkillDraft::query()->whereIn('message_id', $rows->pluck('id'))->orderBy('id')->get() : [],
        ])->sortBy('created_at')->groupBy('message_id');

        return [
            ...$rows->flatMap(fn (ConversationMessage $row, int $index): array => $row->role === 'user'
                // Tanpa alatnya, langkah jurus ditulis di bawah pesan yang memanggilnya.
                ? [$this->question($row, $isLocal, $canUseSkills ? collect() : $skills->get($rows->get($index + 1)?->id, collect()))]
                : $this->answer($row, $isLocal, collect($canUseSkills ? $skills->get($row->id) : [])->concat($proposals->get($row->id, [])))),
            ...$unfinished,
        ];
    }

    /**
     * Nama model yang menulis setiap jawaban, dari yang paling lama. Kosong kalau tidak tercatat.
     *
     * @return Collection<int, ?string>
     */
    public function authors(string $conversationId): Collection
    {
        return ConversationMessage::query()
            ->where('conversation_id', $conversationId)->where('role', 'assistant')
            ->orderBy('id')->pluck('meta')
            ->map(fn (array $meta): ?string => $meta['model'] ?? null);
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

    /**
     * Jurus yang dipakai, menurut jawabannya. Langkahnya hanya ikut di pemakaian terakhir, dan selalu isinya yang terbaru.
     *
     * @param  Collection<int, ConversationMessage>  $rows
     * @return Collection<string, Collection<int, Skill>>
     */
    private function skills(Collection $rows, bool $isLocal): Collection
    {
        $lastUses = [];

        foreach ($rows as $row) {
            foreach ($row->meta['skills'] ?? [] as $skill) {
                $lastUses[$skill['id']] = $row->id;
            }
        }

        return Skill::visibleTo($isLocal)->findMany(array_keys($lastUses))->groupBy(fn (Skill $skill): string => $lastUses[$skill->id]);
    }

    /**
     * @param  Collection<int, Skill>  $skills
     */
    private function question(ConversationMessage $row, bool $isLocal, Collection $skills): UserMessage
    {
        $text = $isLocal ? (string) $row->content : SkillCall::hideLocal((string) $row->content);
        $steps = $skills->map(fn (Skill $skill): string => "({$skill->instructions()})");

        return new UserMessage(implode("\n\n", [$text, ...$steps]), collect($row->attachments ?? [])->map(File::fromArray(...))->filter()->values());
    }

    /**
     * @param  Collection<int, Skill|SkillDraft|FilePlan|Command>  $calls
     * @return list<Message>
     */
    private function answer(ConversationMessage $row, bool $isLocal, Collection $calls): array
    {
        if (! $isLocal && ($row->meta['secret'] ?? false)) {
            return [new AssistantMessage(self::WITHHELD)];
        }

        $text = (string) $row->content;

        if ($calls->isEmpty()) {
            return $text === '' ? [] : [new AssistantMessage($text)];
        }

        $results = $calls->map($this->result(...))->values();

        return [
            new AssistantMessage('', $results->map(fn (ToolResult $result): ToolCall => new ToolCall($result->id, $result->name, $result->arguments))),
            new ToolResultMessage($results),
            // Sebagian model lokal menolak pesan pengguna yang langsung mengikuti hasil alat.
            new AssistantMessage($text === '' ? 'Baik.' : $text),
        ];
    }

    /** Nomornya dibuat sendiri, karena bentuk nomor dari satu provider bisa ditolak provider lain. */
    private function result(Skill|SkillDraft|FilePlan|Command $call): ToolResult
    {
        return match (true) {
            $call instanceof Skill => new ToolResult("jurus-{$call->id}", 'pakai_jurus', ['nama' => $call->name], $call->instructions()),
            $call instanceof SkillDraft => new ToolResult("draf-{$call->id}", 'ajukan_jurus', ['nama' => $call->name, 'kapan_dipakai' => $call->when_to_use, 'langkah' => $call->steps], $call->report()),
            $call instanceof Command => new ToolResult("perintah-{$call->id}", 'jalankan_perintah', $this->shortened($call->arguments), CommandReport::for($call, (int) config('chat.commands.output_in_history'))),
            default => new ToolResult("rencana-{$call->id}", $call->tool, $this->shortened($call->arguments), PlanReport::for($call)),
        };
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function shortened(array $arguments): array
    {
        return array_map(
            fn (mixed $value): mixed => is_string($value) && mb_strlen($value) > self::MAX_ARGUMENT_LENGTH
                ? mb_substr($value, 0, self::MAX_ARGUMENT_LENGTH).' [dipotong di riwayat ini]'
                : $value,
            $arguments,
        );
    }
}
