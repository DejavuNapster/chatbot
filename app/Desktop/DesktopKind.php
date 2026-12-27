<?php

namespace App\Desktop;

/**
 * Yang bisa dilakukan model di jendela aplikasi. Selain membuka, nilainya sama dengan isian aksi di alat pakai_aplikasi.
 */
enum DesktopKind: string
{
    case Open = 'buka';
    case Click = 'klik';
    case Type = 'ketik';
    case Choose = 'pilih';
    case Scroll = 'gulir';
    case Shortcut = 'pintasan';

    /**
     * @return list<string>
     */
    public static function inWindow(): array
    {
        return array_values(array_diff(array_column(self::cases(), 'value'), [self::Open->value]));
    }

    public function needsElement(): bool
    {
        return in_array($this, [self::Click, self::Type, self::Choose], true);
    }

    public function needsText(): bool
    {
        return in_array($this, [self::Type, self::Choose, self::Shortcut], true);
    }
}
