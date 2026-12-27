<?php

namespace App\Browser;

use Closure;

/**
 * Sambungan WebSocket ke satu tab, memakai Chrome DevTools Protocol.
 */
class DevTools
{
    private const CONNECT_SECONDS = 5;

    /** @var resource|null */
    private $socket;

    private int $lastId = 0;

    private string $buffer = '';

    private string $message = '';

    /** @var array<int, array<string, mixed>> jawaban yang sudah diterima, menurut nomor panggilannya */
    private array $answers = [];

    /** @var Closure(string, array<string, mixed>): void */
    private Closure $onEvent;

    /** @var Closure(): bool */
    private Closure $shouldStop;

    /**
     * @throws BrowserProblem
     */
    public function __construct(string $url)
    {
        $this->onEvent = function (): void {};
        $this->shouldStop = fn (): bool => false;
        $parts = parse_url($url);
        $address = "{$parts['host']}:{$parts['port']}";
        $this->socket = @stream_socket_client("tcp://{$address}", $code, $problem, self::CONNECT_SECONDS) ?: throw BrowserProblem::disconnected();
        stream_set_timeout($this->socket, self::CONNECT_SECONDS);

        fwrite($this->socket, implode("\r\n", [
            "GET {$parts['path']} HTTP/1.1", "Host: {$address}", 'Upgrade: websocket', 'Connection: Upgrade',
            'Sec-WebSocket-Key: '.base64_encode(random_bytes(16)), 'Sec-WebSocket-Version: 13', '', '',
        ]));

        if (! str_contains((string) fgets($this->socket), ' 101 ')) {
            throw BrowserProblem::disconnected();
        }

        while (trim((string) fgets($this->socket)) !== '') {
            // Sisa kepala jawabannya tidak dibutuhkan.
        }

        stream_set_blocking($this->socket, false);
    }

    /**
     * @param  Closure(string, array<string, mixed>): void  $handler  tidak boleh memakai call(), hanya send()
     */
    public function onEvent(Closure $handler): void
    {
        $this->onEvent = $handler;
    }

    /**
     * @param  Closure(): bool  $shouldStop
     */
    public function stopWhen(Closure $shouldStop): void
    {
        $this->shouldStop = $shouldStop;
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     *
     * @throws BrowserProblem|DevToolsRefused|BrowserStopped
     */
    public function call(string $method, array $parameters = [], float $seconds = 15): array
    {
        $id = $this->send($method, $parameters);
        $deadline = microtime(true) + $seconds;

        while (! isset($this->answers[$id])) {
            if (microtime(true) > $deadline) {
                throw BrowserProblem::notAnswering();
            }

            $this->receive();
        }

        $answer = $this->answers[$id];
        unset($this->answers[$id]);

        return isset($answer['error']) ? throw new DevToolsRefused((string) ($answer['error']['message'] ?? $method)) : ($answer['result'] ?? []);
    }

    /**
     * Kirim tanpa menunggu jawabannya.
     *
     * @param  array<string, mixed>  $parameters
     */
    public function send(string $method, array $parameters = []): int
    {
        $this->write(0x1, json_encode(['id' => ++$this->lastId, 'method' => $method, 'params' => (object) $parameters], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));

        return $this->lastId;
    }

    /** Tangani kejadian dari browser selama beberapa saat. */
    public function wait(float $seconds): void
    {
        $deadline = microtime(true) + $seconds;

        while (microtime(true) < $deadline) {
            $this->receive();
        }

        $this->answers = [];
    }

    public function close(): void
    {
        if (is_resource($this->socket)) {
            fclose($this->socket);
        }

        $this->socket = null;
    }

    private function receive(): void
    {
        if (($this->shouldStop)()) {
            throw new BrowserStopped;
        }

        $read = [$this->socket ?? throw BrowserProblem::disconnected()];
        $write = $except = null;

        if (@stream_select($read, $write, $except, 0, 100_000) !== 1) {
            return;
        }

        $chunk = fread($this->socket, 1 << 20);

        if (($chunk === '' || $chunk === false) && feof($this->socket)) {
            $this->close();

            throw BrowserProblem::disconnected();
        }

        $this->buffer .= $chunk;

        while (($frame = $this->nextFrame()) !== null) {
            $this->handle(...$frame);
        }
    }

    /**
     * @return array{int, bool, string}|null jenis, apakah ini potongan terakhir, dan isinya
     */
    private function nextFrame(): ?array
    {
        if (strlen($this->buffer) < 2) {
            return null;
        }

        $size = ord($this->buffer[1]) & 0x7F;
        $start = match ($size) {
            126 => 4,
            127 => 10,
            default => 2,
        };

        if (strlen($this->buffer) < $start) {
            return null;
        }

        $size = match ($start) {
            4 => unpack('n', $this->buffer, 2)[1],
            10 => unpack('J', $this->buffer, 2)[1],
            default => $size,
        };

        if (strlen($this->buffer) < $start + $size) {
            return null;
        }

        $first = ord($this->buffer[0]);
        $body = substr($this->buffer, $start, $size);
        $this->buffer = substr($this->buffer, $start + $size);

        return [$first & 0x0F, ($first & 0x80) !== 0, $body];
    }

    private function handle(int $kind, bool $isLast, string $body): void
    {
        if ($kind === 0x8) {
            $this->close();

            throw BrowserProblem::disconnected();
        }

        if ($kind === 0x9) {
            $this->write(0xA, $body);
        }

        if ($kind > 0x2) {
            return;
        }

        $this->message .= $body;

        if (! $isLast) {
            return;
        }

        $message = json_decode($this->message, true) ?? [];
        $this->message = '';

        if (isset($message['id'])) {
            $this->answers[$message['id']] = $message;
        } elseif (isset($message['method'])) {
            ($this->onEvent)($message['method'], $message['params'] ?? []);
        }
    }

    private function write(int $kind, string $body): void
    {
        $size = strlen($body);
        $mask = random_bytes(4);
        $data = chr(0x80 | $kind).match (true) {
            $size < 126 => chr(0x80 | $size),
            $size < 65_536 => chr(0xFE).pack('n', $size),
            default => chr(0xFF).pack('J', $size),
        }.$mask.($body ^ str_pad('', $size, $mask));

        while ($data !== '') {
            $write = [$this->socket ?? throw BrowserProblem::disconnected()];
            $read = $except = null;
            $sent = @stream_select($read, $write, $except, self::CONNECT_SECONDS) === 1 ? @fwrite($this->socket, $data) : false;

            if ($sent === false || $sent === 0) {
                $this->close();

                throw BrowserProblem::disconnected();
            }

            $data = substr($data, $sent);
        }
    }
}
