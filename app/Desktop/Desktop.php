<?php

namespace App\Desktop;

use App\Pc\PowerShell;
use App\Pc\PowerShellFailed;
use Illuminate\Support\Str;

/**
 * Jendela aplikasi di PC pengguna, lewat fitur aksesibilitas bawaan Windows (UI Automation).
 */
class Desktop
{
    private const SECONDS = 60;

    public function __construct(private readonly PowerShell $powerShell, private readonly DesktopLock $lock) {}

    public function isAvailable(): bool
    {
        return PHP_OS_FAMILY === 'Windows' && (bool) config('chat.desktop.enabled');
    }

    /**
     * @return array{windows: list<AppWindow>, installed: list<AppWindow>}
     *
     * @throws DesktopProblem
     */
    public function list(): array
    {
        $found = $this->call(['do' => 'list']);
        $installed = array_map(fn (array $app): AppWindow => new AppWindow(self::keyOf($app), (string) $app['name'], launch: (string) $app['id'], file: self::fileOf($app)), $found['installed'] ?? []);
        $names = [];

        foreach ($installed as $app) {
            // Satu program bisa punya beberapa pintasan. Yang pertama dipakai.
            $names[$app->key] ??= $app->name;
        }

        return [
            'windows' => array_map(fn (array $window): AppWindow => self::window($window, $window['key'] === '' ? null : $names[$window['key']] ?? null), $found['windows'] ?? []),
            'installed' => $installed,
        ];
    }

    /**
     * Buka aplikasinya, atau baca jendelanya kalau sudah terbuka.
     *
     * @param  ?PictureUse  $picture  kapan jendelanya ditangkap. Kosong kalau tidak boleh atau tidak dibutuhkan
     *
     * @throws DesktopProblem
     */
    public function open(AppWindow $app, ?PictureUse $picture = null): WindowState
    {
        $known = $app->handle === null ? array_map(fn (AppWindow $window): ?int => $window->handle, $this->list()['windows']) : [];
        $result = $this->call(['do' => 'open', 'key' => $app->key, 'handle' => $app->handle, 'id' => $app->launch, 'known' => $known, 'picture' => $picture?->value]);

        if (($result['problem'] ?? null) === 'unopened' && isset($result['found'])) {
            // Sebagian aplikasi dibuka oleh program pembuka dengan nama file lain.
            $app = $this->related($app, self::window($result['found'], null));
            $result = $this->call(['do' => 'read', 'key' => $app->key, 'handle' => $app->handle, 'picture' => $picture?->value]);
        }

        return $this->state($app, $result) ?? throw DesktopProblem::reported('closed');
    }

    /**
     * @throws DesktopProblem
     */
    public function read(AppWindow $window, ?PictureUse $picture = null): WindowState
    {
        return $this->state($window, $this->call(['do' => 'read', 'key' => $window->key, 'handle' => $window->handle, 'picture' => $picture?->value])) ?? throw DesktopProblem::reported('closed');
    }

    /**
     * @param  ?array{id: string, type: string, name: string, spot?: array{x: int, y: int, w: int, h: int}}  $target
     * @param  array{text?: string, enter?: bool, keys?: string, look?: string}  $details
     * @return ?WindowState kosong kalau jendelanya tertutup sesudahnya
     *
     * @throws DesktopProblem
     */
    public function act(AppWindow $window, DesktopKind $kind, ?array $target = null, array $details = [], ?PictureUse $picture = null): ?WindowState
    {
        return $this->state($window, $this->call([...$target ?? [], ...$details, 'do' => $kind->value, 'key' => $window->key, 'handle' => $window->handle, 'picture' => $picture?->value]));
    }

    /**
     * @param  array<string, mixed>  $request
     * @return array<string, mixed>
     *
     * @throws DesktopProblem
     */
    private function call(array $request): array
    {
        try {
            return $this->lock->during(fn (): array => $this->powerShell->run('use-app', $request, self::SECONDS, isMultithreaded: true));
        } catch (PowerShellFailed $exception) {
            throw new DesktopProblem($exception->getMessage(), previous: $exception);
        }
    }

    /**
     * @param  array<string, mixed>  $result
     *
     * @throws DesktopProblem
     */
    private function state(AppWindow $window, array $result): ?WindowState
    {
        if (($result['problem'] ?? null) === 'option') {
            $options = array_filter((array) ($result['options'] ?? []));

            throw new DesktopProblem('Pilihan itu tidak ada. '.($options === [] ? 'Klik dulu daftarnya, lalu klik pilihannya.' : 'Pilihannya: '.implode(', ', $options).'.'));
        }

        if (isset($result['problem'])) {
            throw DesktopProblem::reported((string) $result['problem']);
        }

        return ($result['isClosed'] ?? false) ? null : new WindowState(
            new AppWindow($window->key, $window->name, (int) $result['handle'], $window->launch, (string) ($result['title'] ?? ''), $window->file),
            $result['elements'] ?? [],
            (bool) ($result['isCut'] ?? false),
            isset($result['picture']) ? WindowPicture::from($result['picture']) : null,
        );
    }

    /**
     * @throws DesktopProblem
     */
    private function related(AppWindow $app, AppWindow $found): AppWindow
    {
        if (! str_contains(Str::lower("{$found->name} {$found->title}"), Str::lower($app->name)) || AppGuard::refusal($found) !== null) {
            throw DesktopProblem::reported('unopened');
        }

        return new AppWindow($found->key, $app->name, $found->handle, $app->launch, $found->title, $found->file);
    }

    /**
     * @param  array<string, mixed>  $window
     */
    private static function window(array $window, ?string $name): AppWindow
    {
        return new AppWindow(
            (string) $window['key'],
            $name ?? ((string) ($window['name'] ?? '') ?: Str::beforeLast((string) $window['file'], '.')),
            (int) $window['handle'],
            title: (string) $window['title'],
            file: (string) $window['file'],
            // Program yang tidak bisa dikenali dianggap tidak boleh.
            isElevated: (bool) $window['elevated'] || $window['key'] === '',
        );
    }

    /**
     * Pengenal aplikasi dari menu Start, sama dengan yang dilaporkan untuk jendelanya. Kosong untuk pintasan ke dokumen atau web.
     *
     * @param  array<string, mixed>  $app
     */
    private static function keyOf(array $app): string
    {
        return preg_match('~^([\w.-]+_[a-z0-9]{13})!~i', (string) $app['id'], $package) === 1 ? Str::lower($package[1]) : self::fileOf($app);
    }

    /**
     * @param  array<string, mixed>  $app
     */
    private static function fileOf(array $app): string
    {
        $path = Str::lower((string) (($app['target'] ?? '') ?: $app['id']));

        return str_ends_with($path, '.exe') ? basename(str_replace('\\', '/', $path)) : '';
    }
}
