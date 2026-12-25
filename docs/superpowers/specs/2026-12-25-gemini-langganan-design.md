# Desain tahap 8: Gemini langganan lewat Antigravity

Tanggal: 25 Desember 2026. Status: disetujui di obrolan, tetapi ditunda sampai Claude langganan (tahap 7) selesai. Pembuktian di bagian 9 belum dijalankan. Bagian sesi dan alat ditinjau lagi setelah tahap 7.

## 1. Tujuan

Pengguna punya langganan Google AI Plus dan ingin memakai jatahnya di aplikasi ini, tanpa API key dan tanpa membeli kredit.

Setelah tahap ini, pengguna bisa:

- menghubungkan akun Google-nya lewat Antigravity CLI, program resmi Google,
- mengobrol dengan model Gemini dari langganannya,
- memakai ingatan, pencarian percakapan, file, PowerShell, dan jurus dengan persetujuan yang sama seperti model lain.

Claude langganan dikerjakan lebih dulu, di `2026-12-25-claude-langganan-design.md`.

## 2. Kenapa lewat Antigravity

Diperiksa di sumber resmi pada 25 Desember 2026. Google melarang aplikasi lain memakai token login Antigravity, mengubah programnya, atau menjadikannya perantara model mentah untuk putaran agen lain. Google mengizinkan program yang tidak diubah dijalankan lewat jalur resminya, termasuk diberi tampilan sendiri lewat Agent Client Protocol (ACP), agen khusus, dan server MCP.

Karena itu:

- putaran agennya tetap milik Antigravity. Aplikasi ini hanya menjadi tampilan dan penyedia alat,
- aplikasi tidak pernah membaca, menyimpan, atau meneruskan token login,
- Antigravity tidak dikemas bersama aplikasi. Pengguna memasangnya sendiri dari Google.

Ini memperbaiki bagian 2 spesifikasi tahap 6, yang menyebut semua pemakaian ulang login melanggar aturan. Yang dilarang adalah memakai tokennya di luar program resmi.

Sumber:

- https://antigravity.google/docs/faq
- https://antigravity.google/docs/plans
- https://antigravity.google/docs/ide/extensions/acp
- https://antigravity.google/docs/subagents
- https://antigravity.google/docs/customization-discovery
- https://antigravity.google/docs/permissions
- https://antigravity.google/docs/mcp

## 3. Menghubungkan

Di Pengaturan ada tombol **Hubungkan Gemini (langganan)**, terpisah dari Gemini dengan API key. Keduanya boleh ada bersamaan. Provider ini selalu online, dan hanya boleh ada satu.

1. **Pasang.** Aplikasi mencari `agy.exe` di `%LOCALAPPDATA%\agy\bin`, lalu di PATH. Kalau tidak ada, panduan menampilkan perintah pemasangan resmi untuk dijalankan pengguna, dan tombol **Periksa lagi**. Aplikasi tidak memasang apa pun sendiri.
2. **Login.** Tombol **Login** meminta Antigravity membuka halaman Google di browser. Kalau sudah pernah login, langkah ini dilewati. Panduan menyebutkan bahwa Google memakai percakapan untuk mengembangkan produknya, dan menunjukkan pengaturan **Enable Telemetry** untuk mematikannya.
3. **Periksa alat.** Aplikasi memastikan agen hanya punya alat dari aplikasi ini. Kalau ada alat lain, provider tidak disimpan. Langkah ini memakai sedikit jatah.
4. **Pilih model.** Daftarnya dari akun pengguna. Selanjutnya sama dengan panduan tahap 6: **Coba**, dan **Jadikan model bawaan** yang tidak dicentang dari awal.

Antigravity memperbarui dirinya sendiri. Versi yang sudah diperiksa dicatat, dan langkah 3 diulang sebelum giliran pertama setelah versinya berubah.

## 4. Satu giliran

1. Aplikasi menjalankan `agy acp` sebagai proses anak, lalu membuka sesi baru atau melanjutkan sesi percakapan itu.
2. Pesan dikirim bersama gambarnya. Dokumen dikirim sebagai teks, seperti untuk model lain.
3. Teks jawaban, tanda sedang berpikir, dan pemakaian alat diteruskan ke tampilan yang sudah ada.
4. Prosesnya selalu diakhiri saat giliran selesai, gagal, atau dihentikan.

**Stop** membatalkan giliran lewat ACP, lalu mengakhiri proses beserta anaknya kalau belum berhenti dalam 3 detik.

