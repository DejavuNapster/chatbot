# Membaca dan memakai jendela aplikasi lewat UI Automation bawaan Windows.
# Yang boleh dipakai dan yang harus ditanyakan ditentukan di app/Desktop. Skrip ini hanya memastikan sasarannya masih sama.
$ErrorActionPreference = 'Stop'

Add-Type -AssemblyName UIAutomationClient, UIAutomationTypes, UIAutomationClientsideProviders, System.Windows.Forms
Add-Type -TypeDefinition @'
using System;
using System.Runtime.InteropServices;
using System.Text;

public static class Win
{
    [DllImport("user32.dll")] public static extern IntPtr GetForegroundWindow();
    [DllImport("user32.dll")] public static extern bool SetForegroundWindow(IntPtr window);
    [DllImport("user32.dll")] public static extern bool ShowWindow(IntPtr window, int command);
    [DllImport("user32.dll")] public static extern bool IsIconic(IntPtr window);
    [DllImport("user32.dll")] public static extern bool IsWindow(IntPtr window);
    [DllImport("user32.dll")] public static extern IntPtr GetWindow(IntPtr window, uint relation);
    [DllImport("user32.dll")] public static extern IntPtr GetAncestor(IntPtr window, uint relation);
    [DllImport("user32.dll")] public static extern IntPtr WindowFromPoint(System.Drawing.Point point);
    [DllImport("user32.dll")] public static extern bool SetProcessDPIAware();
    [DllImport("user32.dll")] static extern int GetWindowLong(IntPtr window, int index);
    [DllImport("user32.dll")] public static extern void mouse_event(uint flags, uint x, uint y, uint data, UIntPtr extra);
    [DllImport("kernel32.dll")] static extern IntPtr OpenProcess(uint access, bool inherit, int id);
    [DllImport("kernel32.dll")] static extern bool CloseHandle(IntPtr handle);
    [DllImport("kernel32.dll", CharSet = CharSet.Unicode)] static extern int GetPackageFamilyName(IntPtr process, ref int length, StringBuilder name);
    [DllImport("kernel32.dll", CharSet = CharSet.Unicode)] static extern bool QueryFullProcessImageName(IntPtr process, int flags, StringBuilder path, ref int length);
    [DllImport("advapi32.dll")] static extern bool OpenProcessToken(IntPtr process, uint access, out IntPtr token);
    [DllImport("advapi32.dll")] static extern bool GetTokenInformation(IntPtr token, int kind, out int value, int size, out int length);

    /// Kolom kata sandi menurut Windows sendiri (ES_PASSWORD), kalau aplikasinya tidak memberi tahu.
    public static bool IsPassword(int window) { return window != 0 && (GetWindowLong(new IntPtr(window), -16) & 0x20) != 0; }

    /// Nama paket, alamat program, dan "1" kalau berjalan sebagai administrator atau tidak bisa diperiksa.
    public static string[] Describe(int id)
    {
        var process = OpenProcess(0x1000, false, id);
        if (process == IntPtr.Zero) { return new[] { "", "", "1" }; }

        try
        {
            int length = 512;
            var package = new StringBuilder(length);
            if (GetPackageFamilyName(process, ref length, package) != 0) { package.Clear(); }

            length = 1024;
            var path = new StringBuilder(length);
            QueryFullProcessImageName(process, 0, path, ref length);

            IntPtr token;
            int elevated = 1, size;
            if (OpenProcessToken(process, 8, out token))
            {
                if (!GetTokenInformation(token, 20, out elevated, 4, out size)) { elevated = 1; }
                CloseHandle(token);
            }

            return new[] { package.ToString(), path.ToString(), elevated == 0 ? "" : "1" };
        }
        finally { CloseHandle(process); }
    }
}
'@ -ReferencedAssemblies System.Drawing

