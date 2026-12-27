# Tahap 15: Cadangkan dan Pulihkan

Tanggal: 27 Desember 2026
Status: rancangan disetujui

## 1. Tujuan

Pengguna bisa menyimpan seluruh datanya ke satu file terkunci, lalu memulihkannya di PC yang sama atau PC lain.

### Di luar cakupan

- Menggabungkan cadangan dengan data yang sudah ada. Memulihkan selalu mengganti semuanya.
- Cadangan terjadwal, dan pengiriman otomatis ke penyimpanan online.
- Memindahkan login Claude dan Gemini. Login itu milik program resminya, jadi pengguna masuk lagi di PC tujuan.
- Memulihkan sebagian, misalnya hanya ingatan.

## 2. Keputusan utama

| Keputusan | Pilihan | Alasan |
|---|---|---|
| Perlindungan | Selalu dikunci dengan kata sandi, API key ikut | Dipilih pengguna |
| Enkripsi | Argon2id untuk kata sandinya, XChaCha20-Poly1305 bertahap untuk isinya | Ada di PHP Herd dan PHP resmi (`sodium`). File yang diubah atau terpotong ketahuan |
| Isi di dalam kunci | ZIP: `isi.json`, `data.sqlite`, dan `uploads/` | Mudah diperiksa, dan database-nya bisa dimigrasikan sebelum dipakai |
| Cara mengganti data | Tabelnya disalin di dalam satu transaksi | File database sedang dibuka proses PHP lain, jadi tidak bisa ditukar. Kalau gagal, SQLite mengembalikan semuanya |
| Membatalkan | Satu salinan data sebelumnya di PC ini | Bisa dikembalikan tanpa kata sandi |
| Paket baru | Tidak ada | |

## 3. Yang ikut dan yang tidak

