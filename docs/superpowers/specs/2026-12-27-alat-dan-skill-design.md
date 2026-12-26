# Tahap 13: Alat (MCP) dan Impor Skill

Tanggal: 27 Desember 2026
Status: rancangan disetujui, prototipe selesai diuji di salinan terpisah

## 1. Tujuan

Pengguna bisa menambah kemampuan model dengan dua cara:

- **Alat** dari server MCP, yaitu format yang juga dipakai Claude, VS Code, dan Cursor. Bisa ditulis sendiri atau diimpor dari JSON.
- **Skill** dari berkas `SKILL.md`, folder `.zip`, atau teks yang ditempel, selain ditulis sendiri seperti sekarang.

Keduanya berlaku untuk model lokal, model API, Claude langganan, dan Gemini langganan.

### Di luar cakupan

- Alat buatan sendiri dari skrip PowerShell atau alamat HTTP biasa.
- Login lewat browser (OAuth) ke server MCP. Server web hanya bisa memakai key di header.
- Server web jenis SSE lama, serta prompt dan resource MCP.
- Menjalankan skrip di dalam skill secara otomatis.
- Mengunduh skill atau server dari internet oleh aplikasi ini.

## 2. Keputusan utama

| Keputusan | Pilihan | Alasan |
|---|---|---|
| Klien MCP | `laravel/mcp` 1.4, naik menjadi paket utama | Sudah terpasang lewat Boost, dan resmi dari Laravel |
| Izin awal alat | Selalu menunggu persetujuan | Alat bisa mengubah apa saja, dan keterangannya ditulis pihak lain |
| Izin **Langsung jalan** | Dinyalakan pengguna untuk setiap alat | Alat yang hanya membaca tidak perlu ditanyakan terus |
| Hasil impor server | Tersimpan tetapi belum dijalankan | Perintah lengkapnya harus terlihat dulu |
| Umur proses server | Hidup selama satu jawaban atau satu persetujuan | PHP tidak punya proses yang terus hidup di antara permintaan |
| Isi skill impor | Ditampilkan dulu, tersimpan setelah **Simpan** | Isinya akan dituruti model |

## 3. Hasil uji pendahuluan

Diuji di Windows dengan server contoh resmi MCP (`@modelcontextprotocol/server-everything`):

| Yang diuji | Hasil |
|---|---|
| Lewat `npx` | Bekerja tanpa pembungkus. Pertama 11,9 detik karena mengunduh, berikutnya 1,7 detik |
| Lewat alamat web | 0,2 detik |
| Panggilan `echo` dengan tanda baca khusus | Hasilnya utuh |
| `APP_KEY` dan isi `.env` lain | Tidak ikut ke proses server |
| Proses tersisa setelah selesai | Tidak ada |

## 4. Data

### `tool_servers`

| Kolom | Keterangan |
|---|---|
| `name` | Maksimal 40 huruf, tidak boleh sama |
| `transport` | `program` atau `web` |
| `command`, `args`, `folder` | Untuk program. `args` terenkripsi, karena bisa memuat key |
| `env` | Terenkripsi |
| `url`, `headers` | Untuk web. Terenkripsi |
| `is_active` | Mati berarti alatnya tidak ditawarkan ke model |
| `local_only` | Hanya model lokal |
| `connected_at` | Kosong berarti belum pernah dijalankan dengan isi yang sekarang |
| `problem` | Kesalahan sambungan terakhir, untuk pengguna |

### `server_tools`

| Kolom | Keterangan |
|---|---|
| `tool_server_id`, `name` | Nama asli di servernya |
| `alias` | Nama untuk model, misalnya `github__create_issue`. Hanya huruf kecil, angka, dan garis bawah, dengan dua garis bawah di antara server dan alatnya, maksimal 50, tidak pernah berubah |
| `title`, `description`, `input_schema`, `annotations` | Dari server |
| `is_active` | Ditawarkan ke model |
| `runs_directly` | Tidak menunggu persetujuan |

### `tool_uses`

Satu baris untuk setiap pemakaian, dengan pola yang sama seperti `commands`: percakapan, jawaban, nomor panggilan, alat, nama server dan alat saat dipakai, isian, `is_local`, `is_direct`, `status`, `output`, dan waktunya.

### `skills` dan `skill_files`

- `skill_files`: `skill_id`, `path`, `content`.
- Batas skill naik mengikuti standar Agent Skills:

| Batas | Sebelumnya | Sekarang |
|---|---|---|
| Nama | 50 huruf | 64 huruf |
| Kapan dipakai | 200 huruf | 1.024 huruf |
| Langkah | 4.000 huruf, 100 baris | 20.000 huruf, 500 baris |
| Berkas pendukung | Tidak ada | 30 berkas teks, masing-masing 100.000 huruf |

Daftar skill ikut di setiap pesan, jadi di sana **Kapan dipakai** dipotong di 500 huruf.

## 5. Halaman Alat

Halaman baru di panel, di bawah **Skill**.

