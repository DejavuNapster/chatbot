# Tahap 16: Semua dari Chat

Tanggal: 27 Desember 2026
Status: disetujui, belum dikerjakan

## 1. Tujuan

Pengguna bisa memasang skill dan alat, serta mengatur izin model, tanpa meninggalkan obrolan.

Ini tahap pertama dari tiga:

| Tahap | Isi |
|---|---|
| **16. Semua dari chat** | Dokumen ini |
| 17. Browser bawaan | Model membuka situs dan mengisi formulir di jendela browser yang terlihat |
| 18. Kontrol PC lewat GUI | Model melihat layar, mengklik, dan mengetik di aplikasi Windows |

Tahap 17 dan 18 punya rancangan sendiri. Skill bawaan ikut di tahap yang membutuhkannya.

### Di luar cakupan

- Mencari skill atau server di internet. Pengguna yang memberi berkas, JSON, atau tautannya.
- Tautan selain GitHub, repo privat, dan tautan untuk memasang alat. JSON alat tetap disalin dari petunjuk servernya.
- Memasang program yang dibutuhkan server, misalnya Node.js.
- Menambah model dan mengisi API key-nya. Itu tetap di halaman **Model**.

## 2. Keputusan utama

| Keputusan | Pilihan | Alasan |
|---|---|---|
| Yang mengenali isi untuk dipasang | Aplikasi, sebelum pesan terkirim | JSON server sering memuat key. Model juga bisa salah menyalin perintahnya |
| Yang memasang dan memberi izin | Hanya tombol yang ditekan pengguna | Isi file, halaman web, atau hasil alat bisa memuat kalimat yang menyuruh model |
| Server yang gagal dijalankan | Tidak disimpan | Isian masih ada di kartunya, jadi bisa dibetulkan dan dicoba lagi |
| Unduhan GitHub | Daftar isi repo dari `api.github.com`, lalu berkasnya dari `raw.githubusercontent.com` | Hanya berkas skill yang dipilih yang diunduh, tanpa kunci dan tanpa Git |
| Permintaan izin | Usulan yang menjeda jawaban, seperti perintah PowerShell | Setelah diizinkan, model langsung melanjutkan tugasnya |

Hasil uji pendahuluan dengan repo `anthropics/skills`: daftar 586 berkas diterima dalam 0,8 detik dengan satu permintaan. GitHub membatasi 60 permintaan daftar per jam tanpa login. Unduhan berkasnya tidak memakai jatah itu.

## 3. Memasang dari kolom pesan

### Yang dikenali

| Isi | Yang terjadi |
|---|---|
| JSON server MCP di dalam pesan | Kartu pasang terbuka. Enter tidak mengirim pesannya |
| JSON server MCP yang rusak atau terpotong | Sama, dan kartunya menjelaskan bahwa JSON-nya belum lengkap |
| Lampiran `SKILL.md`, `.skill`, atau `.zip` | Kartu pasang terbuka, dan berkasnya tidak menjadi lampiran |
| Tautan GitHub | Baris kecil dengan tombol **Ambil skill**. Pesan tetap bisa dikirim seperti biasa |

JSON dianggap server MCP kalau memuat `mcpServers`, `servers`, atau daftar bernama yang isinya punya `command` atau alamat server. JSON lain dikirim seperti biasa.

Untuk JSON server ada tombol **Kirim sebagai pesan biasa**, dengan keterangan bahwa key di dalamnya ikut terkirim ke model.

Setelah terpasang, JSON-nya dihapus dari kolom pesan dan sisa tulisannya tetap ada.

### Kartu alat

- Satu bagian untuk setiap server: nama, perintah lengkap atau alamatnya, folder, dan peringatan yang sama dengan halaman **Alat**.
- Variabel dan header tampil dengan nilainya disamarkan. Yang masih kosong atau berisi contoh seperti `${TOKEN}` atau `<token>` harus diisi dulu.
- **Ubah** membuka formulir lengkap yang sudah ada.
- **Pasang dan jalankan** menyimpan server, menjalankannya, dan mengambil daftar alatnya. Kalau gagal, tidak ada yang tersimpan dan alasannya tampil di kartu.
- Setiap pemakaian alat tetap menunggu persetujuan. **Langsung jalan** tidak ditawarkan di kartu ini.

### Kartu skill

- Isinya sama dengan impor di halaman **Skill**: nama, kapan dipakai, langkah, berkas pendukung, dan catatan.
- Skill bernama sama diganti setelah pengguna diberi tahu.
- Setelah terpasang, tombol **Pakai sekarang** menulis `/nama-skill` di kolom pesan.

### Tautan GitHub

Bentuk yang diterima, hanya dengan `https`:

- `github.com/pemilik/repo`
- `github.com/pemilik/repo/tree/cabang/folder`
- `github.com/pemilik/repo/blob/cabang/folder/SKILL.md`
- `raw.githubusercontent.com/pemilik/repo/cabang/folder/SKILL.md`

