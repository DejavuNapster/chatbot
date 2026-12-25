<?php

namespace App\Models;

use App\Pc\PcAccess;
use Illuminate\Database\Eloquent\Model;

/**
 * Pengaturan tunggal yang tidak punya tabel sendiri.
 *
 * @property string $key
 * @property string $value
 */
class Setting extends Model
{
    private const PC_ACCESS = 'pc_access';

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = ['key', 'value'];

    public static function pcAccess(): PcAccess
    {
        return PcAccess::tryFrom((string) self::query()->find(self::PC_ACCESS)?->value) ?? PcAccess::Local;
    }

    public static function setPcAccess(PcAccess $access): void
    {
        self::query()->updateOrCreate(['key' => self::PC_ACCESS], ['value' => $access->value]);
    }
}
