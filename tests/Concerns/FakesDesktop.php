<?php

namespace Tests\Concerns;

use App\Desktop\AppWindow;
use App\Desktop\Desktop;
use App\Desktop\DesktopKind;
use App\Desktop\DesktopProblem;
use App\Desktop\WindowState;

/**
 * Aplikasi tiruan. Isi jendelanya ditentukan tes, dan setiap tindakan dicatat.
 */
trait FakesDesktop
{
    protected const NOTES = 'catatan.exe';

    protected object $desktop;

    protected function setUpFakesDesktop(): void
    {
        $this->desktop = (object) ['done' => [], 'windows' => [], 'installed' => [new AppWindow(self::NOTES, 'Catatan', launch: 'C:\\Catatan.lnk')], 'elements' => [], 'after' => [], 'problem' => null, 'isAvailable' => true, 'opensAs' => null];

        $this->app->instance(Desktop::class, new class($this->desktop) extends Desktop
        {
            public function __construct(private readonly object $state) {}

            public function isAvailable(): bool
            {
                return $this->state->isAvailable;
            }

            public function list(): array
            {
                return ['windows' => $this->state->windows, 'installed' => $this->state->installed];
            }

            public function open(AppWindow $app): WindowState
            {
                $this->state->done[] = "buka {$app->name}";
                $this->fail();

                return $this->state(new AppWindow($this->state->opensAs ?? $app->key, $app->name, $app->handle ?? 77, title: "{$app->name} - Tanpa judul"));
            }

            public function read(AppWindow $window): WindowState
            {
                $this->state->done[] = 'baca';
                $this->fail();

                return $this->state($window);
            }

            public function act(AppWindow $window, DesktopKind $kind, ?array $target = null, array $details = []): ?WindowState
            {
                $this->state->done[] = $done = implode(' ', array_filter([$kind->value, $target['name'] ?? null, $details['text'] ?? $details['keys'] ?? null, ($details['enter'] ?? false) ? 'enter' : null]));
                $this->fail();

                if (array_key_exists($done, $this->state->after)) {
                    if ($this->state->after[$done] === null) {
                        return null;
                    }

                    $this->state->elements = $this->state->after[$done];
                }

                return $this->state($window);
            }

            private function fail(): void
            {
                if ($this->state->problem !== null) {
                    throw DesktopProblem::reported($this->state->problem);
                }
            }

            private function state(AppWindow $window): WindowState
            {
                return new WindowState($window, $this->state->elements);
            }
        });
    }

    /**
     * @return array<string, mixed> elemen seperti yang dilaporkan skrip
     */
    protected function part(string $type, string $name, string $id = '', mixed ...$details): array
    {
        return ['id' => $id === '' ? $name : $id, 'type' => $type, 'name' => $name, 'key' => '', 'level' => 1, 'inside' => '', 'isPassword' => false, 'isEnabled' => true, 'isReadOnly' => false, 'isClickable' => false, 'value' => null, 'state' => null, ...$details];
    }
}
