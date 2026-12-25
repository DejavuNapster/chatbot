# Memilih file yang isinya hanya ada di OneDrive online. Membuka file seperti itu akan mengunduhnya.
$ErrorActionPreference = 'Stop'

# Offline, RecallOnOpen, atau RecallOnDataAccess.
$onlineOnly = 0x1000 -bor 0x40000 -bor 0x400000

$found = @([Console]::In.ReadToEnd() | ConvertFrom-Json | ForEach-Object { $_ } | Where-Object {
    try { [int][IO.File]::GetAttributes($_) -band $onlineOnly } catch { $false }
})

$bytes = [Text.Encoding]::UTF8.GetBytes((ConvertTo-Json -Compress @{ found = $found }))
[Console]::OpenStandardOutput().Write($bytes, 0, $bytes.Length)