### Sesi
- Sesi disimpan per percakapan, bersama pesan terakhir yang sudah dilihatnya.
- Pesan yang ditulis model lain setelah itu dikirim bersama pesan berikutnya, lewat `ConversationHistory`, jadi jawaban rahasia tetap ditahan.
- Sesi baru dibuat, dengan riwayat dari aplikasi, kalau: sesinya hilang, pesan yang sudah dilihatnya dihapus, atau petunjuknya berubah. Petunjuk mencakup ingatan, folder, jurus, dan izin PowerShell. Dengan begitu, ingatan yang dihapus tidak tertinggal di sesi lama.
- Menghapus percakapan juga menghapus sesinya dengan `agy conversations clean`, termasuk sesi lama yang sudah diganti. Kalau gagal, percakapan tetap terhapus di aplikasi dan sisanya dicoba lagi saat provider dipakai berikutnya.

### Usulan yang perlu persetujuan
- Alat pengusul menyimpan usulannya seperti sekarang. Setelah itu aplikasi mengakhiri giliran, dan kartu **Jalankan** tampil.
- Setelah pengguna memutuskan, sesi yang sama dilanjutkan dengan pesan berisi laporan hasilnya.
- Laporan mengikuti aturan yang sudah ada: hasil perintah tidak dikirim tanpa **Kirim hasil**.

## 5. Alat

- Aplikasi membuka satu alamat MCP dengan `laravel/mcp`. Paket ini dipindahkan dari kebutuhan pengembangan ke kebutuhan utama, dengan versi yang sama (`^1.4`).
- Daftar alatnya sama dengan yang diterima model online lain di giliran itu, dari `ChatAgent::tools()`.
- Batas dan catatan satu giliran hidup di proses yang mengirim jawaban. Jadi permintaan MCP tidak menjalankan alat sendiri: panggilannya dititipkan ke proses jawaban, dijalankan di sana satu per satu, lalu hasilnya dikembalikan.
- Panggilan MCP memakai satu proses PHP tambahan, jadi jumlah proses di `jalankan.ps1` dinaikkan dari 4 ke 8.

## 6. Keamanan

Lapisan, dari yang paling awal:

1. **Agen khusus.** Isinya petunjuk aplikasi ini, tanpa petunjuk dan alat bawaan (`excludeDefaultComponents: true`), dan hanya mendaftarkan alat aplikasi.
2. **Folder kerja khusus** di `%LOCALAPPDATA%\Chatbot\antigravity`, yang hanya berisi agen itu. Letaknya di luar proyek, karena Antigravity juga membaca aturan dari folder induk sampai akar repositorinya. Folder pengguna tidak pernah didaftarkan ke Antigravity.
3. **Izin.** Mode `default`. Permintaan izin untuk alat aplikasi diterima, selain itu ditolak. `--dangerously-skip-permissions` dan mode `auto` tidak pernah dipakai.
4. **Pengawasan.** Kalau ada panggilan ke alat yang tidak dikenal, giliran langsung dihentikan dan pengguna diberi tahu. Lapisan ini bisa terlambat menghentikan alat yang sudah mulai berjalan, jadi tidak menggantikan lapisan 1.

### Pengaturan pribadi pengguna
Antigravity memuat pengaturan pribadi dari `~/.gemini` di semua proyek: aturan `GEMINI.md`, server MCP, hook, plugin, dan skill. Pengguna sudah punya sebagian di antaranya. Kalau ikut termuat, model menerima petunjuk dan alat di luar aplikasi ini.

- Proses dijalankan dengan folder pengguna (`USERPROFILE`) tersendiri di dalam folder kerja khusus, supaya pengaturan pribadi tidak termuat. Berkas login tidak pernah disalin ke sana. Menurut dokumentasinya, login CLI disimpan di Windows Credential Manager, jadi seharusnya tetap terbaca.
- Kalau login ternyata tidak terbaca dengan cara itu, folder pengguna yang asli dipakai, dan pengecualiannya harus terbukti cukup lewat agen khusus. Kalau tidak cukup, rancangan dibicarakan lagi dengan pengguna.
- Pengaturan pribadi itu sendiri tidak pernah diubah atau dihapus.

Selain itu:

- Alamat MCP hanya menerima permintaan dari PC ini dengan kunci acak yang berlaku untuk satu giliran. Kuncinya tidak ditulis ke log.
- Isi `.env` dan `GEMINI_API_KEY` dibuang dari lingkungan prosesnya. Dengan begitu login langganan yang dipakai, bukan API key berbayar.
- Provider ini diperlakukan sebagai model online: folder rahasia, ingatan khusus lokal, jurus khusus lokal, dan jawaban rahasia tidak dikirim.
- Aplikasi tidak mengubah pengaturan Antigravity milik pengguna.
- `--disable-telemetry` selalu dipakai. Ini hanya untuk server ACP, jadi tidak menggantikan pengaturan akun di bagian 3.

