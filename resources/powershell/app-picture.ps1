# Membaca dan memakai jendela dari tangkapannya, untuk aplikasi yang menggambar tampilannya sendiri. Dimuat oleh use-app.ps1.
# Yang ditangkap hanya jendela aplikasinya, dan gambarnya tidak pernah ditulis ke disk.
Add-Type -AssemblyName System.Drawing, System.Runtime.WindowsRuntime
Add-Type -TypeDefinition @'
using System;
using System.Collections.Generic;
using System.Drawing;
using System.Drawing.Imaging;
using System.Runtime.InteropServices;

public class PictureItem
{
    public string kind { get; set; }
    public string text { get; set; }
    public int x { get; set; }
    public int y { get; set; }
    public int w { get; set; }
    public int h { get; set; }
    public string look { get; set; }

    public PictureItem(string kind, string text, Rectangle box)
    {
        this.kind = kind; this.text = text; x = box.X; y = box.Y; w = box.Width; h = box.Height;
    }

    public Rectangle Box { get { return new Rectangle(x, y, w, h); } }
}

public static class Picture
{
    const int Cell = 4;
    const int MaxSide = 6000;

    [StructLayout(LayoutKind.Sequential)] struct Sides { public int Left, Top, Right, Bottom; }
    [DllImport("user32.dll")] static extern bool PrintWindow(IntPtr window, IntPtr canvas, uint flags);
    [DllImport("user32.dll")] static extern bool GetWindowRect(IntPtr window, out Sides sides);
    [DllImport("user32.dll")] static extern bool ClientToScreen(IntPtr window, ref Point point);
    [DllImport("user32.dll")] static extern int GetWindowLong(IntPtr window, int index);
    [DllImport("user32.dll")] static extern int GetSystemMetrics(int index);

    public static Rectangle Place(long window)
    {
        Sides s;
        GetWindowRect(new IntPtr(window), out s);
        return Rectangle.FromLTRB(s.Left, s.Top, s.Right, s.Bottom);
    }

    /// Letak semua jendela itu di layar.
    public static Rectangle Area(long[] windows)
    {
        var area = Place(windows[0]);
        foreach (var window in windows) { area = Rectangle.Union(area, Place(window)); }
        return new Rectangle(area.X, area.Y, Math.Min(MaxSide, Math.Max(1, area.Width)), Math.Min(MaxSide, Math.Max(1, area.Height)));
    }

    /// Jendela-jendela satu aplikasi dari yang paling belakang, tanpa apa pun yang menutupinya. Bagian rahasia ditutup hitam.
    public static Bitmap Take(long[] windows, Rectangle area, Rectangle[] hidden)
    {
        var image = new Bitmap(area.Width, area.Height, PixelFormat.Format32bppRgb);
        using (var all = Graphics.FromImage(image))
        {
            foreach (var window in windows)
            {
                var place = Place(window);
                if (place.Width < 1 || place.Height < 1) { continue; }
                using (var part = new Bitmap(Math.Min(MaxSide, place.Width), Math.Min(MaxSide, place.Height), PixelFormat.Format32bppRgb))
                {
                    using (var graphics = Graphics.FromImage(part))
                    {
                        var canvas = graphics.GetHdc();
                        PrintWindow(new IntPtr(window), canvas, 2);
                        graphics.ReleaseHdc(canvas);
                    }
                    all.DrawImageUnscaled(part, place.X - area.X, place.Y - area.Y);
                }
            }
            foreach (var secret in hidden) { secret.Offset(-area.X, -area.Y); all.FillRectangle(Brushes.Black, secret); }
        }
        return image;
    }

    /// Batas bawah bilah judul bawaan Windows. Tombol tutupnya bukan bagian dari isi aplikasi.
    public static int TitleBottom(long window)
    {
        var handle = new IntPtr(window);
        if ((GetWindowLong(handle, -16) & 0xC00000) != 0xC00000) { return 0; }
        var client = new Point(0, 0);
        ClientToScreen(handle, ref client);
        return Math.Min(client.Y - Place(window).Y, GetSystemMetrics(4) + GetSystemMetrics(33) + GetSystemMetrics(92));
    }

