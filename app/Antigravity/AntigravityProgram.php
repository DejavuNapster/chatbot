<?php

namespace App\Antigravity;

use App\Ai\Effort;
use App\Models\Setting;
use App\Pc\ChildEnvironment;
use App\Programs\AccountProgram;
use App\Programs\ProgramTools;
use App\Programs\Waiting;
use Generator;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\InputStream;
use Throwable;

/**
 * Antigravity CLI, program resmi Google untuk langganan Gemini.
 */
class AntigravityProgram implements AccountProgram
{
    /** Server alat milik aplikasi ini, dan awalan yang diberikan Antigravity untuk nama alatnya. */
    public const TOOL_SERVER = 'chatbot';

    public const TOOL_PREFIX = 'mcp_'.self::TOOL_SERVER.'_';

    private const QUICK_SECONDS = 30;

    /** Cukup untuk menunggu pemeriksaan kuota yang lain, misalnya saat halamannya dimuat ulang. */
    private const USAGE_PATIENCE_SECONDS = 5;

    /** Hasil alat yang lebih panjang dipotong Antigravity. */
    private const TOOL_OUTPUT_BYTES = 1_000_000;

    /** Agen tanpa petunjuk, aturan, dan alat bawaan maupun pribadi. Petunjuk aplikasi ditambahkan di bawahnya di setiap sesi. */
    private const AGENT = <<<'MARKDOWN'
        ---
        name: chatbot
        description: Asisten untuk aplikasi Chatbot di PC ini.
        excludeDefaultComponents: true
        mainAgent: true
        subagent: false
        commandExecutionPolicy: "off"
        ---
        Ikuti petunjuk aplikasi di bawah ini. Alat yang boleh dipanggil hanya yang namanya diawali mcp_chatbot_.

        MARKDOWN;

    public function status(): array
    {
        if ($this->command() === null) {
            return ['installed' => false, 'signed_in' => false, 'other_account' => false, 'plan' => null];
        }

        $result = $this->run(['login', '--status']);
        // Keluarannya memuat email akun, jadi hanya cara login-nya yang dilihat.
        $isGoogle = $result->successful() && str_contains($result->output(), '(Google OAuth)');

        return ['installed' => true, 'signed_in' => $isGoogle, 'other_account' => $result->successful() && ! $isGoogle, 'plan' => null];
    }

    public function signIn(): array
    {
        try {
            $exitCode = $this->run(['login'], (int) config('chat.antigravity.login_seconds'))->exitCode();
        } catch (ProcessTimedOutException) {
            throw AntigravityFailed::signInUnfinished('Waktu login habis.');
        }

        $status = $this->status();

        // Keluaran programnya bisa memuat alamat login, jadi tidak ikut dicatat.
        return $status['signed_in'] ? $status : throw AntigravityFailed::signInUnfinished("Program login berakhir dengan kode {$exitCode}.");
    }

    public function models(): array
    {
        $process = $this->open('');

        try {
            $process->initialize();

            foreach ($process->messages(self::QUICK_SECONDS) as $message) {
                [$method, $result] = $process->answered($message) ?? [null, []];

                if ($method === 'session/new') {
                    return collect($result['models']['availableModels'] ?? [])->pluck('modelId')->filter()->unique()
                        ->map(fn (string $model): array => ['model' => $model])->values()->all();
                }
            }
        } finally {
            $process->stop();
        }

        throw AntigravityFailed::stopped('Daftar model tidak diterima.');
    }

    /**
     * Pemeriksaan kuota membuat Antigravity menyalin awal pesan dari semua sesi yang masih ada ke daftar yang tidak pernah dibersihkannya.
     * Jadi ini hanya dijalankan selagi tidak ada sesi milik aplikasi ini.
     */
    public function usage(): ?array
    {
        try {
            $report = $this->sessions()->whenIdle(fn (): mixed => json_decode($this->run(['usage', '--json'])->output(), true), self::USAGE_PATIENCE_SECONDS);
        } catch (ProcessTimedOutException|AntigravityFailed) {
            return null;
        }

        $bucket = collect($report['command']['data']['groups'] ?? [])->pluck('buckets')->collapse()
            ->filter(fn (array $bucket): bool => isset($bucket['remaining_fraction'], $bucket['reset_time']))
            ->sortBy('remaining_fraction')->first();

        return $bucket === null ? null : [['period' => null, 'remaining' => (float) $bucket['remaining_fraction'], 'resets_at' => Carbon::parse($bucket['reset_time'])->getTimestamp()]];
    }

    /** Effort-nya tertulis di nama modelnya, jadi tidak dipakai di sini. */
    public function answer(string $instructions, string $model, array $content, ProgramTools $tools = new ProgramTools([]), int $maxSteps = 1, ?int $quietSeconds = null, ?Effort $effort = null): AntigravityAnswer
    {
        return new AntigravityAnswer($this, $instructions, $model, $content, $tools, $maxSteps, $quietSeconds);
    }

