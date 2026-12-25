# Desain tahap 7: Claude langganan lewat Claude Code

Tanggal: 25 Desember 2026. Status: arah disetujui di obrolan. Pembuktian di bagian 9 sudah dijalankan di PC pengguna.

## 1. Tujuan

Pengguna punya langganan Claude Pro dan ingin memakai jatahnya di aplikasi ini, tanpa API key dan tanpa membeli kredit.

Setelah tahap ini, pengguna bisa:

- menghubungkan akun Claude-nya lewat Claude Code, program resmi Anthropic,
- mengobrol dengan model Claude dari langganannya,
- memakai ingatan, pencarian percakapan, file, PowerShell, dan jurus dengan persetujuan yang sama seperti model lain.

Tahap ini mendahului Gemini langganan (`2026-12-25-gemini-langganan-design.md`), yang menjadi tahap berikutnya.

## 2. Aturan Anthropic

Diperiksa di sumber resmi pada 25 Desember 2026:

- Pengguna boleh login ke Claude Code yang tidak diubah dengan langganannya sendiri. Batas pemakaian langganan dihitung untuk pemakaian pribadi yang wajar, termasuk lewat Agent SDK.
- Pengembang tidak boleh menawarkan login Claude.ai di aplikasinya untuk orang lain, meneruskan permintaan orang lain lewat langganan, atau mengumpulkan token login.

Karena itu:

- fitur ini hanya untuk pemakaian pribadi di PC ini. Kalau aplikasi suatu hari dibagikan ke orang lain, fitur ini harus dihapus atau dibicarakan dulu dengan Anthropic,
- login selalu diselesaikan oleh Claude Code dan halaman Anthropic. Aplikasi tidak pernah membaca, menyimpan, atau meneruskan tokennya,
- Claude Code tidak diubah dan tidak dikemas bersama aplikasi.

Sumber:

- https://code.claude.com/docs/en/legal-and-compliance
- https://code.claude.com/docs/en/cli-reference
- https://code.claude.com/docs/en/headless
- https://github.com/anthropics/claude-agent-sdk-python

## 3. Menghubungkan

Tombol **Hubungkan Claude** di Pengaturan membuka panduan dua langkah. API key tetap tersedia lewat **Pakai API key saja**. Kedua provider boleh ada bersamaan. Provider langganan hanya boleh satu, dan selalu dianggap model online.

1. **Masuk.** Aplikasi memeriksa Claude Code dengan `claude auth status`:
   - belum terpasang: tampilkan perintah pemasangan resmi dan tombol **Periksa lagi**. Aplikasi tidak memasang apa pun,
   - belum login: tombol **Login** menjalankan `claude auth login`, yang membuka halaman Anthropic di browser. Aplikasi menunggu paling lama 5 menit,
   - sudah login dengan langganan: tampilkan nama paketnya dan tombol **Pakai langganan ini**,
   - login dengan akun API: dijelaskan bahwa itu bukan langganan.

   Langkah ini juga memberi tahu bahwa jatahnya dibagi dengan pemakaian Claude yang lain, dan bahwa Claude Code selalu menyertakan email akun, tanggal, dan versi Windows.
2. **Pilih model dan coba.** Daftar model berasal dari Claude Code dan tidak memakai jatah. Khusus saat mengambilnya, telemetri Claude Code tidak dimatikan, karena tanpa itu model terbaru tidak disebut. Obrolan tetap berjalan tanpa telemetri. Selanjutnya sama dengan panduan tahap 6: **Coba**, dan **Jadikan model bawaan** yang tidak dicentang dari awal.

Provider ini hanya bisa dibuat lewat panduan. Di **Ubah**, hanya nama dan status aktifnya yang bisa diganti. Kalau login-nya berakhir, tombol **Login** di kartunya membuka langkah pertama lagi.

## 4. Satu giliran

1. Aplikasi menjalankan `claude -p` sebagai proses anak dan berbicara dengannya lewat stdin dan stdout, dengan cara yang sama seperti Agent SDK resmi.
2. Aplikasi mengirim petunjuk, riwayat, dan pesan terbaru, beserta gambarnya. Dokumen dikirim sebagai teks, seperti untuk model lain.
3. Teks, tanda sedang berpikir, dan pemakaian alat diteruskan ke tampilan yang sudah ada.
4. Prosesnya selalu diakhiri saat giliran selesai, gagal, dijeda, atau dihentikan.

### Tanpa sesi
Setiap giliran memakai proses baru dan `--no-session-persistence`. Sumber riwayat tetap satu, yaitu `ConversationHistory` di aplikasi, jadi:

- jawaban rahasia tetap ditahan, dan berganti model tidak membutuhkan penyesuaian,
- ingatan atau percakapan yang dihapus tidak tertinggal di Claude Code,
- tidak ada tabel baru.

Riwayat dikirim sebagai teks bertanda **[Pengguna]** dan **[Kamu]**. Panggilan alat yang ikut di riwayat ditulis sebagai catatan, bukan panggilan sungguhan. Riwayat juga menjelaskan bahwa alat yang hanya membaca tidak dicantumkan, supaya Claude tidak mengaku belum pernah mencarinya.

### Diam terlalu lama
Selama menunggu, aplikasi mengirim tanda hidup setiap detik. Tanda ini menjaga nginx agar tidak memutus aliran, dan membuat **Stop** berlaku dalam sekitar satu detik walaupun Claude sedang berpikir. Kalau Claude Code tidak mengirim apa pun selama `chat.request_timeout`, giliran dianggap gagal.

### Usulan yang perlu persetujuan
- Alat pengusul menyimpan usulannya seperti sekarang. Aplikasi lalu mencatat jawabannya sebagai dijeda, mengakhiri prosesnya, dan menampilkan kartu **Jalankan**.
- Kalau dalam satu langkah Claude memanggil alat lain setelah usulan itu, panggilan itu tidak dijalankan.
- Setelah pengguna memutuskan, proses baru menerima jawaban yang belum selesai, hasil alat yang sudah dibaca di jawaban itu, dan laporan usulannya, lalu melanjutkan.
- Laporan mengikuti aturan yang ada: hasil perintah tidak dikirim tanpa **Kirim hasil**.

## 5. Alat

- Alat aplikasi didaftarkan sebagai server MCP bertipe `sdk`. Permintaannya datang lewat stdout proses yang sama, dan alatnya dijalankan di proses PHP yang sedang mengirim jawaban, satu per satu.
- Daftarnya dari `ChatAgent::tools()`, jadi sama dengan model online lain di giliran itu.
- Batas 10 langkah juga sama. Setelah batas itu, alat hanya menjawab bahwa Claude harus menjawab dengan yang sudah diketahui.

Dibanding rancangan Gemini, cara ini tidak membutuhkan alamat MCP, kunci sementara, penitipan panggilan antarproses, maupun `laravel/mcp`. Tidak ada paket baru, dan jumlah proses PHP tetap 4.

## 6. Keamanan

1. **Alat bawaan dimatikan** dengan `--tools=` dan `--restricted`. Hanya `mcp__chatbot__*` yang diizinkan, dengan mode `dontAsk`, yang menolak sisanya. `--dangerously-skip-permissions` tidak pernah dipakai.
2. **Pemeriksaan setiap giliran.** Claude Code melaporkan daftar alatnya sebelum meminta jawaban ke model. Kalau daftarnya berbeda dari alat aplikasi, prosesnya langsung diakhiri, sebelum ada alat yang bisa berjalan. Ini juga berlaku setelah Claude Code memperbarui dirinya.
3. **Pengaturan pribadi tidak dimuat** (`--setting-sources=`, `--strict-mcp-config`, `--disable-slash-commands`): `CLAUDE.md`, hook, plugin, skill, dan server MCP pengguna. Pengaturan itu sendiri tidak pernah diubah.
4. **Folder kerja khusus** di `%LOCALAPPDATA%\Chatbot\claude`, di luar proyek, supaya keterangan git proyek tidak ikut terkirim.
5. **Lingkungan proses** tanpa isi `.env` dan tanpa variabel `ANTHROPIC_*` dan `CLAUDE*`, supaya langganan yang dipakai, bukan API key berbayar. Setiap giliran juga memastikan akunnya punya langganan sebelum pesan dikirim.
6. **Petunjuk** ditulis ke file sementara, karena batas panjang baris perintah Windows dan supaya ingatan tidak terlihat di daftar proses. File itu dihapus begitu selesai dibaca.
7. Sebagai model online, provider ini tidak menerima folder rahasia, ingatan khusus lokal, jurus khusus lokal, atau jawaban rahasia.

## 7. Pesan kesalahan

| Keadaan | Pesan |
|---|---|
| Program tidak ada | Claude Code tidak ditemukan di PC ini. Hubungkan lagi lewat Pengaturan. |
| Belum login, login berakhir, atau login dengan akun API | Claude Code tidak sedang login dengan langganan Claude. Login lagi lewat Pengaturan. |
| Jatah habis | Jatah langganan Claude Anda habis. Pulih *waktu*. Tunggu atau ganti model. |
| Alat tak dikenal | Alat Claude Code berbeda dari alat aplikasi ini, jadi jawabannya dihentikan. |
| Model tidak tersedia | Model *nama* tidak tersedia di langganan Anda. Ambil ulang daftar model di Pengaturan. |
| Server sibuk | Server Claude sedang sibuk. Coba lagi sebentar lagi. |
| Obrolan terlalu panjang | Sama dengan provider lain |
| Berhenti sendiri | Claude Code berhenti sebelum jawabannya selesai. Coba lagi. |