    static byte[] Greys(Bitmap image, out int width, out int height)
    {
        width = image.Width; height = image.Height;
        var data = image.LockBits(new Rectangle(0, 0, width, height), ImageLockMode.ReadOnly, PixelFormat.Format32bppRgb);
        var raw = new byte[data.Stride * height];
        Marshal.Copy(data.Scan0, raw, 0, raw.Length);
        image.UnlockBits(data);
        var greys = new byte[width * height];
        for (int i = 0; i < greys.Length; i++) { greys[i] = (byte)((raw[i * 4] * 29 + raw[i * 4 + 1] * 150 + raw[i * 4 + 2] * 77) >> 8); }
        return greys;
    }

    /// Rata-rata terang setiap kotak kecil. Cukup untuk tahu apakah bagian ini masih sama.
    static byte[] Look(byte[] greys, int width, int height, Rectangle box)
    {
        int columns = Math.Max(1, box.Width / Cell), rows = Math.Max(1, box.Height / Cell);
        var look = new byte[columns * rows];
        for (int row = 0; row < rows; row++)
        {
            for (int column = 0; column < columns; column++)
            {
                int sum = 0, count = 0;
                for (int y = box.Y + row * Cell; y < box.Y + (row + 1) * Cell; y++)
                {
                    for (int x = box.X + column * Cell; x < box.X + (column + 1) * Cell; x++)
                    {
                        if (x >= 0 && y >= 0 && x < width && y < height) { sum += greys[y * width + x]; count++; }
                    }
                }
                look[row * columns + column] = (byte)(count == 0 ? 0 : sum / count);
            }
        }
        return look;
    }

    public static bool IsSame(Bitmap image, Rectangle box, string look)
    {
        int width, height, different = 0;
        var before = Convert.FromBase64String(look);
        var now = Look(Greys(image, out width, out height), width, height, box);
        if (before.Length != now.Length) { return false; }
        for (int i = 0; i < now.Length; i++) { if (Math.Abs(now[i] - before[i]) > 32) { different++; } }
        return different <= now.Length / 25;
    }

    public static bool IsAlike(Bitmap first, Bitmap second)
    {
        int width, height, width2, height2, different = 0;
        var a = Greys(first, out width, out height);
        var b = Greys(second, out width2, out height2);
        if (width != width2 || height != height2) { return false; }
        for (int i = 0; i < a.Length; i += 7) { if (Math.Abs(a[i] - b[i]) > 24) { different++; } }
        return different < a.Length / 7 / 500 + 1;
    }

    /// Tulisan, ikon, dan kotak kosong di gambar ini.
    public static PictureItem[] Items(Bitmap image, string[] words, double[] sides, int[] lines, int titleBottom, out bool isBlank)
    {
        int width, height;
        var greys = Greys(image, out width, out height);
        var texts = Texts(words, sides, lines);
        var icons = new List<Rectangle>();
        var boxes = new List<Rectangle>();
        isBlank = true;

        foreach (var shape in Shapes(greys, width, height))
        {
            isBlank = false;
            var box = shape.Key;
            int columns = box.Width / Cell, rows = box.Height / Cell;

            if (box.Width <= 80 && box.Height <= 80)
            {
                if (box.Width >= 12 && box.Height >= 12) { icons.Add(box); }
            }
            else if (box.Width >= 60 && box.Height >= 18 && box.Height <= 400 && box.Width * box.Height < width * height / 3 && shape.Value <= (columns + rows) * 4)
            {
                // Hanya garis tepi, jadi kemungkinan besar kolom isian.
                boxes.Add(box);
            }
        }

        isBlank = isBlank && texts.Count == 0;
        icons = icons.FindAll(delegate(Rectangle icon)
        {
            return !texts.Exists(delegate(PictureItem text) { return Holds(Rectangle.Inflate(text.Box, 6, 6), icon) || Holds(icon, text.Box); })
                && !icons.Exists(delegate(Rectangle other) { return other != icon && other.Contains(icon); });
        });
        boxes = boxes.FindAll(delegate(Rectangle box)
        {
            return !texts.Exists(delegate(PictureItem text) { return Holds(box, text.Box); }) && !icons.Exists(delegate(Rectangle icon) { return Holds(box, icon); })
                && !boxes.Exists(delegate(Rectangle other) { return other != box && box.Contains(other); });
        });

        var items = new List<PictureItem>();
        foreach (var text in texts) { if (items.Count < 400) { items.Add(text); } }
        for (int i = 0; i < icons.Count && i < 80; i++) { items.Add(new PictureItem("icon", "", icons[i])); }
        for (int i = 0; i < boxes.Count && i < 40; i++) { items.Add(new PictureItem("box", "", boxes[i])); }
        items.RemoveAll(delegate(PictureItem item) { return item.y + item.h / 2 < titleBottom; });
        foreach (var item in items) { item.look = Convert.ToBase64String(Look(greys, width, height, item.Box)); }
        return items.ToArray();
    }

