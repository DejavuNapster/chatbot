# Desain Tahap 1: Chat Multi-Model

Tanggal: 2026-12-25
Status: menunggu tinjauan pengguna

## 1. Gambaran besar

Aplikasi chatbot pribadi yang berjalan di PC pengguna. Konsep akhirnya adalah asisten yang bisa diajari ("jurus") dengan satu ingatan yang bisa dipakai oleh banyak model AI.

Aplikasi dibangun dalam enam tahap. Setiap tahap punya spesifikasi dan rencana kerja sendiri.

1. **Chat multi-model (dokumen ini)**
2. Memori jangka panjang
3. Tools untuk file, folder, dan kondisi PC
4. Perintah PowerShell dengan izin
5. Jurus: tugas yang diajarkan sekali lalu bisa dipanggil lagi
6. Login ChatGPT lewat OAuth

### Tujuan tahap 1

- Mengobrol dengan model dari Claude, Gemini, OpenAI, dan server apa pun yang kompatibel dengan API OpenAI, termasuk LM Studio.
- Mengganti model di tengah obrolan tanpa kehilangan riwayat.
- Mengirim gambar dan dokumen.
- Menyimpan dan membuka kembali percakapan.

### Tidak termasuk tahap 1

Memori jangka panjang, tools, PowerShell, jurus, OAuth, suara, pembuatan gambar, banyak pengguna, dan pengemasan sebagai aplikasi desktop.

## 2. Teknologi

| Bagian | Pilihan |
|---|---|
| Backend | Laravel 13, PHP 8.4 |
| Akses model AI | Laravel AI SDK (`laravel/ai` 1.x) |
| Tampilan | Vue + Inertia, Tailwind CSS 4 |
| Database | SQLite |
| Server lokal | Laravel Herd |

Aplikasi dijalankan lewat Herd, bukan `php artisan serve`. Server bawaan PHP di Windows hanya melayani satu permintaan sekaligus, sehingga tombol Stop tidak akan berfungsi selama jawaban sedang dikirim. Kalau aplikasi Herd tidak dibuka, `jalankan.bat` menjalankan PHP dan nginx milik Herd di `http://localhost:8000`.

Pustaka pembaca PDF, DOCX, dan XLSX dipilih saat menyusun rencana kerja, dengan syarat berjalan di PHP murni tanpa program tambahan.

## 3. Komponen backend

| Komponen | Tugas | Bergantung pada |
|---|---|---|
| `ProviderRegistry` | Mengubah data provider di database menjadi provider SDK lewat `Ai::build()` | Tabel `providers` |
| `ModelCatalog` | Tes koneksi dan mengambil daftar model dari tiap jenis provider | `ProviderRegistry` |
| `ChatAgent` | Agent SDK dengan `RemembersConversations` dan instruksi dasar | SDK |
| `PrepareMessagesForModel` | Middleware agent: menyisipkan teks dokumen dan menyesuaikan gambar dengan kemampuan model | Tabel `uploads` |
| `DocumentTextExtractor` | Mengambil teks dari dokumen, satu kelas pembaca untuk tiap format | Pustaka pembaca |
| `SendMessage` | Menjalankan satu giliran obrolan: streaming, berhenti, dan menyimpan hasil | `ChatAgent`, `ProviderRegistry` |
| `ErrorTranslator` | Mengubah exception menjadi pesan bahasa Indonesia yang jelas | - |
| `EnsureLocalAccess` | Middleware HTTP yang menolak akses dari luar PC ini | - |

## 4. Data

### `providers`

| Kolom | Keterangan |
|---|---|
| `id` | |
| `name` | Nama yang tampil, misalnya "LM Studio" |
| `driver` | `anthropic`, `gemini`, `openai`, atau `openai-compatible` |
| `url` | Wajib untuk `openai-compatible`, opsional untuk lainnya |
| `api_key` | Terenkripsi, opsional untuk `openai-compatible` |
| `is_active` | |

### `provider_models`

| Kolom | Keterangan |
|---|---|
| `id`, `provider_id` | |
| `model` | ID model, unik dalam satu provider |
| `label` | Nama tampilan, opsional |
| `supports_images` | Bisa diubah pengguna. Awalnya aktif untuk Claude, Gemini, dan OpenAI, serta nonaktif untuk `openai-compatible` |
| `is_enabled` | Tampil di pemilih model |
| `is_default` | Hanya satu model yang menjadi bawaan |

