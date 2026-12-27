# Membuat Chatbot-Setup-<versi>.exe dari commit yang sedang dipakai. Perubahan yang belum di-commit tidak ikut.
# Membutuhkan Git, Node.js, Composer, dan Inno Setup 7 (winget install JRSoftware.InnoSetup.7 --scope user).

$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'

$root = Split-Path $PSScriptRoot
$output = Join-Path $PSScriptRoot 'hasil'
$downloads = Join-Path $output 'unduhan'
$work = Join-Path $output 'kerja'
$source = Join-Path $work 'sumber'
$content = Join-Path $work 'isi'
$testData = Join-Path $work 'data'

# Kalau salah satunya diperbarui, ganti alamat dan SHA-256-nya, lalu jalankan semua tes dengan PHP yang baru.
$components = @{
    php = @{
        Url = 'https://downloads.php.net/~windows/releases/php-8.4.29-nts-Win32-vs17-x64.zip'
        # PHP memindahkan versi lama ke sini.
        Archive = 'https://downloads.php.net/~windows/releases/archives/php-8.4.29-nts-Win32-vs17-x64.zip'
        Hash = 'ed349675f2a8d34dd19867285465ee594e24157c4969c1fe7538366892f0eaa6'
    }
    nginx = @{
        Url = 'https://nginx.org/download/nginx-1.30.9.zip'
        Hash = 'db2abd0f1a9fcee92a07ecaeb929a721fe40efe1171ea8cecb3317297791559a'
    }
    certificates = @{
        Url = 'https://curl.se/ca/cacert-2026-12-03.pem'
        Hash = 'e356a5219f234da64b8589947e3a6f1ed9fc0906358c8d354d804bf3c0ff2f12'
    }
    runtime = @{
        Url = 'https://download.visualstudio.microsoft.com/download/pr/c5d455ba-0384-409f-a5c4-c8faba4b0205/7ACA0477C32519E54D888102ECF02495C8C05F83D61858A73BF75958DDC29835/VC_redist.x64.exe'
        Hash = '7aca0477c32519e54d888102ecf02495c8c05f83d61858a73bf75958ddc29835'
    }
}

$phpFiles = 'php.exe', 'php-cgi.exe', 'php8.dll', 'license.txt', 'icu*.dll', 'libcrypto-3-x64.dll', 'libssl-3-x64.dll', 'libsqlite3.dll', 'libsodium.dll', 'libssh2.dll', 'nghttp2.dll', 'brotli*.dll'
$phpExtensions = 'curl', 'fileinfo', 'gd', 'intl', 'mbstring', 'openssl', 'pdo_sqlite', 'sodium', 'sqlite3', 'zip', 'opcache'
$appFiles = 'app', 'bootstrap', 'config', 'database', 'public', 'resources', 'routes', 'vendor', 'artisan', 'composer.json', 'composer.lock'

function Invoke-Program([string] $name, [scriptblock] $command) {
    Write-Host "== $name"
    # Program seperti Composer menulis keterangan biasa ke stderr, dan itu bukan kegagalan.
    $ErrorActionPreference = 'Continue'
    & $command

    if ($LASTEXITCODE -ne 0) {
        throw "$name gagal (kode $LASTEXITCODE)."
    }
}

function Get-Component([string] $name) {
    $component = $components[$name]
    $file = Join-Path $downloads (Split-Path $component.Url -Leaf)

    if (-not (Test-Path $file)) {
        Write-Host "== Mengunduh $name"

        try {
            Invoke-WebRequest $component.Url -OutFile $file -UseBasicParsing
        } catch {
            if (-not $component.Archive) {
                throw
            }

            Invoke-WebRequest $component.Archive -OutFile $file -UseBasicParsing
        }
    }

    if ((Get-FileHash $file -Algorithm SHA256).Hash -ne $component.Hash) {
        throw "SHA-256 $file tidak cocok. Jangan dipakai. Hapus file itu, lalu coba lagi."
    }

    $file
}