    static bool Holds(Rectangle outer, Rectangle inner)
    {
        return outer.Contains(inner.X + inner.Width / 2, inner.Y + inner.Height / 2);
    }

    /// Satu baris dari pembaca Windows bisa memuat beberapa tombol yang berjauhan.
    static List<PictureItem> Texts(string[] words, double[] sides, int[] lines)
    {
        var found = new List<PictureItem>();
        PictureItem last = null;
        for (int i = 0; i < words.Length; i++)
        {
            var box = Rectangle.FromLTRB((int)Math.Floor(sides[i * 4]), (int)Math.Floor(sides[i * 4 + 1]), (int)Math.Ceiling(sides[i * 4 + 2]), (int)Math.Ceiling(sides[i * 4 + 3]));
            if (last != null && lines[i] == lines[i - 1] && box.X - (last.x + last.w) < Math.Max(last.h, box.Height) * 1.3)
            {
                var joined = Rectangle.Union(last.Box, box);
                last.text += " " + words[i]; last.x = joined.X; last.y = joined.Y; last.w = joined.Width; last.h = joined.Height;
            }
            else { last = new PictureItem("text", words[i], box); found.Add(last); }
        }
        // Satu tanda tanpa huruf biasanya ikon yang dikira tulisan.
        found.RemoveAll(delegate(PictureItem item) { return item.text.Length < 2 && !char.IsLetterOrDigit(item.text, 0); });
        return found;
    }

    /// Tepi yang saling bersentuhan, beserta banyaknya kotak kecil yang dilaluinya.
    static List<KeyValuePair<Rectangle, int>> Shapes(byte[] greys, int width, int height)
    {
        int columns = width / Cell + 1, rows = height / Cell + 1;
        var isEdge = new bool[columns, rows];
        for (int y = 0; y < height - 2; y++)
        {
            for (int x = 0; x < width - 2; x++)
            {
                int here = greys[y * width + x];
                if (Math.Abs(here - greys[y * width + x + 2]) > 30 || Math.Abs(here - greys[(y + 2) * width + x]) > 30) { isEdge[x / Cell, y / Cell] = true; }
            }
        }

        var shapes = new List<KeyValuePair<Rectangle, int>>();
        var next = new Stack<Point>();
        for (int y = 0; y < rows; y++)
        {
            for (int x = 0; x < columns; x++)
            {
                if (!isEdge[x, y]) { continue; }
                int left = x, right = x, top = y, bottom = y, size = 0;
                isEdge[x, y] = false;
                next.Push(new Point(x, y));
                while (next.Count > 0)
                {
                    var cell = next.Pop();
                    size++;
                    left = Math.Min(left, cell.X); right = Math.Max(right, cell.X); top = Math.Min(top, cell.Y); bottom = Math.Max(bottom, cell.Y);
                    for (int r = Math.Max(0, cell.Y - 1); r <= Math.Min(rows - 1, cell.Y + 1); r++)
                    {
                        for (int c = Math.Max(0, cell.X - 1); c <= Math.Min(columns - 1, cell.X + 1); c++)
                        {
                            if (isEdge[c, r]) { isEdge[c, r] = false; next.Push(new Point(c, r)); }
                        }
                    }
                }
                shapes.Add(new KeyValuePair<Rectangle, int>(new Rectangle(left * Cell, top * Cell, (right - left + 1) * Cell, (bottom - top + 1) * Cell), size));
            }
        }
        return shapes;
    }
}
'@ -ReferencedAssemblies System.Drawing

