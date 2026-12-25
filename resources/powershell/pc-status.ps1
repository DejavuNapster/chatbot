# Membaca kondisi PC. Tidak mengubah apa pun dan tidak membutuhkan hak admin.
$ErrorActionPreference = 'Stop'

$disks = @([IO.DriveInfo]::GetDrives() | Where-Object { $_.DriveType -eq 'Fixed' -and $_.IsReady } | ForEach-Object {
    @{ name = $_.Name.TrimEnd('\'); free = $_.AvailableFreeSpace; total = $_.TotalSize }
})
$system = Get-CimInstance Win32_OperatingSystem -Property FreePhysicalMemory, TotalVisibleMemorySize, LastBootUpTime
$processor = Get-CimInstance Win32_Processor -Property Name, LoadPercentage | Select-Object -First 1

$graphics = @()
$nvidia = Join-Path $env:SystemRoot 'System32\nvidia-smi.exe'
if (Test-Path -LiteralPath $nvidia) {
    $graphics = @(& $nvidia --query-gpu=name,utilization.gpu,memory.used,memory.total,temperature.gpu --format=csv,noheader,nounits | ForEach-Object {
        $name, $load, $used, $total, $temperature = $_ -split ',\s*'
        @{ name = $name; load = $load; used = $used; total = $total; temperature = $temperature }
    })
}

# Pemakaian prosesor per program dihitung dari selisih dua pengamatan.
function Get-CpuTime {
    $times = @{}
    foreach ($process in Get-Process) { $times[$process.Id] = $process.TotalProcessorTime.TotalMilliseconds }
    $times
}

$before = Get-CpuTime
$clock = [Diagnostics.Stopwatch]::StartNew()
Start-Sleep -Milliseconds 700
$capacity = $clock.ElapsedMilliseconds * [Environment]::ProcessorCount

$programs = @(Get-Process | Where-Object { $_.Id -ne 0 -and $_.Id -ne $PID } | Group-Object ProcessName | ForEach-Object {
    $memory = 0; $time = 0
    foreach ($process in $_.Group) {
        $memory += $process.WorkingSet64
        if ($before.ContainsKey($process.Id)) { $time += $process.TotalProcessorTime.TotalMilliseconds - $before[$process.Id] }
    }
    @{ name = $_.Name; memory = $memory; processor = [math]::Round(100 * $time / $capacity, 1) }
})

$json = ConvertTo-Json -Compress -Depth 4 @{
    disks = $disks
    memory = @{ free = $system.FreePhysicalMemory * 1KB; total = $system.TotalVisibleMemorySize * 1KB }
    processor = @{ name = $processor.Name.Trim(); load = $processor.LoadPercentage }
    graphics = $graphics
    started_at = $system.LastBootUpTime.ToString('yyyy-MM-dd HH:mm')
    by_memory = @($programs | Sort-Object { $_.memory } -Descending | Select-Object -First 10)
    by_processor = @($programs | Where-Object { $_.processor -ge 0.5 } | Sort-Object { $_.processor } -Descending | Select-Object -First 10)
}
$bytes = [Text.Encoding]::UTF8.GetBytes($json)
[Console]::OpenStandardOutput().Write($bytes, 0, $bytes.Length)