## 7. Pesan kesalahan

| Keadaan | Pesan |
|---|---|
| Program tidak ada | Antigravity tidak ditemukan. Pasang lagi lewat Pengaturan |
| Belum login atau login berakhir | Login Google sudah berakhir. Login lagi lewat Pengaturan |
| Jatah habis | Jatah Gemini dari langganan Anda habis. Tunggu jatah berikutnya atau ganti model |
| Alat tak dikenal | Antigravity mencoba memakai alat di luar aplikasi ini, jadi jawabannya dihentikan |
| Program berhenti sendiri | Antigravity berhenti sebelum jawabannya selesai. Coba lagi |

Aplikasi tidak pernah beralih sendiri ke model atau layanan lain. Pemakaian kredit AI setelah jatah habis diatur di Antigravity (`Use AI Credits`) dan bawaannya mati.

## 8. Bagian kode

| Bagian | Tugas |
|---|---|
| `App\Ai\ProviderDriver` | Jenis baru `antigravity`, tanpa key dan tanpa alamat |
| `App\Antigravity\Program` | Mencari program, versinya, dan menyiapkan lingkungan proses |
| `App\Antigravity\AcpClient` | Bicara JSON-RPC lewat stdin dan stdout |
| `App\Antigravity\Session` | Memilih sesi lama atau baru, dan menghapusnya |
| `App\Antigravity\ToolRelay` | Menitipkan panggilan alat ke proses jawaban |
| `App\Antigravity\AntigravityTurn` | Menjalankan satu giliran dan menghasilkan kejadian yang sama dengan SDK |
| `App\Chat\SendMessage` | Memilih SDK atau Antigravity. Pencatatan jawabannya tetap satu |
| Server MCP | Meneruskan daftar dan panggilan alat |
| `ConnectWizard.vue`, `lib/connect.js` | Langkah pasang, login, dan periksa |

Satu tabel baru untuk sesi, dan satu kolom di provider untuk versi yang sudah diperiksa. Tidak ada paket yang belum terpasang.

## 9. Pembuktian sebelum rencana kerja

Dijalankan dengan program sungguhan setelah pengguna memasang dan login, dengan pesan tiruan dan folder tiruan:

1. Daftar alat agen khusus hanya berisi alat aplikasi.
2. Agen yang disuruh membaca file, menulis file, menjalankan perintah, membuka web, dan memanggil subagen tidak bisa melakukannya.
3. Agen khusus di folder kerja terbaca tanpa mengubah pengaturan Antigravity milik pengguna, sedangkan `GEMINI.md` dan server MCP pribadi pengguna tidak ikut termuat.
4. Alat MCP dari sesi ACP terpanggil, dan permintaan izinnya bisa dikenali.
5. Teks mengalir bertahap, gambar terbaca, dan pembatalan bekerja.
6. Sesi bisa dilanjutkan dari proses baru, dan bisa dihapus.
7. Login lewat ACP membuka browser dari proses yang berjalan di belakang layar.
8. Bentuk pesan saat jatah habis dicatat kalau kebetulan muncul. Jatah tidak sengaja dihabiskan.

Kalau nomor 1 atau 2 gagal, alat aplikasi tidak disambungkan dan rancangan kembali ke mengobrol saja, dengan persetujuan pengguna. Itu pun hanya kalau alat bawaannya terbukti bisa ditolak dengan cara lain. Kalau nomor lain gagal, bagian terkait dirancang ulang sebelum rencana kerja ditulis.

## 10. Tidak termasuk

- Claude langganan.
- Alat bawaan Antigravity, subagen, browser, dan pembuatan gambar.
- Tampilan sisa jatah.
- Login akun Google Workspace.

## 11. Kriteria berhasil

1. Pengguna bisa menghubungkan langganannya tanpa API key, dan token login tidak pernah masuk ke database, browser, atau log aplikasi.
2. Provider tidak bisa disimpan atau dipakai kalau ada alat selain alat aplikasi.
3. Permintaan izin untuk alat lain ditolak, dan panggilan alat tak dikenal menghentikan giliran.
4. Ingatan, file, rencana file, PowerShell, dan jurus bekerja dengan aturan yang sama seperti model online lain.
5. Berganti model di tengah percakapan tidak menghilangkan pesan dan tidak membocorkan jawaban rahasia.
6. **Stop** mengakhiri proses Antigravity, dan tidak ada proses yang tertinggal.
7. Menghapus percakapan juga menghapus sesinya di Antigravity.
8. Provider lain bekerja seperti sebelumnya, dan semua tes otomatis lulus. Tes otomatis memakai program tiruan, bukan akun pengguna.