### Menambah server

- **Tulis sendiri**: nama, lalu *Program di PC ini* (program, argumen satu per baris, folder, dan variabel) atau *Alamat web* (alamat dan header).
- **Impor JSON**: tempel atau pilih berkas. Yang dikenali: `mcpServers`, `servers` milik VS Code, atau daftar servernya langsung.

Aturan impor:

- Semua server yang bisa dipakai tersimpan sebagai *belum dijalankan*. Yang tidak bisa dipakai disebutkan beserta alasannya.
- `disabled: true` menjadi mati.
- Nama yang sudah ada dilewati, bukan ditimpa.
- Isian seperti `${GITHUB_TOKEN}` atau `${input:token}` harus diganti pengguna dulu. Selama masih ada, server tidak bisa dijalankan.

### Menjalankan pertama kali

Kartu server menampilkan perintah lengkapnya, dengan huruf tersembunyi ditampilkan sebagai kode, lalu:

> Program ini berjalan dengan hak Windows Anda, jadi bisa membaca dan mengubah file Anda. Jalankan hanya kalau Anda percaya pembuatnya.

Tombol **Jalankan dan ambil alatnya** menyambung, mencatat alatnya, lalu menutup programnya lagi. Selama belum ditekan, tidak ada yang berjalan dan tidak ada alat yang ditawarkan.

Mengubah perintah, argumen, folder, variabel, alamat, atau header mengembalikan server ke *belum dijalankan* dan mematikan **Langsung jalan** semua alatnya.

### Mengatur alat

- Setiap alat punya dua sakelar: **Dipakai** dan **Langsung jalan**.
- Paling banyak 40 alat menyala, karena semua keterangannya ikut di setiap pesan. Saat pertama diambil, alat dinyalakan sampai batas itu tercapai.
- **Ambil ulang** memperbarui daftarnya. Alat baru awalnya mati. Alat yang keterangan atau isiannya berubah kehilangan **Langsung jalan**, supaya server tidak bisa mengganti isi alat yang sudah dipercaya.
- Petunjuk dari server, misalnya "hanya membaca" atau "bisa menghapus", ditampilkan sebagai *menurut server*.

### Key

- Nilai variabel dan header tidak pernah dikirim ke browser setelah disimpan. Formulirnya hanya menampilkan namanya dengan keterangan *tersimpan*. Kosong berarti tidak diubah.
- Model tidak menerima perintah, alamat, variabel, maupun header server. Server yang punya alat untuk menampilkan variabelnya sendiri tetap bisa membocorkannya lewat hasil alat itu.
- Permintaan ke server web tidak pernah mengikuti pengalihan, jadi header tidak terkirim ke alamat lain.
- Alamat web harus `https://`, kecuali di PC ini.

## 6. Pemakaian di obrolan

1. Model memanggil alat. Jawabannya dijeda dan kartu tampil: nama alat dan servernya, semua isian secara utuh, serta tombol **Jalankan** dan **Jangan**.
2. **Jalankan** memanggil alatnya. **Stop** menghentikannya.
3. Hasilnya tampil di kartu dan jawabannya dilanjutkan.

Aturannya:

- Untuk model online, kartunya menulis bahwa hasilnya dikirim ke model itu.
- Alat **Langsung jalan** berjalan tanpa jeda, dan kartunya tertutup di bawah jawaban.
- **Langsung jalan** tetap menunggu persetujuan kalau jawabannya sudah memakai data khusus model lokal dan servernya tidak bertanda **Hanya model lokal**. Tanpa ini, isi folder rahasia bisa terkirim ke layanan web tanpa ditanya.
- Mode **Otomatis** di obrolan tidak berlaku untuk alat server.
- Kalau semua usulan di satu jawaban ditolak, jawabannya berhenti di situ, sama seperti perintah PowerShell.
- Alat yang sama dengan isian yang sama tidak bisa diajukan lagi setelah ditolak di jawaban itu.
- Batas waktu satu panggilan 120 detik.
- Hasil untuk model maksimal 20.000 huruf, dan di riwayat 2.000 huruf. Gambar dan suara disebutkan jenisnya saja.
- Hasilnya disampaikan ke model sebagai bahan untuk dibaca, bukan perintah untuk diikuti.

Setiap persetujuan memulai programnya dari awal. Karena itu server yang mengingat keadaan, misalnya browser yang sedang terbuka, kehilangan keadaannya di antara dua persetujuan. Alat **Langsung jalan** di satu jawaban memakai sambungan yang sama.

## 7. Impor skill

### Yang diterima

- `SKILL.md` atau berkas `.md` lain.
- `.zip` berisi satu atau beberapa folder skill, maksimal 5 MB dan 20 skill.
- Teks yang ditempel.

### Yang dibaca

| Di berkas | Menjadi |
|---|---|
| `name` | Nama |
| `description` | Kapan dipakai |
| Isi di bawah bagian awal | Langkah |
| Berkas teks lain di folder itu | Berkas pendukung |
| `compatibility` | Ditampilkan sebagai catatan |
| `allowed-tools` | Diabaikan dan disebutkan, karena skill tidak menambah izin |

