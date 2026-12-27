<?php

namespace App\Desktop;

use Illuminate\Support\Str;

/**
 * Aplikasi yang tidak pernah boleh dipakai model, walaupun pengguna mengizinkannya.
 * Lewat aplikasi ini model bisa menyetujui permintaannya sendiri, menjalankan perintah, atau melihat kata sandi.
 */
class AppGuard
{
    private const BROWSERS = [
        'chatbot', 'chrome', 'chrome_proxy', 'chromium', 'msedge', 'msedge_proxy', 'msedgewebview2', 'firefox', 'mozilla.firefox', 'private_browsing', 'brave', 'brave_proxy', 'opera', 'opera_gx', 'vivaldi', 'vivaldi_proxy',
        'iexplore', 'arc', 'thebrowsercompany.arc', 'zen', 'librewolf', 'waterfox', 'tor', 'floorp', 'thorium', 'comet', 'duckduckgo', 'duckduckgo.desktopbrowser', 'browser', 'whale', 'maxthon',
    ];

    private const COMMANDS = [
        'cmd', 'powershell', 'powershell_ise', 'pwsh', 'wt', 'windowsterminal', 'microsoft.windowsterminal', 'microsoft.windowsterminalpreview', 'microsoft.powershell', 'microsoft.powershellpreview', 'conhost', 'openconsole',
        'bash', 'git-bash', 'git-cmd', 'mintty', 'wsl', 'wslg', 'ubuntu', 'debian', 'kali', 'alacritty', 'wezterm', 'wezterm-gui', 'kitty', 'hyper', 'tabby', 'putty', 'mobaxterm', 'conemu', 'conemu64', 'warp', 'termius',
        'python', 'pythonw', 'py', 'pyw', 'idle', 'node', 'wscript', 'cscript', 'mshta', 'rundll32', 'regsvr32', 'msiexec', 'schtasks', 'wmic', 'autohotkey', 'autohotkey64',
        'regedit', 'regedt32', 'mmc', 'taskmgr', 'msconfig', 'perfmon', 'resmon', 'processhacker', 'systeminformer', 'procexp', 'procexp64', 'autoruns', 'autoruns64',
        // Editor kode dan aplikasi AI punya terminal di dalamnya.
        'code', 'code - insiders', 'vscodium', 'cursor', 'windsurf', 'antigravity', 'zed', 'devenv', 'sublime_text', 'idea64', 'phpstorm64', 'pycharm64', 'webstorm64', 'rider64', 'clion64', 'goland64', 'studio64', 'claude', 'codex', 'openai.codex',
    ];

    private const SECRETS = [
        '1password', 'agilebits.1password', 'bitwarden', 'keepass', 'keepassxc', 'lastpass', 'dashlane', 'nordpass', 'enpass', 'protonpass', 'roboform', 'keeperpasswordmanager', 'authy', 'winauth', 'credentialuibroker',
        'microsoft.sechealthui', 'securityhealthsystray', 'securityhealthservice', 'securityhealthhost', 'consent', 'logonui', 'lockapp',
    ];

    private const WINDOWS = ['explorer', 'applicationframehost', 'shellexperiencehost', 'startmenuexperiencehost', 'searchhost', 'control', 'textinputhost'];

    private const STORES = ['microsoft.windowsstore', 'winstore.app', 'microsoft.gamingapp', 'xboxpcapp', 'steam', 'steamwebhelper', 'epicgameslauncher', 'galaxyclient', 'battle.net', 'appinstaller', 'microsoft.desktopappinstaller'];

    /**
     * @return ?string alasannya, atau kosong kalau boleh diminta ke pengguna
     */
    public static function refusal(AppWindow $app): ?string
    {
        $names = array_unique(array_filter([self::plain($app->key), self::plain($app->file)]));
        $is = fn (array $list): bool => array_intersect($names, $list) !== [];
        $contains = fn (array $words): bool => array_any($names, fn (string $name): bool => Str::contains($name, $words));

        return match (true) {
            $app->isElevated => 'Aplikasi ini berjalan sebagai administrator atau tidak bisa dikenali, jadi tidak bisa dipakai model.',
            $is(self::BROWSERS) => 'Jendela Chatbot dan browser pengguna tidak boleh dipakai lewat alat ini. Untuk membuka web, pakai buka_situs.',
            $is(self::COMMANDS), $contains(['terminal', 'powershell']) => 'Aplikasi yang bisa menjalankan perintah atau mengubah sistem tidak boleh dipakai lewat alat ini. Kalau perlu menjalankan perintah, pakai jalankan_perintah.',
            $is(self::SECRETS), $contains(['password', 'keepass', 'bitwarden', 'authenticator']) => 'Aplikasi kata sandi dan keamanan tidak boleh dipakai model.',
            $is(self::WINDOWS) => 'File Explorer dan bagian Windows itu sendiri tidak boleh dipakai lewat alat ini. Untuk file, pakai alat file di folder yang terdaftar.',
            default => null,
        };
    }

    /** Pengaturan Windows boleh dilihat, tetapi setiap perubahannya ditanyakan. */
    public static function isSettings(string $key): bool
    {
        return in_array(self::plain($key), ['windows.immersivecontrolpanel', 'systemsettings'], true);
    }

    /** Di toko aplikasi, satu klik bisa memasang, membeli, atau menjalankan program. */
    public static function isStore(string $key): bool
    {
        return in_array(self::plain($key), self::STORES, true);
    }

    /** Nama program tanpa .exe, atau nama paket tanpa nomor penerbitnya. */
    private static function plain(string $name): string
    {
        return (string) preg_replace('~(?:\.exe|_[a-z0-9]{13})$~', '', Str::lower(trim($name)));
    }
}
