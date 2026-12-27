<?php

namespace Tests\Concerns;

use App\Desktop\AppWindow;
use App\Desktop\Desktop;
use App\Desktop\DesktopKind;
use App\Desktop\DesktopProblem;
use App\Desktop\PictureUse;
use App\Desktop\WindowPicture;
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
        $this->desktop = (object) ['done' => [], 'windows' => [], 'installed' => [new AppWindow(self::NOTES, 'Catatan', launch: 'C:\\Catatan.lnk')], 'elements' => [], 'after' => [], 'problem' => null, 'isAvailable' => true, 'opensAs' => null, 'picture' => null, 'pictureUses' => [], 'looks' => []];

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

            public function open(AppWindow $app, ?PictureUse $picture = null): WindowState
            {
                $this->state->pictureUses[] = $picture;
                $this->state->done[] = "buka {$app->name}";
                $this->fail();

                return $this->state(new AppWindow($this->state->opensAs ?? $app->key, $app->name, $app->handle ?? 77, title: "{$app->name} - Tanpa judul"), $picture);
            }

            public function read(AppWindow $window, ?PictureUse $picture = null): WindowState
            {
                $this->state->pictureUses[] = $picture;
                $this->state->done[] = 'baca';
                $this->fail();

                return $this->state($window, $picture);
            }

            public function act(AppWindow $window, DesktopKind $kind, ?array $target = null, array $details = [], ?PictureUse $picture = null): ?WindowState
            {
                $this->state->pictureUses[] = $picture;
                $this->state->looks[] = $details['look'] ?? null;
                $this->state->done[] = $done = implode(' ', array_filter([$kind->value, $target['name'] ?? null, $details['text'] ?? $details['keys'] ?? null, ($details['enter'] ?? false) ? 'enter' : null]));
                $this->fail();

                if (array_key_exists($done, $this->state->after)) {
                    if ($this->state->after[$done] === null) {
                        return null;
                    }

                    if ($this->state->after[$done] instanceof WindowPicture) {
                        $this->state->picture = $this->state->after[$done];
                    } else {
                        $this->state->elements = $this->state->after[$done];
                    }
                }

                return $this->state($window, $picture);
            }

            private function fail(): void
            {
                if ($this->state->problem !== null) {
                    throw DesktopProblem::reported($this->state->problem);
                }
            }

            private function state(AppWindow $window, ?PictureUse $use): WindowState
            {
                $isTaken = $use === PictureUse::Always || ($use === PictureUse::WhenNeeded && $this->state->elements === []);

                return new WindowState($window, $this->state->elements, picture: $isTaken ? $this->state->picture : null);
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

    /**
     * Tangkapan jendela 300x200 yang polos, dengan unsur yang ditentukan tes.
     *
     * @param  array{string, string, int, int, int, int}  ...$items  jenis, tulisan, dan letaknya
     */
    protected function pictureOf(array ...$items): WindowPicture
    {
        $image = imagecreatetruecolor(300, 200);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 250, 250, 250));
        ob_start();
        imagepng($image);

        return new WindowPicture((string) ob_get_clean(), array_map(fn (array $item): array => [...array_combine(['kind', 'text', 'x', 'y', 'w', 'h'], $item), 'look' => base64_encode(implode('', $item))], $items));
    }
}
