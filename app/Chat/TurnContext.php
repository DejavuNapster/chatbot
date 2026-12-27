<?php

namespace App\Chat;

use App\Browser\TurnBrowser;
use App\Desktop\TurnDesktop;
use App\Files\TurnFiles;
use App\Mcp\TurnTools;
use App\Memory\TurnMemory;
use App\Models\BrowserAction;
use App\Models\Command;
use App\Models\DesktopAction;
use App\Models\ToolUse;
use App\Models\Upload;
use App\Pc\CommandStatus;
use App\Pc\TurnCommands;
use App\Permissions\TurnPermissions;
use App\Skills\TurnSkills;
use Laravel\Ai\Models\ConversationMessage;

/**
 * Semua yang boleh dipakai dan sudah dilakukan model selama satu giliran.
 */
final readonly class TurnContext
{
    private function __construct(
        public bool $isLocal,
        public TurnMemory $memory,
        public TurnFiles $files,
        public TurnCommands $commands,
        public TurnSkills $skills,
        public TurnTools $tools,
        public TurnBrowser $browser,
        public TurnDesktop $desktop,
        public TurnPermissions $permissions,
        public Thinking $thinking,
    ) {}

    public static function for(PendingTurn $turn): self
    {
        $files = TurnFiles::for($turn);

        return new self(
            $turn->model->provider->is_local,
            TurnMemory::for($turn, $files),
            $files,
            TurnCommands::for($turn, $files),
            TurnSkills::for($turn, $files),
            TurnTools::for($turn, $files),
            TurnBrowser::for($turn, $files),
            TurnDesktop::for($turn, $files),
            TurnPermissions::for($turn, $files),
            new Thinking($turn->resumes?->meta['thinking'] ?? null),
        );
    }

    /**
     * Bahan dari luar yang sudah dibaca model di percakapan ini. Isinya bisa memuat kalimat yang menyuruh model.
     *
     * @return list<string>
     */
    public function materials(): array
    {
        $conversationId = $this->files->conversationId;
        $answers = ConversationMessage::query()->where('conversation_id', $conversationId)->where('role', 'assistant')->orderBy('id')->pluck('meta');
        $files = [...$answers->flatMap(fn (array $meta): array => $meta['files'] ?? []), ...$this->files->meta()['files']];

        $materials = array_values(array_unique([
            ...$files,
            ...Upload::query()->where('conversation_id', $conversationId)->orderBy('created_at')->pluck('original_name'),
            ...Command::query()->where('conversation_id', $conversationId)->whereIn('status', CommandStatus::ended())->exists() ? ['hasil perintah'] : [],
            ...ToolUse::query()->where('conversation_id', $conversationId)->whereIn('status', CommandStatus::ended())->distinct()->pluck('server_name')->map(fn (string $name): string => "hasil alat {$name}"),
            ...BrowserAction::query()->where('conversation_id', $conversationId)->whereIn('status', CommandStatus::ended())->whereNotNull('site')->distinct()->pluck('site')->map(fn (string $site): string => "halaman {$site}"),
            ...DesktopAction::query()->where('conversation_id', $conversationId)->whereIn('status', CommandStatus::ended())->distinct()->pluck('app_name')->map(fn (string $name): string => "jendela {$name}"),
            ...$this->memory->sources() !== [] || $answers->contains(fn (array $meta): bool => ($meta['sources'] ?? []) !== []) ? ['percakapan lama'] : [],
        ]));

        return $materials === [] && $this->files->wasUsed() ? ['daftar file atau kondisi PC'] : $materials;
    }

    /**
     * @return array{local: bool, sources: list<string>, files: list<string>, used_files: bool, secret: bool, skills: list<array{id: int, name: string}>, thinking?: array{text: string, seconds: int}}
     */
    public function meta(): array
    {
        return [
            // Menentukan apakah percakapan ini boleh ditemukan model online nanti.
            'local' => $this->isLocal,
            'sources' => $this->memory->sources(),
            ...$this->files->meta(),
            ...$this->skills->meta(),
            ...$this->thinking->meta(),
        ];
    }
}
