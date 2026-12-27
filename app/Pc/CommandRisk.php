<?php

namespace App\Pc;

use Illuminate\Support\Str;

/**
 * Tanda di kartu perintah. Hanya membantu pengguna membaca, bukan pengaman: perintah tanpa tanda tetap bisa berbahaya.
 */
enum CommandRisk: string
{
    case Delete = 'delete';
    case ChangeFiles = 'change_files';
    case Stop = 'stop';
    case Network = 'network';
    case Settings = 'settings';
    case Hidden = 'hidden';
    case Secrets = 'secrets';

    /** Perintah ini hanya melihat kalau argumennya memuat kata berikut. */
    private const READING = [
        'reg' => ['query'],
        'netsh' => ['show'],
        'sc' => ['query', 'queryex', 'qc'],
        'schtasks' => ['/query'],
        'powercfg' => ['/l', '/list', '/q', '/query', '/a', '/getactivescheme', '/batteryreport'],
    ];

    /** File kunci, dan cara umum mengeluarkan kata sandi yang tersimpan. */
    private const SECRETS = '/(^|[\\\\\/\s"\'])\.(env|ssh|aws|gnupg)\b|id_(rsa|dsa|ecdsa|ed25519)|\.(pem|pfx|p12|kdbx)\b|login data|key=clear|cmdkey|vaultcmd|convertfrom-securestring|getnetworkcredential/i';

    /**
     * @param  list<array{name: ?string, arguments: list<string>}>  $commands
     * @param  list<string>  $members  pemanggilan .NET, misalnya "[IO.File]::Delete"
     * @param  bool  $redirects  hasilnya ditulis ke file dengan tanda >
     * @return list<self>
     */
    public static function among(array $commands, array $members, bool $redirects, string $text): array
    {
        $names = [];

        foreach ($commands as ['name' => $name, 'arguments' => $arguments]) {
            $name = $name === null ? null : self::plainName($name);

            if (array_intersect(self::READING[$name] ?? [], array_map(mb_strtolower(...), $arguments)) === []) {
                $names[] = $name;
            }

            // Kelas seperti Net.WebClient disebut lewat argumen New-Object.
            if ($name === 'new-object') {
                $members[] = implode(' ', $arguments);
            }
        }

        $members = array_map(mb_strtolower(...), $members);

        return array_values(array_filter(self::cases(), fn (self $risk): bool => match (true) {
            $risk === self::Hidden && in_array(null, $names, true),
            $risk === self::ChangeFiles && $redirects => true,
            $risk === self::Secrets => preg_match(self::SECRETS, $text) === 1 || Str::contains(str_replace('/', '\\', $text), array_filter([base_path(), config('chat.data_folder')]), ignoreCase: true),
            default => array_any($names, fn (?string $name): bool => $name !== null && Str::is($risk->names(), $name) && ! Str::is($risk->exceptions(), $name))
                || array_any($members, fn (string $member): bool => Str::is($risk->members(), $member)),
        }));
    }

    public function label(): string
    {
        return match ($this) {
            self::Delete => 'Menghapus data. Tidak masuk Recycle Bin dan tidak bisa diurungkan.',
            self::ChangeFiles => 'Membuat, mengubah, atau memindahkan file.',
            self::Stop => 'Menutup program, layanan, atau mematikan PC.',
            self::Network => 'Memakai internet: bisa mengunduh, memasang, atau mengirim data.',
            self::Settings => 'Mengubah pengaturan Windows.',
            self::Hidden => 'Sebagian isinya tidak bisa diperiksa aplikasi, misalnya karena menjalankan program atau skrip lain.',
            self::Secrets => 'Menyebut file kunci, kata sandi, atau data aplikasi chatbot ini.',
        };
    }

    /**
     * @return list<string> nama perintah dalam huruf kecil, tanpa alamat dan tanpa .exe
     */
    private function names(): array
    {
        return match ($this) {
            self::Delete => ['remove-*', 'clear-*', 'format-volume', 'format', 'diskpart', 'cipher', 'del', 'erase', 'rd', 'rmdir'],
            self::ChangeFiles => ['set-content', 'add-content', 'out-file', 'tee-object', 'move-item*', 'rename-item*', 'copy-item*', 'new-item*', 'set-item', 'set-acl', 'export-*', 'expand-archive', 'compress-archive', 'robocopy', 'xcopy', 'attrib', 'icacls', 'takeown', 'mklink', 'tar', '7z'],
            self::Stop => ['stop-*', 'restart-*', 'suspend-service', 'taskkill', 'tskill', 'shutdown', 'logoff'],
            self::Network => ['invoke-webrequest', 'invoke-restmethod', 'start-bitstransfer', 'send-mailmessage', 'install-*', 'update-*', 'save-module', 'save-script', 'find-*', 'winget', 'choco', 'scoop', 'npm', 'npx', 'pip', 'pip3', 'composer', 'git', 'curl', 'wget', 'ssh', 'scp', 'sftp', 'ftp', 'bitsadmin', 'certutil', 'msiexec'],
            self::Settings => ['*-itemproperty', '*-scheduledtask*', 'set-executionpolicy', 'set-service', 'new-service', 'enable-*', 'disable-*', 'set-net*', 'new-net*', 'remove-net*', 'set-dns*', 'set-mppreference', 'add-mppreference', 'set-date', 'set-timezone', 'set-culture', 'set-win*', '*-localuser', '*-localgroup*', '*-appx*', 'reg', 'regedit', 'regsvr32', 'netsh', 'sc', 'schtasks', 'setx', 'bcdedit', 'powercfg', 'dism'],
            self::Hidden => ['invoke-expression', 'invoke-command', 'invoke-item', 'invoke-cimmethod', 'invoke-wmimethod', 'add-type', 'set-alias', 'new-alias', 'import-module', 'powershell', 'pwsh', 'cmd', 'wscript', 'cscript', 'mshta', 'rundll32', 'wsl', 'bash', 'python', 'node', 'php', 'wmic', '*.ps1', '*.bat', '*.cmd', '*.vbs', '*.js', '*.py'],
            self::Secrets => [],
        };
    }

    /**
     * @return list<string>
     */
    private function exceptions(): array
    {
        return match ($this) {
            self::Delete => ['remove-variable', 'remove-module', 'remove-job', 'remove-typedata', 'clear-host', 'clear-variable'],
            self::ChangeFiles => ['new-itemproperty'],
            self::Stop => ['stop-job', 'stop-transcript'],
            self::Network => ['update-formatdata', 'update-typedata', 'update-list'],
            self::Settings => ['get-*'],
            default => [],
        };
    }

    /**
     * @return list<string>
     */
    private function members(): array
    {
        return match ($this) {
            self::Delete => ['*.delete', '*::delete', '*.clear*log*'],
            self::ChangeFiles => ['*::write*', '*::append*', '*::create*', '*::move', '*::copy', '*::replace', '*.moveto', '*.copyto'],
            self::Stop => ['*.kill', '*.closemainwindow', '*.terminate'],
            self::Network => ['*net.webclient*', '*httpclient*', '*webrequest*', '*tcpclient*', '*.download*', '*.upload*'],
            self::Settings => ['*::setenvironmentvariable', '*.setvalue', '*::setvalue'],
            self::Hidden => ['*::frombase64string', '*scriptblock*', '*.invoke*', '*::load*', '*comobject*'],
            self::Secrets => [],
        };
    }

    /** "C:\Windows\System32\taskkill.exe" menjadi "taskkill". */
    private static function plainName(string $name): string
    {
        return mb_strtolower(preg_replace('/\.exe$/i', '', basename(str_replace('\\', '/', $name))));
    }
}