# Tanpa ini, tombol dan kolom di aplikasi gaya lama hanya terbaca sebagai kotak kosong.
# Di PowerShell panggilan pertamanya selalu gagal, karena .NET mencari asal pemanggilnya. Yang kedua melewati langkah itu.
$providers = [UIAutomationClientsideProviders.UIAutomationClientSideProviders]::ClientSideProviderDescriptionTable
try { [Windows.Automation.ClientSettings]::RegisterClientSideProviders($providers) } catch { [Windows.Automation.ClientSettings]::RegisterClientSideProviders($providers) }
[void] [Win]::SetProcessDPIAware()
$request = [Console]::In.ReadToEnd() | ConvertFrom-Json
$Element = [Windows.Automation.AutomationElement]
$Any = [Windows.Automation.Condition]::TrueCondition
$MaxElements = 2500
$MaxText = 30000
$NeedsPicture = [bool] $request.picture -or [bool] $request.spot
if ($NeedsPicture) { . (Join-Path $PSScriptRoot 'app-picture.ps1') }

function Write-Result($data) {
    $bytes = [Text.Encoding]::UTF8.GetBytes((ConvertTo-Json -Compress -Depth 6 $data))
    [Console]::OpenStandardOutput().Write($bytes, 0, $bytes.Length)
    # Langsung berhenti, karena panggilan ke aplikasi yang sedang menampilkan dialog bisa belum kembali.
    [Environment]::Exit(0)
}

function Stop-With([string] $problem) { Write-Result @{ problem = $problem } }

# Aplikasi dikenali dari paketnya, atau dari nama file programnya.
function Get-App([int] $processId) {
    $package, $path, $elevated = [Win]::Describe($processId)
    $file = if ($path) { [IO.Path]::GetFileName($path).ToLowerInvariant() } else { '' }
    $name = ''
    if ($path -and -not $package) { try { $name = [Diagnostics.FileVersionInfo]::GetVersionInfo($path).FileDescription } catch { } }

    @{ key = $(if ($package) { $package.ToLowerInvariant() } else { $file }); file = $file; name = "$name".Trim(); elevated = [bool] $elevated }
}

# Aplikasi dari Store tampil di dalam jendela milik ApplicationFrameHost.
function Get-WindowApp($window) {
    $processId = $window.Current.ProcessId

    if ($window.Current.ClassName -eq 'ApplicationFrameWindow') {
        $inner = $window.FindFirst('Children', (New-Object Windows.Automation.PropertyCondition($Element::ClassNameProperty, 'Windows.UI.Core.CoreWindow')))
        if ($inner) { $processId = $inner.Current.ProcessId }
    }

    Get-App $processId
}

function Get-Windows {
    foreach ($window in $Element::RootElement.FindAll('Children', $Any)) {
        try {
            if ($window.Current.NativeWindowHandle -and $window.Current.ProcessId -ne $PID) { $window }
        } catch { }
    }
}

function Get-Window([long] $handle) {
    if (-not [Win]::IsWindow([IntPtr] $handle)) { Stop-With 'closed' }
    $window = $Element::FromHandle([IntPtr] $handle)
    $app = Get-WindowApp $window
    # Nomor jendela bisa dipakai ulang oleh aplikasi lain.
    if ($app.key -ne $request.key) { Stop-With 'closed' }
    if ($app.elevated) { Stop-With 'elevated' }
    $window
}

# Jendela lain dari aplikasi yang sama. Dialog tidak dihitung, karena dibaca bersama jendela pemiliknya.
function Get-OwnWindows {
    foreach ($window in Get-AppWindows) {
        if ($window.key -eq $request.key -and [Win]::GetWindow([IntPtr] $window.handle, 4) -eq [IntPtr]::Zero) { $window.handle }
    }
}

function Wait-Calm($window) {
    # Banyak aplikasi baru memperbarui tampilannya sesaat setelah tombolnya ditekan.
    Start-Sleep -Milliseconds 350
    try {
        $pattern = $window.GetCurrentPattern([Windows.Automation.WindowPattern]::Pattern)
        [void] $pattern.WaitForInputIdle(3000)
    } catch { }
}

