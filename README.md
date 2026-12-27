# Chatbot

Aplikasi obrolan AI pribadi untuk Windows. Satu tempat untuk memakai model lokal, API, serta langganan Claude dan Gemini, dengan ingatan yang sama untuk semuanya. AI-nya juga bisa bekerja dengan file dan perintah di PC Anda, dan meminta persetujuan sebelum mengubah sesuatu.

Aplikasi ini dibuat untuk satu pengguna dan hanya bisa dibuka dari PC tempatnya berjalan.

## Fitur

- **Banyak model dalam satu percakapan.** LM Studio, OpenAI, Claude, Gemini, dan layanan lain yang kompatibel dengan API OpenAI, seperti OpenRouter. Langganan Claude dan Gemini dipakai lewat program resminya, tanpa API key.
- **Ingatan jangka panjang.** Fakta tentang Anda tersimpan dan ikut dipakai semua model. Setiap ingatan bisa dikhususkan untuk model lokal.
- **File dan gambar.** JPG, PNG, WebP, PDF, DOCX, XLSX, TXT, MD, dan CSV, paling besar 25 MB per file dan 10 file per pesan.
- **Bekerja dengan PC.** Membaca kondisi PC, membaca dan merapikan file di folder yang Anda daftarkan, serta menjalankan perintah PowerShell.
- **Memakai aplikasi Windows.** Membuka aplikasi, membaca isi jendelanya, mengeklik, dan mengetik, misalnya di Kalkulator atau Word. Setiap aplikasi baru serta tindakan menyimpan, mengirim, menghapus, dan menutup menunggu persetujuan Anda. Browser harian, PowerShell, File Explorer, dan aplikasi kata sandi selalu ditolak. Aplikasi yang isinya tidak bisa dibaca sebagai teks dibaca dari tangkapan jendelanya, lewat pembaca tulisan bawaan Windows. Ikon tanpa tulisan hanya dikenali model yang bisa melihat gambar.
- **Memakai browser.** Membuka situs, membaca, mengeklik, dan mengisi formulir di jendela browser terpisah. Setiap situs baru dan tindakan penting menunggu persetujuan Anda.
- **Alat (MCP).** Sambungkan server MCP dengan mengisi formulir atau mengimpor JSON.
- **Skill.** Tulis sendiri, simpan dari obrolan, atau impor dari `SKILL.md` dan ZIP.
- **Cadangan.** Simpan semua data ke satu file yang dikunci dengan kata sandi, lalu pulihkan di PC yang sama atau PC lain.
- **Pembaruan dari aplikasinya.** Versi baru diberitahukan di bilah samping, lalu dipasang dengan satu tombol.
- **Kendali percakapan.** Tingkat berpikir, isi pikiran model, sisa kuota, pemakaian konteks, ringkasan otomatis, serta ubah, salin, dan hapus pesan.

## Persyaratan

### Untuk pemasang `.exe`