Aturannya:

- Satu skill langsung ditampilkan. Beberapa skill ditampilkan sebagai daftar untuk dipilih satu.
- Batas jumlah dan ukuran berkas sama dengan impor ZIP. Berkas yang dilewati disebutkan.
- Tautan simbolis dan submodul dilewati. Pengalihan ke alamat lain tidak diikuti.
- Tidak ada yang tersimpan sebelum pengguna menekan **Simpan**.

## 4. Kartu izin

Alat baru `minta_izin` dengan isian:

| Isian | Keterangan |
|---|---|
| `izin` | `perintah`, `kondisi_pc`, `folder`, atau `ubah_folder` |
| `alasan` | Satu kalimat untuk pengguna |
| `folder` | Untuk `ubah_folder`: nama folder yang sudah terdaftar |

Alat ini hanya ditawarkan kalau ada izin yang belum dimiliki model itu, dan `izin` hanya berisi yang masih bisa diminta.

| Izin | Yang terjadi saat pengguna menyetujui |
|---|---|
| `perintah` | Perintah PowerShell menjadi **Hanya model lokal**, atau **Semua model** kalau yang meminta model online |
| `kondisi_pc` | Sama, untuk kondisi PC |
| `folder` | Pengguna memilih folder dan aturannya lewat formulir yang sudah ada |
| `ubah_folder` | Folder itu menjadi **Boleh diubah** |

- Kartunya menyebut akibatnya, termasuk bahwa izin berlaku untuk semua percakapan dan bisa dicabut lewat tombol `+`.
- Kalau model sudah membaca file, hasil alat, atau percakapan lama, kartunya menyebutkan bahan itu, seperti pada draf skill.
- Izin yang ditolak tidak diminta lagi di jawaban yang sama.
- Izin perintah tidak menjalankan apa pun. Setiap perintah tetap disetujui satu per satu.
- Model yang tidak mendukung alat tidak bisa meminta. Pengguna tetap bisa mengaturnya lewat tombol `+`.

### Data

Tabel baru `permission_requests`: `conversation_id`, `message_id`, `tool_call_id`, `kind`, `reason`, `folder_id`, `folder_name`, `read`, `is_local`, `status` (`pending`, `granted`, `declined`, `cancelled`), dan waktunya.

Tabel ini ikut di cadangan sebagai catatan. Yang masih menunggu menjadi `cancelled` saat dipulihkan, jadi cadangan tidak membuka izin baru.

## 5. Tombol `+`

| Menu | Isi |
|---|---|
| **Tambah file** | Seperti sekarang |
| **Pasang skill** | Pilih berkas, tempel isinya, atau tempel tautan GitHub |
| **Pasang alat** | Tempel JSON atau isi formulir |
| **Kelola skill dan alat** | Yang sudah terpasang, untuk dimatikan, diubah, atau dihapus |
| **Izin PC** | Folder, kondisi PC, dan perintah PowerShell |

**Kelola** dan **Izin PC** terbuka sebagai jendela di atas obrolan dan memakai komponen dari panel, jadi aturannya sama. Halaman panelnya tetap ada.

## 6. Petunjuk untuk model

Kalau pengguna meminta sesuatu dipasang tanpa menyertakannya, model diberi tahu caranya: tempel JSON atau tautan GitHub, lampirkan berkasnya, atau pakai tombol `+`. Model tidak boleh mengaku sudah memasang.

## 7. Kesalahan

| Kejadian | Yang dilihat pengguna |
|---|---|
| JSON belum lengkap | Kartu meminta seluruh JSON ditempel |
| Nama server sudah dipakai | Pesannya tampil di kartu, dan namanya bisa diganti di sana |
| Program tidak ditemukan | Pesan yang sama dengan halaman **Alat** |
| Repo tidak ada atau privat | "Repo ini tidak ditemukan, atau bersifat privat." |
| Jatah GitHub habis | Diminta mencoba lagi nanti atau mengunggah ZIP |
| Tidak ada `SKILL.md` | Disebutkan, dan pesan tetap bisa dikirim |

## 8. Pengujian

- Tes PHP untuk pratinjau dan pemasangan server, unduhan GitHub dengan jawaban tiruan, setiap jenis izin, penolakan, kelanjutan jawaban, riwayat, dan cadangan.
- Tes JavaScript untuk mengenali JSON, tautan, dan berkas.
- Uji langsung di browser dengan server MCP contoh, skill dari GitHub, dan model lokal 9B, Claude, serta Gemini.

Pengguna juga memakai model lokal 27B di perangkat lain. Model itu tidak ada di PC ini, jadi tidak bisa diuji langsung. Petunjuk alat ditulis sependek mungkin supaya model 9B pun mengikutinya.
