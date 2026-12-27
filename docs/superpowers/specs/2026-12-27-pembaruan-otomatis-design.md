# Pembaruan Otomatis

Tanggal: 27 Desember 2026
Status: disetujui, belum dikerjakan. Dirilis bersama v1.2.0

## 1. Tujuan

Aplikasi hasil pemasangan memberi tahu saat ada versi baru, lalu memasangnya setelah pengguna menekan satu tombol.

Versi 1.1.0 dan sebelumnya tidak punya fitur ini, jadi v1.2.0 masih dipasang manual sekali di setiap perangkat.

### Di luar cakupan

- Memasang tanpa menunggu tombol, dan memperbarui aplikasi yang dijalankan dari kode sumbernya.
- Kembali ke versi lama. Database versi baru tidak bisa dibuka versi lama.
- Unduhan sebagian. File `.exe` selalu diunduh utuh, sekitar 45 MB.
- Tanda tangan digital.

## 2. Keputusan utama

| Keputusan | Pilihan | Alasan |
|---|---|---|
| Tempat file rilis | Repo publik baru `DejavuNapster/chatbot-rilis`, hanya berisi keterangan dan file `.exe` | Repo kode tetap privat, dan aplikasi tidak membutuhkan token |
| Yang memasang | Pemasang Inno Setup yang sama dengan pemasangan manual | Penggantian file dan perlindungan datanya sudah teruji |
| Yang menjalankan pemasang | `Chatbot.exe`, setelah server dan jendelanya berhenti | Pemasang tidak bisa mengganti program yang sedang berjalan. Proses yang dinyalakan PHP ikut mati bersama aplikasinya |
| Pemeriksaan keutuhan | Ukuran dan SHA-256 dari `api.github.com` dicocokkan sebelum dipasang | Unduhan yang rusak atau diganti di perjalanan tidak pernah dijalankan |
| Waktu pemasangan | Setelah tombol ditekan, dan hanya saat tidak ada yang bekerja | Aplikasi tertutup selama pemasangan |

Kode PHP dan tampilan aplikasi ada di dalam `.exe`, jadi siapa pun yang mengunduhnya bisa membacanya. Pengguna sudah menyetujui ini.

## 3. Repo rilis

- Isinya hanya `README.md`. Setiap versi adalah rilis dengan tag `v<versi>` dan satu file `Chatbot-Setup-<versi>.exe`.
- Commit di repo ini memakai alamat email `noreply` dari GitHub, supaya email pengguna tidak terbuka.
- Pembuat pemasang menolak file yang memuat rahasia dari `.env`, nama folder pengguna, atau email pembuat commit.
- Lisensi paket JavaScript ikut disertakan, karena file ini sekarang dibagikan ke umum.

## 4. Memeriksa versi baru

- Alamatnya `https://api.github.com/repos/DejavuNapster/chatbot-rilis/releases/latest`, tanpa login dan tanpa mengikuti pengalihan. Yang dikirim hanya permintaan biasa dengan nama `Chatbot`.
- Halaman dibuka lebih dulu, lalu pemeriksaannya berjalan di belakang. Jaraknya 24 jam, atau 1 jam setelah pemeriksaan yang gagal. Kegagalan pemeriksaan otomatis tidak ditampilkan.
- Tombol **Periksa sekarang** selalu memeriksa dan menampilkan kegagalannya.

Sebuah rilis hanya ditawarkan kalau semua ini benar:

- bukan draf dan bukan prarilis,
- tagnya `v` diikuti tiga angka, dan lebih tinggi daripada versi yang terpasang,
- punya file bernama tepat `Chatbot-Setup-<versi>.exe`, paling besar 500 MB, dengan SHA-256,
- alamat unduhannya berada di repo rilis itu.

## 5. Tampilan

