<?php

namespace App\Mcp;

use App\Pc\ChildEnvironment;
use Closure;
use Laravel\Mcp\Client\Exceptions\TimeoutException;
use Laravel\Mcp\Client\Transport\StdioTransport;
use Laravel\Mcp\Exceptions\ClientException;
use Symfony\Component\Process\Exception\ExceptionInterface;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;

/**
 * Proses server alat di PC ini. Berbeda dari bawaannya: rahasia aplikasi tidak ikut, foldernya bukan folder aplikasi,
 * batas waktunya untuk seluruh pemakaian, dan prosesnya bisa dihentikan selagi alatnya bekerja.
 */
class ProgramTransport extends StdioTransport
{
    private const LOOK_EVERY_MICROSECONDS = 10_000;

    private const ASK_EVERY_SECONDS = 0.5;

    private float $deadline = INF;

    /**
     * @param  list<string>  $args
     * @param  array<string, string>  $env
     * @param  Closure(): bool  $shouldStop
     */
    public function __construct(string $command, array $args, array $env, private readonly string $folder, private readonly Closure $shouldStop)
    {
        parent::__construct($command, $args, $env);
    }

    public function allow(float $seconds): void
    {
        $this->deadline = microtime(true) + $seconds;
    }

    public function connect(): void
    {
        if ($this->process?->isRunning()) {
            return;
        }

        // Klien MCP menyambung lagi dengan protokol lama kalau percobaan pertamanya gagal.
        if (microtime(true) > $this->deadline) {
            throw new TimeoutException('Timed out before the program could be started again.');
        }

        $this->input = new InputStream;
        $this->process = new Process([$this->command, ...$this->args], $this->folder, [...ChildEnvironment::withoutAppSecrets(), ...$this->env], $this->input, null);

        try {
            $this->process->start();
        } catch (ExceptionInterface) {
            throw new ClientException("Failed to start process [{$this->command}].");
        }
    }

    protected function readNextLine(Process $process): string
    {
        $askedAt = microtime(true);

        do {
            // Diperiksa sebelum membaca, supaya tulisan terakhir proses yang baru berhenti tidak terlewat.
            $isRunning = $process->isRunning();
            $this->buffer .= $process->getIncrementalOutput();
            $process->clearOutput();

            if (($line = $this->popLine()) !== null) {
                return $line;
            }

            if (microtime(true) > $this->deadline) {
                $this->disconnect();

                throw new TimeoutException('Timed out while waiting for server response.');
            }

            if (microtime(true) - $askedAt >= self::ASK_EVERY_SECONDS) {
                $askedAt = microtime(true);

                if (($this->shouldStop)()) {
                    $this->disconnect();

                    throw new CallStopped;
                }
            }

            usleep(self::LOOK_EVERY_MICROSECONDS);
        } while ($isRunning);

        $exitCode = $process->getExitCode();
        $message = trim(str_replace("\r\n", "\n", mb_scrub($process->getErrorOutput())));
        $this->disconnect();

        throw new ProgramEnded($message, $exitCode);
    }

    /** Sebagian program ikut menulis sapaan di aliran yang seharusnya hanya berisi JSON. */
    protected function popLine(): ?string
    {
        do {
            $line = parent::popLine();
        } while ($line !== null && ! str_starts_with(ltrim($line), '{') && ! str_starts_with(ltrim($line), '['));

        return $line;
    }
}
