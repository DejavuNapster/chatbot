# Memindahkan file dan folder ke Recycle Bin, lalu melaporkan tempat barunya supaya bisa dikembalikan.
# Windows menghapus secara permanen tanpa bertanya kalau Recycle Bin tidak bisa dipakai, jadi keadaannya diperiksa dulu.
$ErrorActionPreference = 'Stop'

Add-Type -Namespace Chatbot -Name Shell -MemberDefinition @'
[StructLayout(LayoutKind.Sequential, CharSet = CharSet.Unicode)]
public struct Operation {
    public IntPtr hwnd; public uint wFunc; public string pFrom; public string pTo; public ushort fFlags;
    [MarshalAs(UnmanagedType.Bool)] public bool fAnyOperationsAborted; public IntPtr hNameMappings; public string lpszProgressTitle;
}
[DllImport("shell32.dll", CharSet = CharSet.Unicode)] static extern int SHFileOperation(ref Operation operation);
[DllImport("kernel32.dll", CharSet = CharSet.Unicode, SetLastError = true)]
static extern bool GetVolumeNameForVolumeMountPoint(string mountPoint, System.Text.StringBuilder name, uint length);

public static int Recycle(string[] paths) {
    // FO_DELETE dengan FOF_ALLOWUNDO, tanpa jendela apa pun.
    Operation operation = new Operation { wFunc = 3, pFrom = string.Join("\0", paths) + "\0\0", fFlags = 0x40 | 0x10 | 0x4 | 0x400 };
    return SHFileOperation(ref operation);
}
public static string VolumeOf(string root) {
    System.Text.StringBuilder name = new System.Text.StringBuilder(60);
    return GetVolumeNameForVolumeMountPoint(root, name, 60) ? name.ToString() : "";
}
'@

# Alasan sebuah drive tidak bisa memakai Recycle Bin, dan ukuran terbesar yang muat.
function Get-BinState([string] $root) {
    if ((New-Object IO.DriveInfo $root).DriveType -ne 'Fixed') { return @{ problem = "drive $root tidak punya Recycle Bin"; capacity = 0 } }

    foreach ($policy in 'HKCU:', 'HKLM:') {
        $value = Get-ItemProperty -LiteralPath "$policy\Software\Microsoft\Windows\CurrentVersion\Policies\Explorer" -Name NoRecycleFiles -ErrorAction SilentlyContinue
        if ($value.NoRecycleFiles) { return @{ problem = 'Recycle Bin dimatikan di PC ini'; capacity = 0 } }
    }

    $id = [regex]::Match([Chatbot.Shell]::VolumeOf($root), '\{.+\}').Value
    $settings = Get-ItemProperty -LiteralPath "HKCU:\Software\Microsoft\Windows\CurrentVersion\Explorer\BitBucket\Volume\$id" -ErrorAction SilentlyContinue
    if ($settings.NukeOnDelete) { return @{ problem = "Recycle Bin dimatikan untuk drive $root"; capacity = 0 } }

    @{ problem = $null; capacity = if ($settings.MaxCapacity) { [int64] $settings.MaxCapacity * 1MB } else { [int64]::MaxValue } }
}

# File $I mencatat alamat asal dari isi yang disimpan sebagai $R dengan akhiran nama yang sama.
function Get-Recycled([string] $root, [datetime] $since) {
    $found = @{}
    $folder = [IO.Path]::Combine($root, '$Recycle.Bin', [Security.Principal.WindowsIdentity]::GetCurrent().User.Value)
    if (-not [IO.Directory]::Exists($folder)) { return $found }

    foreach ($file in (New-Object IO.DirectoryInfo $folder).GetFiles('$I*')) {
        if ($file.LastWriteTimeUtc -lt $since) { continue }
        $bytes = [IO.File]::ReadAllBytes($file.FullName)
        if ($bytes.Length -lt 28 -or [BitConverter]::ToInt64($bytes, 0) -ne 2) { continue }
        $origin = [Text.Encoding]::Unicode.GetString($bytes, 28, $bytes.Length - 28).TrimEnd([char] 0)
        $found[$origin.ToLowerInvariant()] = [IO.Path]::Combine($folder, '$R' + $file.Name.Substring(2))
    }
    $found
}

$reader = New-Object IO.StreamReader ([Console]::OpenStandardInput()), ([Text.Encoding]::UTF8)
$requests = @($reader.ReadToEnd() | ConvertFrom-Json | ForEach-Object { $_ })
$since = [datetime]::UtcNow.AddSeconds(-2)
$bins = @{}
$results = New-Object Collections.Generic.List[object]
$accepted = New-Object Collections.Generic.List[string]

foreach ($request in $requests) {
    $root = [IO.Path]::GetPathRoot($request.path)
    if (-not $bins.ContainsKey($root)) { $bins[$root] = Get-BinState $root }
    $problem = if ($bins[$root].problem) { $bins[$root].problem }
        elseif ($request.size -gt $bins[$root].capacity) { 'terlalu besar untuk Recycle Bin' }
        elseif ($request.path.Length -ge 260) { 'alamatnya terlalu panjang untuk Recycle Bin' }
    if ($problem) { $results.Add(@{ path = $request.path; bin = $null; problem = $problem }) } else { $accepted.Add($request.path) }
}

if ($accepted.Count -gt 0) {
    [void] [Chatbot.Shell]::Recycle($accepted.ToArray())

    # Satu file yang gagal menghentikan sisanya, jadi yang tertinggal dicoba satu per satu.
    foreach ($path in $accepted) {
        if ([IO.File]::Exists($path) -or [IO.Directory]::Exists($path)) { [void] [Chatbot.Shell]::Recycle(@($path)) }
    }

    $recycled = @{}
    foreach ($root in @($accepted | ForEach-Object { [IO.Path]::GetPathRoot($_) } | Select-Object -Unique)) {
        # Filenya sudah berpindah, jadi kegagalan membaca catatannya tidak boleh menghilangkan laporan.
        try { foreach ($entry in (Get-Recycled $root $since).GetEnumerator()) { $recycled[$entry.Key] = $entry.Value } } catch { }
    }

    foreach ($path in $accepted) {
        $remains = [IO.File]::Exists($path) -or [IO.Directory]::Exists($path)
        $results.Add(@{
            path = $path
            bin = if ($remains) { $null } else { $recycled[$path.ToLowerInvariant()] }
            problem = if ($remains) { 'sedang dipakai program lain, atau Windows menolaknya' } else { $null }
        })
    }
}

$bytes = [Text.Encoding]::UTF8.GetBytes((ConvertTo-Json -Compress @{ results = $results.ToArray() }))
[Console]::OpenStandardOutput().Write($bytes, 0, $bytes.Length)
