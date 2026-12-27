<?php

namespace App\Browser;

use Closure;

/**
 * Satu tab yang dipakai model. Perpindahan halaman diperiksa sebelum permintaannya terkirim.
 */
class BrowserTab
{
    /** Dunia skrip yang terpisah, jadi halamannya tidak bisa mengubah hasil pemeriksaan. */
    private const WORLD = 'chatbot';

    private const LOAD_SECONDS = 20;

    private const MAX_PRIVATE_CHECKS = 80;

    private bool $isLoading = false;

    /** Alamat terakhir yang ditahan karena situsnya belum diizinkan. */
    private ?string $blocked = null;

    /** Isi kotak dialog terakhir dari halaman, dan apa yang dipilih. */
    private ?string $dialog = null;

    private bool $accepts = false;

    private bool $hasOpened = false;

    /** @var list<string> tab yang sudah ada sebelum tindakan terakhir */
    private array $tabsBefore = [];

    private readonly string $frame;

    /**
     * @param  Closure(string): bool  $mayOpen  benar kalau halaman ini boleh dibuka
     */
    public function __construct(private readonly DevTools $page, public readonly string $id, private Closure $mayOpen)
    {
        $page->onEvent($this->handle(...));
        $this->frame = $page->call('Page.getFrameTree')['frameTree']['frame']['id'];
        $page->call('Page.enable');
        $page->call('Fetch.enable', ['patterns' => [['urlPattern' => '*', 'resourceType' => 'Document', 'requestStage' => 'Request']]]);
        $page->call('Browser.setDownloadBehavior', ['behavior' => 'deny']);
    }

    /**
     * Untuk tindakan yang baru disetujui pengguna: tujuannya sudah tampil di kartunya, dan dialog dari halamannya diterima.
     *
     * @param  Closure(string): bool  $mayOpen
     */
    public function trust(Closure $mayOpen): void
    {
        $this->mayOpen = $mayOpen;
        $this->accepts = true;
    }

    /**
     * @throws BrowserProblem|BrowserStopped
     */
    public function open(string $url): void
    {
        $this->forgetEvents();

        try {
            $answer = $this->attempt(fn (): array => $this->page->call('Page.navigate', ['url' => $url], self::LOAD_SECONDS));
        } catch (BrowserProblem) {
            // Situs yang lambat dibaca sejauh yang sudah tampil. Kalau jendelanya tertutup, ini juga gagal.
            $this->attempt(fn (): array => $this->page->call('Page.stopLoading'));
            $answer = [];
        }

        if (($answer['errorText'] ?? '') !== '' && $this->blocked === null) {
            throw new BrowserProblem("Halamannya tidak bisa dibuka ({$answer['errorText']}). Periksa alamatnya.");
        }

        $this->settle();
    }

    public function show(): void
    {
        $this->attempt(fn (): array => $this->page->call('Page.bringToFront'));
    }

    /** Alamat halaman yang sedang terbuka, menurut browser. */
    public function url(): string
    {
        $frame = $this->attempt(fn (): array => $this->page->call('Page.getFrameTree'))['frameTree']['frame'];

        return ($frame['unreachableUrl'] ?? $frame['url']).($frame['urlFragment'] ?? '');
    }

    /**
     * @throws BrowserProblem|BrowserStopped
     */
    public function read(): PageView
    {
        $url = $this->url();
        $nodes = $this->attempt(fn (): array => $this->page->call('Accessibility.getFullAXTree', [], self::LOAD_SECONDS))['nodes'] ?? [];
        $checks = 0;

        return new PageView($url, (string) ($nodes[0]['name']['value'] ?? ''), PageText::lines($nodes, function (int $number) use (&$checks): bool {
            // Kolom yang tidak sempat diperiksa dianggap rahasia.
            return ++$checks > self::MAX_PRIVATE_CHECKS || $this->isPrivate($number);
        }));
    }

    /**
     * @throws BrowserProblem|BrowserStopped
     */
    public function find(int $number): PageElement
    {
        $details = $this->describe($number);

        return new PageElement(
            $number, $details['url'], $details['title'], $details['kind'], $details['label'], $details['target'],
            $details['isPrivate'], $details['isSearch'], $details['hasForm'], $details['isDisabled'], $details['fields'],
        );
    }

