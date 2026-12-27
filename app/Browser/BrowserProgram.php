<?php

namespace App\Browser;

use Closure;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\File;

/**
 * Jendela browser milik aplikasi ini, dengan profil yang terpisah dari browser harian pengguna.
 * Jendelanya tetap terbuka sesudah permintaan selesai, jadi sambungannya dicari lagi setiap kali.
 */
class BrowserProgram
{
    private const START_SECONDS = 20;

    private const TAB_DAYS = 7;

    /** Tab percakapan yang paling lama tidak dipakai ditutup, supaya jendelanya tidak penuh. */
    private const MAX_TABS = 6;

    private const TABS = 'browser.tabs';

    /** Chrome didahulukan, karena Edge selalu masuk ke akun Microsoft milik Windows walaupun profilnya baru. */
    private const PROGRAMS = ['Google\\Chrome\\Application\\chrome.exe', 'Microsoft\\Edge\\Application\\msedge.exe'];

    private const EDGE = 'msedge.exe';

    /** Tanpa ini, model bisa membuka email dan OneDrive pengguna di Edge tanpa pengguna pernah login di sana. */
    private const NO_MICROSOFT_ACCOUNT = '--host-resolver-rules=MAP login.live.com ~NOTFOUND, MAP login.microsoftonline.com ~NOTFOUND';

    public function __construct(private readonly BrowserLock $lock, private readonly Repository $cache) {}

    public function isInstalled(): bool
    {
        return $this->command() !== null;
    }

    public function isOpen(): bool
    {
        return $this->port() !== null;
    }

    /** Ada login atau riwayat yang bisa dihapus. */
    public function hasData(): bool
    {
        return is_dir($this->folder()) && ! File::isEmptyDirectory($this->folder());
    }

    /**
     * Tab milik percakapan ini. Kalau sudah ditutup, dibuatkan yang baru.
     *
     * @param  Closure(string): bool  $mayOpen
     * @param  Closure(): bool  $shouldStop
     *
     * @throws BrowserProblem|BrowserStopped
     */
    public function tab(string $conversationId, Closure $mayOpen, Closure $shouldStop): BrowserTab
    {
        $port = $this->lock->during(fn (): int => $this->port() ?? $this->start());
        $known = $this->cache->get($this->tabKey($conversationId));
        $tabs = array_filter($this->ask($port, '/json/list') ?? [], fn (array $tab): bool => $tab['type'] === 'page');
        $tab = array_find($tabs, fn (array $tab): bool => $tab['id'] === $known)
            // Tab kosong yang muncul bersama jendelanya dipakai dulu, supaya tidak ada tab yang tersisa.
            ?? array_find($tabs, fn (array $tab): bool => $tab['url'] === 'about:blank')
            ?? $this->ask($port, '/json/new?about:blank', 'PUT')
            ?? throw BrowserProblem::notStarted();

        return $this->connect($port, $conversationId, $tab['id'], $mayOpen, $shouldStop);
    }

    /**
     * Pindah ke tab yang dibuka oleh halaman di tab sebelumnya.
     *
     * @param  Closure(string): bool  $mayOpen
     * @param  Closure(): bool  $shouldStop
     */
    public function follow(string $conversationId, string $tabId, Closure $mayOpen, Closure $shouldStop): BrowserTab
    {
        return $this->connect($this->port() ?? throw BrowserProblem::disconnected(), $conversationId, $tabId, $mayOpen, $shouldStop);
    }

    /** Percakapan ini punya tab yang masih terbuka. */
    public function hasTab(string $conversationId): bool
    {
        $known = $this->cache->get($this->tabKey($conversationId));
        $port = $known === null ? null : $this->port();

        return $port !== null && array_any($this->ask($port, '/json/list') ?? [], fn (array $tab): bool => $tab['id'] === $known);
    }

    /**
     * Tutup jendelanya, lalu hapus login, cookie, dan riwayatnya.
     *
     * @return bool salah kalau sebagian filenya masih dipakai
     */
    public function forget(): bool
    {
        return (bool) $this->lock->during(function (): bool {
            $this->quit();

            return ! is_dir($this->folder()) || File::deleteDirectory($this->folder());
        });
    }

    public function quit(): void
    {
        $port = $this->port();
        $address = $port === null ? null : ($this->ask($port, '/json/version')['webSocketDebuggerUrl'] ?? null);

        if ($address === null) {
            return;
        }

        try {
            (new DevTools($address))->send('Browser.close');
        } catch (BrowserProblem) {
            // Sudah tertutup lebih dulu.
        }

        for ($deadline = microtime(true) + 5; $this->port() !== null && microtime(true) < $deadline;) {
            usleep(100_000);
        }

        // Prosesnya masih menulis ke profil sebentar sesudah jendelanya hilang.
        usleep(700_000);
    }