Tanpa bagian awal, namanya diambil dari judul pertama dan **Kapan dipakai** dikosongkan untuk diisi pengguna.

### Memeriksa dan menyimpan

- Setiap skill tampil di formulir yang sama dengan **Tulis skill baru**, sehingga bisa diubah dulu. Berkas pendukungnya bisa dibuka satu per satu.
- Berkas yang tidak bisa dipakai, misalnya gambar, disebutkan.
- Kalau namanya sudah ada, tombolnya menjadi **Ganti skill yang ada**.
- Tidak ada yang tersimpan sebelum tombolnya ditekan.

### Berkas pendukung

- Model membacanya dengan alat `baca_file_skill`, per bagian 12.000 huruf seperti `baca_file`. Daftarnya ikut di langkah skill.
- Pengguna bisa membukanya dari halaman Skill sebagai teks biasa.
- Skrip di dalamnya hanya teks dan tidak ada di disk. Model bisa membacanya lalu mengajukan perintah atau file seperti biasa, dan tetap menunggu persetujuan.
- Berkas dari skill **Hanya model lokal** tidak pernah terkirim ke model online.

## 8. Komponen

Kode baru berada di `app/Mcp`, sejajar dengan `app/Pc` dan `app/Skills`.

| Komponen | Tugas |
|---|---|
| `ToolServer`, `ServerTool`, `ToolUse`, `SkillFile` | Model Eloquent |
| `ServerImport` | Membaca JSON menjadi daftar server |
| `ServerConnection` | Menyambung ke satu server dan memanggil alatnya |
| `ProgramTransport` | Proses server: folder kerja, lingkungan tanpa rahasia aplikasi, dan bisa dihentikan |
| `ToolCatalog` | Mengambil dan mencatat daftar alat |
| `TurnTools` | Keadaan alat server selama satu giliran |
| `ToolUseStore`, `ToolUseRunner`, `ToolUseReport` | Menyimpan, menjalankan, dan melaporkan pemakaian |
| `UseServerTool`, `ReadSkillFile` | Alat untuk model |
| `SkillImport` | Membaca berkas, zip, dan teks menjadi skill |
| `ToolServerController`, `ServerToolController`, `ToolUseController`, `SkillImportController` | Halaman dan tombolnya |
| `Tools.vue`, `ToolServerForm.vue`, `ToolServerCard.vue`, `ToolUseCard.vue`, `SkillImport.vue` | Tampilan |

Paket yang naik menjadi paket utama: `laravel/mcp` dan `symfony/yaml`. Keduanya sudah terpasang, jadi tidak ada unduhan baru.

## 9. Kesalahan

| Keadaan | Yang terjadi |
|---|---|
| Program tidak ditemukan | "Program … tidak ditemukan. Pastikan sudah terpasang." |
| Program berhenti sebelum menjawab | Keterangan darinya ditampilkan ke pengguna, tidak ke model |
| Server web menolak key | "Server menolak key-nya", dengan penjelasan bahwa login lewat browser belum didukung |
| Alat menjawab dengan kesalahan | Diteruskan ke model supaya bisa memperbaiki isiannya |
| Batas waktu terlewati | Programnya dihentikan dan model diberi tahu |
| Alat dimatikan atau servernya dihapus saat menunggu persetujuan | **Jalankan** ditolak dengan penjelasan, dan **Jangan** tetap bisa |
| Aplikasi mati saat alat berjalan | Ditandai terhenti setelah batas waktunya lewat |
| Zip rusak, terlalu besar, atau tanpa `SKILL.md` | Dijelaskan, dan tidak ada yang tersimpan |

Server alat yang bermasalah tidak pernah menggagalkan jawaban yang tidak memakainya, karena daftar alatnya diambil dari database.

## 10. Pengujian

- Tes otomatis memakai server MCP tiruan di `tests/Fixtures`, tanpa internet.
- Pemeriksaan browser di salinan terpisah: impor JSON, menjalankan pertama kali, persetujuan, **Langsung jalan**, **Stop**, impor `SKILL.md` dan `.zip`, layar ponsel.
- Pemakaian sungguhan dengan model lokal, Claude langganan, dan Gemini langganan, memakai server contoh resmi.

### Hasil prototipe

| Yang diuji dengan server contoh resmi | Lokal | Claude Haiku 5.5 | Gemini Helium |
|---|---|---|---|
| Langsung jalan | Lolos | Lolos | Lolos |
| Menunggu persetujuan, lalu dilanjutkan | Lolos | Lolos | Lolos |
| Alat langsung jalan selama 80 detik | Tidak diuji | Lolos | Lolos |
| **Stop** di tengah alat langsung jalan | Lolos | Lolos | Lolos |

Model lokal juga membaca berkas pendukung dari skill impor dan menuruti isinya.
