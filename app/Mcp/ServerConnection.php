<?php

namespace App\Mcp;

use App\Models\ToolServer;
use Closure;
use Illuminate\Support\Str;
use Laravel\Mcp\Client;
use Laravel\Mcp\Client\Exceptions\AuthorizationRequiredException;
use Laravel\Mcp\Client\Exceptions\TimeoutException;
use Laravel\Mcp\Client\Primitives\Tool;
use Laravel\Mcp\Exceptions\JsonRpcException;
use Throwable;

/**
 * Sambungan ke satu server alat. Programnya baru berjalan saat pertama kali dibutuhkan, dan berhenti saat ditutup.
 */
class ServerConnection
{
    private const PROBLEM_LENGTH = 500;

    private ?Client $client = null;

    private ?ProgramTransport $program = null;

    /**
     * @param  ?Closure(): bool  $shouldStop  ditanyakan selagi alat dari program bekerja
     */
    public function __construct(private readonly ToolServer $server, private readonly ?Closure $shouldStop = null) {}

    public function __destruct()
    {
        $this->close();
    }

    /**
     * @return list<Tool>
     *
     * @throws ServerFailed
     */
    public function tools(): array
    {
        return $this->attempt(fn (Client $client): array => $client->tools()->values()->all());
    }

    /**
     * @param  array<string, mixed>  $arguments
     *
     * @throws ServerFailed|CallStopped
     */
    public function call(string $tool, array $arguments): ToolOutput
    {
        return ToolOutput::from($this->attempt(fn (Client $client) => $client->callTool($tool, $arguments)));
    }

    public function close(): void
    {
        try {
            $this->client?->disconnect();
        } catch (Throwable) {
            // Pekerjaannya sudah selesai, jadi server web yang tidak mau menutup sesinya tidak perlu dilaporkan.
        }

        $this->client = null;
        $this->program = null;
    }

    /**
     * @template T
     *
     * @param  Closure(Client): T  $work
     * @return T
     *
     * @throws ServerFailed|CallStopped
     */
    private function attempt(Closure $work): mixed
    {
        $placeholders = $this->server->placeholders();

        if ($placeholders !== []) {
            throw new ServerFailed('Isi dulu '.implode(', ', $placeholders).' lewat tombol Ubah.');
        }

        try {
            $client = $this->client ??= $this->open();
            $this->program?->allow($this->seconds());

            return $work($client);
        } catch (Throwable $exception) {
            $this->close();
            $cause = $this->causeOf($exception);

            throw $cause instanceof CallStopped ? $cause : $this->explain($cause);
        }
    }

    /** Klien MCP mencoba dua versi protokol, lalu membungkus kesalahan percobaan terakhirnya. */
    private function causeOf(Throwable $exception): Throwable
    {
        for ($cause = $exception; $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof CallStopped || $cause instanceof TimeoutException || $cause instanceof ProgramEnded || $cause instanceof AuthorizationRequiredException) {
                return $cause;
            }
        }

        return $exception;
    }

    private function open(): Client
    {
        if ($this->server->transport === ToolTransport::Web) {
            return Client::web((string) $this->server->url)->withHeaders($this->server->headers ?? [])->withTimeout($this->seconds());
        }

        return new Client($this->program = new ProgramTransport(
            (string) $this->server->command,
            $this->server->args ?? [],
            $this->server->env ?? [],
            // Banyak server membaca .env di folder kerjanya, jadi folder aplikasi ini tidak boleh dipakai.
            $this->server->folder ?? (string) getenv('USERPROFILE'),
            $this->shouldStop ?? fn (): bool => false,
        ));
    }

    private function explain(Throwable $exception): ServerFailed
    {
        return match (true) {
            $exception instanceof TimeoutException => new ServerTimedOut("Servernya tidak menjawab dalam {$this->seconds()} detik."),
            $exception instanceof AuthorizationRequiredException => new ServerFailed('Server menolak key-nya. Periksa header Authorization. Login lewat browser belum didukung.'),
            $exception instanceof JsonRpcException => new ServerFailed('Server menolak permintaannya: '.Str::limit($exception->getMessage(), self::PROBLEM_LENGTH, '…')),
            $exception instanceof ProgramEnded && $exception->isMissing((string) $this->server->command) => new ServerFailed("Program \"{$this->server->command}\" tidak ditemukan. Pastikan sudah terpasang, atau tulis alamat lengkapnya."),
            $exception instanceof ProgramEnded => new ServerFailed('Programnya berhenti sebelum menjawab.'.($exception->output === '' ? '' : ' Keterangan darinya: '.Str::limit($exception->output, self::PROBLEM_LENGTH, '…'))),
            $this->server->transport === ToolTransport::Web => new ServerFailed('Server web tidak bisa dihubungi. Periksa alamatnya.'),
            default => new ServerFailed('Programnya tidak berbicara seperti server MCP. Periksa perintah dan foldernya.'),
        };
    }

    private function seconds(): int
    {
        return (int) config('chat.tools.seconds');
    }
}
