<?php

namespace App\Desktop;

use Illuminate\Support\Str;

/**
 * Pintasan keyboard yang ditulis model, misalnya ctrl+s.
 */
final readonly class KeyCombo
{
    private const MODIFIERS = ['ctrl' => '^', 'alt' => '%', 'shift' => '+'];

    private const KEYS = [
        'enter' => '{ENTER}', 'tab' => '{TAB}', 'esc' => '{ESC}', 'delete' => '{DELETE}', 'backspace' => '{BACKSPACE}', 'spasi' => ' ', 'insert' => '{INSERT}',
        'atas' => '{UP}', 'bawah' => '{DOWN}', 'kiri' => '{LEFT}', 'kanan' => '{RIGHT}', 'home' => '{HOME}', 'end' => '{END}', 'pageup' => '{PGUP}', 'pagedown' => '{PGDN}',
    ];

    private const NAMES = [
        'control' => 'ctrl', 'escape' => 'esc', 'del' => 'delete', 'space' => 'spasi', 'return' => 'enter', 'up' => 'atas', 'down' => 'bawah', 'left' => 'kiri', 'right' => 'kanan',
        'pgup' => 'pageup', 'pgdn' => 'pagedown',
    ];

    /**
     * @param  string  $keys  bentuk yang dimengerti SendKeys
     */
    private function __construct(public string $label, public string $keys) {}

    /**
     * @throws InvalidDesktopAction
     */
    public static function from(string $text): self
    {
        $parts = array_map(fn (string $part): string => self::NAMES[$part] ?? $part, preg_split('~\s*\+\s*~', Str::lower(trim($text))) ?: []);
        $key = (string) array_pop($parts);
        $modifiers = array_values(array_unique($parts));

        $keys = match (true) {
            isset(self::KEYS[$key]) => self::KEYS[$key],
            preg_match('~^[a-z0-9]$~', $key) === 1 => $key,
            preg_match('~^f(?:[1-9]|1[0-2])$~', $key) === 1 => '{'.Str::upper($key).'}',
            default => null,
        };

        if ($keys === null || array_diff($modifiers, array_keys(self::MODIFIERS)) !== []) {
            throw new InvalidDesktopAction('Belum dikerjakan. Tulis satu pintasan saja, misalnya ctrl+s, alt+f, enter, atau f5. Tombol Windows tidak didukung.');
        }

        // Alt+Tab, Alt+Esc, Ctrl+Esc, dan Ctrl+Shift+Esc keluar dari aplikasi yang diizinkan.
        if (($key === 'esc' && $modifiers !== []) || (in_array($key, ['tab', 'spasi'], true) && in_array('alt', $modifiers, true))) {
            throw new InvalidDesktopAction('Belum dikerjakan. Pintasan itu berpindah ke luar aplikasi ini.');
        }

        return new self(
            implode('+', array_map(Str::ucfirst(...), [...$modifiers, $key])),
            implode('', array_map(fn (string $modifier): string => self::MODIFIERS[$modifier], $modifiers)).$keys,
        );
    }
}