$script:cache = New-Object Windows.Automation.CacheRequest
$script:cache.TreeScope = [Windows.Automation.TreeScope]::Subtree
$script:cache.AutomationElementMode = [Windows.Automation.AutomationElementMode]::Full
foreach ($property in 'RuntimeIdProperty', 'NameProperty', 'ControlTypeProperty', 'AutomationIdProperty', 'ClassNameProperty', 'IsEnabledProperty', 'IsOffscreenProperty', 'IsPasswordProperty', 'NativeWindowHandleProperty', 'IsInvokePatternAvailableProperty', 'BoundingRectangleProperty') {
    $script:cache.Add($Element::$property)
}
$script:cache.Add([Windows.Automation.ValuePattern]::IsReadOnlyProperty)
$script:cache.Add([Windows.Automation.TogglePattern]::ToggleStateProperty)
$script:cache.Add([Windows.Automation.SelectionItemPattern]::IsSelectedProperty)
$script:cache.Add([Windows.Automation.ExpandCollapsePattern]::ExpandCollapseStateProperty)

function Test-Password($info) {
    $info.IsPassword -or ($info.ClassName -match 'edit|text' -and [Win]::IsPassword($info.NativeWindowHandle))
}

# Kolom angka gaya lama hanya pembungkus. Isinya ada di kolom tulisan di dalamnya, yang tidak tampil di pohon biasa.
function Get-Field($node) {
    if ($node.Current.ControlType.ProgrammaticName -ne 'ControlType.Spinner' -or (Get-Pattern $node 'ValuePattern')) { return $node }
    $walker = [Windows.Automation.TreeWalker]::RawViewWalker
    for ($child = $walker.GetFirstChild($node); $child; $child = $walker.GetNextSibling($child)) {
        if (Get-Pattern $child 'ValuePattern') { return $child }
    }
    $node
}

function Get-Value($node) {
    $pattern = $null
    $node = Get-Field $node
    try {
        if ($node.TryGetCurrentPattern([Windows.Automation.TextPattern]::Pattern, [ref] $pattern)) { return $pattern.DocumentRange.GetText($MaxText) }
        if ($node.TryGetCurrentPattern([Windows.Automation.ValuePattern]::Pattern, [ref] $pattern)) { return $pattern.Current.Value }
        if ($node.TryGetCurrentPattern([Windows.Automation.RangeValuePattern]::Pattern, [ref] $pattern)) { return "$($pattern.Current.Value)" }
        if ($node.TryGetCurrentPattern([Windows.Automation.SelectionPattern]::Pattern, [ref] $pattern)) { return ($pattern.Current.GetSelection() | ForEach-Object { $_.Current.Name }) -join ', ' }
    } catch { }
    $null
}

function Get-Cached($node, $property) {
    $value = $node.GetCachedPropertyValue($property, $true)
    if ([object]::ReferenceEquals($value, $Element::NotSupported)) { $null } else { $value }
}

function Add-Elements($node, [int] $level, [string] $window) {
    foreach ($child in $node.CachedChildren) {
        if ($script:elements.Count -ge $MaxElements) { $script:isCut = $true; return }
        $current = $child.Cached
        $type = $current.ControlType.ProgrammaticName -replace '^ControlType\.', ''
        $inside = $window

        if ($type -eq 'Window') { $inside = if ($current.ClassName -eq '#32770') { 'dialog' } else { 'window' } }

        if (-not $current.IsOffscreen -and $type -ne 'TitleBar' -and $type -ne 'ScrollBar') {
            $toggle = Get-Cached $child ([Windows.Automation.TogglePattern]::ToggleStateProperty)
            $selected = Get-Cached $child ([Windows.Automation.SelectionItemPattern]::IsSelectedProperty)
            $expanded = Get-Cached $child ([Windows.Automation.ExpandCollapsePattern]::ExpandCollapseStateProperty)

            # Isi kata sandi tidak pernah diminta. Sebagian aplikasi malah memberikannya sebagai nama kolomnya.
            $isPassword = Test-Password $current
            $box = $current.BoundingRectangle
            $script:elements.Add(@{
                box = $(if ($NeedsPicture -and -not $box.IsEmpty) { [int] $box.X, [int] $box.Y, [int] $box.Width, [int] $box.Height } else { $null })
                id = $child.GetCachedPropertyValue($Element::RuntimeIdProperty) -join '.'
                type = $type
                name = $(if ($isPassword -and $type -ne 'Edit') { '' } else { "$($current.Name)" })
                key = "$($current.AutomationId)"
                level = $level
                inside = $inside
                isPassword = $isPassword
                isClickable = $child.GetCachedPropertyValue($Element::IsInvokePatternAvailableProperty) -eq $true
                isEnabled = $current.IsEnabled
                isReadOnly = (Get-Cached $child ([Windows.Automation.ValuePattern]::IsReadOnlyProperty)) -eq $true
                value = $(if (-not $isPassword -and $type -in 'Edit', 'Document', 'ComboBox', 'Slider', 'Spinner', 'ProgressBar') { Get-Value $child } else { $null })
                state = $(if ($null -ne $toggle) { "$toggle" } elseif ($selected -eq $true) { 'Selected' } elseif ("$expanded" -eq 'Expanded') { 'Expanded' } else { $null })
            })
        }

        # Isi kolom dan dokumen sudah diambil utuh.
        if ($type -notin 'Edit', 'Document', 'ScrollBar') { Add-Elements $child ($level + 1) $inside }
    }
}

