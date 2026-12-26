<?php

namespace App\Claude;

use App\Ai\Effort;
use App\Ai\ProviderDriver;
use App\Models\Provider;
use App\Pc\ChildEnvironment;
use App\Programs\AccountProgram;
use App\Programs\ProgramTools;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\InputStream;
use Throwable;

/**
 * Claude Code, program resmi Anthropic untuk langganan Claude.
 */
class ClaudeProgram implements AccountProgram
{
    /** Server alat milik aplikasi ini, dan awalan yang diberikan Claude Code untuk nama alatnya. */
    public const TOOL_SERVER = 'chatbot';

    public const TOOL_PREFIX = 'mcp__'.self::TOOL_SERVER.'__';

    private const QUICK_SECONDS = 20;

    private const OLD_FILE_SECONDS = 3600;

    public function status(): array
    {
        if ($this->command() === null) {
            return ['installed' => false, 'signed_in' => false, 'other_account' => false, 'plan' => null];
        }

        $status = json_decode($this->run(['auth', 'status'], self::QUICK_SECONDS)->output(), true);
        $isLoggedIn = ($status['loggedIn'] ?? false) === true;
        $isSubscription = $isLoggedIn && ($status['authMethod'] ?? null) === 'claude.ai';

        return [
            'installed' => true,
            'signed_in' => $isSubscription,
            'other_account' => $isLoggedIn && ! $isSubscription,
            'plan' => $isSubscription && is_string($status['subscriptionType'] ?? null) ? $status['subscriptionType'] : null,
        ];
    }

    public function signIn(): array
    {
        try {
            $exitCode = $this->run(['auth', 'login', '--claudeai'], (int) config('chat.claude.login_seconds'))->exitCode();
        } catch (ProcessTimedOutException) {
            throw ClaudeFailed::signInUnfinished('Waktu login habis.');
        }

        $status = $this->status();

        // Keluaran programnya bisa memuat alamat login, jadi tidak ikut dicatat.
        return $status['signed_in'] ? $status : throw ClaudeFailed::signInUnfinished("Program login berakhir dengan kode {$exitCode}.");
    }

    public function models(): array
    {
        $process = $this->open('Jawab sesingkat mungkin.', needsNewestModels: true);

        try {
            $process->initialize();

            foreach ($process->messages(self::QUICK_SECONDS) as $message) {
                if ($opening = ClaudeProcess::opening($message)) {
                    // "Default" menunjuk model yang juga disebut dengan namanya sendiri, jadi ditaruh paling akhir.
                    return collect($opening['models'] ?? [])
                        ->sortBy(fn (array $model): bool => ($model['value'] ?? null) === 'default')
                        ->map(fn (array $model): array => [
                            'model' => $model['resolvedModel'] ?? $model['value'] ?? '',
                            'label' => ($model['value'] ?? null) === 'default' ? null : $model['displayName'] ?? null,
                            'efforts' => Effort::known($model['supportedEffortLevels'] ?? []),
                            'is_extra' => $model['overflow'] ?? false,
                        ])
                        ->where('model', '!=', '')->unique('model')->values()->all();
                }
            }
        } finally {
            $process->stop();
        }

        throw ClaudeFailed::stopped('Daftar model tidak diterima.');
    }

    /** Claude Code melaporkannya bersama setiap jawaban. Jadi ini laporan terakhir, bukan pemeriksaan baru. */
    public function usage(): ?array
    {
        $quota = Provider::query()->where('driver', ProviderDriver::ClaudeSubscription)->first()?->quota;

        return $quota === null ? null : array_map(
            fn (array $limit): array => $limit['resets_at'] > now()->getTimestamp() ? $limit : [...$limit, 'remaining' => 1.0, 'resets_at' => null],
            $quota,
        );
    }

    public function answer(string $instructions, string $model, array $content, ProgramTools $tools = new ProgramTools([]), int $maxSteps = 1, ?int $quietSeconds = null, ?Effort $effort = null): ClaudeAnswer
    {
        return new ClaudeAnswer($this, $instructions, $model, $content, $tools, $maxSteps, $quietSeconds, $effort);
    }

