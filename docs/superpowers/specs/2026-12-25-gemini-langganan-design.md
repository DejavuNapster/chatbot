# Desain tahap 8: Gemini langganan lewat Antigravity

Tanggal: 26 Desember 2026. Status: rancangan disetujui di obrolan, dan sudah dibuktikan dengan prototipe di PC pengguna. Menggantikan rancangan 25 Desember, yang memakai sesi tersimpan, tabel baru, dan `laravel/mcp`.

## 1. Tujuan

Pengguna punya langganan Google AI Plus dan ingin memakai jatahnya di aplikasi ini, tanpa API key dan tanpa membeli kredit.

Setelah tahap ini, pengguna bisa:

- menghubungkan akun Google-nya lewat Antigravity CLI (`agy`), program resmi Google,
- mengobrol dengan model Gemini dari langganannya,
- memakai ingatan, pencarian percakapan, file, PowerShell, dan jurus dengan persetujuan yang sama seperti model lain,
- melihat sisa jatahnya di Pengaturan.

Cara kerjanya sama dengan Claude langganan (tahap 7): setiap pesan menjalankan program resminya sebentar, dengan riwayat dari aplikasi.

## 2. Aturan Google

Diperiksa di sumber resmi pada 25 dan 26 Desember 2026. Google melarang aplikasi lain memakai token login Antigravity, mengubah programnya, atau menjadikannya perantara model mentah untuk putaran agen lain. Google mengizinkan program yang tidak diubah dijalankan lewat jalur resminya: Agent Client Protocol (ACP), agen khusus, dan server MCP.

Karena itu:

- putaran agennya tetap milik Antigravity. Aplikasi ini menjadi tampilan dan penyedia alat,
- login selalu diselesaikan oleh Antigravity dan halaman Google. Aplikasi tidak pernah membaca, menyimpan, atau meneruskan tokennya,
- Antigravity tidak diubah dan tidak dikemas bersama aplikasi,
- fitur ini hanya untuk pemakaian pribadi. Kalau aplikasi suatu hari dibagikan ke orang lain, fitur ini harus ditinjau lagi.

Sumber:

- https://antigravity.google/docs/faq
- https://antigravity.google/docs/plans
- https://antigravity.google/docs/ide/extensions/acp
- https://antigravity.google/docs/subagents
- https://antigravity.google/docs/customization-discovery
- https://antigravity.google/docs/permissions
- https://antigravity.google/docs/mcp

## 3. Menghubungkan

Tombol **Hubungkan Gemini** di Pengaturan membuka panduan dua langkah. API key tetap tersedia lewat **Pakai API key saja**. Kedua provider boleh ada bersamaan. Provider langganan hanya boleh satu, dan selalu dianggap model online.

1. **Masuk.** Aplikasi mencari `agy.exe` di `%LOCALAPPDATA%\agy\bin`, lalu di PATH, dan memeriksanya dengan `agy login --status`:
   - belum terpasang: tampilkan perintah pemasangan resmi dan tombol **Periksa lagi**. Aplikasi tidak memasang apa pun,
   - belum login: tombol **Login** menjalankan `agy login`, yang membuka halaman Google di browser. Aplikasi menunggu paling lama 5 menit,
   - sudah login dengan akun Google: tombol **Pakai langganan ini**,
   - login dengan cara lain: dijelaskan bahwa itu bukan langganan.

   Langkah ini juga memberi tahu bahwa jatahnya dibagi dengan pemakaian Antigravity yang lain, dan bahwa Google boleh memakai isi obrolan selama **Enable Telemetry** menyala di pengaturan Antigravity.
2. **Pilih model dan coba.** Daftar model berasal dari Antigravity dan tidak memakai jatah. Selanjutnya sama dengan panduan lain: **Coba**, dan **Jadikan model bawaan** yang tidak dicentang dari awal.

Paket langganannya baru diketahui saat sesi dibuka. Kalau akunnya tidak punya paket, provider tidak disimpan dan pesan tidak dikirim.