| Tabel | Perlakuan |
|---|---|
| `agent_conversations`, `agent_conversation_messages`, `conversation_summaries`, `uploads` | Ikut. Mode Otomatis kembali ke Manual |
| `memories`, `memory_changes`, `skills`, `skill_files`, `skill_drafts` | Ikut |
| `providers`, `provider_models` | Ikut. API key dikunci ulang. Tanda lokal hanya bertahan kalau alamatnya di PC ini |
| `tool_servers`, `server_tools` | Ikut. Servernya harus disambungkan lagi, dan tanda **Langsung jalan** dihapus |
| `commands`, `file_plans`, `file_plan_items`, `tool_uses` | Ikut sebagai riwayat. Yang belum diputuskan gugur, dan tidak ada yang bisa diurungkan |
| `users`, `settings`, `folders`, `sessions`, `password_reset_tokens` | Tidak ikut. Akun, izin, dan folder tetap milik PC ini |
| `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `migrations` | Tidak ikut |

Setiap tabel harus ada di salah satu daftar. Sebuah tes memeriksanya, supaya tabel baru di tahap berikutnya tidak terlupa.

Salinan isi lama file teks (`file-backups`) tidak ikut, karena hanya berguna untuk mengurungkan.

## 4. Format file

Nama: `Chatbot-<tanggal>.chatbot`.

| Bagian | Isi |
|---|---|
| 8 byte | `CHATBOT` dan nomor format (1) |
| 16 byte | Garam untuk Argon2id |
| 24 byte | Kepala `secretstream` |
| Sisanya | Potongan 1 MB, masing-masing ditambah 17 byte. Potongan terakhir bertanda akhir |

Argon2id memakai batas `MODERATE` (256 MB, sekitar 0,3 detik) dan menghasilkan 64 byte: 32 byte untuk mengunci file, 32 byte untuk mengunci API key di dalam `data.sqlite`. Dengan begitu, API key tidak pernah tertulis di disk tanpa terkunci, termasuk di file sementara.

`isi.json` memuat versi aplikasi, tanggal, dan jumlah percakapan, pesan, file, ingatan, skill, model, serta server alat.

## 5. Membuat cadangan

1. Pengguna mengisi kata sandi dua kali, minimal 12 huruf. Kata sandinya tidak disimpan dan tidak dicatat di log.
2. Database disalin dengan `VACUUM INTO`. Di salinannya, tabel yang tidak ikut dikosongkan, API key dikunci ulang, lalu sisa datanya dibuang dengan `VACUUM`.
3. Salinan itu dan file unggahan dimasukkan ke ZIP, lalu dikunci. File selain teks disimpan tanpa dimampatkan lagi, karena isinya sudah mampat.
4. File jadinya diunduh lewat browser, lalu dihapus dari folder aplikasi.

Kalau hasilnya melebihi 500 MB, pembuatannya dibatalkan dengan pesan, karena file sebesar itu tidak bisa dipulihkan.

## 6. Memulihkan

**Memeriksa.** Belum ada data yang berubah.

1. File dibuka dengan kata sandinya. Potongan pertama yang gagal berarti kata sandinya salah, dan potongan berikutnya yang gagal berarti filenya rusak.
2. Isinya diperiksa: ukuran setelah dibuka paling besar 2 GB, database-nya utuh, tidak memuat pemicu atau tampilan SQL, dan nama setiap file unggahan sesuai pola aplikasi ini.
3. Migrasi yang tidak dikenal berarti cadangannya dari versi yang lebih baru, jadi ditolak. Migrasi yang kurang dijalankan di salinannya.
4. API key dikunci dengan `APP_KEY` PC ini, dan isinya disesuaikan menurut bagian 3.
5. Halaman menampilkan isi cadangan di sebelah jumlah data yang sekarang.

**Menerapkan.** Setelah pengguna menekan **Pulihkan**:

1. Ditolak kalau masih ada jawaban, perintah, rencana file, atau alat yang berjalan.
2. Data yang sekarang disimpan sebagai data sebelumnya. Kalau ini gagal, pemulihan berhenti dan tidak ada yang diganti.
3. File unggahan dipindahkan, lalu semua tabel diganti di dalam satu transaksi. Kalau gagal, transaksinya batal dan file yang baru dipindahkan dihapus.

**Mengembalikan.** Halaman yang sama menampilkan tanggal data sebelumnya, dengan tombol **Kembalikan** dan **Hapus**. File unggahan lamanya tetap di tempatnya sampai data sebelumnya dihapus atau diganti pemulihan berikutnya.

Hanya satu pekerjaan cadangan yang berjalan pada satu waktu. Hasil pemeriksaan yang ditinggalkan dihapus saat halaman Cadangan dibuka lagi setelah satu jam.

## 7. Tampilan

Halaman **Cadangan** di panel kelola, di kelompok Model, Folder dan PC, serta Akun. Isinya tiga kartu: **Buat cadangan**, **Pulihkan**, dan **Data sebelumnya** kalau ada. Selama bekerja, halaman menampilkan modal proses yang sudah ada.

## 8. Pemasang

`php.ini` dan `buat-pemasang.ps1` ditambah `sodium`. Versinya naik menjadi `1.1.0`.

## 9. Pengujian

- Cadangan yang dibuat lalu dipulihkan dengan `APP_KEY` lain menghasilkan data dan API key yang sama.
- Isi file tidak memuat teks percakapan, API key, kata sandi login, atau sesi.
- Kata sandi salah, file terpotong, file diubah, bukan file cadangan, versi lebih baru, pemicu SQL, dan nama file yang keluar dari folder ditolak tanpa mengubah data.
- Akun, izin, dan folder PC tujuan tidak berubah. Server alat menunggu persetujuan lagi, dan mode Otomatis mati.
- Kegagalan di tengah transaksi mengembalikan data dan file.
- Data sebelumnya bisa dikembalikan, termasuk file unggahannya.
- Diuji sungguhan: cadangan dari satu salinan aplikasi dipulihkan di pemasangan lain.

## 10. Hasil prototipe

Diuji pada 27 Desember 2026 dengan pemasang 1.1.0: cadangan dibuat di satu pemasangan, lalu dipulihkan di pemasangan kosong dengan akun dan `APP_KEY` lain di PC yang sama.

- Percakapan, lampiran, ingatan, skill, model, dan server alat pindah. API key dan key server alat terbaca dengan kunci pemasangan baru. Percakapannya bisa dilanjutkan dengan model lokal.
- Kata sandi salah, file yang diubah, dan file lain ditolak tanpa mengubah data.
- Pemulihan bisa dibatalkan dan diulang. Tidak ada file sementara yang tertinggal setelahnya.
- Data 300 MB: membuat 4,5 detik, memeriksa 7,3 detik, memulihkan 1,5 detik. Sebelum file selain teks berhenti dimampatkan, membuatnya 11 detik.

Yang berubah dari rancangan:

- Riwayat yang dipulihkan tidak menampilkan **Urungkan**. Ringkasan rencana file mendapat `can_undo`, yang hanya benar kalau data untuk mengurungkannya ada di PC ini.
- Setelah memulihkan atau mengembalikan, halaman bergulir ke atas supaya pesan hasilnya terlihat.

Belum diuji: dua PC yang benar-benar berbeda, dan cadangan dari versi aplikasi yang lebih lama.