# Jendela utamanya, ditambah dialog dan menu yang sedang terbuka di atasnya.
function Read-Window($window) {
    $handle = [IntPtr] $window.Current.NativeWindowHandle
    if ([Win]::IsIconic($handle)) { [void] [Win]::ShowWindow($handle, 4); Start-Sleep -Milliseconds 300 }
    $title = "$($window.Current.Name)"
    $processId = $window.Current.ProcessId
    $script:elements = New-Object Collections.Generic.List[object]
    $script:isCut = $false

    $above = @(Get-Windows | Where-Object {
        $other = [IntPtr] $_.Current.NativeWindowHandle
        $other -ne $handle -and $_.Current.ProcessId -eq $processId -and ([Win]::GetWindow($other, 4) -eq $handle -or $_.Current.ControlType.ProgrammaticName -eq 'ControlType.Menu')
    })
    $roots = @($above) + $(if ($window.Current.IsEnabled -or -not $above.Count) { $window })

    foreach ($root in $roots) {
        $cached = $root.GetUpdatedCache($script:cache)
        $isDialog = $cached.Cached.ClassName -eq '#32770'
        if ($root -ne $window) { $script:elements.Add(@{ type = 'Window'; name = "$($cached.Cached.Name)"; level = 0; inside = '' }) }
        Add-Elements $cached 1 $(if ($isDialog) { 'dialog' } else { '' })
    }

    @{ handle = $handle.ToInt64(); title = $title; elements = $script:elements.ToArray(); isCut = $script:isCut }
}

# Tangkapan jendelanya hanya diambil kalau diizinkan, dan kalau isinya tidak diberitahukan ke Windows atau memang diminta.
function Write-View($window, $view = (Read-Window $window)) {
    if ($request.picture -eq 'always' -or ($request.picture -eq 'auto' -and -not (Test-Readable))) { $view.picture = Read-Picture $window }
    Write-Result $view
}

function Find-Element($window) {
    $id = [int[]] ($request.id -split '\.')
    $condition = New-Object Windows.Automation.PropertyCondition($Element::RuntimeIdProperty, $id)
    $found = $window.FindFirst('Subtree', $condition)

    if (-not $found) {
        foreach ($other in Get-Windows | Where-Object { $_.Current.ProcessId -eq $window.Current.ProcessId }) {
            $found = $other.FindFirst('Subtree', $condition)
            if ($found) { break }
        }
    }

    if (-not $found) { Stop-With 'gone' }

    $type = $found.Current.ControlType.ProgrammaticName -replace '^ControlType\.', ''
    # Yang dinilai dan disetujui adalah elemen dengan nama dan jenis ini.
    if ($type -ne $request.type -or "$($found.Current.Name)" -ne "$($request.name)" -or (Test-Password $found.Current)) { Stop-With 'changed' }
    if (-not $found.Current.IsEnabled) { Stop-With 'disabled' }
    $found
}