    public function click(int $number): void
    {
        $this->forgetEvents();
        $this->tabsBefore = array_column($this->tabs(), 'targetId');
        $this->run($number, 'reveal');
        $details = $this->describe($number);

        if ($details['isReachable']) {
            $point = ['x' => $details['x'], 'y' => $details['y'], 'button' => 'left', 'clickCount' => 1];
            $this->page->send('Input.dispatchMouseEvent', [...$point, 'type' => 'mouseMoved', 'button' => 'none']);
            $this->page->send('Input.dispatchMouseEvent', [...$point, 'type' => 'mousePressed']);
            $this->page->send('Input.dispatchMouseEvent', [...$point, 'type' => 'mouseReleased']);
        } else {
            $this->run($number, 'press', waits: false);
        }

        $this->settle();
    }

    /** Ganti isi kolomnya. Di kotak tulis bebas, teksnya ditambahkan di akhir. */
    public function type(int $number, string $text): void
    {
        $this->forgetEvents();

        // Kolom tanggal dan warna tidak menerima ketikan biasa.
        if ($this->run($number, 'fill', [$text]) !== true) {
            $this->page->call('Input.insertText', ['text' => $text]);
        }

        $this->settle();
    }

    public function pressEnter(int $number): void
    {
        $this->forgetEvents();
        $this->attempt(fn (): array => $this->page->call('DOM.focus', ['backendNodeId' => $number]));
        $key = ['key' => 'Enter', 'code' => 'Enter', 'windowsVirtualKeyCode' => 13];
        $this->page->send('Input.dispatchKeyEvent', ['type' => 'keyDown', 'text' => "\r", ...$key]);
        $this->page->send('Input.dispatchKeyEvent', ['type' => 'keyUp', ...$key]);
        $this->settle();
    }

    /**
     * @return bool salah kalau tidak ada opsi dengan nama itu
     */
    public function choose(int $number, string $option): bool
    {
        $this->forgetEvents();
        $isChosen = $this->run($number, 'choose', [$option]) === true;
        $this->settle();

        return $isChosen;
    }

    public function scroll(): void
    {
        $this->forgetEvents();
        $size = $this->attempt(fn (): array => $this->page->call('Page.getLayoutMetrics'))['cssLayoutViewport'];
        $this->page->send('Input.dispatchMouseEvent', ['type' => 'mouseWheel', 'x' => $size['clientWidth'] / 2, 'y' => $size['clientHeight'] / 2, 'deltaX' => 0, 'deltaY' => $size['clientHeight'] * 0.9]);
        $this->settle();
    }

    /** Alamat halaman sebelumnya, atau kosong kalau tidak ada. */
    public function previousUrl(): ?string
    {
        return $this->previousEntry()['url'] ?? null;
    }

    public function back(): void
    {
        $this->forgetEvents();

        if ($entry = $this->previousEntry()) {
            $this->attempt(fn (): array => $this->page->call('Page.navigateToHistoryEntry', ['entryId' => $entry['id']]));
        }

        $this->settle();
    }

    /** Alamat yang ditahan sejak tindakan terakhir. */
    public function blocked(): ?string
    {
        return $this->blocked;
    }

    public function dialog(): ?string
    {
        return $this->dialog;
    }

    /**
     * Tab baru yang dibuka halaman ini lewat klik terakhir. Tautan ke tab baru tidak menyebutkan asalnya, jadi dibandingkan.
     *
     * @return ?array{id: string, url: string}
     */
    public function opened(): ?array
    {
        $tab = $this->hasOpened ? array_find($this->tabs(), fn (array $tab): bool => ! in_array($tab['targetId'], $this->tabsBefore, true)) : null;

        return $tab === null ? null : ['id' => $tab['targetId'], 'url' => $tab['url']];
    }

    public function closeTab(string $id): void
    {
        $this->attempt(fn (): array => $this->page->call('Target.closeTarget', ['targetId' => $id]));
    }