### `uploads`

| Kolom | Keterangan |
|---|---|
| `id` | UUID |
| `conversation_id` | Kosong sampai pesannya dikirim |
| `original_name`, `path`, `mime`, `size` | |
| `kind` | `image` atau `document` |
| `extracted_text` | Hanya untuk dokumen |
| `is_truncated` | Bernilai benar kalau teks dipotong |

### Percakapan

Percakapan memakai tabel bawaan SDK, yaitu `agent_conversations` dan `agent_conversation_messages`. Alur izin tools di tahap 3 membutuhkan percakapan yang bisa dilanjutkan dari riwayat, jadi tabel ini tidak diganti dengan buatan sendiri.

- Pemilik percakapan adalah satu pengguna lokal yang dibuat otomatis.
- Label model pada setiap jawaban diambil dari kolom `meta`, sehingga tetap tampil walaupun provider-nya sudah dihapus.
- Judul diambil dari 60 karakter pertama pesan pertama, tanpa memanggil AI. Judul bisa diubah.

## 5. Alur mengirim pesan

1. Browser mengunggah file lebih dulu. Server memvalidasi, menyimpan, dan mengambil teks dokumen, lalu mengembalikan ID upload.
2. Browser mengirim teks pesan, ID upload, dan ID model.
3. `SendMessage` membangun provider dari database dan menjalankan `ChatAgent` secara streaming.
4. `PrepareMessagesForModel` menyusun pesan yang dikirim ke model. Pesan yang tersimpan di database tidak berubah.
   - Dokumen diubah menjadi teks yang diawali nama filenya.
   - Kalau model tidak mendukung gambar, gambar di riwayat diganti menjadi `[gambar: nama-file]`.
5. Server meneruskan event ke browser sebagai Server-Sent Events, dan teks tampil bertahap.
6. Setelah selesai, SDK menyimpan jawaban.

### Menghentikan jawaban

- Setiap giliran punya ID. Tombol **Stop** mengirim permintaan terpisah yang menandai ID tersebut untuk berhenti.
- `SendMessage` memeriksa tanda itu di setiap event. Kalau ada, streaming dihentikan.
- SDK baru menyimpan jawaban setelah stream selesai. Karena itu, `SendMessage` sendiri yang menyimpan potongan teks sebagai jawaban berstatus `completed` dengan penanda `stopped: true` di `meta`. Dengan begitu potongan tersebut tetap terbaca sebagai riwayat.
- Kalau dihentikan sebelum ada teks, tidak ada jawaban yang disimpan. Pesan pengguna tetap ada.
- Menutup tab tidak sama dengan Stop. Jawaban tetap diselesaikan di server dan tersimpan.

### Mengganti model

Pemilih model berlaku untuk pesan berikutnya. Percakapan yang dibuka kembali memakai model dari jawaban terakhir. Kalau model itu sudah tidak ada, model bawaan yang dipakai.

## 6. File

| Jenis | Format |
|---|---|
| Gambar | JPG, PNG, WebP |
| Dokumen | PDF, DOCX, XLSX, TXT, MD, CSV |

- Maksimal 25 MB per file dan 10 file per pesan.
- Jenis file diperiksa dari isinya, bukan hanya dari ekstensinya.
- Teks dokumen dibatasi 100.000 karakter. Kalau dipotong, pengguna diberi tahu di samping nama file.
- PDF tanpa teks ditolak dengan saran untuk mengunggahnya sebagai gambar.
- Semua provider menerima dokumen dalam bentuk teks, termasuk Claude dan Gemini, supaya perilakunya sama saat model diganti.
- File disimpan di disk privat dan hanya bisa dibuka lewat aplikasi.
- Menghapus percakapan juga menghapus file di dalamnya.
- File yang diunggah tetapi tidak pernah dikirim dihapus setelah 24 jam. Pembersihan berjalan saat ada unggahan baru.

## 7. Tampilan

