<?php

namespace App\Antigravity;

use App\Programs\JsonLines;
use Generator;
use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Process\InputStream;

/**
 * Percakapan dua arah dengan satu proses Antigravity, lewat Agent Client Protocol: JSON-RPC, satu pesan per baris.
 */
class AntigravityProcess
{
    private const NOT_SIGNED_IN = -32000;

    private int $lastId = 0;

    /** @var array<int, string> permintaan yang belum dijawab */
    private array $waiting = [];

    private ?string $sessionId = null;

    /**
     * @param  resource  $lease  tanda dari AntigravitySessions bahwa sesinya sedang dipakai
     * @param  string  $turnFolder  tempat log dan titipan hasil alat, dihapus saat selesai
     * @param  array<string, mixed>  $session  isi permintaan sesi baru
     */
    public function __construct(
        private readonly InvokedProcess $process,
        private readonly InputStream $input,
        private readonly AntigravitySessions $sessions,
        private readonly mixed $lease,
        private readonly string $turnFolder,
        private readonly array $session,
    ) {}

    public function initialize(): void
    {
        $this->request('initialize', [
            'protocolVersion' => 1,
            'clientCapabilities' => ['fs' => ['readTextFile' => false, 'writeTextFile' => false], 'terminal' => false],
        ]);
    }

    /**
     * Jawaban atas permintaan aplikasi ini: nama permintaannya dan hasilnya. Kosong kalau pesannya bukan jawaban.
     * Setelah pembukaannya diterima, sesinya langsung diminta.
     *
     * @param  array<string, mixed>|null  $message
     * @return array{string, array<string, mixed>}|null
     */
    public function answered(?array $message): ?array
    {
        $method = isset($message['method']) ? null : $this->waiting[$message['id'] ?? 0] ?? null;

        if ($method === null) {
            return null;
        }

        unset($this->waiting[$message['id']]);

        if (isset($message['error'])) {
            $detail = $method.': '.json_encode($message['error'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            throw match (true) {
                ($message['error']['code'] ?? null) === self::NOT_SIGNED_IN => AntigravityFailed::notSignedIn($detail),
                default => AntigravityFailed::stopped($detail),
            };
        }

        $result = $message['result'] ?? [];

        if ($method === 'initialize') {
            $this->request('session/new', $this->session);
        } elseif ($method === 'session/new') {
            $this->sessionId = (string) $result['sessionId'];
            $this->sessions->remember($this->sessionId);

            // Tanpa paket langganan, yang terpakai bisa API key atau akun Google Cloud yang berbayar.
            if (blank($result['_meta']['antigravity']['tier']['id'] ?? null)) {
                throw AntigravityFailed::notSignedIn('Akunnya tidak punya paket langganan.');
            }
        }

        return [$method, $result];
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function request(string $method, array $params): void
    {
        $this->waiting[++$this->lastId] = $method;

        $this->send(['id' => $this->lastId, 'method' => $method, 'params' => [...$this->sessionId === null ? [] : ['sessionId' => $this->sessionId], ...$params]]);
    }

    /** Hentikan giliran yang sedang berjalan, tanpa menutup sesinya. */
    public function interrupt(): void
    {
        $this->send(['method' => 'session/cancel', 'params' => ['sessionId' => $this->sessionId]]);
    }

    /**
     * Izinkan atau tolak satu alat.
     *
     * @param  array<string, mixed>  $message  pesan session/request_permission
     */
    public function decide(array $message, bool $isAllowed): void
    {
        $kind = $isAllowed ? 'allow_once' : 'reject_once';
        $option = array_find($message['params']['options'] ?? [], fn (array $option): bool => ($option['kind'] ?? null) === $kind);

        $this->send(['id' => $message['id'], 'result' => ['outcome' => $option === null ? ['outcome' => 'cancelled'] : ['outcome' => 'selected', 'optionId' => $option['optionId']]]]);
    }

    /**
     * @param  array<string, mixed>  $message  permintaan yang tidak didukung aplikasi ini
     */
    public function refuse(array $message): void
    {
        $this->send(['id' => $message['id'], 'error' => ['code' => -32601, 'message' => 'Tidak didukung.']]);
    }

    /**
     * Titipkan hasil alat untuk tool-server.php, yang akan memberikannya kepada Antigravity.
     */
    public function deliver(int $number, string $tool, string $result): void
    {
        $file = $this->turnFolder.DIRECTORY_SEPARATOR."hasil-{$number}.json";

        // Diganti nama setelah lengkap, supaya tidak terbaca setengah jadi.
        File::put($file.'.tmp', json_encode(['alat' => $tool, 'hasil' => $result], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));
        File::move($file.'.tmp', $file);
    }

    /**
     * @param  int  $quietSeconds  batas tanpa kabar sebelum dianggap gagal
     * @return Generator<int, array<string, mixed>|null>
     */
    public function messages(int $quietSeconds): Generator
    {
        return JsonLines::read($this->process, $quietSeconds, fn (): AntigravityFailed => AntigravityFailed::stopped('Tidak ada kabar dari Antigravity sampai batas waktu.'));
    }

    public function errorOutput(): string
    {
        return Str::limit(trim($this->process->errorOutput()), 500);
    }

    public function stop(): void
    {
        $this->input->close();
        $this->process->stop(0);

        if ($this->sessionId !== null) {
            $this->sessions->remove($this->sessionId);
        }

        fclose($this->lease);
        File::deleteDirectory($this->turnFolder);
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function send(array $message): void
    {
        $this->input->write(json_encode(['jsonrpc' => '2.0', ...$message], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR)."\n");
    }
}