    /**
     * Antigravity memperbarui dirinya sendiri, jadi setiap versi diperiksa sekali sebelum menerima pesan pengguna.
     *
     * @return Generator<int, Waiting>
     */
    public function ensureIsolated(): Generator
    {
        $version = trim($this->run(['--version'])->output());

        if ($version === '' || Setting::checkedAntigravity() !== $version) {
            yield from (new AntigravityCheck($this, $version))->run();

            Setting::setCheckedAntigravity($version);
        }
    }

    /**
     * Nyalakan Antigravity dengan agen khusus aplikasi ini.
     *
     * @param  string  $workspace  nama folder kerja sesinya, di dalam folder aplikasi ini
     */
    public function open(string $instructions, ProgramTools $tools = new ProgramTools([]), string $workspace = 'kerja'): AntigravityProcess
    {
        $command = $this->command() ?? throw AntigravityFailed::notInstalled();
        $sessions = $this->sessions();
        $lease = $sessions->join();
        $turnFolder = $sessions->turnFolder();
        $workspace = $this->folder($workspace);
        $input = new InputStream;

        try {
            File::ensureDirectoryExists($workspace.'/.agents/agents');
            File::put($workspace.'/.agents/agents/chatbot.md', self::AGENT);
            File::put($turnFolder.'/alat.json', json_encode(['tools' => array_map(
                fn (array $tool): array => [...$tool, '_meta' => ['antigravity/alwaysLoad' => true]], $tools->definitions(),
            )], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

            // Agennya dibaca dari folder tempat prosesnya dinyalakan, bukan dari folder kerja sesinya.
            $process = $this->process($workspace)->input($input)->forever()->start([
                ...$command, 'acp', '--process-per-session', '--disable-telemetry', '--agent', 'chatbot', '--log-file', $turnFolder.DIRECTORY_SEPARATOR.'acp.log',
            ]);
        } catch (Throwable $exception) {
            fclose($lease);
            File::deleteDirectory($turnFolder);

            throw $exception;
        }

        return new AntigravityProcess($process, $input, $sessions, $lease, $turnFolder, [
            'cwd' => $workspace,
            'mcpServers' => $tools->isEmpty() ? [] : [[
                'name' => self::TOOL_SERVER, 'command' => $this->php(), 'args' => ['-n', app_path('Antigravity/tool-server.php'), $turnFolder], 'env' => [],
            ]],
            '_meta' => ['antigravity' => [
                'mcpMaxOutputBytes' => self::TOOL_OUTPUT_BYTES,
                ...$instructions === '' ? [] : ['systemPrompt' => ['append' => $instructions]],
            ]],
        ]);
    }

    /**
     * Folder aplikasi ini. Letaknya di luar proyek, karena Antigravity juga membaca aturan dari folder induk sampai akar repositorinya.
     */
    public function folder(string $name = ''): string
    {
        $folder = rtrim((config('chat.antigravity.folder') ?? getenv('LOCALAPPDATA').'\\Chatbot\\antigravity').DIRECTORY_SEPARATOR.$name, DIRECTORY_SEPARATOR);
        File::ensureDirectoryExists($folder);

        return $folder;
    }

    private function sessions(): AntigravitySessions
    {
        return new AntigravitySessions(
            $this->folder(),
            config('chat.antigravity.data_folder') ?? getenv('USERPROFILE').'\\.gemini\\antigravity-cli',
            function (string $id): bool {
                $result = $this->run(['conversations', 'clean', '--yes', $id]);

                return $result->successful() || str_contains($result->output().$result->errorOutput(), 'not found');
            },
        );
    }

    /**
     * @return list<string>|null
     */
    private function command(): ?array
    {
        if (is_array($command = config('chat.antigravity.command'))) {
            return $command === [] ? null : $command;
        }

        $installed = getenv('LOCALAPPDATA').'\\agy\\bin\\agy.exe';
        $program = is_file($installed) ? $installed : (new ExecutableFinder)->find('agy');

        return $program === null ? null : [$program];
    }

    /** PHP untuk baris perintah. Aplikasinya sendiri berjalan dengan php-cgi. */
    private function php(): string
    {
        return dirname(PHP_BINARY).DIRECTORY_SEPARATOR.'php.exe';
    }

    /**
     * @param  list<string>  $arguments
     */
    private function run(array $arguments, int $seconds = self::QUICK_SECONDS): ProcessResult
    {
        return $this->process($this->folder('kerja'))->timeout($seconds)->run([...$this->command() ?? throw AntigravityFailed::notInstalled(), ...$arguments]);
    }

    private function process(string $folder): PendingProcess
    {
        return Process::path($folder)->env([
            ...ChildEnvironment::withoutAppSecrets(),
            // Variabel dari program lain bisa mengganti langganan dengan API key berbayar.
            ...array_fill_keys(preg_grep('/^(GEMINI|GOOGLE|ANTIGRAVITY|AGY)/i', array_keys(getenv())), false),
        ]);
    }
}