    /**
     * Nyalakan Claude Code tanpa alat bawaan, tanpa pengaturan pribadi pengguna, dan tanpa menyimpan percakapannya.
     *
     * @param  bool  $hasTools  benar kalau alat dari aplikasi ini ikut ditawarkan
     * @param  bool  $needsNewestModels  benar kalau daftar modelnya yang dibutuhkan, bukan jawabannya
     */
    public function open(string $instructions, ?string $model = null, bool $hasTools = false, int $maxTurns = 1, bool $needsNewestModels = false, ?Effort $effort = null): ClaudeProcess
    {
        $command = $this->command() ?? throw ClaudeFailed::notInstalled();
        // Ditulis ke file, karena baris perintah Windows pendek dan terlihat di daftar proses.
        $file = $this->folder().DIRECTORY_SEPARATOR.'petunjuk-'.Str::uuid().'.txt';
        $input = new InputStream;

        File::put($file, $instructions);

        try {
            $process = $this->process($needsNewestModels)->input($input)->forever()->start([
                ...$command,
                '-p', '--input-format', 'stream-json', '--output-format', 'stream-json', '--verbose', '--include-partial-messages',
                '--no-session-persistence', '--restricted', '--tools=', '--setting-sources=', '--settings', json_encode(['showThinkingSummaries' => true]), '--disable-slash-commands', '--no-chrome',
                '--strict-mcp-config', '--mcp-config', json_encode(['mcpServers' => $hasTools ? [self::TOOL_SERVER => ['type' => 'sdk', 'name' => self::TOOL_SERVER]] : (object) []]),
                '--permission-mode', 'dontAsk', ...$hasTools ? ['--allowedTools', self::TOOL_PREFIX.'*'] : [],
                '--max-turns', (string) $maxTurns,
                '--system-prompt-file', $file,
                ...$model === null ? [] : ['--model', $model],
                ...$effort === null ? [] : ['--effort', $effort->value],
            ]);
        } catch (Throwable $exception) {
            File::delete($file);

            throw $exception;
        }

        return new ClaudeProcess($process, $input, $file);
    }

    /**
     * @return list<string>|null
     */
    private function command(): ?array
    {
        if (is_array($command = config('chat.claude.command'))) {
            return $command === [] ? null : $command;
        }

        $installed = getenv('USERPROFILE').'\\.local\\bin\\claude.exe';
        $program = is_file($installed) ? $installed : (new ExecutableFinder)->find('claude');

        return $program === null ? null : [$program];
    }

    /**
     * @param  list<string>  $arguments
     */
    private function run(array $arguments, int $seconds): ProcessResult
    {
        return $this->process()->timeout($seconds)->run([...$this->command() ?? throw ClaudeFailed::notInstalled(), ...$arguments]);
    }

    private function process(bool $needsNewestModels = false): PendingProcess
    {
        return Process::path($this->folder())->env([
            ...ChildEnvironment::withoutAppSecrets(),
            // Variabel dari program lain bisa mengganti langganan dengan API key berbayar.
            ...array_fill_keys(preg_grep('/^(ANTHROPIC|CLAUDE)/i', array_keys(getenv())), false),
            // Telemetri dimatikan, kecuali saat mengambil daftar model: tanpa data itu, model terbaru tidak disebut.
            ...$needsNewestModels
                ? ['DISABLE_AUTOUPDATER' => '1', 'DISABLE_ERROR_REPORTING' => '1']
                : ['CLAUDE_CODE_DISABLE_NONESSENTIAL_TRAFFIC' => '1'],
            'CLAUDE_CODE_MAX_RETRIES' => '3',
        ]);
    }

    /** Di luar proyek, karena Claude Code menyertakan keterangan git dari folder kerjanya. */
    private function folder(): string
    {
        $folder = config('chat.claude.folder') ?? getenv('LOCALAPPDATA').'\\Chatbot\\claude';
        File::ensureDirectoryExists($folder);

        // Tertinggal kalau aplikasi atau PC mati di tengah jawaban.
        foreach (File::glob($folder.'/petunjuk-*.txt') as $file) {
            if (time() - (int) @filemtime($file) > self::OLD_FILE_SECONDS) {
                File::delete($file);
            }
        }

        return $folder;
    }
}