    public function close(): void
    {
        $this->page->close();
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function handle(string $name, array $event): void
    {
        if ($name === 'Fetch.requestPaused') {
            $url = $event['request']['url'];

            if ($event['frameId'] === $this->frame && ! ($this->mayOpen)($url)) {
                $this->blocked = $url;
                $this->page->send('Fetch.failRequest', ['requestId' => $event['requestId'], 'errorReason' => 'Aborted']);
            } else {
                $this->page->send('Fetch.continueRequest', ['requestId' => $event['requestId']]);
            }
        } elseif ($name === 'Page.javascriptDialogOpening') {
            $isAccepted = $event['type'] !== 'prompt' && ($this->accepts || in_array($event['type'], ['alert', 'beforeunload'], true));
            $this->dialog = $event['type'] === 'beforeunload' ? $this->dialog : "\"{$event['message']}\" ".($isAccepted ? '(ditutup dengan OK)' : '(dibatalkan)');
            $this->page->send('Page.handleJavaScriptDialog', ['accept' => $isAccepted]);
        } elseif ($name === 'Page.windowOpen') {
            $this->hasOpened = true;
        } elseif (in_array($name, ['Page.frameStartedLoading', 'Page.frameStoppedLoading'], true) && $event['frameId'] === $this->frame) {
            $this->isLoading = $name === 'Page.frameStartedLoading';
        }
    }

    private function forgetEvents(): void
    {
        $this->blocked = null;
        $this->dialog = null;
        $this->hasOpened = false;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function tabs(): array
    {
        $targets = $this->attempt(fn (): array => $this->page->call('Target.getTargets'))['targetInfos'] ?? [];

        return array_values(array_filter($targets, fn (array $target): bool => $target['type'] === 'page'));
    }

    /** Tunggu sampai halamannya selesai dimuat dan tenang. Halaman yang tidak pernah selesai dibaca sejauh yang tampil. */
    private function settle(): void
    {
        $deadline = microtime(true) + self::LOAD_SECONDS;
        $this->page->wait(0.25);

        while (microtime(true) < $deadline) {
            try {
                $state = $this->page->call('Runtime.evaluate', ['expression' => self::script('wait'), 'awaitPromise' => true, 'returnByValue' => true], 5)['result']['value'] ?? null;
            } catch (DevToolsRefused|BrowserProblem) {
                // Halamannya berganti selagi ditunggu, atau sedang sibuk. Kalau jendelanya tertutup, menunggu lagi juga gagal.
                $state = null;
                $this->page->wait(0.2);
            }

            if ($state !== null && ! $this->isLoading) {
                return;
            }
        }
    }

    private function isPrivate(int $number): bool
    {
        try {
            return $this->describe($number)['isPrivate'];
        } catch (BrowserProblem) {
            return true;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function describe(int $number): array
    {
        return $this->run($number, 'describe') ?? throw BrowserProblem::gone();
    }

    /**
     * Jalankan salah satu skrip di folder scripts untuk elemen bernomor ini, di dunia yang terpisah dari halamannya.
     *
     * @param  list<mixed>  $arguments
     */
    private function run(int $number, string $script, array $arguments = [], bool $waits = true): mixed
    {
        try {
            $world = $this->page->call('Page.createIsolatedWorld', ['frameId' => $this->frame, 'worldName' => self::WORLD])['executionContextId'];
            $object = $this->page->call('DOM.resolveNode', ['backendNodeId' => $number, 'executionContextId' => $world])['object']['objectId'] ?? throw BrowserProblem::gone();
        } catch (DevToolsRefused) {
            throw BrowserProblem::gone();
        }

        $call = [
            'functionDeclaration' => self::script($script), 'objectId' => $object, 'returnByValue' => true, 'userGesture' => true,
            'arguments' => array_map(fn (mixed $value): array => ['value' => $value], $arguments),
        ];

        if (! $waits) {
            $this->page->send('Runtime.callFunctionOn', $call);

            return null;
        }

        $answer = $this->attempt(fn (): array => $this->page->call('Runtime.callFunctionOn', $call));

        return isset($answer['exceptionDetails']) ? throw BrowserProblem::gone() : ($answer['result']['value'] ?? null);
    }

    private static function script(string $name): string
    {
        return (string) file_get_contents(__DIR__."/scripts/{$name}.js");
    }

    /**
     * @return ?array{id: int, url: string}
     */
    private function previousEntry(): ?array
    {
        ['currentIndex' => $current, 'entries' => $entries] = $this->attempt(fn (): array => $this->page->call('Page.getNavigationHistory'));

        return $entries[$current - 1] ?? null;
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    private function attempt(Closure $work): mixed
    {
        try {
            return $work();
        } catch (DevToolsRefused $exception) {
            throw str_contains($exception->getMessage(), 'node') ? BrowserProblem::gone() : BrowserProblem::notAnswering();
        }
    }
}
