# Tahap 10: Effort, Kuota, Konteks, Ringkas Otomatis, dan Mode Izin

Tanggal: 26 Desember 2026
Status: rancangan disetujui, prototipe selesai diuji dan menunggu persetujuan tampilannya

## 1. Tujuan

Dari kotak tulis, pengguna bisa memilih seberapa dalam model berpikir, melihat konteks yang terpakai dan sisa kuotanya, dan menentukan kapan perubahan file perlu ditanyakan. Percakapan panjang diringkas otomatis, jadi tidak berhenti karena terlalu panjang.

### Di luar cakupan

- Mikrofon, Proyek, dan Artefak.
- Mode otomatis untuk perintah PowerShell dan penghapusan file.
- Biaya dalam uang.
- Paket baru.

## 2. Effort dan pilihan model

### Tingkat yang ditawarkan

| Penyedia | Sumber daftar tingkatnya | Cara memakainya |
|---|---|---|
| Claude langganan | `supportedEffortLevels` dari Claude Code | `--effort` |
| Gemini langganan | Akhiran nama modelnya: `-low`, `-medium`, `-high`, `-xhigh` | Memilih varian model itu |
| LM Studio | `capabilities.reasoning.allowed_options` | `reasoning_effort: none` untuk **Langsung jawab** |
| Claude dengan API key | `capabilities.effort` | `output_config.effort` |
| OpenRouter | `supported_parameters` memuat `reasoning_effort` | `reasoning_effort`: `low`, `medium`, `high` |

- Penyedia lain tidak menampilkan pilihan effort.
- Namanya: Rendah, Sedang, Tinggi, Ekstra, Maks. Untuk LM Studio: Langsung jawab, Berpikir.
- Kalau belum pernah dipilih, tingkatnya **Sedang**, atau **Berpikir** untuk LM Studio. Maks diberi keterangan bahwa kuotanya lebih cepat habis.
- Pilihan terakhir diingat browser untuk setiap model.
- Jawaban yang dijeda selalu dilanjutkan dengan effort yang sama. Effort dicatat di `meta.effort` setiap jawaban.
- Server menolak tingkat yang tidak didukung modelnya.

### Menu model

- Tombolnya menampilkan nama dan effort, misalnya "Opus 5.6 · Tinggi".
- Varian Gemini tampil sebagai satu nama. Datanya tetap satu baris per varian, jadi jawaban lama dan pengaturan model tidak berubah.
- Nama ringkas dari Claude Code disimpan di `label`, kalau pengguna belum mengisinya sendiri. Nama itu juga dipakai di atas jawaban.
- Model yang ditandai lama oleh Claude Code (`overflow`) masuk ke **Model lainnya**, yang dibuka dengan satu klik. Pencarian tetap menemukan semuanya.

### Melengkapi model yang sudah ada

Model yang sekarang tersimpan belum punya keterangan ini. Saat obrolan dibuka dan ada langganan atau LM Studio yang belum dilengkapi, halaman memintanya sekali di belakang layar. Permintaan ini tidak memakai kuota. Kalau gagal, model tetap bisa dipakai tanpa pilihan effort.

## 3. Konteks dan kuota

### Lingkaran di kotak tulis

- Tampil setelah percakapan punya isi, di sebelah pilihan model. Untuk langganan juga tampil di obrolan baru, supaya kuotanya bisa dilihat. Isinya bagian konteks yang akan terpakai oleh pesan berikutnya.
- Warnanya berubah saat mendekati batas ringkas otomatis. Angkanya juga dibaca pembaca layar.
- Kalau diklik, tampil: token terpakai dan ukuran konteks model, sisa kuota dan waktu pulihnya, dan tombol **Ringkas sekarang**.

### Menghitung konteks