### Sisa jatah
Kartu Gemini di Pengaturan menampilkan sisa jatah dan waktu pulihnya, dari `agy usage --json`. Kalau ada beberapa batas, yang ditampilkan yang sisanya paling sedikit. Kalau jawaban sedang ditulis, pemeriksaannya menunggu paling lama 5 detik, lalu menampilkan bahwa jatah belum bisa diperiksa.

## 4. Satu giliran

1. Aplikasi menjalankan `agy acp` sebagai proses anak dan berbicara dengannya lewat stdin dan stdout.
2. Urutannya: pembukaan, sesi baru dengan petunjuk aplikasi, pilihan model, lalu satu pesan berisi riwayat dan pertanyaan, beserta gambarnya. Dokumen dikirim sebagai teks.
3. Teks, tanda sedang berpikir, dan pemakaian alat diteruskan ke tampilan yang sudah ada. Tanda hidup setiap detik juga sama dengan tahap 7.
4. Prosesnya diakhiri dan sesinya dihapus saat giliran selesai, gagal, dijeda, atau dihentikan.

Pesan yang diawali garis miring dianggap perintah oleh Antigravity, misalnya `/compact`. Jadi pesan selalu didahului satu kalimat pembuka dari aplikasi.

### Sesi dihapus setiap kali
Antigravity selalu menyimpan sesi, dan tidak punya pilihan untuk mematikannya. Karena riwayatnya sudah ada di aplikasi:

- sesinya dihapus dengan `agy conversations clean` begitu gilirannya berakhir,
- perintah itu meninggalkan folder berisi salinan percakapan di `~/.gemini/antigravity-cli/brain`, jadi aplikasi menghapus folder itu juga, hanya untuk sesi buatannya sendiri,
- setiap sesi dicatat sebelum pesan dikirim. Kalau prosesnya mati mendadak, sisanya dihapus sebelum sesi berikutnya,
- `agy usage` menyalin awal pesan dari semua sesi yang masih ada ke daftar yang tidak pernah dibersihkan. Jadi jatah hanya diperiksa selagi tidak ada sesi milik aplikasi. Kunci berkas menjaga ini antarproses,
- log Antigravity diarahkan ke folder sementara giliran itu, lalu dihapus.

### Mengakhiri giliran
Pembersihan dipanggil langsung oleh `SendMessage`, bukan hanya lewat `finally` di generator. PHP 8.4 tidak menjalankan `finally` di generator bersarang yang ditinggalkan kalau kejadian terakhirnya datang dari tingkat yang lebih dalam. Tanpa ini, **Stop** meninggalkan sesi.

### Usulan yang perlu persetujuan
Sama dengan tahap 7: usulan disimpan, prosesnya diakhiri, kartu **Jalankan** tampil, lalu proses baru melanjutkan jawabannya setelah pengguna memutuskan.

## 5. Alat

- Antigravity menjalankan satu server alat kecil milik aplikasi, `tool-server.php`, lewat stdin dan stdout. Tidak ada alamat jaringan dan tidak ada paket baru.
- Server itu tidak menjalankan alat. Begitu Gemini memanggil alat, proses yang menulis jawaban menjalankannya dengan batas dan persetujuan aplikasi, menitipkan hasilnya di folder giliran itu, lalu memberi izin. Server hanya meneruskan hasilnya.
- Jadi tidak ada izin untuk alat yang belum dijalankan aplikasi. Kalau usulannya menunggu pengguna, izinnya tidak pernah diberikan.
- Daftar alat dan batas 10 langkahnya sama dengan model online lain.

## 6. Keamanan

