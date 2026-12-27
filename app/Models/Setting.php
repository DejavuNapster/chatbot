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

    private const BROWSER_ACCESS = 'browser_access';

    private const DESKTOP_ACCESS = 'desktop_access';

    private const DESKTOP_PICTURES = 'desktop_pictures';

    private const CHECKED_ANTIGRAVITY = 'checked_antigravity';

    private const ACCOUNT_CREATED = 'account_created';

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

    /** Model mana yang boleh memakai browser. Menyala sejak awal, karena setiap situs tetap ditanyakan. */
    public static function browserAccess(): PcAccess
    {
        return self::access(self::BROWSER_ACCESS) ?? PcAccess::All;
    }

    public static function setBrowserAccess(PcAccess $access): void
    {
        self::query()->updateOrCreate(['key' => self::BROWSER_ACCESS], ['value' => $access->value]);
    }

    /** Model mana yang boleh memakai aplikasi lain di PC ini. Menyala sejak awal, karena setiap aplikasi tetap ditanyakan. */
    public static function desktopAccess(): PcAccess
    {
        return self::access(self::DESKTOP_ACCESS) ?? PcAccess::All;
    }

    public static function setDesktopAccess(PcAccess $access): void
    {
        self::query()->updateOrCreate(['key' => self::DESKTOP_ACCESS], ['value' => $access->value]);
    }

    /** Jendela yang isinya tidak bisa dibaca sebagai teks boleh ditangkap sebagai gambar. Menyala sejak awal, karena setiap aplikasi tetap ditanyakan. */
    public static function usesPictures(): bool
    {
        return self::query()->find(self::DESKTOP_PICTURES)?->value !== '0';
    }

    public static function setUsesPictures(bool $isOn): void
    {
        self::query()->updateOrCreate(['key' => self::DESKTOP_PICTURES], ['value' => $isOn ? '1' : '0']);
    }

    /** Versi Antigravity yang terakhir terbukti hanya memakai alat dan petunjuk aplikasi ini. */
    public static function checkedAntigravity(): ?string
    {
        return self::query()->find(self::CHECKED_ANTIGRAVITY)?->value;
    }

    public static function setCheckedAntigravity(string $version): void
    {
        self::query()->updateOrCreate(['key' => self::CHECKED_ANTIGRAVITY], ['value' => $version]);
    }

    /** Benar kalau pemilik aplikasi sudah membuat nama dan kata sandinya. */
    public static function hasAccount(): bool
    {
        return self::query()->whereKey(self::ACCOUNT_CREATED)->exists();
    }

    public static function markAccountCreated(): void
    {
        self::query()->updateOrCreate(['key' => self::ACCOUNT_CREATED], ['value' => '1']);
    }

    public static function forgetAccount(): void
    {
        self::query()->whereKey(self::ACCOUNT_CREATED)->delete();
    }

    private static function access(string $key): ?PcAccess
    {
        return PcAccess::tryFrom((string) self::query()->find($key)?->value);
    }
}