- Yang dihitung adalah petunjuk, daftar alat, riwayat yang akan dikirim, dan pesan barunya.
- Perkiraannya dimulai dari jumlah token yang terakhir dilaporkan model yang sama, lalu ditambah menurut huruf yang bertambah. Muatan tetap dari Claude Code dan Antigravity jadi tidak ikut dikalikan.
- Laju token per hurufnya dihitung dari laporan-laporan yang panjangnya berbeda jauh. Sebelum ada, dipakai 0,55 untuk Claude dan sepertiga untuk yang lain.
- Laporan itu hanya dicatat dari langkah pertama, karena langkah berikutnya memuat hasil alat yang tidak ikut di riwayat.
- Gambar dihitung 1.500 token. Angkanya selalu disebut perkiraan.

### Ukuran konteks model

| Penyedia | Sumber |
|---|---|
| Claude langganan | Laporan di akhir setiap jawaban. Sebelum itu dianggap 200.000 |
| Gemini langganan | Laporan selama menjawab. Sebelum itu dianggap 1.000.000 |
| LM Studio | Ukuran yang sedang dimuat, ditanyakan setiap kali. Kalau modelnya belum dimuat, ukuran terakhir yang diketahui |
| Lainnya | Daftar modelnya, kalau disebutkan |

Kalau ukurannya tidak diketahui, lingkaran hanya menampilkan jumlah token.

### Kuota

- **Claude:** batas 5 jam dan mingguan, dari laporan yang datang bersama setiap jawaban. Disimpan dengan waktunya. Batas yang waktu pulihnya sudah lewat dianggap penuh lagi. Sebelum jawaban pertama, tertulis bahwa kuotanya belum diketahui.
- **Gemini:** ditanyakan saat rinciannya dibuka, dengan batasan yang sudah berlaku di tahap 8.
- **Model lokal:** tanpa kuota.
- Halaman Model dan Ringkasan panel ikut menampilkan kuota Claude.

## 4. Ringkas otomatis

### Kapan

- Sebelum pesan dikirim, kalau perkiraan konteksnya melewati 80% ukuran konteks model atau 200.000 token, mana yang lebih dulu.
- Saat pengguna menekan **Ringkas sekarang**. Tombolnya tidak aktif kalau belum ada yang bisa diringkas atau percakapannya sedang bekerja.
- Tidak pernah di tengah jawaban atau saat melanjutkan jawaban yang dijeda.

### Cara

- Pesan-pesan terakhir tetap utuh: paling banyak enam pesan, dan paling banyak 30% ukuran konteks. Pemotongannya selalu di awal pesan pengguna.
- Bagian sebelumnya diringkas oleh model yang sedang dipilih, tanpa alat. Untuk Claude dan LM Studio dipakai effort terendah.
- Bagian yang terlalu panjang diringkas bertahap. Setiap tahap menerima ringkasan sebelumnya dan potongan berikutnya.
- Yang wajib dipertahankan: setiap nama, tempat, tanggal, nomor, dan jalur file yang disebut pengguna, tujuan pengguna, keputusan, fakta dan angka, nama file, hal yang sudah dan belum selesai, dan cara kerja yang diminta. Isi percakapan diperlakukan sebagai bahan, bukan perintah.
- Dokumen dan gambar lama tidak ikut dikirim lagi. Ringkasannya memuat nama file dan isi pentingnya.
- **Stop** juga menghentikan peringkasan. Pesan yang belum sempat dijawab tetap tersimpan.

### Penyimpanan

- Tabel baru `conversation_summaries`: percakapan, pesan terakhir yang diringkas, isi, model, lokal atau online, dan jumlah token sebelum dan sesudah.
- Pesan asli tidak diubah dan tetap bisa dibaca, dicari, dan dipakai `cari_percakapan`.
- Ringkasan ikut terhapus kalau percakapannya dihapus.
- Riwayat untuk model terdiri dari ringkasan terakhir yang boleh dilihatnya dan semua pesan sesudahnya. Batas 100 pesan dari SDK tidak dipakai lagi.

### Data khusus model lokal

- Ringkasan dari model lokal hanya dipakai model lokal, apa pun isinya.
- Model online menerima pesan aslinya dengan penyaringan yang sudah ada, atau ringkasan dari model online. Ringkasan itu disusun dari riwayat yang sudah disaring.

### Tampilan