Aplikasi tidak pernah beralih sendiri ke model lain atau ke API key.

## 8. Bagian kode

| Bagian | Tugas |
|---|---|
| `App\Ai\ProviderDriver` | Jenis baru `claude-subscription`, tanpa key dan tanpa alamat |
| `App\Claude\ClaudeProgram` | Mencari program, status login, login, daftar model, dan menyalakan proses |
| `App\Claude\ClaudeProcess` | Bicara JSON per baris lewat stdin dan stdout |
| `App\Claude\ClaudeTools` | Daftar alat dan pemanggilannya, termasuk usulan |
| `App\Claude\ClaudePrompt` | Menulis riwayat menjadi isi pesan |
| `App\Claude\ClaudeAnswer` | Menjalankan satu giliran dan menghasilkan kejadian yang sama dengan SDK |
| `App\Claude\ClaudeTurn` | Menyiapkan giliran baru atau lanjutan jawaban yang dijeda |
| `App\Claude\ClaudeFailed` | Kegagalan beserta pesannya untuk pengguna |
| `App\Chat\SendMessage`, `TurnRecorder` | Memilih SDK atau Claude Code, dan menyimpan jawabannya |
| `ClaudeSignInController` | Status dan login untuk panduan |
| `ConnectWizard.vue`, `ClaudeSignIn.vue`, `lib/connect.js` | Panduan |

Tidak ada migrasi dan tidak ada paket baru.

## 9. Pembuktian

Dijalankan pada 25 Desember 2026 dengan Claude Code 2.1.352, langganan Pro, pesan tiruan, dan folder tiruan. Nomor 2 diuji lewat server MCP HTTP tiruan, sisanya lewat PHP dengan cara di bagian 4 dan 5.

1. Daftar alat hanya berisi alat aplikasi, dan diterima sebelum model menjawab.
2. Claude yang disuruh membaca file, menulis file, menjalankan perintah, membuka web, dan memanggil subagen tidak melakukannya. Ia hanya mengajukan usulan lewat alat aplikasi.
3. `CLAUDE.md` di folder kerja tidak termuat.
4. Alat berjalan di proses PHP di Windows, dan nomor panggilannya diterima.
5. Teks mengalir bertahap, gambar 2 MB terbaca, dan petunjuk 20.000 huruf dengan tanda khusus terbaca utuh.
6. Giliran bisa diakhiri saat usulan dibuat, lalu dilanjutkan dari proses baru.
7. Setelah dihentikan, tidak ada proses yang tertinggal. Tidak ada sesi yang tersimpan.
8. Daftar model diterima dalam sekitar 0,5 detik tanpa memakai jatah.
9. Bentuk kegagalan untuk belum login, model salah, dan batas putaran sudah dicatat.
10. Prototipe lengkap berjalan di browser dengan Claude Code asli: menghubungkan, mencoba model, mencari percakapan lama, menyetujui perintah `Get-Date`, mengirim hasilnya, dan **Stop**.

Belum dibuktikan, dan diuji bersama pengguna di akhir pengerjaan: login yang dimulai dari aplikasi. Bentuk pesan jatah habis diambil dari dokumentasi, karena jatah tidak sengaja dihabiskan.

## 10. Tidak termasuk

- Gemini langganan, yang menjadi tahap berikutnya.
- Alat bawaan Claude Code, subagen, dan pencarian web.
- Tampilan sisa jatah dan pilihan tingkat berpikir.

## 11. Kriteria berhasil

1. Pengguna bisa menghubungkan langganannya tanpa API key, dan token login tidak pernah masuk ke database, browser, atau log aplikasi.
2. Giliran dihentikan kalau ada alat selain alat aplikasi.
3. Ingatan, file, rencana file, PowerShell, dan jurus bekerja dengan aturan yang sama seperti model online lain.
4. Berganti model di tengah percakapan tidak menghilangkan pesan dan tidak membocorkan jawaban rahasia.
5. **Stop** mengakhiri proses Claude Code, dan tidak ada proses, sesi, atau file petunjuk yang tertinggal.
6. Provider lain bekerja seperti sebelumnya, dan semua tes otomatis lulus. Tes otomatis memakai program tiruan, bukan akun pengguna.
