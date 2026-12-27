<?php

namespace App\Ai\Tools;

use App\Pc\CommandInspector;
use App\Pc\CommandReport;
use App\Pc\CommandStore;
use App\Pc\InvalidCommand;
use App\Pc\TurnCommands;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Tools\Request;

class RunCommand extends ProposalTool
{
    private const PURPOSE_LENGTH = 300;

    public function __construct(
        private readonly TurnCommands $turn,
        private readonly CommandInspector $inspector,
        private readonly CommandStore $commands,
    ) {}

    public function name(): string
    {
        return 'jalankan_perintah';
    }

    public function description(): string
    {
        return 'Ajukan satu perintah Windows PowerShell 5.1 untuk dijalankan di PC pengguna. Pengguna melihat dan menyetujuinya sebelum dijalankan, lalu kamu menerima hasilnya. '
            .'Utamakan cmdlet seperti Get-Service, Get-HotFix, dan Get-CimInstance, bukan program lama seperti wmic dan tasklist. '
            .'Perintah tidak bisa meminta ketikan, tidak punya hak administrator, dan dihentikan setelah 10 menit.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'perintah' => $schema->string()->description('Perintah lengkap yang siap dijalankan')->required(),
            'tujuan' => $schema->string()->description('Apa yang dilakukan perintah ini dan akibatnya, satu kalimat dalam bahasa Indonesia')->required(),
            'folder' => $schema->string()->description('Tempat menjalankannya: nama folder yang bisa kamu akses, atau alamat Windows. Kosongkan kalau tidak penting'),
        ];
    }

    protected function propose(ToolCall $call, Request $request): void
    {
        $command = str_replace("\r\n", "\n", trim($this->text($request, 'perintah')));

        if ($this->turn->wasRefused($command)) {
            throw new InvalidCommand('Belum diajukan, karena pengguna baru saja menolak perintah ini. Jangan mengajukannya lagi. Kalau tidak ada langkah lain, selesaikan jawabanmu sekarang.');
        }

        $folder = $this->turn->folder(trim($this->text($request, 'folder')));
        $risks = $this->inspector->inspect($command);
        $purpose = Str::limit(Str::squish($this->text($request, 'tujuan')), self::PURPOSE_LENGTH, '…');

        $this->turn->add($this->commands->propose($this->turn, $call, $command, $purpose, $folder, $risks));
    }

    protected function isProposed(string $callId): bool
    {
        return $this->turn->has($callId);
    }

    protected function report(string $callId): ?string
    {
        $command = $this->turn->take($callId);

        return $command === null ? null : CommandReport::for($command, (int) config('chat.commands.output_for_model'));
    }

    private function text(Request $request, string $name): string
    {
        return is_string($request[$name] ?? null) ? $request[$name] : '';
    }
}