- **Bilah samping**, di obrolan dan panel: kartu kecil **Versi 1.2.1 tersedia** saat ada versi baru. Kliknya membuka jendela berisi catatan rilis dan tombol **Perbarui sekarang**, tanpa meninggalkan obrolan.
- **Panel → Pembaruan**: versi terpasang, waktu pemeriksaan terakhir, **Periksa sekarang**, dan isi yang sama dengan jendela tadi.
- Catatan rilis disaring seperti jawaban model, dan gambarnya tidak dimuat.
- Selama mengunduh tampil jumlah yang sudah diterima. Setelah itu tampil keterangan bahwa jendela akan tertutup dan terbuka lagi sendiri.
- Di aplikasi yang dijalankan dari kode sumber, tombolnya diganti keterangan bahwa aplikasi diperbarui dari kodenya.

## 6. Mengunduh dan memasang

1. Server menolak kalau masih ada jawaban, perintah, atau rencana file yang berjalan, atau ruang disk kurang dari lima kali ukuran file.
2. File diunduh ke `pembaruan` di folder data sebagai `.part`. Hanya satu unduhan yang boleh berjalan.
3. Ukuran dan SHA-256 dicocokkan. Kalau berbeda, file dihapus. Kalau cocok, namanya menjadi nama aslinya. File yang sudah ada dan masih cocok tidak diunduh lagi.
4. Server memastikan lagi tidak ada yang bekerja, lalu menulis `pembaruan\pasang.txt` berisi nama file itu.
5. `Chatbot.exe` melihat berkas itu, menghapusnya, menutup jendela aplikasi, dan mematikan server.
6. `Chatbot.exe` melepas tandanya sebagai aplikasi yang berjalan, menyalakan pemasang dengan `/SILENT /NORESTART /BUKA=1`, lalu berakhir. Hanya pemasang ini yang boleh tetap hidup setelah `Chatbot.exe` berakhir.
7. Pemasang menampilkan jendela kemajuannya, mengganti program, lalu membuka Chatbot lagi.
8. Chatbot versi baru mencadangkan database dan memperbarui strukturnya kalau perlu, seperti pada pemasangan manual. File pemasang yang sudah terpakai dihapus.

Folder pemasangan, pintasan, dan data tetap sama. Kolom pesan yang belum dikirim akan hilang, dan jendelanya mengatakan itu sebelum tombol ditekan.

### Kalau ada yang gagal

| Kejadian | Hasil |
|---|---|
| Internet putus, unduhan terpotong, atau SHA-256 berbeda | Pesan di jendela pembaruan. Versi lama tetap berjalan |
| Pemasang tidak bisa dinyalakan | Pesan dari `Chatbot.exe`. Versi lama tetap terpasang |
| Pemasang gagal di tengah | Pesan dari pemasang. Data tidak tersentuh, dan pemasang yang sama bisa dijalankan lagi |
| Chatbot dibuka saat pemasang bekerja | Keterangan bahwa Chatbot sedang dipasang |
| Database gagal diperbarui | Database dikembalikan dari cadangannya, seperti sebelumnya |

## 7. Keamanan

- Hanya nama file yang cocok dengan pola pemasang, dan hanya di folder `pembaruan`, yang dijalankan `Chatbot.exe`.
- Model tidak punya alat untuk memeriksa atau memasang pembaruan, dan folder data tetap tidak bisa dibuka lewat alat file.
- Siapa pun yang menguasai akun GitHub pengguna bisa menerbitkan pembaruan palsu. Verifikasi dua langkah di akun itu adalah pelindungnya.

## 8. Pengujian

- Tes otomatis untuk pemilihan rilis, jarak pemeriksaan, unduhan, penolakan, dan pembersihan.
- Di salinan terpisah: dua pemasang uji dan server rilis tiruan di PC ini. Diuji pembaruan sungguhan dari versi lama ke versi baru, folder pemasangan dengan spasi dan huruf beraksen, SHA-256 yang salah, unduhan yang putus, dan Chatbot yang dibuka saat pemasangan.
- Setelah v1.2.0 terbit: pemasang uji bernomor lebih rendah memperbarui diri ke v1.2.0 yang sebenarnya dari GitHub.
