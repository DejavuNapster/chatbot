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

    private const COMMAND_ACCESS = 'command_access';

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = ['key', 'value'];

    public static function pcAccess(): PcAccess
    {
        return self::access(self::PC_ACCESS) ?? PcAccess::Local;
    }

    public static function setPcAccess(PcAccess $access): void
    {
        self::query()->updateOrCreate(['key' => self::PC_ACCESS], ['value' => $access->value]);
    }

    /** Model mana yang boleh mengajukan perintah PowerShell. Mati sampai pengguna menyalakannya. */
    public static function commandAccess(): PcAccess
    {
        return self::access(self::COMMAND_ACCESS) ?? PcAccess::Off;
    }

    public static function setCommandAccess(PcAccess $access): void
    {
        self::query()->updateOrCreate(['key' => self::COMMAND_ACCESS], ['value' => $access->value]);
    }

    private static function access(string $key): ?PcAccess
    {
        return PcAccess::tryFrom((string) self::query()->find($key)?->value);
    }
}
