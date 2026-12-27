# Tahap 14: Pemasang Windows

Tanggal: 27 Desember 2026
Status: rancangan disetujui, prototipe selesai diuji di salinan terpisah

## 1. Tujuan

Satu file `Chatbot-Setup-<versi>.exe` yang memasang aplikasi ini di laptop atau PC Windows lain, tanpa Herd, PHP, atau Node.js.

### Di luar cakupan

- Memindahkan data dari PC lain. Setiap pemasangan mulai kosong.
- Pembaruan otomatis lewat internet. Versi baru dipasang dengan menjalankan pemasang yang baru.
- Tanda tangan digital.
- Memasang LM Studio, Claude Code, atau Antigravity.
- Windows 32-bit dan Windows sebelum 10 versi 1903.

## 2. Keputusan utama

| Keputusan | Pilihan | Alasan |
|---|---|---|
| Pembuat pemasang | Inno Setup 7 | Gratis, dan mendukung pemasangan tanpa administrator |
| Peluncur | Program C# kecil, dibuat dengan kompilator bawaan Windows | Tidak menambah alat atau paket |
| Jendela | Edge mode aplikasi dengan profil sendiri | Sudah ada di Windows 10 dan 11, dan penutupannya bisa dideteksi |
| PHP dan nginx | Berkas resmi, versinya dikunci di skrip | PHP milik Herd bukan untuk dibagikan |
| Tempat program | `%LOCALAPPDATA%\Programs\Chatbot` | Tidak butuh administrator |
| Tempat data | `%LOCALAPPDATA%\Chatbot\data` | Terpisah dari program, dan `AppData` sudah termasuk tempat yang dilarang untuk model |
| Port | 8770, atau port kosong berikutnya sampai 8789 | Tidak bentrok dengan `jalankan.bat` di 8000 |

## 3. Hasil uji pendahuluan

| Yang diuji | Hasil |
|---|---|
| PHP 8.4.29 resmi di folder yang memuat spasi | Bekerja |
| Folder dengan huruf beraksen atau bukan Latin | Ekstensi PHP gagal dimuat. Bekerja kalau memakai nama pendek 8.3 |
| Menutup jendela Edge | Prosesnya berakhir, paling lama 6,6 detik kemudian |
| Membuka jendela kedua | Diteruskan ke proses pertama, dan proses kedua langsung berakhir |
| nginx dan nama pendek 8.3 | nginx menolaknya untuk file biasa. Jadi nginx memakai alamat panjang, dan PHP memakai nama pendek |
| Profil Edge baru | Edge masuk sendiri dengan akun Microsoft di Windows, lalu mulai menyinkronkan data penjelajahan. Harus dimatikan |
| Halaman pertama di pemasangan baru | Beberapa proses PHP berebut membuat file tampilan yang sama, sehingga halamannya bisa gagal |
| Ekstensi `intl` | Dibutuhkan, karena ukuran file ditulis dengan `Number::fileSize()` |

## 4. Isi folder

```
%LOCALAPPDATA%\Programs\Chatbot\      diganti utuh setiap ganti versi
    Chatbot.exe                       peluncur
    app\                              aplikasi ini, tanpa paket pengembangan
    php\  nginx\  cacert.pem

%LOCALAPPDATA%\Chatbot\data\          tidak pernah disentuh pemasang
    .env                              APP_KEY milik PC ini
    database.sqlite
    cadangan\                         salinan sebelum ganti versi, paling banyak 5
    storage\                          lampiran, catatan, dan cache
    claude\  antigravity\             folder kerja kedua program itu
    server\                           pengaturan dan catatan nginx dan PHP
    jendela\                          profil Edge
```

`data\claude` dan `data\antigravity` terpisah dari milik `jalankan.bat`, supaya kedua aplikasi bisa dipakai di PC yang sama. Login Claude dan Gemini tetap milik programnya masing-masing.

## 5. Perubahan di aplikasi

- Variabel lingkungan `CHATBOT_DATA` memindahkan `.env`, `storage`, database, serta folder kerja Claude dan Antigravity. Tanpa variabel itu, semuanya persis seperti sekarang.
- `CommandRisk` memperingatkan perintah yang menyebut folder data, seperti yang sekarang berlaku untuk folder proyek.
- Perintah `app:prepare` menyiapkan folder data sebelum server menyala:
  1. Membuat folder yang belum ada.
  2. Membuat `.env` kalau belum ada, dengan `APP_KEY` baru dan zona waktu Windows. `.env` yang sudah ada tidak diubah.
  3. Menolak kalau databasenya dibuat versi yang lebih baru.
  4. Kalau ada migrasi baru, menyalin database ke `cadangan`, lalu menjalankannya. Kalau migrasinya gagal, salinannya dikembalikan.
- Nama cookie loginnya berbeda dari `jalankan.bat`, karena browser memakai cookie yang sama untuk semua port di `localhost`.
- `config/app.php` memuat nomor versi, dimulai dari `1.0.0`.
- `public/favicon.ico`, yang selama ini kosong, diisi lambang aplikasi. Jendela, pintasan, dan pemasangnya memakai lambang itu.

Kalau `.env` hilang sedangkan databasenya masih ada, `app:prepare` berhenti dan menjelaskannya. Membuat `APP_KEY` baru di keadaan itu akan membuat semua API key tidak bisa dibuka lagi.

