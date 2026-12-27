<?php

namespace App\Chat;

use App\Browser\ActionKind;
use App\Browser\BrowserReport;
use App\Desktop\DesktopKind;
use App\Desktop\DesktopReport;
use App\Files\PlanReport;
use App\Mcp\ToolUseReport;
use App\Models\BrowserAction;
use App\Models\Command;
use App\Models\ConversationSummary;
use App\Models\DesktopAction;
use App\Models\FilePlan;
use App\Models\PermissionRequest;
use App\Models\Skill;
use App\Models\SkillDraft;
use App\Models\ToolUse;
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
 * Rencana file, perintah, alat dari server, tindakan di browser dan aplikasi, permintaan izin, dan skill ikut sebagai panggilan alat yang sebenarnya.
 * Tanpa itu, model meniru jawaban lamanya dan mengaku sudah memindahkan file tanpa mengajukan apa pun.
 */
class ConversationHistory
{
    /** Alat yang usulannya ikut di riwayat, beserta hasilnya. */
    public const PROPOSAL_TOOLS = ['ajukan_perubahan', 'jalankan_perintah', 'ajukan_skill', 'minta_izin', 'buka_situs', 'pakai_halaman', 'buka_aplikasi', 'pakai_aplikasi'];

    /** Isi file yang ditulis model bisa panjang, dan sudah ada di filenya. */
    private const MAX_ARGUMENT_LENGTH = 2_000;

    private const WITHHELD = '(Jawaban ini memakai data yang hanya boleh dibaca model lokal, jadi isinya tidak dikirim ke model ini.)';

    public function __construct(private readonly ConversationStore $store) {}

    /**
     * @param  list<string>  $tools  nama alat yang diterima model ini. Sebagian provider menolak riwayat yang memuat alat lain
     * @param  bool  $isResuming  benar kalau jawaban terakhir dijeda dan sekarang dilanjutkan
     * @return list<Message>
     */
    public function messages(string $conversationId, bool $isLocal, array $tools = [], bool $isResuming = false): array
    {
        $rows = $this->rows($conversationId, $isLocal);
        // Jawaban yang dilanjutkan membutuhkan panggilan alatnya sendiri. Modelnya selalu sama dengan yang menjeda.
        $unfinished = $isResuming ? $this->store->getLatestConversationMessages($conversationId, 1) : [];

        return [
            ...ConversationSummary::latestFor($conversationId, $isLocal)?->messages() ?? [],
            ...$this->compose($isResuming ? $rows->slice(0, -1) : $rows, $isLocal, $tools),
            ...$unfinished,
        ];
    }

    /**
     * Susun beberapa pesan yang berurutan, seperti yang boleh dibaca model ini.
     *
     * @param  Collection<int, ConversationMessage>  $rows
     * @param  list<string>  $tools
     * @return list<Message>
     */
    public function compose(Collection $rows, bool $isLocal, array $tools): array
    {
        $skills = $this->skills($rows, $isLocal);
        $canUseSkills = in_array('pakai_skill', $tools, true);
        $proposals = collect([
            ...in_array('ajukan_perubahan', $tools, true) ? FilePlan::query()->whereIn('message_id', $rows->pluck('id'))->with('items')->orderBy('id')->get() : [],
            ...in_array('jalankan_perintah', $tools, true) ? Command::query()->whereIn('message_id', $rows->pluck('id'))->orderBy('id')->get() : [],
            ...ToolUse::query()->whereIn('message_id', $rows->pluck('id'))->whereIn('alias', $tools)->orderBy('id')->get(),
            // Alasan dan nama folder dari model lokal bisa menyebut hal yang tidak boleh diketahui model online.
            ...in_array('minta_izin', $tools, true) ? PermissionRequest::query()->whereIn('message_id', $rows->pluck('id'))->when(! $isLocal, fn ($query) => $query->where('is_local', false))->with('folder')->orderBy('id')->get() : [],
            // Alamat dan ketikannya juga, sedangkan isi halamannya tidak pernah disimpan.
            ...in_array('buka_situs', $tools, true) ? BrowserAction::query()->whereIn('message_id', $rows->pluck('id'))->when(! $isLocal, fn ($query) => $query->where('is_local', false))->orderBy('id')->get() : [],
            ...in_array('buka_aplikasi', $tools, true) ? DesktopAction::query()->whereIn('message_id', $rows->pluck('id'))->when(! $isLocal, fn ($query) => $query->where('is_local', false))->orderBy('id')->get() : [],
            ...in_array('ajukan_skill', $tools, true) ? SkillDraft::query()->whereIn('message_id', $rows->pluck('id'))->orderBy('id')->get() : [],
        ])->sortBy('created_at')->groupBy('message_id');

        return $rows->values()->flatMap(fn (ConversationMessage $row, int $index): array => $row->role === 'user'
                // Tanpa alatnya, langkah skill ditulis di bawah pesan yang memanggilnya.
                ? [$this->question($row, $isLocal, $canUseSkills ? collect() : $skills->get($rows->get($index + 1)?->id, collect()))]
                : $this->answer($row, $isLocal, collect($canUseSkills ? $skills->get($row->id) : [])->concat($proposals->get($row->id, []))))->all();
    }