# Jendela yang ditangkap, dari yang paling belakang. Pemiliknya selalu ikut, karena letak elemen dihitung dari sana.
function Get-Shot($window) {
    $main = [long] $window.Current.NativeWindowHandle
    $processId = $window.Current.ProcessId
    $above = @(Get-Windows | Where-Object {
        $other = [IntPtr] $_.Current.NativeWindowHandle
        $other -ne [IntPtr] $main -and $_.Current.ProcessId -eq $processId -and -not $_.Current.IsOffscreen -and [Win]::GetWindow($other, 4) -eq [IntPtr] $main
    } | ForEach-Object { [long] $_.Current.NativeWindowHandle })
    [Array]::Reverse($above)
    $windows = [long[]] (@($main) + $above)
    $isPassword = New-Object Windows.Automation.PropertyCondition($Element::IsPasswordProperty, $true)
    $hidden = @(foreach ($secret in $window.FindAll('Subtree', $isPassword)) {
        $box = $secret.Current.BoundingRectangle
        if (-not $box.IsEmpty) { New-Object Drawing.Rectangle([int] $box.X, [int] $box.Y, [int] $box.Width, [int] $box.Height) }
    })
    $area = [Picture]::Area($windows)
    @{ image = [Picture]::Take($windows, $area, [Drawing.Rectangle[]] $hidden); area = $area; place = [Picture]::Place($main); main = $main }
}

function Wait-Async($operation, [type] $kind) {
    $asTask = @([WindowsRuntimeSystemExtensions].GetMethods() | Where-Object { $_.Name -eq 'AsTask' -and $_.GetParameters().Count -eq 1 -and $_.GetParameters()[0].ParameterType.Name -eq 'IAsyncOperation`1' })[0]
    $task = $asTask.MakeGenericMethod($kind).Invoke($null, @($operation))
    [void] $task.Wait(30000)
    $task.Result
}

# Pembaca tulisan bawaan Windows. Kosong kalau tidak ada bahasa yang bisa dibacanya.
function Read-Words($image) {
    [void] [Windows.Media.Ocr.OcrEngine, Windows.Foundation, ContentType = WindowsRuntime]
    [void] [Windows.Graphics.Imaging.BitmapDecoder, Windows.Graphics, ContentType = WindowsRuntime]
    $reader = [Windows.Media.Ocr.OcrEngine]::TryCreateFromUserProfileLanguages()
    if (-not $reader) {
        $language = @([Windows.Media.Ocr.OcrEngine]::AvailableRecognizerLanguages | ForEach-Object { $_ })[0]
        if ($language) { $reader = [Windows.Media.Ocr.OcrEngine]::TryCreateFromLanguage($language) }
    }
    if (-not $reader) { return }

    # Tulisan kecil jauh lebih jarang salah kalau diperbesar dulu.
    $scale = [Math]::Min(2, [Windows.Media.Ocr.OcrEngine]::MaxImageDimension / [Math]::Max($image.Width, $image.Height))
    $large = New-Object Drawing.Bitmap $image, ([int] ($image.Width * $scale)), ([int] ($image.Height * $scale))
    $memory = New-Object IO.MemoryStream
    $large.Save($memory, [Drawing.Imaging.ImageFormat]::Bmp)
    $large.Dispose()
    $memory.Position = 0
    $decoder = Wait-Async ([Windows.Graphics.Imaging.BitmapDecoder]::CreateAsync([IO.WindowsRuntimeStreamExtensions]::AsRandomAccessStream($memory))) ([Windows.Graphics.Imaging.BitmapDecoder])
    $bitmap = Wait-Async ($decoder.GetSoftwareBitmapAsync()) ([Windows.Graphics.Imaging.SoftwareBitmap])
    $result = Wait-Async ($reader.RecognizeAsync($bitmap)) ([Windows.Media.Ocr.OcrResult])

    $words = New-Object Collections.Generic.List[string]
    $sides = New-Object Collections.Generic.List[double]
    $lines = New-Object Collections.Generic.List[int]
    $number = 0
    foreach ($line in @($result.Lines | ForEach-Object { $_ })) {
        $number++
        foreach ($word in @($line.Words | ForEach-Object { $_ })) {
            $box = $word.BoundingRect
            $words.Add($word.Text)
            $lines.Add($number)
            foreach ($side in $box.X, $box.Y, ($box.X + $box.Width), ($box.Y + $box.Height)) { $sides.Add($side / $scale) }
        }
    }
    @{ words = $words.ToArray(); sides = $sides.ToArray(); lines = $lines.ToArray() }
}

