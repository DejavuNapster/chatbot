<?php

namespace App\Desktop;

use Illuminate\Support\Str;

/**
 * Mencari aplikasi yang disebut model di antara jendela yang terbuka dan isi menu Start.
 * Daftarnya sendiri tidak pernah dikirim ke model, karena judul jendela bisa memuat hal pribadi.
 */
class AppCatalog
{
    /** Nama Indonesia dan Inggris untuk aplikasi yang umum. Yang terpasang mengikuti bahasa Windows. */
    private const ALIASES = [
        ['kalkulator', 'calculator'], ['pengaturan', 'setelan', 'settings', 'windows settings', 'pengaturan windows'], ['jam', 'clock', 'alarms & clock'], ['kalender', 'calendar'], ['foto', 'photos'],
        ['kamera', 'camera'], ['cuaca', 'weather'], ['catatan tempel', 'sticky notes'], ['peta', 'maps'], ['perekam suara', 'sound recorder', 'voice recorder'], ['media player', 'pemutar media'],
        ['snipping tool', 'alat pemotong'], ['excel', 'microsoft excel'], ['word', 'microsoft word'], ['powerpoint', 'microsoft powerpoint'],
    ];

    private const MAX_NAMED = 8;

    public function __construct(private readonly Desktop $desktop) {}

    /**
     * @throws InvalidDesktopAction|DesktopProblem
     */
    public function find(string $wanted): AppWindow
    {
        $wanted = Str::lower(Str::squish((string) preg_replace('~\.exe$~i', '', trim($wanted))));

        if ($wanted === '') {
            throw new InvalidDesktopAction('Belum dikerjakan. Isi nama aplikasinya, misalnya Kalkulator.');
        }

        ['windows' => $windows, 'installed' => $installed] = $this->desktop->list();
        $names = [$wanted, ...array_find(self::ALIASES, fn (array $aliases): bool => in_array($wanted, $aliases, true)) ?? []];

        // Nama dokumen yang disebut menentukan jendela yang mana.
        $byTitle = mb_strlen($wanted) < 4 ? [] : array_values(array_filter($windows, fn (AppWindow $window): bool => str_contains(Str::lower($window->title), $wanted)));
        $matches = $this->named($names, [...$installed, ...$windows]) ?: $byTitle;

        if ($matches === []) {
            throw new InvalidDesktopAction("Aplikasi \"{$wanted}\" tidak ditemukan di PC ini. Tanyakan nama aplikasinya ke pengguna, jangan menebak.");
        }

        $apps = collect($matches)->filter(fn (AppWindow $app): bool => $app->key !== '')->unique('key')->values();

        if ($apps->isEmpty()) {
            throw new InvalidDesktopAction('Itu pintasan ke dokumen atau alamat web, bukan aplikasi, jadi tidak bisa dibuka dengan alat ini.');
        }

        if ($apps->count() > 1) {
            throw new InvalidDesktopAction('Ada beberapa aplikasi yang cocok: '.$apps->take(self::MAX_NAMED)->map(fn (AppWindow $app): string => $app->name)->implode(', ').'. Panggil lagi dengan nama lengkapnya.');
        }

        $app = $apps->first();
        $open = array_find([...$byTitle, ...$windows], fn (AppWindow $window): bool => $window->key === $app->key);

        return $open === null ? $app : new AppWindow($open->key, $app->name, $open->handle, $app->launch, $open->title, $open->file, $open->isElevated);
    }

    /**
     * Yang namanya paling tepat: sama persis, lalu diawali, lalu memuat kata itu.
     *
     * @param  list<string>  $names
     * @param  list<AppWindow>  $apps
     * @return list<AppWindow>
     */
    private function named(array $names, array $apps): array
    {
        $fits = [
            fn (string $app, string $name): bool => $app === $name,
            fn (string $app, string $name): bool => str_starts_with($app, "{$name} "),
            fn (string $app, string $name): bool => preg_match('~(?<!\w)'.preg_quote($name, '~').'(?!\w)~u', $app) === 1,
        ];

        foreach ($fits as $fit) {
            $found = array_values(array_filter($apps, fn (AppWindow $app): bool => array_any($names, fn (string $name): bool => $fit(Str::lower($app->name), $name))));

            if ($found !== []) {
                return $found;
            }
        }

        return [];
    }
}