function Get-Pattern($node, [string] $name) {
    $pattern = $null
    if ($node.TryGetCurrentPattern(([type] "Windows.Automation.$name")::Pattern, [ref] $pattern)) { $pattern }
}

# Aplikasi yang menampilkan dialog baru menjawab setelah dialognya ditutup, jadi jawabannya tidak ditunggu lama.
function Invoke-Briefly([scriptblock] $action, $argument) {
    $shell = [PowerShell]::Create().AddScript($action.ToString()).AddArgument($argument)
    $wait = $shell.BeginInvoke()

    if ($wait.AsyncWaitHandle.WaitOne(2500)) {
        try { [void] $shell.EndInvoke($wait) } catch { }
        if ($shell.HadErrors) { return $false }
    }

    $true
}

function Set-Front($window, $node) {
    $handle = [IntPtr] $window.Current.NativeWindowHandle
    if ([Win]::IsIconic($handle)) { [void] [Win]::ShowWindow($handle, 9) }
    [void] [Win]::SetForegroundWindow($handle)
    if ($node) { try { $node.SetFocus() } catch { } }
    Start-Sleep -Milliseconds 200

    # Ketikan tidak boleh masuk ke jendela lain.
    $front = [Win]::GetForegroundWindow()
    $owner = [Win]::GetWindow($front, 4)
    if ($front -ne $handle -and $owner -ne $handle) {
        try { $window.SetFocus(); Start-Sleep -Milliseconds 200 } catch { }
        if ([Win]::GetForegroundWindow() -ne $handle) { Stop-With 'behind' }
    }
}

function Send-Keys([string] $keys) {
    $focused = $Element::FocusedElement
    if (Test-Password $focused.Current) { Stop-With 'password' }
    [Windows.Forms.SendKeys]::SendWait($keys)
}

function Invoke-Click($window, $node) {
    foreach ($try in @(
        @('InvokePattern', { param($p) $p.Invoke() }),
        @('TogglePattern', { param($p) $p.Toggle() }),
        @('SelectionItemPattern', { param($p) $p.Select() }),
        @('ExpandCollapsePattern', { param($p) if ($p.Current.ExpandCollapseState -eq 'Expanded') { $p.Collapse() } else { $p.Expand() } })
    )) {
        $pattern = Get-Pattern $node $try[0]
        if ($pattern -and (Invoke-Briefly $try[1] $pattern)) { return }
    }

    # Tidak ada cara lain, jadi mouse dipakai sebentar.
    $point = New-Object Windows.Point
    if (-not $node.TryGetClickablePoint([ref] $point)) { Stop-With 'unclickable' }
    Set-Front $window $null
    $target = New-Object Drawing.Point([int] $point.X, [int] $point.Y)
    $under = $Element::FromPoint($point)
    if ($under.Current.ProcessId -ne $node.Current.ProcessId) { Stop-With 'behind' }
    $before = [Windows.Forms.Cursor]::Position
    [Windows.Forms.Cursor]::Position = $target
    [Win]::mouse_event(2, 0, 0, 0, [UIntPtr]::Zero)
    [Win]::mouse_event(4, 0, 0, 0, [UIntPtr]::Zero)
    Start-Sleep -Milliseconds 60
    [Windows.Forms.Cursor]::Position = $before
}

# Di aplikasi pesan, Enter mengirim dan Shift+Enter hanya membuat baris baru. Tab bisa berpindah ke kolom lain.
function ConvertTo-Keys([string] $text) {
    [regex]::Replace($text, '[+^%~(){}\[\]]', '{$0}') -replace "`r?`n", '+{ENTER}' -replace "`t", '    '
}

