# Tahap 17: browser bawaan

Tanggal: 27 Desember 2026
Status: disetujui, prototipe sedang dibuat

## 1. Tujuan

Model bisa membuka situs, membacanya, mengklik, dan mengisi kolom di jendela browser yang dilihat pengguna. Semuanya dimulai dari obrolan, tanpa memasang apa pun.

Tidak termasuk tahap ini:

- Mengunduh dan mengunggah file.
- Memakai browser harian pengguna.
- Melihat halaman sebagai gambar.
- Mengendalikan aplikasi Windows lain (tahap 18).

## 2. Browser

- Aplikasi menjalankan Edge, atau Chrome kalau Edge tidak ada, dengan profil sendiri. PHP mengendalikannya lewat Chrome DevTools Protocol, tanpa paket tambahan dan tanpa Node.js.
- Profilnya ada di folder data aplikasi. Login tersimpan di sana, tidak ikut ke cadangan, dan bisa dihapus dengan tombol **Hapus data browser**.
- Port kendalinya acak dan hanya terbuka di PC ini. Selama jendelanya terbuka, program lain di akun Windows yang sama bisa memakainya. Program seperti itu juga sudah bisa membaca file pengguna.
- Setiap percakapan memakai satu tab. Jendelanya tetap terbuka sesudah jawaban selesai, dan pengguna boleh memakainya kapan saja.
- Aplikasi tidak menyamar dan tidak mengakali pemeriksaan robot.

## 3. Yang dilihat model

Halaman diubah menjadi teks. Setiap elemen yang bisa dipakai punya nomor:

```
[Halaman: Toko Contoh · https://toko.example/ssd · bagian 1 dari 3]
# SSD 1 TB
Harga Rp1.150.000 [214 tautan: Ulasan]
[231 kolom: Jumlah = 1]
[240 tombol: Tambah ke keranjang]
```

- Nomornya tetap sama selama elemennya ada, jadi nomor dari langkah sebelumnya masih berlaku.
- Isi utama halaman didahulukan. Halaman panjang dibagi menjadi beberapa bagian.
- Sesudah sebuah tindakan, model hanya menerima bagian yang berubah kalau halamannya masih sama.
- Isi bingkai dari situs lain tidak dibaca.

## 4. Alat

| Alat | Kegunaan |
|---|---|
| `buka_situs` | Membuka satu alamat |
| `baca_halaman` | Membaca bagian lain, atau mencari kata di halaman yang terbuka |
| `pakai_halaman` | `klik`, `ketik`, `pilih`, `gulir`, atau `kembali` |

Batas langkah satu jawaban naik dari 10 menjadi 25 kalau alat browser ditawarkan.

## 5. Izin

### Situs

- Membuka situs baru menampilkan kartu **Izinkan situs ini?**. Izinnya berlaku untuk nama situs itu persis, di percakapan itu saja. `www.` dianggap sama, tetapi subdomain lain tidak. Izin untuk `google.com` tidak membuka `mail.google.com`.
- Izin yang diberikan saat memakai model lokal tidak berlaku untuk model online. Kartunya menyebut kalau isi halaman akan dikirim ke penyedia model.
- Pindah halaman ke situs yang belum diizinkan ditahan sebelum permintaannya terkirim. Model diberi tahu alamatnya, lalu bisa memintanya lewat `buka_situs`.
- Sebelum membaca, aplikasi memeriksa lagi situs yang sedang terbuka, karena pengguna bisa berpindah sendiri.

### Alamat yang selalu ditolak

- Selain `http` dan `https`.
- PC ini, jaringan rumah, dan nama yang mengarah ke sana.
- Alamat yang memuat nama pengguna atau kata sandi.

### Tindakan yang selalu bertanya

Berlaku juga di mode Otomatis:

- Tombol yang mengirim formulir.
- Tombol atau tautan yang namanya menyebut membeli, membayar, memesan, mengirim, memposting, menghapus, menyetujui, mendaftar, atau keluar.
- Tombol tanpa nama.
- Mengetik dan membuka alamat, kalau jawaban itu sudah memakai data khusus model lokal.

Kolom pencarian dikecualikan, karena sama dengan membuka alamat di situs yang sudah diizinkan. Syaratnya: formulirnya memakai cara `GET`, tujuannya situs yang sama, dan hanya punya satu kolom isian yang terlihat.

Kartunya menampilkan situs, nama tombol, dan isi formulir yang akan dikirim. Sesudah disetujui, elemennya diperiksa lagi. Kalau alamat atau nama tombolnya sudah berubah, tindakannya batal.

### Hanya untuk pengguna

Kolom kata sandi, kode OTP, dan kartu tidak bisa diketik model, dan isinya disembunyikan. Model meminta pengguna mengisinya di jendela browser, lalu pengguna menulis "lanjut".

## 6. Tampilan

- Langkah yang sudah dikerjakan tampil sebagai satu baris ringkas, "Memakai browser · 5 langkah", yang bisa dibuka.
- Kartu yang menunggu keputusan tampil seperti kartu perintah.
- **Izin PC** dan halaman **Folder dan PC** mendapat bagian **Browser**: Semua model (bawaan), Hanya model lokal, atau Mati, serta tombol **Hapus data browser**.
- Situs yang diizinkan di percakapan itu tampil di bagian yang sama dan bisa dicabut.

## 7. Data

- `browser_actions`: satu baris untuk setiap tindakan, dengan alamat, nama elemen, teks yang diketik, dan statusnya. Isi halaman tidak disimpan di tabel ini.
- `browser_sites`: situs yang diizinkan per percakapan.
- Riwayat untuk model memuat tindakannya, bukan isi halamannya. Tindakan model lokal tidak dikirim ke model online.
- Cadangan membawa `browser_actions` sebagai catatan. `browser_sites` tidak ikut, jadi cadangan tidak membuka izin.
- Alamat dan isi halaman tidak ditulis ke log.

## 8. Kesalahan

| Kejadian | Yang terjadi |
|---|---|
| Edge dan Chrome tidak ada | Pesan yang meminta salah satunya dipasang |
| Jendela browser ditutup | Dibuka lagi saat dibutuhkan |
| Halaman tidak selesai dimuat | Dibaca sejauh yang sudah tampil |
| Elemen sudah hilang | Model diminta membaca ulang |
| Halaman menampilkan kotak dialog | Dibatalkan, kecuali muncul dari tindakan yang baru disetujui |
| Pemeriksaan robot | Model meminta pengguna menyelesaikannya |

## 9. Risiko yang tersisa

Halaman bisa memuat kalimat yang menipu model, dan nama tombol bisa menyesatkan. Aplikasi menyaring dari jenis elemen dan namanya, dan itu tidak selalu tepat. Pengguna disarankan tidak mengizinkan situs bank dan email utama.

## 10. Pengujian

- Tes PHP untuk alamat, pembacaan halaman, penilaian risiko, izin, jeda dan kelanjutan jawaban, riwayat, dan cadangan.
- Tes dengan Edge tanpa jendela terhadap halaman contoh di PC ini. Dilewati kalau Edge dan Chrome tidak ada.
- Tes JavaScript untuk kartu dan ringkasan langkah.
- Uji langsung di situs latihan publik dengan model lokal 9B, Claude, dan Gemini.

Model 27B di perangkat lain tidak bisa diuji dari PC ini.
