# Menjalankan perintah yang sudah disetujui pengguna, dan menulis hasilnya baris demi baris.
$utf8 = New-Object Text.UTF8Encoding $false
[Console]::OutputEncoding = $utf8
$OutputEncoding = $utf8
$ProgressPreference = 'SilentlyContinue'

$request = [Console]::In.ReadToEnd() | ConvertFrom-Json
$script:hasFailed = $false

function Format-Record {
    process {
        if ($_ -is [Management.Automation.ErrorRecord]) {
            # Banyak program menulis keterangan biasa ke jalur kesalahan, jadi itu belum tentu kesalahan.
            if ($_.FullyQualifiedErrorId -like 'NativeCommandError*') { return $_.Exception.Message }

            $script:hasFailed = $true
            "Kesalahan: $($_.Exception.Message)"
        } elseif ($_ -is [Management.Automation.WarningRecord]) {
            "Peringatan: $($_.Message)"
        } elseif ($_ -is [Management.Automation.InformationRecord]) {
            "$_"
        } else {
            $_
        }
    }
}

try {
    & ([scriptblock]::Create($request.command)) *>&1 | Format-Record | Out-String -Stream -Width 180 | ForEach-Object { [Console]::Out.WriteLine($_) }
} catch {
    $script:hasFailed = $true
    [Console]::Out.WriteLine("Kesalahan: $($_.Exception.Message)")
}

if ($global:LASTEXITCODE) { exit $global:LASTEXITCODE }
exit [int] $script:hasFailed