## 6. Peluncur

### Menyalakan

1. Kalau sudah berjalan, membuka jendelanya lagi lalu selesai.
2. Menampilkan jendela kecil "Menyiapkan Chatbot…".
3. Mencari port kosong, menulis pengaturan nginx dan PHP, lalu menjalankan `app:prepare`.
4. Menyalakan PHP dan nginx tanpa jendela hitam. Keduanya hanya mendengarkan `127.0.0.1`.
5. Membuka halaman login dan satu halaman galat bergantian, supaya file tampilannya sudah jadi.
6. Membuka jendela Edge di `http://127.0.0.1:<port>`.

Edge dijalankan dengan `--disable-sync` dan tanpa fitur `msImplicitSignin`, jadi profilnya tidak memakai akun Microsoft pengguna. Tawaran menerjemahkan halaman juga dimatikan.

Kalau alamat foldernya memuat huruf di luar ASCII, peluncur memakai nama pendek 8.3. Kalau nama pendeknya tidak ada, peluncur menjelaskan bahwa programnya harus dipasang di folder lain.

### Mematikan

- Setelah jendelanya ditutup, peluncur menunggu pekerjaan yang masih berjalan, paling lama 10 menit, lalu mematikan server. Kalau lebih dari 3 detik, jendela kecil muncul dengan tombol **Hentikan sekarang**. Jawaban, perintah, atau perubahan file yang sedang berjalan jadi tidak terputus.
- Semua proses yang dinyalakan peluncur ikut berakhir kalau peluncurnya berakhir, termasuk kalau peluncurnya mati mendadak.
- Kalau Edge tidak ada, halamannya dibuka di browser biasa, dan jendela kecil dengan tombol **Hentikan sekarang** tetap terbuka.

### Kalau gagal

Pesannya menjelaskan penyebabnya dan menyebutkan letak catatannya. Server yang sudah menyala dimatikan lagi.

### Lupa sandi

Pintasan **Atur ulang sandi Chatbot** di Start Menu menjalankan `account:reset` di jendela perintah, pengganti `atur-ulang-sandi.bat`.

## 7. Pemasang

- Bahasa Indonesia, dengan pintasan di Start Menu dan pilihan pintasan di Desktop.
- Visual C++ Redistributable ikut dibawa. Pemasangannya hanya dijalankan kalau belum ada atau terlalu lama, dan saat itu Windows meminta izin administrator.
- Kalau Chatbot sedang berjalan, pemasang meminta menutupnya dulu.
- Memasang versi baru mengganti seluruh folder program, dan tidak menyentuh folder data.
- Menghapus pemasangan menanyakan apakah data ikut dihapus. Jawaban awalnya **tidak**.

## 8. Membuat pemasang

`installer\buat-pemasang.ps1` membuat pemasang dari commit yang sedang dipakai, bukan dari isi folder kerja:

1. Mengunduh PHP, nginx, dan sertifikat akar. SHA-256-nya dikunci di skrip. Visual C++ Redistributable diperiksa lewat tanda tangan Microsoft.
2. Menyalin hanya folder yang dibutuhkan lewat `git archive`: `app`, `bootstrap`, `config`, `database`, `public`, `resources` tanpa `js` dan `css`, `routes`, `artisan`, dan berkas composer.
3. Memasang paket tanpa paket pengembangan, dan membuat tampilannya di folder sementara.
4. Memeriksa bahwa tidak ada `.env`, database, isi rahasia dari `.env`, atau nama folder pengguna PC ini di dalamnya. Kalau ada, pembuatannya dibatalkan.
5. Membuat `Chatbot.exe`, lalu pemasangnya, dan menampilkan SHA-256-nya.

Hasil dan unduhannya ada di `installer\hasil`, yang tidak masuk ke git. `installer` adalah folder baru di proyek ini.

## 9. Batasan yang diketahui

- Pemasangnya tidak bertanda tangan. Windows bisa menampilkan "penerbit tidak dikenal", dan Smart App Control bisa memblokirnya.
- nginx menyebut versi Windows-nya sebagai beta. Aplikasi ini sudah memakainya sejak tahap 1, untuk satu pengguna.
- `msImplicitSignin` tidak didokumentasikan Microsoft. Kalau versi Edge nanti mengabaikannya, `--disable-sync` tetap mencegah sinkronisasi.
- Program yang dibuka lewat perintah ikut tertutup saat Chatbot ditutup, sama seperti dengan `jalankan.bat`.
- PHP dan nginx hanya diperbarui lewat pemasang versi baru.

## 10. Pengujian

- Tes otomatis untuk `CHATBOT_DATA`, `app:prepare`, dan `CommandRisk`.
- Seluruh tes aplikasi dijalankan dengan PHP resmi yang dibawa pemasang.
- Pemasangan sungguhan di PC ini ke folder dan data uji: pasang, buka, buat akun, mengobrol, tutup, buka lagi, pasang ulang, lalu hapus.
- Folder program dengan spasi dan huruf beraksen.
- Port 8770 dipakai program lain, peluncur dibuka dua kali, dan peluncur dimatikan paksa.
- Isi pemasang diperiksa dari rahasia PC ini.

Yang tidak bisa dibuktikan di PC ini: pemasangan di Windows yang benar-benar baru, termasuk pemasangan Visual C++ dan membuka browser biasa di PC tanpa Edge.