function Set-Text($window, $node) {
    $text = "$($request.text)"
    $node = Get-Field $node
    $value = Get-Pattern $node 'ValuePattern'
    $range = Get-Pattern $node 'RangeValuePattern'

    if ($range -and -not $value) {
        try { $range.SetValue([double]::Parse($text, [Globalization.CultureInfo]::InvariantCulture)); return } catch { }
    }

    if ($value -and -not $value.Current.IsReadOnly) {
        try { $value.SetValue($text) } catch { }
        if (Test-Text $node $text) { return }
    }

    # Sebagian kolom hanya menerima ketikan keyboard. Di sel tabel, Ctrl+A malah memilih seluruh tabelnya.
    if (($node.Current.ControlType.ProgrammaticName -replace '^ControlType\.', '') -notin 'Edit', 'Document', 'ComboBox', 'Spinner') { Stop-With 'unfilled' }
    Set-Front $window $node
    if (-not (Test-Focus $node)) { Stop-With 'behind' }
    Send-Keys '^a'
    if ($text -eq '') { Send-Keys '{DELETE}' } else { Send-Keys (ConvertTo-Keys $text) }
    Start-Sleep -Milliseconds 150
    if (-not (Test-Text $node $text)) { Stop-With 'unfilled' }
}

function Get-CurrentText($node) {
    $pattern = Get-Pattern $node 'TextPattern'
    if ($pattern) { return $pattern.DocumentRange.GetText(-1) }
    $pattern = Get-Pattern $node 'ValuePattern'
    if ($pattern) { $pattern.Current.Value }
}

function Test-Text($node, [string] $wanted) {
    $clean = { param($t) ("$t" -replace '[\r\n]+', "`n").Trim() }
    (& $clean (Get-CurrentText $node)) -eq (& $clean $wanted)
}

function Test-Focus($node) {
    $focused = $Element::FocusedElement
    [Windows.Automation.Automation]::Compare($focused, $node) -or $node.Current.HasKeyboardFocus
}

function Select-Option($node) {
    $expand = Get-Pattern $node 'ExpandCollapsePattern'
    if ($expand) { try { $expand.Expand(); Start-Sleep -Milliseconds 250 } catch { } }
    $isOption = New-Object Windows.Automation.OrCondition(
        (New-Object Windows.Automation.PropertyCondition($Element::ControlTypeProperty, [Windows.Automation.ControlType]::ListItem)),
        (New-Object Windows.Automation.PropertyCondition($Element::ControlTypeProperty, [Windows.Automation.ControlType]::RadioButton)))
    $options = @($node.FindAll('Descendants', $isOption))
    $wanted = "$($request.text)".Trim()
    $option = @($options | Where-Object { $_.Current.Name -eq $wanted })[0]
    if (-not $option) { $option = @($options | Where-Object { $_.Current.Name -like "*$([Management.Automation.WildcardPattern]::Escape($wanted))*" })[0] }
    $select = if ($option) { Get-Pattern $option 'SelectionItemPattern' }
    if ($select) { $select.Select() }
    if ($expand) { try { $expand.Collapse() } catch { } }
    if (-not $select) { Write-Result @{ problem = 'option'; options = @($options | Select-Object -First 40 | ForEach-Object { $_.Current.Name }) } }
}

function Invoke-Scroll($window, $node) {
    $areas = if ($node) { @($node) } else { @($window.FindAll('Subtree', (New-Object Windows.Automation.PropertyCondition($Element::IsScrollPatternAvailableProperty, $true)))) }
    $best = $null
    foreach ($area in $areas) {
        $scroll = Get-Pattern $area 'ScrollPattern'
        if ($scroll -and $scroll.Current.VerticallyScrollable) {
            $size = $area.Current.BoundingRectangle.Width * $area.Current.BoundingRectangle.Height
            if (-not $best -or $size -gt $best.size) { $best = @{ size = $size; scroll = $scroll } }
        }
    }
    if (-not $best) {
        if (-not $NeedsPicture) { Stop-With 'unscrollable' }
        Invoke-Wheel $window
        return
    }
    $best.scroll.Scroll([Windows.Automation.ScrollAmount]::NoAmount, $(if ($request.text -eq 'atas') { [Windows.Automation.ScrollAmount]::LargeDecrement } else { [Windows.Automation.ScrollAmount]::LargeIncrement }))
}