**Halaman obrolan**
- Sisi kiri: tombol obrolan baru, pencarian judul, daftar percakapan, dan tautan ke pengaturan.
- Bagian atas: judul yang bisa diubah dan pemilih model.
- Bagian tengah: pesan, dengan nama model pada setiap jawaban. Jawaban ditampilkan sebagai Markdown, dan HTML di dalamnya disaring.
- Bagian bawah: lampiran, kotak pesan, dan tombol Kirim yang berubah menjadi Stop saat bot menjawab.
- Kalau ada gambar di pesan dan model terpilih tidak mendukung gambar, peringatan muncul dan tombol Kirim nonaktif sampai model diganti atau gambar dihapus.

**Halaman pengaturan**
- Tambah, ubah, dan hapus provider.
- Tombol **Tes koneksi** dan **Ambil daftar model**. ID model juga bisa ditambahkan manual.
- API key yang tersimpan hanya ditampilkan sebagai "sudah diisi".

**Pertama kali dibuka**
Kalau belum ada provider, halaman obrolan mengarahkan pengguna untuk menambahkannya.

## 8. Penanganan error

| Keadaan | Pesan kepada pengguna |
|---|---|
| API key salah | API key ditolak, dengan tautan ke pengaturan |
| Kuota atau batas permintaan habis | Batas penyedia tercapai, coba lagi nanti atau ganti model |
| Server lokal tidak bisa dihubungi | Server belum menyala, dengan alamat yang dicoba |
| Model tidak ditemukan | Model tidak tersedia, sarankan mengambil ulang daftar model |
| Percakapan melebihi kapasitas model | Obrolan terlalu panjang untuk model ini |
| Koneksi terputus di tengah jawaban | Jawaban terputus, dan teks yang sudah diterima tetap tampil |
| Lainnya | Pesan umum, dengan rincian teknis di log tanpa API key |

Tombol **Coba lagi** mengirim ulang pesan terakhir beserta lampirannya. Giliran yang gagal diganti, sehingga pesan pengguna tidak tercatat dua kali.

## 9. Keamanan

- `EnsureLocalAccess` hanya menerima permintaan dari alamat loopback dengan nama host yang terdaftar. Header penerusan seperti `X-Forwarded-For` diabaikan.
- Tidak ada halaman login. Permintaan yang lolos pemeriksaan otomatis memakai pengguna lokal.
- API key dienkripsi di database, tidak dikirim ke browser, dan tidak ditulis ke log.
- Perlindungan CSRF bawaan Laravel tetap aktif.
- Pesan dan file dikirim ke penyedia model yang dipilih. Hanya model lokal yang membuat data tetap berada di PC.

## 10. Pengujian

**Tes otomatis**, dengan jawaban tiruan dari SDK tanpa memanggil API sungguhan:
- Provider: menyimpan, enkripsi API key, dan API key tidak ikut terkirim ke browser.
- Pengiriman pesan: streaming, riwayat, ganti model, dan label model.
- Stop: potongan jawaban tersimpan dan terbaca sebagai riwayat pada giliran berikutnya.
- Error dan **Coba lagi**: pesan tidak tercatat dua kali.
- File: setiap format, batas ukuran, pemotongan teks, dan PDF tanpa teks.
- Middleware pesan: teks dokumen disisipkan dan gambar diganti saat tidak didukung.
- Akses: permintaan dari alamat atau host lain ditolak.

**Uji langsung:**
- Streaming dan Stop lewat Herd. Ini dikerjakan paling awal karena bergantung pada perilaku server.
- Percakapan penuh dengan LM Studio, termasuk mengirim dokumen dan gambar.
- Claude, Gemini, dan OpenAI diuji setelah pengguna mengisi API key masing-masing.

## 11. Kriteria selesai

1. Pengguna bisa menambahkan LM Studio dari halaman pengaturan, mengambil daftar modelnya, dan mengobrol dengan jawaban yang tampil bertahap.
2. Dalam satu percakapan, pengguna bisa berganti dari satu provider ke provider lain, dan model kedua mengetahui isi obrolan sebelumnya.
3. Pengguna bisa bertanya tentang isi PDF, DOCX, dan XLSX, serta tentang gambar pada model yang mendukungnya.
4. Stop menghentikan jawaban dan potongannya masih ada setelah halaman dimuat ulang.
5. Saat LM Studio dimatikan, muncul pesan yang jelas dan **Coba lagi** berhasil setelah server dinyalakan.
6. Semua tes otomatis lulus.