    /**
     * Nama model yang menulis setiap jawaban yang belum diringkas, dari yang paling lama. Kosong kalau tidak tercatat.
     *
     * @return Collection<int, ?string>
     */
    public function authors(string $conversationId, bool $isLocal): Collection
    {
        return $this->rows($conversationId, $isLocal)->where('role', 'assistant')->values()
            ->map(fn (ConversationMessage $answer): ?string => $answer->meta['model'] ?? null);
    }

    /**
     * Semua pesan sesudah ringkasan terakhir yang boleh dibaca model ini.
     *
     * @return Collection<int, ConversationMessage>
     */
    public function rows(string $conversationId, bool $isLocal): Collection
    {
        return ConversationMessage::query()
            ->where('conversation_id', $conversationId)
            ->where('id', '>', (string) ConversationSummary::latestFor($conversationId, $isLocal)?->through_message_id)
            ->orderBy('id')->get();
    }

    /**
     * Skill yang dipakai, menurut jawabannya. Langkahnya hanya ikut di pemakaian terakhir, dan selalu isinya yang terbaru.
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

        return Skill::visibleTo($isLocal)->with('files:id,skill_id,path')->findMany(array_keys($lastUses))->groupBy(fn (Skill $skill): string => $lastUses[$skill->id]);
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
     * @param  Collection<int, Skill|SkillDraft|FilePlan|Command|ToolUse|PermissionRequest|BrowserAction|DesktopAction>  $calls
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
    private function result(Skill|SkillDraft|FilePlan|Command|ToolUse|PermissionRequest|BrowserAction|DesktopAction $call): ToolResult
    {
        return match (true) {
            $call instanceof Skill => new ToolResult("skill-{$call->id}", 'pakai_skill', ['nama' => $call->name], $call->instructions()),
            $call instanceof SkillDraft => new ToolResult("draf-{$call->id}", 'ajukan_skill', ['nama' => $call->name, 'kapan_dipakai' => $call->when_to_use, 'langkah' => $call->steps], $call->report()),
            $call instanceof Command => new ToolResult("perintah-{$call->id}", 'jalankan_perintah', $this->shortened($call->arguments), CommandReport::for($call, (int) config('chat.commands.output_in_history'))),
            $call instanceof PermissionRequest => new ToolResult("izin-{$call->id}", 'minta_izin', $call->arguments(), $call->report()),
            $call instanceof BrowserAction => new ToolResult("browser-{$call->id}", $call->kind === ActionKind::Open ? 'buka_situs' : 'pakai_halaman', $this->shortened($call->arguments), BrowserReport::for($call).' Isi halamannya tidak ada di riwayat ini.'),
            $call instanceof DesktopAction => new ToolResult("aplikasi-{$call->id}", $call->kind === DesktopKind::Open ? 'buka_aplikasi' : 'pakai_aplikasi', $this->shortened($call->arguments), DesktopReport::for($call).' Isi jendelanya tidak ada di riwayat ini.'),
            $call instanceof ToolUse => new ToolResult("alat-{$call->id}", $call->alias, $this->shortened($call->arguments), ToolUseReport::for($call, (int) config('chat.tools.output_in_history'))),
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