1. **Agen khusus** tanpa petunjuk dan alat bawaan (`excludeDefaultComponents: true`), dengan perintah dimatikan. Aturan `GEMINI.md`, `AGENTS.md`, dan server MCP pribadi pengguna tidak ikut termuat.
2. **Folder kerja khusus** di `%LOCALAPPDATA%\Chatbot\antigravity`, di luar proyek, yang hanya berisi agen itu. Antigravity membaca agennya dari folder tempat prosesnya dinyalakan, jadi folder itu harus sama dengan folder sesinya.
3. **Izin.** Hanya alat aplikasi yang diizinkan. Panggilan ke alat lain menghentikan jawabannya. `--dangerously-skip-permissions` tidak pernah dipakai.
4. **Pemeriksaan versi.** Login hanya terbaca dari folder pengguna yang asli, jadi pemisahannya bergantung pada agen khusus itu. Karena Antigravity memperbarui dirinya sendiri, setiap versi diperiksa sekali sebelum menerima pesan pengguna: aturan dan file di folder uji diberi kode acak, lalu Gemini diminta menyebutkannya. Versi itu ditolak kalau kodenya muncul, ada alat lain yang dipanggil, atau petunjuknya jauh lebih panjang dari seharusnya. Pemeriksaan ini memakai sedikit jatah, dan tidak memuat data pengguna.
5. **Lingkungan proses** tanpa isi `.env` dan tanpa variabel `GEMINI*`, `GOOGLE*`, `ANTIGRAVITY*`, dan `AGY*`, supaya langganan yang dipakai, bukan API key berbayar.
6. Sebagai model online, provider ini tidak menerima folder rahasia, ingatan khusus lokal, jurus khusus lokal, atau jawaban rahasia.
7. Pengaturan Antigravity milik pengguna tidak pernah diubah. Email akun yang dilaporkan programnya tidak disimpan atau ditampilkan.

Batasan yang diketahui:

- Empat alat pembantu Antigravity (`call_mcp_tool`, `list_resources`, `read_resource`, `manage_task`) tidak bisa dimatikan. Tanpa server alat lain, alat itu tidak bisa berbuat apa-apa, dan pemanggilannya menghentikan jawaban.
- Hook global di `~/.gemini/config/hooks.json` tetap dijalankan Antigravity. Pengguna saat ini tidak punya hook.
- `--disable-telemetry` hanya berlaku untuk server ACP. **Enable Telemetry** di akun diatur pengguna di Antigravity.

## 7. Pesan kesalahan

| Keadaan | Pesan |
|---|---|
| Program tidak ada | Antigravity CLI tidak ditemukan di PC ini. Hubungkan lagi lewat Pengaturan. |
| Belum login, login berakhir, atau tanpa paket | Antigravity tidak sedang login dengan akun Google. Login lagi lewat Pengaturan. |
| Jatah habis | Jatah langganan Gemini Anda habis. Pulih *waktu*. Tunggu atau ganti model. |
| Alat tak dikenal | Gemini mencoba memakai alat di luar aplikasi ini, jadi jawabannya dihentikan. Coba lagi. |
| Versi tidak lolos pemeriksaan | Antigravity versi *nomor* memuat alat atau petunjuk di luar aplikasi ini, jadi belum dipakai. |
| Model tidak tersedia | Model *nama* tidak tersedia di langganan Anda. Ambil ulang daftar model di Pengaturan. |
| Berhenti sendiri | Antigravity berhenti sebelum jawabannya selesai. Coba lagi. |

Bentuk kesalahan saat jatah habis tidak didokumentasikan. Jadi kalau jawaban gagal, aplikasi menanyakan sisa jatahnya, dan memakai pesan jatah habis kalau memang nol.

Aplikasi tidak pernah beralih sendiri ke model lain atau ke API key.

## 8. Bagian kode

Bagian yang sama untuk Claude dan Gemini dipindahkan dari `app/Claude` ke `app/Programs`, supaya tidak ada kode ganda.