| Kebutuhan | Keterangan |
|---|---|
| Windows 10 versi 1903 atau lebih baru, atau Windows 11 | 64-bit |
| Ruang disk | Sekitar 125 MB, belum termasuk percakapan dan lampiran |
| Microsoft Edge | Untuk jendela aplikasinya. Tanpa Edge, aplikasi terbuka di browser biasa |
| Google Chrome | Disarankan untuk fitur **Memakai browser**. Tanpa Chrome, fitur itu memakai Edge |
| Minimal satu sumber model | Lihat [Sumber model](#sumber-model) |

PHP dan nginx sudah ada di dalam pemasangnya. Herd, Composer, dan Node.js tidak diperlukan.

### Untuk kode sumber

| Kebutuhan | Versi | Keterangan |
|---|---|---|
| Windows | 10 atau 11, 64-bit | Fitur file, PC, dan PowerShell hanya berjalan di Windows |
| PHP | 8.4.1 atau lebih baru | Ekstensi: `curl`, `dom`, `fileinfo`, `iconv`, `mbstring`, `openssl`, `pdo_sqlite`, `sodium`, `xmlreader`, `zip`. Untuk menjalankan tes, tambah `gd` |
| Composer | 2 | |
| Node.js | 22.13 atau lebih baru, atau 24 | Untuk membuat tampilan dan menjalankan tes |
| Git | | |
| [Laravel Herd](https://herd.laravel.com/windows) | Dengan PHP 8.4 | `jalankan.bat` memakai PHP dan nginx dari Herd. Herd cukup terpasang, tidak perlu dibuka |

Database-nya SQLite, jadi tidak perlu server database.

### Sumber model

Cukup salah satu:

| Sumber | Yang dibutuhkan |
|---|---|
| Model lokal | [LM Studio](https://lmstudio.ai) dengan server lokal menyala dan satu model termuat. Kebutuhan RAM dan kartu grafis mengikuti modelnya |
| API | API key dari OpenAI, Anthropic, Google Gemini, OpenRouter, atau layanan lain yang kompatibel dengan API OpenAI |
| Langganan Claude | [Claude Code](https://claude.com/claude-code) terpasang, lalu masuk dengan akun Claude lewat halaman **Model** |
| Langganan Gemini | [Antigravity CLI](https://antigravity.google/docs/install/) terpasang, lalu masuk dengan akun Google lewat halaman **Model** |

Server MCP bisa membutuhkan program tambahan. Server yang dijalankan dengan `npx`, misalnya, membutuhkan Node.js.

## Memasang dengan file `.exe`

1. Unduh `Chatbot-Setup-<versi>.exe` dari [halaman rilis](https://github.com/DejavuNapster/chatbot/releases/latest), lalu jalankan. Hak administrator tidak diperlukan, kecuali kalau Windows perlu memasang Visual C++ Redistributable.
2. Kalau Windows menampilkan "penerbit tidak dikenal", klik **More info**, lalu **Run anyway**. Pemasangnya belum bertanda tangan digital.
3. Buka **Chatbot** dari menu Start, lalu buat nama dan kata sandi.
4. Tambahkan model di halaman **Model**.

Setiap pemasangan mulai kosong. Untuk memindahkan data dari PC lain, buat file cadangan di halaman **Cadangan** pada PC lama, lalu pulihkan di halaman yang sama pada PC baru. Datanya ada di `%LOCALAPPDATA%\Chatbot\data` dan tidak berubah saat versi baru dipasang.

### Memperbarui

Mulai versi 1.2.0, aplikasi hasil pemasangan memeriksa versi baru sekali sehari. Kalau ada, klik **Versi … tersedia** di bilah samping, lalu **Perbarui sekarang**. Chatbot tertutup, memasang versi baru, lalu terbuka lagi. Pemeriksaannya juga bisa dimulai sendiri di **Panel → Pembaruan**.

Dari versi yang lebih lama, tutup Chatbot, lalu pasang file `.exe` terbaru seperti pertama kali.

## Menjalankan dari kode sumber

Jalankan di PowerShell:

```powershell
git clone https://github.com/DejavuNapster/chatbot.git
cd chatbot
composer setup
```

`composer setup` memasang paket, membuat `.env` dan databasenya, lalu membuat tampilannya. Zona waktunya diatur lewat `APP_TIMEZONE` di `.env`.

Setelah itu, klik dua kali `jalankan.bat`. Aplikasi terbuka di `http://localhost:8000`. Biarkan jendela hitamnya terbuka selama aplikasi dipakai.

Setelah mengambil perubahan terbaru dengan `git pull`:

```powershell
composer install
npm ci
npm run build
php artisan migrate --force
```

Salin `database\database.sqlite` dulu sebelum menjalankan `migrate`, karena semua percakapan Anda ada di file itu.

### Lupa kata sandi

- Dari kode sumber: `php artisan account:reset`
- Dari pemasang: buka **Atur ulang sandi Chatbot** di menu Start

Percakapan, ingatan, dan pengaturan tidak ikut terhapus.

## Keamanan dan privasi

- Server hanya mendengarkan di `127.0.0.1`, jadi perangkat lain di jaringan tidak bisa membukanya. Aplikasi ini tidak dirancang untuk dipasang di internet.
- File cadangan dienkripsi seluruhnya, termasuk API key di dalamnya. Tanpa kata sandinya, file itu tidak bisa dibuka oleh siapa pun.
- API key tersimpan terenkripsi dengan `APP_KEY` di `.env`. Kalau kuncinya hilang, API key harus diisi ulang.
- AI hanya bisa membuka folder yang Anda daftarkan.
- Perintah PowerShell dan penghapusan file selalu menunggu persetujuan. File yang dihapus masuk ke Recycle Bin.
- Di mode **Otomatis**, perubahan file kecil yang bisa dibatalkan berjalan tanpa bertanya.
- Alat MCP meminta persetujuan setiap kali dipakai, kecuali yang Anda tandai **Langsung jalan**.
- Sekali sehari, aplikasi menanyakan versi terbaru ke `api.github.com`. Tidak ada data Anda yang dikirim. File pembaruan hanya dijalankan kalau SHA-256-nya cocok dengan catatan rilisnya.
- Pesan dan lampiran dikirim ke penyedia model yang Anda pilih. Dengan model lokal, semuanya tetap di PC Anda, kecuali yang dikirim oleh alat MCP yang Anda pasang.

## Pengembangan

Dibuat dengan Laravel 13, Inertia 3, Vue 3, Tailwind CSS 4, dan SQLite.

```powershell
php artisan test --compact
npm test
vendor\bin\pint --dirty
```

Rancangan setiap fitur ada di [`docs/superpowers/specs`](docs/superpowers/specs).

### Membuat pemasang

Tambahan yang dibutuhkan: Inno Setup 7.

```powershell
winget install JRSoftware.InnoSetup.7 --scope user
powershell -ExecutionPolicy Bypass -File installer\buat-pemasang.ps1
```

Pemasang dibuat dari commit terakhir, jadi simpan perubahan Anda sebagai commit dulu. Nomor versinya ada di `config\app.php`, dan hasilnya di `installer\hasil`.

Setiap versi dirilis dengan tag `v<versi>`, misalnya `v1.0.0`. File `.exe`-nya dilampirkan di rilis dengan tag yang sama. Aplikasi yang terpasang memeriksa dan mengunduh pembaruannya dari rilis terbaru repo ini.

Versi 1.2.0 dan 1.3.0 mencari pembaruan di repo lama yang sudah tidak ada, jadi tidak bisa memperbarui sendiri. Pasang 1.4.0 atau yang lebih baru secara manual sekali. Percakapan dan pengaturannya tetap ada.