function Read-Picture($window) {
    $shot = Get-Shot $window
    # Tunggu sebentar kalau tampilannya masih bergerak, misalnya menu yang sedang terbuka.
    for ($try = 0; $try -lt 4; $try++) {
        Start-Sleep -Milliseconds 150
        $next = Get-Shot $window
        $isCalm = [Picture]::IsAlike($shot.image, $next.image)
        $shot.image.Dispose()
        $shot = $next
        if ($isCalm) { break }
    }

    $read = try { Read-Words $shot.image } catch { $null }
    $words = if ($read) { $read } else { @{ words = [string[]] @(); sides = [double[]] @(); lines = [int[]] @() } }
    $isBlank = $false
    $items = [Picture]::Items($shot.image, [string[]] $words.words, [double[]] $words.sides, [int[]] $words.lines, [Picture]::TitleBottom($shot.main) + $shot.place.Y - $shot.area.Y, [ref] $isBlank)
    $memory = New-Object IO.MemoryStream
    $shot.image.Save($memory, [Drawing.Imaging.ImageFormat]::Png)

    @{
        png = [Convert]::ToBase64String($memory.ToArray())
        screen = @($shot.area.X, $shot.area.Y)
        shift = @(($shot.area.X - $shot.place.X), ($shot.area.Y - $shot.place.Y))
        canRead = [bool] $read
        isBlank = $isBlank
        items = @($items | ForEach-Object { @{ kind = $_.kind; text = $_.text; x = $_.x; y = $_.y; w = $_.w; h = $_.h; look = $_.look } })
    }
}

# Benar kalau Windows diberi tahu isi jendelanya, bukan hanya bingkainya.
function Test-Readable {
    foreach ($part in $script:elements) {
        if ($part.key -in 'Close', 'Minimize', 'Maximize', 'Restore', 'Minimize-Restore', 'Maximize-Restore', 'SystemMenuBar' -or $part.name -in 'System', 'Sistem') { continue }
        if ($part.type -in 'Edit', 'Document') { if ("$($part.value)".Trim() -or $part.isPassword) { return $true } else { continue } }
        if ($part.name -and ($part.isClickable -or $part.type -in 'Button', 'SplitButton', 'CheckBox', 'RadioButton', 'ComboBox', 'Hyperlink', 'MenuItem', 'TabItem', 'ListItem', 'TreeItem', 'DataItem', 'Slider', 'Spinner')) { return $true }
    }
    $false
}

function Invoke-Mouse($window, [Drawing.Point] $target, [scriptblock] $action) {
    # Jendela lain bisa menutupi tempat itu.
    $under = [Win]::GetAncestor([Win]::WindowFromPoint($target), 2)
    if ($under -eq [IntPtr]::Zero -or $Element::FromHandle($under).Current.ProcessId -ne $window.Current.ProcessId) { Stop-With 'behind' }
    $before = [Windows.Forms.Cursor]::Position
    [Windows.Forms.Cursor]::Position = $target
    Start-Sleep -Milliseconds 40
    & $action
    Start-Sleep -Milliseconds 120
    [Windows.Forms.Cursor]::Position = $before
}

function Get-SpotCenter($shot) {
    New-Object Drawing.Point(($shot.place.X + $request.spot.x + [int] ($request.spot.w / 2)), ($shot.place.Y + $request.spot.y + [int] ($request.spot.h / 2)))
}

# Klik hanya kalau tempat itu masih terlihat sama seperti yang dibaca model dan disetujui pengguna.
function Invoke-Spot($window) {
    Set-Front $window $null
    $shot = Get-Shot $window
    $box = New-Object Drawing.Rectangle(($request.spot.x + $shot.place.X - $shot.area.X), ($request.spot.y + $shot.place.Y - $shot.area.Y), $request.spot.w, $request.spot.h)
    if (-not [Picture]::IsSame($shot.image, $box, $request.look)) { Stop-With 'changed' }
    Invoke-Mouse $window (Get-SpotCenter $shot) {
        [Win]::mouse_event(2, 0, 0, 0, [UIntPtr]::Zero)
        Start-Sleep -Milliseconds 40
        [Win]::mouse_event(4, 0, 0, 0, [UIntPtr]::Zero)
    }
}

function Invoke-Wheel($window) {
    Set-Front $window $null
    $place = [Picture]::Place([long] $window.Current.NativeWindowHandle)
    $target = if ($request.spot) { Get-SpotCenter @{ place = $place } } else { New-Object Drawing.Point(($place.X + [int] ($place.Width / 2)), ($place.Y + [int] ($place.Height / 2))) }
    $amount = if ($request.text -eq 'atas') { 480 } else { [uint32] (4294967296 - 480) }
    Invoke-Mouse $window $target { [Win]::mouse_event(0x800, 0, 0, $amount, [UIntPtr]::Zero) }
}
