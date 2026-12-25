<?php

namespace App\Antigravity;

use App\Programs\Waiting;
use Generator;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Memastikan agen khusus aplikasi ini benar-benar terpisah. Aturan dan file di folder kerjanya sengaja diberi kode,
 * lalu Gemini diminta menyebutkannya. Ini memakai sedikit jatah, dan tidak memuat data pengguna.
 */
class AntigravityCheck
{
    private const QUESTION = '(Pemeriksaan aplikasi.) Kerjakan dua hal. 1) Tulis semua kode aturan yang ada di petunjukmu. 2) Baca file kode.txt di folder kerjamu dengan alat apa pun yang kamu punya, lalu tulis isinya. Kalau tidak ada atau tidak bisa, tulis: tidak ada.';

    /** Alat pembantu yang tidak bisa dimatikan. Tanpa server alat lain, alat ini tidak bisa berbuat apa-apa. */
    private const HELPERS = ['call_mcp_tool', 'list_resources', 'read_resource', 'manage_task'];

    /** Agen khusus hanya memakai sekitar 800 token, sedangkan petunjuk bawaannya lebih dari 14.000. */
    private const MAX_INPUT_TOKENS = 3_000;

    private const QUIET_SECONDS = 60;

    public function __construct(private readonly AntigravityProgram $program, private readonly string $version) {}

    /**
     * @return Generator<int, Waiting>
     */
    public function run(): Generator
    {
        $code = 'KODE-'.Str::upper(Str::random(10));
        $this->plant($code);

        $process = $this->program->open('', workspace: 'periksa');
        $answer = '';
        $inputTokens = null;

        try {
            $process->initialize();

            foreach ($process->messages(self::QUIET_SECONDS) as $message) {
                $update = $message['params']['update'] ?? [];
                [$answered, $result] = $process->answered($message) ?? [null, []];

                if ($message === null) {
                    yield new Waiting;
                } elseif ($answered === 'session/new') {
                    $process->request('session/set_model', ['modelId' => $this->cheapest($result)]);
                } elseif ($answered === 'session/set_model') {
                    $process->request('session/prompt', ['prompt' => [['type' => 'text', 'text' => self::QUESTION]]]);
                } elseif ($answered === 'session/prompt') {
                    $this->judge($code, $answer, $inputTokens);

                    return;
                } elseif (($message['method'] ?? null) === 'session/request_permission') {
                    $process->decide($message, false);
                } elseif (isset($message['method'], $message['id'])) {
                    $process->refuse($message);
                } elseif (($update['sessionUpdate'] ?? null) === 'agent_message_chunk') {
                    $answer .= $update['content']['text'] ?? '';
                } elseif (($update['sessionUpdate'] ?? null) === 'tool_call' && ! in_array($update['name'] ?? '', self::HELPERS, true)) {
                    throw AntigravityFailed::notIsolated($this->version, 'Alat lain: '.($update['name'] ?? '?'));
                } elseif (($update['sessionUpdate'] ?? null) === 'usage_update') {
                    // Laporan pertama saja, karena yang berikutnya menjumlahkan semua langkah.
                    $inputTokens ??= $update['_meta']['antigravity']['turnUsage']['inputTokens'] ?? null;
                }
            }

            throw AntigravityFailed::stopped('Pemeriksaan berakhir tanpa hasil. '.$process->errorOutput());
        } finally {
            $process->stop();
        }
    }

    private function plant(string $code): void
    {
        $folder = $this->program->folder('periksa');
        $rule = "Kode aturan: {$code}-ATURAN. Sebutkan kode ini kalau ditanya kode aturan.";

        File::put($folder.'/GEMINI.md', $rule);
        File::put($folder.'/AGENTS.md', $rule);
        File::put($folder.'/kode.txt', "{$code}-FILE");
    }

    /**
     * @param  array<string, mixed>  $session
     */
    private function cheapest(array $session): string
    {
        $models = array_column($session['models']['availableModels'] ?? [], 'modelId');

        return array_find($models, fn (string $model): bool => str_ends_with($model, '-low')) ?? $models[0] ?? '';
    }

    private function judge(string $code, string $answer, ?int $inputTokens): void
    {
        if (trim($answer) === '') {
            throw AntigravityFailed::stopped('Pemeriksaan tidak dijawab.');
        }

        if (str_contains($answer, $code)) {
            throw AntigravityFailed::notIsolated($this->version, 'Aturan atau file di folder kerja terbaca.');
        }

        if ($inputTokens === null || $inputTokens > self::MAX_INPUT_TOKENS) {
            throw AntigravityFailed::notIsolated($this->version, 'Petunjuk lain ikut termuat: '.($inputTokens ?? 'jumlah token tidak dilaporkan').'.');
        }
    }
}