# Pemasangnya dibagikan ke umum. Nilai rahasia dari .env proyek ini, nama folder pengguna, dan email pembuat commit tidak boleh ada di dalamnya.
function Assert-NoSecrets([string] $folder) {
    Write-Host '== Memeriksa rahasia'
    $forbidden = @($env:USERPROFILE, $env:USERPROFILE.Replace('\', '/'), $env:USERPROFILE.Replace('\', '\\'))
    $forbidden += git -C $root log --format=%ae%n%ce | Sort-Object -Unique | Where-Object { $_ -and $_ -notmatch 'noreply' }

    if (Test-Path "$root\.env") {
        $forbidden += Get-Content "$root\.env" | Where-Object { $_ -match '^\w*(KEY|SECRET|PASSWORD|TOKEN)\w*=(.+)$' } |
            ForEach-Object { ($_ -split '=', 2)[1].Trim('"', "'", ' ') } | Where-Object { $_.Length -ge 12 -and $_ -ne 'null' }
    }

    $latin = [Text.Encoding]::GetEncoding(28591)

    foreach ($file in Get-ChildItem $folder -Recurse -File -Force) {
        if ($file.Name -like '.env*' -or $file.Name -like '*.sqlite*' -or $file.Name -eq 'auth.json') {
            throw "File ini tidak boleh ikut: $($file.FullName)"
        }

        $text = $latin.GetString([IO.File]::ReadAllBytes($file.FullName))

        foreach ($value in $forbidden) {
            if ($text.IndexOf($value, [StringComparison]::OrdinalIgnoreCase) -ge 0) {
                # Nilainya sengaja tidak ditampilkan.
                throw "File ini memuat rahasia atau folder pengguna dari PC ini: $($file.FullName)"
            }
        }
    }
}

$compiler = Get-ItemProperty 'HKCU:\Software\Microsoft\Windows\CurrentVersion\Uninstall\*', 'HKLM:\Software\Microsoft\Windows\CurrentVersion\Uninstall\*' -ErrorAction Ignore |
    Where-Object { $_.DisplayName -like 'Inno Setup*' -and $_.DisplayVersion -like '7.*' } | Sort-Object { [version] $_.DisplayVersion } -Descending |
    ForEach-Object { Join-Path $_.InstallLocation 'ISCC.exe' } | Where-Object { Test-Path $_ } | Select-Object -First 1

if (-not $compiler) {
    throw 'Inno Setup 7 belum terpasang. Jalankan: winget install JRSoftware.InnoSetup.7 --scope user'
}

# Dari commit yang sama dengan isinya, supaya nama pemasang dan versi di dalamnya tidak bisa berbeda.
if ((git -C $root show HEAD:config/app.php | Out-String) -notmatch "'version' => '(\d+\.\d+\.\d+)'") {
    throw 'Nomor versi di config\app.php pada commit terakhir tidak ditemukan.'
}

$version = $Matches[1]

if (Test-Path $work) {
    Remove-Item $work -Recurse -Force
}

New-Item -ItemType Directory -Force $downloads, $source, "$content\app", "$content\php\ext", "$content\server", $testData | Out-Null

# 1. Komponen resmi
$php = Get-Component php
$nginx = Get-Component nginx
$certificates = Get-Component certificates
$runtime = Get-Component runtime

$signature = Get-AuthenticodeSignature $runtime

if ($signature.Status -ne 'Valid' -or $signature.SignerCertificate.Subject -notlike '*O=Microsoft Corporation,*') {
    throw "Tanda tangan $runtime bukan dari Microsoft."
}

Expand-Archive $php "$work\php"
Expand-Archive $nginx "$work\nginx"
$phpFiles | ForEach-Object { Copy-Item "$work\php\$_" "$content\php" }
$phpExtensions | ForEach-Object { Copy-Item "$work\php\ext\php_$_.dll" "$content\php\ext" }
New-Item -ItemType Directory "$content\nginx" | Out-Null
$nginxFolder = (Get-ChildItem "$work\nginx" -Directory).FullName
Copy-Item "$nginxFolder\nginx.exe" "$content\nginx"
Copy-Item "$nginxFolder\docs" "$content\nginx" -Recurse
Copy-Item $certificates "$content\cacert.pem"

# 2. Aplikasinya, langsung dari commit
Push-Location $root

try {
    if (git status --porcelain --untracked-files=no) {
        Write-Warning 'Ada perubahan yang belum di-commit. Perubahan itu tidak ikut.'
    }

    Invoke-Program 'Mengambil isi commit' { git archive HEAD --output "$work\sumber.tar" }
} finally {
    Pop-Location
}

Invoke-Program 'Membuka isi commit' { & "$env:SystemRoot\System32\tar.exe" -xf "$work\sumber.tar" -C $source }
Push-Location $source

try {
    Invoke-Program 'Composer' { composer install --no-dev --optimize-autoloader --no-scripts --no-interaction --no-progress --quiet }
    Invoke-Program 'Paket JavaScript' { npm ci --no-audit --no-fund --loglevel=error }
    Invoke-Program 'Tampilan' { npm run build --silent }
} finally {
    Pop-Location
}

$appFiles | ForEach-Object { Copy-Item "$source\$_" "$content\app" -Recurse }
# Sudah menjadi public\build.
Remove-Item "$content\app\resources\js", "$content\app\resources\css" -Recurse
Copy-Item "$PSScriptRoot\nginx.conf", "$PSScriptRoot\php.ini" "$content\server"

# 3. Daftar paket dibuat dengan PHP yang dibawa. Ini sekaligus membuktikan PHP itu bisa menjalankan aplikasinya.
$ini = [IO.File]::ReadAllText("$content\server\php.ini").Replace('{PROGRAM}', $content.Replace('\', '/')).Replace('{DATA}', $testData.Replace('\', '/'))
[IO.File]::WriteAllText("$testData\php.ini", $ini)
$modules = & "$content\php\php.exe" -c "$testData\php.ini" -m
$missing = $phpExtensions | Where-Object { $_ -ne 'opcache' -and $modules -notcontains $_ }

if ($missing -or $modules -notcontains 'Zend OPcache') {
    throw "Ekstensi PHP tidak bisa dimuat: $missing"
}

$env:CHATBOT_DATA = $testData
Push-Location "$content\app"

try {
    Invoke-Program 'Daftar paket' { & "$content\php\php.exe" -c "$testData\php.ini" artisan package:discover --quiet }
    Invoke-Program 'Mencoba menyiapkan data' { & "$content\php\php.exe" -c "$testData\php.ini" artisan app:prepare --timezone=UTC }
} finally {
    Pop-Location
    Remove-Item Env:CHATBOT_DATA
}

# 4. Peluncur
$properties = "using System.Reflection;`n[assembly: AssemblyTitle(`"Chatbot`")]`n[assembly: AssemblyProduct(`"Chatbot`")]`n[assembly: AssemblyVersion(`"$version`")]"
[IO.File]::WriteAllText("$work\Versi.cs", $properties)
$csharp = "$env:SystemRoot\Microsoft.NET\Framework64\v4.0.30319\csc.exe"
Invoke-Program 'Chatbot.exe' {
    & $csharp /nologo /target:winexe /platform:x64 /optimize /codepage:65001 /warnaserror "/win32icon:$content\app\public\favicon.ico" /r:System.Windows.Forms.dll /r:System.Drawing.dll "/out:$content\Chatbot.exe" "$PSScriptRoot\Chatbot.cs" "$work\Versi.cs"
}

# 5. Pemasang
Assert-NoSecrets $content
Invoke-Program 'Pemasang' { & $compiler /Qp "/DVersion=$version" "/DContent=$content" "/DRuntime=$runtime" "/DOutput=$output" "$PSScriptRoot\chatbot.iss" }

$setup = Get-Item "$output\Chatbot-Setup-$version.exe"
Remove-Item $work -Recurse -Force
Write-Host ''
Write-Host "Selesai: $($setup.FullName) ($([Math]::Round($setup.Length / 1MB)) MB)"
Write-Host "SHA-256: $((Get-FileHash $setup -Algorithm SHA256).Hash)"
