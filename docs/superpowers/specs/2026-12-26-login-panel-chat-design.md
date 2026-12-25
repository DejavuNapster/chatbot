# Tahap 9: Login, Panel Kelola, dan Tampilan Chat

Tanggal: 26 Desember 2026
Status: rancangan dan tampilan prototipenya disetujui

## 1. Tujuan

Aplikasi punya halaman login, satu panel untuk mengelola semua isinya, dan halaman chat yang bersih. Kata "jurus" diganti dengan "skill", istilah yang umum di dunia AI.

Aplikasi tetap untuk satu orang dan hanya bisa dibuka dari PC ini.

### Di luar cakupan

- Banyak pengguna, hak akses, dan pendaftaran.
- Login lewat email, Google, atau perangkat lain.
- Artikel atau halaman publik.
- Pemakaian token. Di data yang ada angkanya kosong atau nol, karena banyak program tidak melaporkannya.
- Paket baru, tabel baru, dan kolom baru.

## 2. "Jurus" menjadi "Skill"

- Semua teks di halaman, pesan kesalahan, petunjuk untuk model, komentar kode, dan nama tes memakai "skill".
- Alat untuk model berganti nama: `pakai_jurus` menjadi `pakai_skill`, dan `ajukan_jurus` menjadi `ajukan_skill`. Riwayat disusun ulang dari tabel `skills` di setiap giliran, jadi percakapan lama ikut memakai nama baru.
- Model baru boleh menyusun draf kalau pengguna meminta skill dibuat, disimpan, atau diubah di percakapan itu, misalnya "jadikan ini skill". Kata "jurus" tetap dikenali.
- "Skill" juga berarti kemampuan. Di prototipe, waktu setiap penyebutannya dianggap permintaan, model lokal membuat draf untuk 11 dari 12 pertanyaan biasa, misalnya "skill apa yang perlu ditulis di CV?". Karena itu aplikasi mengenali kalimat permintaannya, dan alat draf tidak ditawarkan untuk pesan yang hanya menyebut kata itu.
- Permintaan dengan kalimat yang tidak dikenali tidak menghasilkan draf. Pengguna bisa menulis "jadikan ini skill".
- Dokumen spesifikasi dan rencana lama tidak diubah.

## 3. Login

### Akun

- Akunnya adalah pengguna lokal yang sudah ada, sehingga semua data lama tetap menjadi miliknya.
- `settings.account_created` menandai bahwa nama dan kata sandinya sudah dibuat.

| Keadaan | Yang terjadi |
|---|---|
| Akun belum dibuat | Semua alamat mengarah ke `/login`, yang menampilkan **Buat akun**: nama, kata sandi, dan ulangi kata sandi |
| Akun sudah dibuat, belum login | Semua alamat mengarah ke `/login`, lalu kembali ke alamat yang tadi dibuka |
| Sudah login | `/login` mengarah ke obrolan |

- Kata sandi minimal 8 huruf. Nama maksimal 50 huruf.
- Nama tidak membedakan huruf besar dan kecil. Pesan kesalahannya sama untuk nama atau sandi yang salah.
- Setelah 5 kali salah, login ditahan selama satu menit.
- Sesi berganti setelah login dan dihapus saat keluar. Masa berlakunya memakai `SESSION_LIFETIME` yang sudah ada, yaitu 30 hari sejak terakhir dipakai.
- Mengganti kata sandi memerlukan kata sandi lama dan mengeluarkan browser lain.
- Pembuatan akun hanya bisa sekali. Sesudahnya alamatnya menolak.

### Lupa kata sandi

`atur-ulang-sandi.bat` menjalankan `php artisan account:reset` memakai PHP milik Herd. Perintah itu meminta persetujuan, menghapus tanda `account_created`, mengacak kata sandi, dan menghapus semua sesi. Saat aplikasi dibuka lagi, **Buat akun** muncul. Data lain tidak berubah.

### Perlindungan yang tetap

- `EnsureLocalAccess` tetap menolak permintaan dari luar PC ini dan nama host asing, termasuk untuk halaman login. Tugasnya memasukkan pengguna otomatis dihapus.
- Semua alamat selain login memerlukan login, termasuk unduhan file, aliran jawaban, dan perintah.
- Permintaan dari halaman yang sesinya sudah berakhir mendapat pesan yang meminta pengguna memuat ulang halaman untuk login lagi.
- Kata sandi tidak pernah dicatat di log.

**Batasnya:** login mencegah orang lain membuka aplikasi lewat browser. Orang yang bisa memakai akun Windows pengguna tetap bisa membuka file databasenya atau menjalankan `atur-ulang-sandi.bat`.

`jalankan.ps1` mengenali aplikasi dari judul halamannya. Halaman login memakai judul awal yang sama, jadi pengenalan itu tetap bekerja.

## 4. Panel kelola

Satu bingkai dengan menu di kiri. Di layar kecil, menunya menjadi laci. Alamat lama tetap berlaku.

