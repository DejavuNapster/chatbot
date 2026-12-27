<?php

namespace App\Browser;

/**
 * Yang bisa dilakukan model di browser. Selain membuka situs, nilainya sama dengan isian aksi di alat pakai_halaman.
 */
enum ActionKind: string
{
    case Open = 'buka';
    case Click = 'klik';
    case Type = 'ketik';
    case Choose = 'pilih';
    case Scroll = 'gulir';
    case Back = 'kembali';

    /**
     * @return list<string>
     */
    public static function onPage(): array
    {
        return array_values(array_diff(array_column(self::cases(), 'value'), [self::Open->value]));
    }

    public function needsElement(): bool
    {
        return in_array($this, [self::Click, self::Type, self::Choose], true);
    }

    public function needsText(): bool
    {
        return $this === self::Type || $this === self::Choose;
    }
}