| Bagian | Tugas |
|---|---|
| `App\Programs\AccountProgram`, `AccountPrograms` | Kontrak untuk program resmi, dan pemilihannya menurut jenis provider |
| `App\Programs\ProgramAnswer`, `AnswerSteps` | Kontrak satu jawaban, dan pencatatan langkah serta alatnya |
| `App\Programs\{ProgramTools,ProgramPrompt,ProgramTurn,Waiting}` | Dipindahkan dari `App\Claude` |
| `App\Programs\{JsonLines,ResetTime,ProgramFailed}` | Membaca keluaran program, waktu pulih jatah, dan kegagalan |
| `App\Antigravity\AntigravityProgram` | Mencari program, login, model, jatah, dan menyalakan proses |
| `App\Antigravity\AntigravityProcess` | Bicara ACP dan menitipkan hasil alat |
| `App\Antigravity\AntigravitySessions` | Mencatat dan menghapus sesi buatan aplikasi |
| `App\Antigravity\AntigravityAnswer` | Menjalankan satu giliran |
| `App\Antigravity\AntigravityCheck` | Pemeriksaan versi |
| `App\Antigravity\AntigravityFailed` | Kegagalan beserta pesannya |
| `app/Antigravity/tool-server.php` | Server alat |
| `AccountController`, `/settings/accounts/{driver}` | Status, login, dan jatah untuk semua langganan |
| `AccountSignIn.vue`, `ProviderCard.vue`, `lib/connect.js` | Panduan dan sisa jatah |

Versi yang sudah diperiksa disimpan di tabel `settings` yang sudah ada. Tidak ada migrasi dan tidak ada paket baru.

## 9. Pembuktian

Dijalankan pada 26 Desember 2026 dengan Antigravity 1.6.4, langganan Google AI Plus, pesan tiruan, dan folder tiruan.

1. Agen khusus yang disuruh membaca file, menulis file, menjalankan perintah, membuka web, dan memanggil subagen tidak bisa melakukannya. Aturan dan server MCP pribadi tidak termuat.
2. Pemeriksaan versi menolak agen yang sengaja dirusak, dan meloloskan agen yang benar.
3. Alat berjalan di proses PHP, termasuk dua alat dalam satu langkah dan hasil 12.000 huruf yang diterima utuh.
4. Pesan `/usage` dijawab sebagai pesan biasa.
5. **Stop** di tengah kalimat menghapus proses, sesi, dan folder gilirannya dalam sekitar 0,6 detik.
6. Prototipe lengkap berjalan di browser: menghubungkan, mencoba model, ingatan, membaca file, rencana file, jurus, menyetujui `Get-Date` lalu melanjutkan jawabannya, **Stop**, dan berganti ke model lokal dan kembali. Jawaban dari folder rahasia tidak sampai ke Gemini.
7. Setelah semua uji, tidak ada sesi yang tersimpan, daftar milik Antigravity tidak bertambah, dan email akun tidak ada di halaman, database, maupun log.

Belum dibuktikan:

- Login yang dimulai dari aplikasi. Mengujinya mengubah login Antigravity pengguna. Jalan cadangannya `agy login` di PowerShell.
- Bentuk kesalahan saat jatah benar-benar habis. Jatah tidak sengaja dihabiskan.

## 10. Tidak termasuk

- Alat bawaan Antigravity, subagen, browser, dan pembuatan gambar.
- Mengubah **Enable Telemetry** dari aplikasi.
- Login akun Google Workspace dan Google Cloud.
- Sisa jatah Claude, karena Claude Code tidak menyediakan cara resmi untuk membacanya dari program lain.

## 11. Kriteria berhasil

1. Pengguna bisa menghubungkan langganannya tanpa API key, dan token login maupun email akun tidak pernah masuk ke database, halaman, atau log aplikasi.
2. Versi Antigravity yang memuat alat atau petunjuk lain tidak menerima pesan pengguna, dan panggilan alat tak dikenal menghentikan jawaban.
3. Ingatan, file, rencana file, PowerShell, dan jurus bekerja dengan aturan yang sama seperti model online lain.
4. Berganti model di tengah percakapan tidak menghilangkan pesan dan tidak membocorkan jawaban rahasia.
5. Setelah jawaban selesai, dijeda, gagal, atau dihentikan, tidak ada proses, sesi, atau salinan percakapan yang tertinggal di Antigravity.
6. Sisa jatah tampil di Pengaturan.
7. Provider lain, termasuk Claude langganan, bekerja seperti sebelumnya, dan semua tes otomatis lulus. Tes otomatis memakai program tiruan, bukan akun pengguna.
