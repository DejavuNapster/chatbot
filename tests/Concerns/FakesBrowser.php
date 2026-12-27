<?php

namespace Tests\Concerns;

use App\Browser\BrowserProgram;
use App\Browser\BrowserTab;
use App\Browser\PageElement;
use App\Browser\PageView;
use Closure;

/**
 * Browser tiruan. Halamannya ditentukan tes, dan setiap tindakan dicatat.
 */
trait FakesBrowser
{
    protected object $browser;

    protected function setUpFakesBrowser(): void
    {
        $this->browser = (object) ['done' => [], 'url' => 'about:blank', 'pages' => [], 'elements' => [], 'after' => [], 'previous' => null, 'opened' => null, 'closed' => [], 'isInstalled' => true, 'hasTab' => false, 'forgotten' => false];

        $this->app->instance(BrowserProgram::class, new class($this->browser) extends BrowserProgram
        {
            public function __construct(private readonly object $state) {}

            public function isInstalled(): bool
            {
                return $this->state->isInstalled;
            }

            public function hasData(): bool
            {
                return $this->state->url !== 'about:blank';
            }

            public function hasTab(string $conversationId): bool
            {
                return $this->state->hasTab;
            }

            public function tab(string $conversationId, Closure $mayOpen, Closure $shouldStop): BrowserTab
            {
                $this->state->hasTab = true;

                return new FakeBrowserTab($this->state, $mayOpen);
            }

            public function follow(string $conversationId, string $tabId, Closure $mayOpen, Closure $shouldStop): BrowserTab
            {
                $this->state->url = $this->state->opened['url'];
                $this->state->opened = null;

                return new FakeBrowserTab($this->state, $mayOpen);
            }

            public function forget(): bool
            {
                return $this->state->forgotten = true;
            }
        });
    }

    /**
     * @param  list<string>  $lines
     */
    protected function page(string $url, array $lines): void
    {
        $this->browser->pages[$url] = $lines;
    }

    protected function element(int $number, string $kind, string $label, mixed ...$details): void
    {
        $this->browser->elements[$number] = fn (string $url): PageElement => new PageElement($number, $url, 'Judul', $kind, $label, ...$details);
    }
}

class FakeBrowserTab extends BrowserTab
{
    private ?string $held = null;

    public function __construct(private readonly object $state, private Closure $mayGo) {}

    public function trust(Closure $mayOpen): void
    {
        $this->mayGo = $mayOpen;
        $this->state->done[] = 'dipercaya';
    }

    public function show(): void
    {
        $this->state->done[] = 'tampilkan';
    }

    public function open(string $url): void
    {
        $this->state->done[] = "buka {$url}";
        $this->go($url);
    }

    public function url(): string
    {
        return $this->state->url;
    }

    public function read(): PageView
    {
        return new PageView($this->state->url, 'Judul', $this->state->pages[$this->state->url] ?? []);
    }

    public function find(int $number): PageElement
    {
        return ($this->state->elements[$number])($this->state->url);
    }

    public function click(int $number): void
    {
        $this->act("klik {$number}");
    }

    public function type(int $number, string $text): void
    {
        $this->act("ketik {$number} {$text}");
    }

    public function pressEnter(int $number): void
    {
        $this->act("enter {$number}");
    }

    public function choose(int $number, string $option): bool
    {
        $this->act("pilih {$number} {$option}");

        return $option !== 'tidak ada';
    }

    public function scroll(): void
    {
        $this->act('gulir');
    }

    public function previousUrl(): ?string
    {
        return $this->state->previous;
    }

    public function back(): void
    {
        $this->act('kembali');
    }

    public function blocked(): ?string
    {
        return $this->held;
    }

    public function dialog(): ?string
    {
        return null;
    }

    public function opened(): ?array
    {
        return $this->state->opened;
    }

    public function closeTab(string $id): void
    {
        $this->state->closed[] = $id;
        $this->state->opened = null;
    }

    public function close(): void {}

    private function act(string $action): void
    {
        $this->state->done[] = $action;

        if (isset($this->state->after[$action])) {
            $this->go($this->state->after[$action]);
        }
    }

    private function go(string $url): void
    {
        if (($this->mayGo)($url)) {
            $this->state->url = $url;
        } else {
            $this->held = $url;
        }
    }
}