    private function connect(int $port, string $conversationId, string $tabId, Closure $mayOpen, Closure $shouldStop): BrowserTab
    {
        $page = new DevTools("ws://127.0.0.1:{$port}/devtools/page/{$tabId}");
        $page->stopWhen($shouldStop);
        $this->cache->put($this->tabKey($conversationId), $tabId, now()->addDays(self::TAB_DAYS));

        // Hanya tab yang dibuka untuk model. Tab yang dibuka pengguna sendiri tidak pernah ditutup.
        $tabs = [$tabId, ...array_diff($this->cache->get(self::TABS, []), [$tabId])];
        array_map(fn (string $old): ?array => $this->ask($port, "/json/close/{$old}"), array_slice($tabs, self::MAX_TABS));
        $this->cache->put(self::TABS, array_slice($tabs, 0, self::MAX_TABS), now()->addDays(self::TAB_DAYS));

        return new BrowserTab($page, $tabId, $mayOpen);
    }

    private function tabKey(string $conversationId): string
    {
        return 'browser.tab.'.$conversationId;
    }

    /** Port milik jendela yang masih terbuka, atau kosong. */
    private function port(): ?int
    {
        // Chromium menulis port acaknya di sini, lalu alamat yang hanya dimiliki jendela itu.
        [$port, $path] = [...@file($this->profile().'\\DevToolsActivePort', FILE_IGNORE_NEW_LINES) ?: [], '', ''];
        $address = ctype_digit($port) ? ($this->ask((int) $port, '/json/version')['webSocketDebuggerUrl'] ?? '') : '';

        // Port yang sama bisa sudah dipakai program lain.
        return $path !== '' && str_ends_with($address, $path) ? (int) $port : null;
    }

    private function start(): int
    {
        $command = $this->command() ?? throw BrowserProblem::notInstalled();
        File::ensureDirectoryExists($this->profile());
        File::delete($this->profile().'\\DevToolsActivePort');

        $process = proc_open([
            $command,
            '--remote-debugging-port=0',
            '--user-data-dir='.$this->profile(),
            '--no-first-run',
            '--no-default-browser-check',
            '--hide-crash-restore-bubble',
            // Ekstensi yang dipasang program lain di PC ini ikut masuk ke profil baru dan bisa membaca halamannya.
            '--disable-extensions',
            // Halamannya tetap bekerja walaupun jendelanya tertutup jendela obrolan.
            '--disable-backgrounding-occluded-windows',
            '--disable-renderer-backgrounding',
            '--disable-background-timer-throttling',
            ...$this->isEdge() ? [self::NO_MICROSOFT_ACCOUNT] : [],
            ...config('chat.browser.arguments'),
            '--new-window',
            'about:blank',
        ], [['file', 'NUL', 'r'], ['file', 'NUL', 'w'], ['file', 'NUL', 'w']], $pipes);

        if ($process === false) {
            throw BrowserProblem::notStarted();
        }

        for ($deadline = microtime(true) + self::START_SECONDS; microtime(true) < $deadline; usleep(100_000)) {
            if (($port = $this->port()) !== null) {
                return $port;
            }
        }

        throw BrowserProblem::notStarted();
    }

    /**
     * @return array<mixed>|null
     */
    private function ask(int $port, string $path, string $method = 'GET'): ?array
    {
        $answer = @file_get_contents("http://127.0.0.1:{$port}{$path}", false, stream_context_create(['http' => ['method' => $method, 'timeout' => 2]]));

        return $answer === false ? null : json_decode($answer, true);
    }

    private function command(): ?string
    {
        $chosen = config('chat.browser.command');

        if ($chosen !== null) {
            return is_file($chosen) ? $chosen : null;
        }

        foreach (self::PROGRAMS as $program) {
            foreach (array_filter([getenv('ProgramFiles(x86)'), getenv('ProgramFiles'), getenv('LOCALAPPDATA')]) as $folder) {
                if (is_file("{$folder}\\{$program}")) {
                    return "{$folder}\\{$program}";
                }
            }
        }

        return null;
    }

    private function isEdge(): bool
    {
        return strtolower(basename((string) $this->command())) === self::EDGE;
    }

    /** Chrome dan Edge tidak bisa memakai profil yang sama. */
    private function profile(): string
    {
        return $this->folder().'\\'.($this->isEdge() ? 'edge' : 'chrome');
    }

    private function folder(): string
    {
        return config('chat.browser.folder') ?? getenv('LOCALAPPDATA').'\\Chatbot\\browser';
    }
}