function Get-AppWindows {
    foreach ($window in Get-Windows) {
        try {
            if ($window.Current.Name -and $window.Current.ControlType.ProgrammaticName -in 'ControlType.Window', 'ControlType.Pane' -and $window.Current.ClassName -notin 'Shell_TrayWnd', 'Progman', 'WorkerW') {
                $app = Get-WindowApp $window
                @{ handle = $window.Current.NativeWindowHandle; title = $window.Current.Name; key = $app.key; file = $app.file; name = $app.name; elevated = $app.elevated }
            }
        } catch { }
    }
}

try {
    switch ($request.do) {
        # Jendela yang terbuka dan isi menu Start. Hanya dipakai aplikasi untuk mencari namanya, tidak diteruskan ke model.
        'list' {
            $folder = (New-Object -ComObject Shell.Application).NameSpace('shell:AppsFolder')
            $installed = foreach ($item in $folder.Items()) {
                $target = "$($item.ExtendedProperty('System.Link.TargetParsingPath'))"
                @{ id = $item.Path; name = $item.Name; target = $target }
            }
            Write-Result @{ windows = @(Get-AppWindows); installed = @($installed) }
        }
        'open' {
            $handle = $request.handle

            if (-not $handle) {
                # Nomornya berasal dari daftar menu Start. Lewat Explorer, supaya aplikasinya tidak ikut tertutup bersama Chatbot.
                & "$env:SystemRoot\explorer.exe" "shell:AppsFolder\$($request.id)"
                $limit = [Diagnostics.Stopwatch]::StartNew()
                $known = @($request.known)
                while (-not $handle -and $limit.Elapsed.TotalSeconds -lt 20) {
                    Start-Sleep -Milliseconds 400
                    $all = @(Get-AppWindows)
                    $handle = @($all | Where-Object { $_.key -eq $request.key })[0].handle
                }
                if (-not $handle) {
                    $new = @($all | Where-Object { $known -notcontains $_.handle })[0]
                    Write-Result @{ problem = 'unopened'; found = $new }
                }
                Start-Sleep -Milliseconds 700
            }

            $window = Get-Window $handle
            $view = Read-Window $window
            # Aplikasi berbasis web baru menyusun isinya setelah ada yang memintanya.
            if ($view.elements.Count -lt 15) { Start-Sleep -Milliseconds 1200; $view = Read-Window $window }
            Write-View $window $view
        }
        'read' { Write-View (Get-Window $request.handle) }
        default {
            $window = Get-Window $request.handle
            if ([Win]::IsIconic([IntPtr] $request.handle)) { [void] [Win]::ShowWindow([IntPtr] $request.handle, 4); Start-Sleep -Milliseconds 300 }
            $node = if ($request.id -and -not $request.spot) { Find-Element $window }
            $before = @(Get-OwnWindows)

            switch ($request.do) {
                'klik' { if ($request.spot) { Invoke-Spot $window } else { Invoke-Click $window $node } }
                'ketik' {
                    if ($request.spot) {
                        # Tidak ada yang memberi tahu apakah ini kolom, jadi isinya tidak dikosongkan dulu.
                        Invoke-Spot $window
                        Start-Sleep -Milliseconds 200
                        Send-Keys ((ConvertTo-Keys $request.text) + $(if ($request.enter) { '{ENTER}' }))
                    } else {
                        Set-Text $window $node
                    }
                    if ($request.enter -and -not $request.spot) { Set-Front $window $node; if (-not (Test-Focus $node)) { Stop-With 'behind' }; Send-Keys '{ENTER}' }
                }
                'pilih' { Select-Option $node }
                'gulir' { if ($request.spot) { Invoke-Wheel $window } else { Invoke-Scroll $window $node } }
                'pintasan' { Set-Front $window $null; Send-Keys $request.keys }
            }

            Wait-Calm $window

            # Misalnya jendela tulis pesan, atau jendela utama yang menggantikan jendela masuk.
            $new = @(Get-OwnWindows | Where-Object { $before -notcontains $_ })
            if ($new.Count) { Write-View (Get-Window $new[0]) }
            if (-not [Win]::IsWindow([IntPtr] $request.handle)) { Write-Result @{ isClosed = $true } }
            Write-View $window
        }
    }
} catch {
    Write-Result @{ problem = 'failed'; detail = "$($_.Exception.Message)" }
}
