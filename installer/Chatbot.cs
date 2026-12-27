using System;
using System.Collections.Generic;
using System.Diagnostics;
using System.Drawing;
using System.IO;
using System.Linq;
using System.Net;
using System.Net.NetworkInformation;
using System.Net.Sockets;
using System.Runtime.InteropServices;
using System.Text;
using System.Text.RegularExpressions;
using System.Threading;
using System.Windows.Forms;
using Microsoft.Win32;

/// <summary>Pesannya untuk pengguna.</summary>
class Failure : Exception
{
    public Failure(string message) : base(message) { }
}

/// <summary>
/// Chatbot.exe: menyiapkan folder data, menyalakan PHP dan nginx, lalu membuka jendelanya.
/// Dibuat oleh buat-pemasang.ps1 dengan kompilator bawaan Windows, jadi hanya memakai C# 5.
/// </summary>
static class Program
{
    [STAThread]
    static int Main(string[] arguments)
    {
        Native.SetProcessDPIAware();
        Application.EnableVisualStyles();

        if (!arguments.Contains("--dari-pemasang") && IsBeingInstalled())
        {
            MessageBox.Show("Chatbot sedang dipasang. Tunggu sampai pemasangannya selesai.", "Chatbot", MessageBoxButtons.OK, MessageBoxIcon.Information);

            return 0;
        }

        if (arguments.Contains("--reset-password"))
        {
            return ResetPassword();
        }

        bool isFirst;
        string setup;

        // chatbot.iss memakai nama ini untuk mengetahui bahwa Chatbot sedang berjalan.
        using (var running = new Mutex(true, "ChatbotTerpasang", out isFirst))
        using (var open = new EventWaitHandle(false, EventResetMode.AutoReset, "ChatbotTerpasang-Buka"))
        {
            if (!isFirst)
            {
                // Tanpa izin ini, Windows tidak membolehkan proses pertama memunculkan jendelanya ke depan.
                Native.AllowSetForegroundWindow(-1);
                open.Set();

                return 0;
            }

            Native.StopChildrenWithThisProcess();
            var window = new StatusWindow(new Server(), open);
            Application.Run(window);
            GC.KeepAlive(running);
            setup = window.Setup;
        }

        // Baru di sini, karena pemasang menolak bekerja selama nama di atas masih dipegang.
        return setup == null ? 0 : Install(setup);
    }

    /// <summary>chatbot.iss membuat nama ini selama pemasang berjalan.</summary>
    static bool IsBeingInstalled()
    {
        Mutex setup;

        if (!Mutex.TryOpenExisting("ChatbotPemasang", out setup))
        {
            return false;
        }

        setup.Dispose();

        return true;
    }

    /// <summary>Pemasangnya hanya bertanya kalau ada masalah, lalu membuka Chatbot lagi karena /BUKA. Dibatalkan di tengah jalan merusak versi yang lama.</summary>
    static int Install(string setup)
    {
        try
        {
            Native.LetChildrenOutliveThisProcess();
            Process.Start(new ProcessStartInfo(setup, "/SILENT /NOCANCEL /NORESTART /BUKA=1") { UseShellExecute = false }).Dispose();

            return 0;
        }
        catch (System.ComponentModel.Win32Exception exception)
        {
            MessageBox.Show("Versi baru gagal dipasang. Versi yang sekarang tidak berubah, jadi Chatbot bisa dibuka lagi.\n\n" + exception.Message, "Chatbot", MessageBoxButtons.OK, MessageBoxIcon.Error);

            return 1;
        }
    }

    static int ResetPassword()
    {
        Native.AllocConsole();
        Native.SetConsoleOutputCP(65001);
        Console.Title = "Atur ulang sandi Chatbot";

        try
        {
            var server = new Server();

            if (!server.HasData)
            {
                Console.WriteLine("Belum ada data Chatbot di PC ini. Buka Chatbot dulu.");
            }
            else
            {
                server.WriteSettings(0, 0);
                using (var process = server.Php("artisan account:reset", false))
                {
                    process.WaitForExit();
                }
            }
        }
        catch (Exception exception)
        {
            Console.WriteLine(exception.Message);
        }

        Console.WriteLine();
        Console.WriteLine("Tekan sembarang tombol untuk menutup jendela ini.");
        Console.ReadKey(true);

        return 0;
    }
}