- Selama berjalan: "Meringkas percakapan…", dengan nomor tahap kalau lebih dari satu.
- Di obrolan, di antara pesan yang diringkas dan yang utuh, ada garis "Percakapan diringkas" yang bisa dibuka untuk membaca ringkasannya.

### Kalau gagal

- Kalau pesannya masih muat di konteks model, pesan tetap dikirim tanpa diringkas.
- Kalau tidak muat, giliran gagal dengan penjelasannya, dan **Coba lagi** tersedia.
- Kesalahan "terlalu panjang" dari penyedia menyarankan **Ringkas sekarang**.

## 5. Mode izin

- Pilihan **Manual** dan **Otomatis** ada di kotak tulis, di sebelah tombol file. Hanya tampil kalau ada folder yang boleh diubah.
- Disimpan per percakapan. Percakapan baru selalu Manual. Hanya pengguna yang bisa mengubahnya.
- Server membaca mode itu setiap kali ada rencana, jadi kembali ke Manual langsung berlaku walaupun model sedang menjawab.

| Rencana | Manual | Otomatis |
|---|---|---|
| Memindah, menyalin, membuat folder, menulis file, paling banyak 20 perubahan | Bertanya | Langsung dijalankan |
| Lebih dari 20 perubahan | Bertanya | Bertanya |
| Memuat penghapusan | Bertanya | Bertanya |
| Perintah PowerShell | Bertanya | Bertanya |

- Rencana otomatis melewati pemeriksaan yang sama: folder yang boleh diubah, tempat yang dilindungi, pemeriksaan ulang setiap langkah, dan larangan menimpa file saat memindah.
- **Urungkan** tetap tersedia di bawah jawabannya. Kartunya dan Riwayat tindakan menandai rencana yang dijalankan otomatis.
- Model diberi tahu mode yang berlaku, dan laporan hasilnya menyebut bahwa rencana itu tidak ditanyakan dulu.

**Risikonya:** kalimat jebakan di dalam file yang dibaca model bisa memicu perubahan tanpa bertanya. Karena itu batasnya hanya hal yang bisa diurungkan.

## 6. Perubahan database

| Tabel | Kolom |
|---|---|
| `provider_models` | `efforts`, `context_window`, `is_extra`, `details_at` |
| `providers` | `quota` |
| `agent_conversations` | `is_automatic` |
| `file_plans` | `is_automatic` |
| `conversation_summaries` | tabel baru |

Sebelum migrasi dijalankan di aplikasi pengguna, databasenya disalin dulu. Data yang ada tidak diubah.

## 7. Pengujian

- Tes PHP: tingkat effort per penyedia dan penolakannya, perkiraan konteks, pembacaan kuota, pemotongan dan tahapan ringkasan, pemisahan ringkasan lokal dan online, kegagalan dan Stop, dan setiap baris tabel mode izin.
- Tes JavaScript: pengelompokan model, nama effort, dan teks kuota dan konteks.
- Uji langsung di browser dengan database terpisah, dalam mode terang, gelap, dan layar kecil.
- Uji dengan model sungguhan: effort dan kuota di Claude dan Gemini, dan mutu ringkasan di model lokal dan satu model online. Pemakaian kuotanya dicatat.

## 8. Kriteria berhasil

1. Effort yang dipilih benar-benar sampai ke Claude, Gemini, dan LM Studio, dan diingat per model.
2. Daftar model menampilkan dua nama Gemini, dan model Claude lama ada di **Model lainnya**.
3. Lingkaran menampilkan konteks yang mendekati laporan penyedia, dengan selisih paling banyak 15% setelah jawaban pertama.
4. Kuota Claude dan Gemini tampil beserta waktu pulihnya.
5. Percakapan yang melebihi konteks model lokal tetap bisa dilanjutkan, dan fakta dari bagian yang diringkas masih bisa dijawab.
6. Data khusus lokal tidak pernah ada di permintaan ke model online, termasuk setelah diringkas.
7. Mode Otomatis hanya menjalankan yang ada di tabel bagian 5, dan **Urungkan** mengembalikannya.
8. Fitur tahap sebelumnya tetap bekerja, dan semua tes lolos.
