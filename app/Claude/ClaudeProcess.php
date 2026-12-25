<?php

namespace App\Claude;

use Generator;
use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Process\InputStream;

/**
 * Percakapan dua arah dengan satu proses Claude Code: satu JSON per baris, seperti Agent SDK resminya.
 */
class ClaudeProcess
{
    private const INITIALIZE = 'initialize';

    private const LOOK_EVERY_MICROSECONDS = 20_000;

    private const WAITING_EVERY_SECONDS = 1.0;

    public function __construct(
        private readonly InvokedProcess $process,
        private readonly InputStream $input,
        private readonly string $instructionsFile,
    ) {}

    public function initialize(): void
    {
        $this->send(['type' => 'control_request', 'request_id' => self::INITIALIZE, 'request' => ['subtype' => 'initialize', 'hooks' => null]]);
    }

    /**
     * Balasan pembuka dari Claude Code, atau kosong kalau pesannya bukan itu. Setelahnya, petunjuk sudah dibaca dan pertanyaan boleh dikirim.
     * Tanpa langganan berarti gagal, supaya akun API yang berbayar tidak terpakai diam-diam.
     *
     * @param  array<string, mixed>|null  $message
     * @return array<string, mixed>|null
     */
    public static function opening(?array $message): ?array
    {
        $response = $message['response'] ?? [];

        if (($message['type'] ?? null) !== 'control_response' || ($response['request_id'] ?? null) !== self::INITIALIZE) {
            return null;
        }

        return match (true) {
            $response['subtype'] !== 'success' => throw ClaudeFailed::stopped((string) ($response['error'] ?? 'Pembukaan ditolak.')),
            blank($response['response']['account']['subscriptionType'] ?? null) => throw ClaudeFailed::notSignedIn(),
            default => $response['response'],
        };
    }

    /**
     * @param  list<array<string, mixed>>  $content
     */
    public function ask(array $content): void
    {
        File::delete($this->instructionsFile);

        $this->send(['type' => 'user', 'message' => ['role' => 'user', 'content' => $content]]);
    }

    /**
     * Jawab permintaan untuk server alat.
     *
     * @param  array<string, mixed>  $request  pesan control_request yang dijawab
     * @param  array<string, mixed>|object  $result
     */
    public function reply(array $request, array|object $result): void
    {
        $id = $request['request']['message']['id'] ?? null;

        $this->send(['type' => 'control_response', 'response' => [
            'subtype' => 'success',
            'request_id' => $request['request_id'],
            'response' => ['mcp_response' => ['jsonrpc' => '2.0', ...$id === null ? [] : ['id' => $id], 'result' => $result]],
        ]]);
    }

    /**
     * Pesan dari Claude Code sampai prosesnya berakhir. Setiap detik tanpa kabar menghasilkan null, supaya pembacanya sempat berhenti.
     *
     * @param  int  $quietSeconds  batas tanpa kabar sebelum dianggap gagal
     * @return Generator<int, array<string, mixed>|null>
     */
    public function messages(int $quietSeconds): Generator
    {
        $buffer = '';
        $heardAt = $toldAt = microtime(true);

        while (true) {
            // Ditanyakan sebelum membaca, supaya baris terakhirnya tidak terlewat.
            $isRunning = $this->process->running();
            $output = $this->process->latestOutput();
            $buffer .= $output;

            while (($end = strpos($buffer, "\n")) !== false) {
                $message = json_decode(substr($buffer, 0, $end), true);
                $buffer = substr($buffer, $end + 1);

                if (is_string($message['type'] ?? null)) {
                    yield $message;
                }

                // Alat yang lama berjalan di antara dua pesan bukan berarti Claude Code diam.
                $heardAt = $toldAt = microtime(true);
            }

            if (! $isRunning) {
                return;
            }

            if ($output !== '') {
                continue;
            }

            if (microtime(true) - $heardAt > $quietSeconds) {
                throw ClaudeFailed::stopped('Tidak ada kabar dari Claude Code sampai batas waktu.');
            }

            if (microtime(true) - $toldAt >= self::WAITING_EVERY_SECONDS) {
                $toldAt = microtime(true);

                yield null;
            }

            usleep(self::LOOK_EVERY_MICROSECONDS);
        }
    }

    public function errorOutput(): string
    {
        return Str::limit(trim($this->process->errorOutput()), 500);
    }

    public function stop(): void
    {
        $this->input->close();
        $this->process->stop(0);

        File::delete($this->instructionsFile);
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function send(array $message): void
    {
        $this->input->write(json_encode($message, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR)."\n");
    }
}