/// <summary>PHP dan nginx, beserta folder datanya.</summary>
class Server
{
    const int FirstWebPort = 8770;
    const int FirstPhpPort = 9170;
    const int PortCount = 20;
    const int MissingLibrary = unchecked((int)0xC0000135);

    readonly string longProgram;
    readonly string program;
    readonly string data;
    readonly List<Process> processes = new List<Process>();
    int phpPort;

    public string Url { get; private set; }

    public Server()
    {
        longProgram = AppDomain.CurrentDomain.BaseDirectory.TrimEnd('\\');
        program = SafePath(longProgram);
        var folder = Environment.GetEnvironmentVariable("CHATBOT_DATA");

        if (string.IsNullOrEmpty(folder))
        {
            folder = Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData), "Chatbot", "data");
        }

        Directory.CreateDirectory(folder);
        data = SafePath(folder);
    }

    public bool HasData
    {
        get { return File.Exists(data + @"\.env"); }
    }

    public string WindowProfile
    {
        get { return data + @"\jendela"; }
    }

    public string LogFolder
    {
        get { return data + @"\server\logs"; }
    }

    /// <summary>Mengambil permintaan memasang versi baru, yang ditulis aplikasinya setelah memeriksa isi pemasangnya.</summary>
    /// <returns>Alamat pemasangnya, atau kosong kalau tidak ada permintaan.</returns>
    public string TakeSetup()
    {
        var folder = data + @"\pembaruan\";
        var request = folder + "pasang.txt";

        if (!File.Exists(request))
        {
            return null;
        }

        var name = File.ReadAllText(request);
        // Dihapus dulu, supaya pemasang yang gagal tidak dijalankan berulang-ulang.
        File.Delete(request);

        return Regex.IsMatch(name, @"\AChatbot-Setup-\d+\.\d+\.\d+\.exe\z") && File.Exists(folder + name) ? folder + name : null;
    }

    public bool HasStopped
    {
        get { return processes.Any(process => process.HasExited); }
    }

    /// <summary>
    /// Benar selama PHP masih mengerjakan permintaan. CloseWait berarti jendelanya sudah ditutup, tetapi pekerjaannya belum selesai.
    /// </summary>
    public bool IsBusy
    {
        get
        {
            return IPGlobalProperties.GetIPGlobalProperties().GetActiveTcpConnections().Any(connection =>
                connection.LocalEndPoint.Port == phpPort
                && (connection.State == TcpState.Established || connection.State == TcpState.CloseWait));
        }
    }

    public void Start(Func<bool> isCancelled)
    {
        var webPort = FreePort(FirstWebPort);
        phpPort = FreePort(FirstPhpPort);
        Url = "http://127.0.0.1:" + webPort;

        WriteSettings(webPort, phpPort);
        Prepare();

        if (isCancelled())
        {
            return;
        }

        processes.Add(Run(program + @"\php\php-cgi.exe", "-c \"" + data + "\\server\\php.ini\" -b 127.0.0.1:" + phpPort, program + @"\app", true));
        processes.Add(Run(program + @"\nginx\nginx.exe", "-p ./ -c nginx.conf", data + @"\server", true));
        WaitUntilReady(isCancelled);
    }

    public void Stop()
    {
        foreach (var process in processes.Where(process => !process.HasExited))
        {
            try
            {
                process.Kill();
                process.WaitForExit(5000);
            }
            catch (InvalidOperationException) { }
            catch (System.ComponentModel.Win32Exception) { }
        }
    }

    public Process Php(string arguments, bool hidden)
    {
        return Run(program + @"\php\php.exe", "-c \"" + data + "\\server\\php.ini\" " + arguments, program + @"\app", hidden);
    }

    public void WriteSettings(int webPort, int phpPort)
    {
        Directory.CreateDirectory(data + @"\server\temp");
        Directory.CreateDirectory(LogFolder);

        foreach (var log in new DirectoryInfo(LogFolder).GetFiles("*.log").Where(log => log.Length > 5 * 1024 * 1024))
        {
            log.Delete();
        }

        foreach (var name in new[] { "nginx.conf", "php.ini" })
        {
            var text = File.ReadAllText(program + @"\server\" + name)
                .Replace("{LONG_PROGRAM}", ForSettings(longProgram, name))
                .Replace("{PROGRAM}", ForSettings(program, name))
                .Replace("{DATA}", ForSettings(data, name))
                .Replace("{WEB_PORT}", webPort.ToString())
                .Replace("{PHP_PORT}", phpPort.ToString());

            File.WriteAllText(data + @"\server\" + name, text, new UTF8Encoding(false));
        }
    }

    /// <summary>Alamat di nginx.conf diapit tanda kutip satu, yang juga boleh ada di nama folder Windows.</summary>
    static string ForSettings(string path, string name)
    {
        path = path.Replace('\\', '/');

        return name == "nginx.conf" ? path.Replace("'", "\\'") : path;
    }

    void Prepare()
    {
        using (var process = Php("artisan app:prepare --no-ansi --timezone=" + Native.TimeZone(), true))
        {
            var errors = new StringBuilder();
            process.ErrorDataReceived += (sender, line) => errors.AppendLine(line.Data);
            process.BeginErrorReadLine();
            var output = process.StandardOutput.ReadToEnd();
            process.WaitForExit();

            if (process.ExitCode == MissingLibrary)
            {
                throw new Failure("Microsoft Visual C++ Redistributable tidak ditemukan. Jalankan lagi pemasang Chatbot.");
            }

            if (process.ExitCode != 0)
            {
                var message = (output + errors).Trim();
                throw new Failure(message == "" ? "Folder data gagal disiapkan." : message.Substring(0, Math.Min(message.Length, 700)));
            }
        }
    }

    void WaitUntilReady(Func<bool> isCancelled)
    {
        var watch = Stopwatch.StartNew();
        HttpStatusCode? status;

        while ((status = StatusOf(Url)) == null)
        {
            if (isCancelled())
            {
                return;
            }

            if (HasStopped || watch.Elapsed.TotalSeconds > 90)
            {
                throw new Failure("Servernya tidak bisa dinyalakan.");
            }

            Thread.Sleep(200);
        }

        if (status != HttpStatusCode.OK)
        {
            throw new Failure("Halamannya gagal dibuka (kode " + (int)status + ").");
        }

        // Laravel membuat file tampilan saat pertama dipakai. Kalau jendelanya yang pertama membukanya, beberapa proses PHP
        // berebut membuat file yang sama dan halamannya gagal. Halaman galat memakai tampilan lain, jadi dibuka juga.
        StatusOf(Url + "/halaman-yang-tidak-ada");
    }

    /// <returns>Kosong kalau servernya belum menjawab.</returns>
    static HttpStatusCode? StatusOf(string url)
    {
        try
        {
            var request = (HttpWebRequest)WebRequest.Create(url);
            request.Proxy = null;
            request.Timeout = 30000;

            using (var response = (HttpWebResponse)request.GetResponse())
            {
                return response.StatusCode;
            }
        }
        catch (WebException exception)
        {
            var response = exception.Response as HttpWebResponse;

            return response == null ? (HttpStatusCode?)null : response.StatusCode;
        }
    }

    Process Run(string file, string arguments, string folder, bool hidden)
    {
        if (!File.Exists(file))
        {
            throw new Failure("File program tidak ditemukan: " + file + ". Pasang ulang Chatbot.");
        }

        var capture = hidden && file.EndsWith("php.exe");
        var start = new ProcessStartInfo(file, arguments)
        {
            WorkingDirectory = folder,
            UseShellExecute = false,
            CreateNoWindow = hidden,
            RedirectStandardOutput = capture,
            RedirectStandardError = capture,
        };

        if (capture)
        {
            start.StandardOutputEncoding = start.StandardErrorEncoding = Encoding.UTF8;
        }

        start.EnvironmentVariables["CHATBOT_DATA"] = data;
        start.EnvironmentVariables.Remove("PHPRC");
        start.EnvironmentVariables.Remove("PHP_INI_SCAN_DIR");
        // Beberapa proses PHP sekaligus, supaya tombol Stop tetap dilayani selama jawaban sedang dikirim.
        start.EnvironmentVariables["PHP_FCGI_CHILDREN"] = "4";
        start.EnvironmentVariables["PHP_FCGI_MAX_REQUESTS"] = "0";

        return Process.Start(start);
    }

    static int FreePort(int first)
    {
        for (var port = first; port < first + PortCount; port++)
        {
            var listener = new TcpListener(IPAddress.Loopback, port) { ExclusiveAddressUse = true };

            try
            {
                listener.Start();
                listener.Stop();

                return port;
            }
            catch (SocketException) { }
        }

        throw new Failure("Port " + first + " sampai " + (first + PortCount - 1) + " semuanya dipakai program lain.");
    }

    /// <summary>
    /// PHP untuk Windows tidak bisa memuat ekstensinya dari folder dengan huruf di luar ASCII. Nama pendek 8.3 menghindarinya.
    /// </summary>
    static string SafePath(string path)
    {
        if (path.All(letter => letter < 128))
        {
            return path;
        }

        var result = new StringBuilder(1024);
        Native.GetShortPathName(path, result, result.Capacity);
        var shortPath = result.ToString();

        if (shortPath == "" || shortPath.Any(letter => letter >= 128))
        {
            throw new Failure("Folder " + path + " memuat huruf yang tidak didukung PHP. Pakai folder yang namanya hanya huruf Latin tanpa aksen.");
        }

        return shortPath;
    }
}

/// <summary>Jendela kecil selama Chatbot disiapkan, atau selama pekerjaan terakhirnya diselesaikan.</summary>
class StatusWindow : Form
{
    const int MaxMinutesToFinish = 10;

    readonly Server server;
    readonly EventWaitHandle open;
    readonly Label text = new Label { AutoSize = false, Dock = DockStyle.Fill, TextAlign = ContentAlignment.MiddleLeft };
    readonly ProgressBar progress = new ProgressBar { Style = ProgressBarStyle.Marquee, Dock = DockStyle.Fill };
    readonly Button stop = new Button { Text = "Hentikan sekarang", AutoSize = true, Anchor = AnchorStyles.Right };
    volatile bool isStopping;
    bool isFinished;

    /// <summary>Pemasang versi baru yang harus dijalankan setelah semuanya berhenti, atau kosong.</summary>
    public string Setup { get; private set; }

    public StatusWindow(Server server, EventWaitHandle open)
    {
        this.server = server;
        this.open = open;

        AutoScaleMode = AutoScaleMode.Dpi;
        AutoScaleDimensions = new SizeF(96, 96);
        Font = new Font("Segoe UI", 10);
        Text = "Chatbot";
        Icon = Icon.ExtractAssociatedIcon(Application.ExecutablePath);
        BackColor = Color.White;
        FormBorderStyle = FormBorderStyle.FixedSingle;
        MaximizeBox = MinimizeBox = false;
        StartPosition = FormStartPosition.CenterScreen;
        ClientSize = new Size(400, 150);

        var layout = new TableLayoutPanel { Dock = DockStyle.Fill, Padding = new Padding(20, 14, 20, 14), RowCount = 3 };
        layout.RowStyles.Add(new RowStyle(SizeType.Percent, 100));
        layout.RowStyles.Add(new RowStyle(SizeType.Absolute, 10));
        layout.RowStyles.Add(new RowStyle(SizeType.AutoSize));
        // Barisnya disebutkan, supaya tidak bergeser saat salah satunya disembunyikan.
        layout.Controls.Add(text, 0, 0);
        layout.Controls.Add(progress, 0, 1);
        layout.Controls.Add(stop, 0, 2);
        Controls.Add(layout);

        stop.Click += (sender, e) => Close();
        ShowStatus("Menyiapkan Chatbot…", false, true);
        Shown += (sender, e) => new Thread(Work) { IsBackground = true }.Start();
        FormClosing += (sender, e) =>
        {
            // Menutup jendela ini hanya meminta berhenti. Servernya dimatikan dulu di Work().
            isStopping = true;
            e.Cancel = !isFinished && e.CloseReason == CloseReason.UserClosing;
        };
    }

    void Work()
    {
        string problem = null;

        try
        {
            server.Start(() => isStopping);

            if (!isStopping)
            {
                UseWindow(EdgePath());
            }
        }
        catch (Exception exception)
        {
            problem = exception is Failure ? exception.Message : exception.ToString();
        }

        server.Stop();
        Invoke((Action)(() =>
        {
            if (problem != null)
            {
                Hide();
                MessageBox.Show("Chatbot tidak bisa dijalankan.\n\n" + problem + "\n\nCatatannya ada di " + server.LogFolder, "Chatbot", MessageBoxButtons.OK, MessageBoxIcon.Error);
            }

            isFinished = true;
            Close();
        }));
    }

    /// <summary>Selesai setelah jendelanya ditutup dan tidak ada lagi yang sedang dikerjakan.</summary>
    void UseWindow(string edge)
    {
        var window = Open(edge);
        Stopwatch closed = null;

        if (edge == null)
        {
            ShowStatus("Chatbot terbuka di browser Anda.\nTutup jendela ini untuk menghentikannya.", true, false);
        }
        else
        {
            HideStatus();
        }

        while (!isStopping)
        {
            if (server.HasStopped)
            {
                throw new Failure("Servernya berhenti sendiri. Buka lagi Chatbot.");
            }

            if (open.WaitOne(300) && !BringToFront(window))
            {
                if (window != null)
                {
                    // Edge yang sedang menutup tidak bisa membuka jendela baru.
                    window.WaitForExit(10000);
                    HideStatus();
                }

                window = Open(edge);
                closed = null;
            }

            if (window == null || !window.HasExited)
            {
                Setup = server.TakeSetup();

                if (Setup != null)
                {
                    ShowStatus("Menyiapkan versi baru…", false, true);
                    CloseWindow(window);

                    return;
                }

                continue;
            }

            closed = closed ?? Stopwatch.StartNew();

            if (!server.IsBusy || closed.Elapsed.TotalMinutes > MaxMinutesToFinish)
            {
                return;
            }

            if (closed.Elapsed.TotalSeconds > 3)
            {
                ShowStatus("Chatbot menyelesaikan pekerjaan terakhirnya, lalu berhenti sendiri.", true, true);
            }
        }
    }

    /// <returns>Kosong kalau dibuka di browser biasa, karena penutupannya tidak bisa diketahui.</returns>
    Process Open(string edge)
    {
        if (edge == null)
        {
            // Lewat Explorer, supaya browsernya tidak ikut tertutup bersama program ini.
            Process.Start(new ProcessStartInfo("explorer.exe", server.Url) { UseShellExecute = false }).Dispose();

            return null;
        }

        // Tanpa msImplicitSignin dan --disable-sync, Edge masuk sendiri dengan akun Microsoft di Windows,
        // lalu menyalin data penjelajahan pengguna ke profil ini.
        return Process.Start(new ProcessStartInfo(edge,
            "--app=" + server.Url + " --user-data-dir=\"" + server.WindowProfile + "\" --no-first-run --no-default-browser-check"
            + " --disable-background-mode --disable-sync --disable-features=msImplicitSignin,Translate")
        {
            UseShellExecute = false,
        });
    }

    /// <summary>Ditutup seperti oleh pengguna, supaya Edge sempat menyimpan cookie masuknya.</summary>
    static void CloseWindow(Process window)
    {
        if (window != null)
        {
            window.Refresh();
            window.CloseMainWindow();
            window.WaitForExit(5000);
        }
    }

    static bool BringToFront(Process window)
    {
        if (window == null || window.HasExited)
        {
            return false;
        }

        window.Refresh();
        var handle = window.MainWindowHandle;

        if (handle == IntPtr.Zero)
        {
            return false;
        }

        if (Native.IsIconic(handle))
        {
            Native.ShowWindow(handle, 9);
        }

        return Native.SetForegroundWindow(handle);
    }

    static string EdgePath()
    {
        foreach (var root in new[] { Registry.CurrentUser, Registry.LocalMachine })
        {
            using (var key = root.OpenSubKey(@"SOFTWARE\Microsoft\Windows\CurrentVersion\App Paths\msedge.exe"))
            {
                var path = key == null ? null : key.GetValue(null) as string;

                if (path != null && File.Exists(path.Trim('"')))
                {
                    return path.Trim('"');
                }
            }
        }

        return null;
    }

    void ShowStatus(string message, bool canStop, bool isWorking)
    {
        OnWindow(() =>
        {
            text.Text = message;
            stop.Visible = canStop;
            progress.Visible = isWorking;
            Show();
        });
    }

    void HideStatus()
    {
        OnWindow(Hide);
    }

    void OnWindow(Action action)
    {
        if (InvokeRequired)
        {
            Invoke(action);
        }
        else
        {
            action();
        }
    }
}

static class Native
{
    [DllImport("user32.dll")] public static extern bool SetProcessDPIAware();
    [DllImport("user32.dll")] public static extern bool AllowSetForegroundWindow(int process);
    [DllImport("user32.dll")] public static extern bool SetForegroundWindow(IntPtr window);
    [DllImport("user32.dll")] public static extern bool ShowWindow(IntPtr window, int command);
    [DllImport("user32.dll")] public static extern bool IsIconic(IntPtr window);
    [DllImport("kernel32.dll")] public static extern bool AllocConsole();
    [DllImport("kernel32.dll")] public static extern bool SetConsoleOutputCP(uint codePage);
    [DllImport("kernel32.dll", CharSet = CharSet.Unicode)] public static extern int GetShortPathName(string path, StringBuilder result, int size);

    [DllImport("kernel32.dll", CharSet = CharSet.Unicode)] static extern IntPtr CreateJobObject(IntPtr security, string name);
    [DllImport("kernel32.dll")] static extern bool SetInformationJobObject(IntPtr job, int kind, ref JobLimits limits, int size);
    [DllImport("kernel32.dll")] static extern bool AssignProcessToJobObject(IntPtr job, IntPtr process);
    [DllImport("icu.dll", CharSet = CharSet.Unicode, CallingConvention = CallingConvention.Cdecl)] static extern int ucal_getDefaultTimeZone(StringBuilder result, int size, out int error);

    [StructLayout(LayoutKind.Sequential)]
    struct JobLimits
    {
        public long ProcessTime, JobTime;
        public uint Flags;
        public UIntPtr MinimumMemory, MaximumMemory;
        public uint ProcessCount;
        public UIntPtr Affinity;
        public uint Priority, Scheduling;
        public ulong ReadCount, WriteCount, OtherCount, ReadBytes, WriteBytes, OtherBytes;
        public UIntPtr ProcessMemory, JobMemory, PeakProcessMemory, PeakJobMemory;
    }

    const uint KillOnClose = 0x2000;
    const uint SilentBreakaway = 0x1000;

    static IntPtr job;

    /// <summary>Semua proses yang dinyalakan program ini ikut berakhir bersamanya, termasuk kalau program ini dimatikan paksa.</summary>
    public static void StopChildrenWithThisProcess()
    {
        // Sengaja tidak ditutup. Windows menutupnya saat program ini berakhir, dan itulah yang menghentikan proses lainnya.
        job = CreateJobObject(IntPtr.Zero, null);

        if (LimitJob(KillOnClose))
        {
            AssignProcessToJobObject(job, Process.GetCurrentProcess().Handle);
        }
    }

    /// <summary>Hanya berlaku untuk proses yang dinyalakan sesudahnya. Yang sudah berjalan tetap ikut berakhir.</summary>
    public static void LetChildrenOutliveThisProcess()
    {
        LimitJob(KillOnClose | SilentBreakaway);
    }

    static bool LimitJob(uint flags)
    {
        const int extendedLimits = 9;
        var limits = new JobLimits { Flags = flags };

        return SetInformationJobObject(job, extendedLimits, ref limits, Marshal.SizeOf(limits));
    }

    /// <summary>Zona waktu Windows dengan nama yang dikenal PHP, misalnya Asia/Makassar.</summary>
    public static string TimeZone()
    {
        try
        {
            var name = new StringBuilder(128);
            int error;
            ucal_getDefaultTimeZone(name, name.Capacity, out error);

            return error <= 0 && Regex.IsMatch(name.ToString(), @"^[A-Za-z0-9_+\-/]+$") ? name.ToString() : "UTC";
        }
        catch (DllNotFoundException)
        {
            return "UTC";
        }
        catch (EntryPointNotFoundException)
        {
            return "UTC";
        }
    }
}