| Menu | Alamat | Isi |
|---|---|---|
| Ringkasan | `/panel` | Lihat di bawah |
| Percakapan | `/panel/conversations` | Cari, buka, ubah judul, hapus |
| File | `/panel/files` | Semua unggahan |
| Ingatan | `/memories` | Halaman yang ada |
| Skill | `/skills` | Halaman yang ada |
| Model | `/settings` | Bagian provider dan model |
| Folder dan PC | `/settings/computer` | Bagian folder, kondisi PC, dan perintah |
| Riwayat tindakan | `/panel/history` | Perintah dan rencana file |
| Akun | `/panel/account` | Nama, kata sandi, keluar |

### Ringkasan

- Jumlah percakapan, ingatan, skill, dan ukuran penyimpanan (unggahan ditambah database).
- Jumlah jawaban per hari selama 30 hari terakhir, dan per model di masa yang sama. Yang dihitung hanya jawaban yang selesai dari percakapan yang masih ada.
- Sisa jatah langganan, untuk provider yang melaporkannya. Diambil setelah halaman tampil, supaya halamannya tidak menunggu.

### Percakapan

- Pencarian di judul dan isi pesan. 25 per halaman, yang terakhir dipakai di atas.
- Menghapus satu atau beberapa sekaligus, setelah konfirmasi. Aturannya sama dengan menghapus dari obrolan: ingatan dan skill yang berasal dari sana tetap ada, sedangkan file, usulan, dan perintahnya ikut terhapus.
- Percakapan yang sedang dijawab, atau yang perintah maupun rencana filenya sedang berjalan, tidak dihapus. Pengguna diberi tahu. Aturan ini juga berlaku untuk tombol **Hapus** di obrolan.

### File

- Nama, jenis, ukuran, tanggal, dan tautan ke percakapannya. File yang belum dikirim ditandai.
- Bisa dicari menurut nama, dilihat atau diunduh, dan dihapus setelah konfirmasi.
- Setelah dihapus, pesannya menampilkan nama file dengan keterangan "sudah dihapus". Model diberi tahu bahwa filenya sudah tidak ada. Percakapannya tetap bisa dilanjutkan.

### Riwayat tindakan

- Hanya untuk dilihat: waktu, jenis, isi singkat, status, dan tautan ke percakapan. Rinciannya bisa dibuka, termasuk hasil perintah.
- Tidak ada tombol untuk menjalankan. Keputusan tetap di percakapannya.
- Riwayat ikut hilang kalau percakapannya dihapus.

## 5. Halaman Chat

- **Obrolan baru:** sapaan menurut waktu dan nama pengguna, dengan kotak tulis di tengah layar. Setelah pesan pertama, kotaknya berada di bawah.
- **Kotak tulis:** satu kotak dengan sudut membulat. Kolom pesan di atas. Di bawahnya tombol **+** untuk file, pilihan model, dan tombol kirim yang berubah menjadi **Stop**.
- **Pesan:** jawaban tanpa bingkai. Pesan pengguna memakai latar netral. Nama model tetap tampil kecil di atas jawabannya.
- **Bilah samping:** bisa dilipat di layar lebar, dan pilihannya diingat browser. Isinya obrolan baru, pencarian judul, dan daftar percakapan. Nama pengguna di bawah membuka menu **Panel kelola** dan **Keluar**.
- **Judul:** tombol di atas percakapan yang membuka **Ubah judul** dan **Hapus**.
- Nama, warna aksen, dan ikonnya milik aplikasi ini. Logo, ilustrasi, dan font claude.ai tidak dipakai.
- Mode gelap mengikuti Windows seperti sekarang. Semua tombol ikon punya nama untuk pembaca layar dan bisa dipakai dari keyboard.
- Kartu persetujuan perintah, rencana file, ingatan, dan draf skill bekerja seperti sebelumnya.

## 6. Pengujian

- Tes PHP untuk: pembuatan akun sekali saja, login, pembatasan percobaan, keluar, ganti sandi, atur ulang, semua alamat menolak tamu, setiap halaman panel, dan penghapusan.
- Satu tes memeriksa semua alamat yang terdaftar, supaya alamat baru tidak lupa dilindungi.
- Tes JavaScript untuk logika murni, seperti sapaan dan data grafik.
- Uji langsung di browser dengan database terpisah, dalam mode terang, gelap, dan layar kecil.
- Skill diuji ulang dengan model lokal dan satu model online, termasuk kalimat biasa yang memuat kata "skill".

## 7. Kriteria berhasil

1. Tanpa login, tidak ada halaman, file, atau data yang bisa dibuka. Setelah membuat akun, semua percakapan dan pengaturan lama masih ada.
2. Login, keluar, ganti sandi, dan atur ulang bekerja, dan percobaan yang salah dibatasi.
3. Semua menu panel terbuka dan menampilkan data yang benar. Penghapusan selalu meminta konfirmasi.
4. Percakapan yang filenya dihapus tetap bisa dilanjutkan, termasuk kalau filenya gambar.
5. Halaman chat menampilkan susunan di bagian 5 di layar lebar dan kecil, dalam mode terang dan gelap.
6. Kata "jurus" tidak tampil lagi di halaman. "Jadikan ini skill" dan "jadikan ini jurus" sama-sama menghasilkan draf, dan pertanyaan biasa tentang skill tidak.
7. Persetujuan perintah, rencana file, folder rahasia, dan ketiga jenis model bekerja seperti sebelumnya, dan semua tes lolos.
