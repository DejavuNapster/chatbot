# Desain tahap 6: Hubungkan Gemini dan Claude

Tanggal: 25 Desember 2026. Status: disetujui di obrolan.

## 1. Tujuan

Pengguna berlangganan Gemini dan Claude, dan ingin memakainya di aplikasi ini. Tahap 6 semula berisi login ChatGPT. Isinya diganti karena pengguna tidak memakai ChatGPT.

Setelah tahap ini, pengguna bisa:

- menyambungkan Gemini atau Claude dengan panduan tiga langkah,
- tahu saat itu juga apakah key, tagihan, dan modelnya benar-benar bisa dipakai,
- tahu apa yang harus dilakukan saat penyedia menolak permintaan.

## 2. Kenapa memakai API key

Diperiksa di sumber resmi pada 25 Desember 2026:

| | Login langganan di aplikasi sendiri | Kredit API dari langganan |
|---|---|---|
| Claude | Tidak diizinkan tanpa persetujuan Anthropic | Max $100, Ultra $200 per bulan. Pro tidak dapat |
| Gemini | Hanya untuk paket Ultra di aplikasi pilihan Google, uji coba sampai 9 Januari 2027 | Pro $10, Ultra $40 atau $100 per bulan |

Memakai ulang login Claude Code atau Gemini CLI melanggar aturan kedua penyedia, jadi tidak dibuat.

Sumber:

- https://code.claude.com/docs/en/legal-and-compliance
- https://platform.claude.com/docs/en/about-claude/api-credits-for-subscribers
- https://aistudio.google.com/docs/google-ai-plans
- https://aistudio.google.com/learn/use-google-ai-ultra-in-coding-tools
- https://github.com/google-gemini/gemini-cli/blob/main/docs/resources/tos-privacy.md

## 3. Keadaan sekarang

- Provider Gemini dan Claude sudah bisa ditambahkan lewat formulir umum, tetapi belum pernah diuji dengan akun sungguhan.
- **Tes koneksi** hanya meminta daftar model. Tombol itu berhasil walaupun kredit habis.
- Status 403 selalu disebut "API key ditolak", padahal Google juga memakainya untuk masalah pembayaran dan verifikasi.
- Kredit habis dan terlalu banyak permintaan memakai pesan yang sama.
- Paket `laravel/ai` sudah mengirim `store: false` ke Gemini, jadi Google tidak menyimpan percakapannya sebagai interaksi. Belum ada tes yang menjaganya.

## 4. Panduan Hubungkan

Di Pengaturan ada tombol **Hubungkan Gemini** dan **Hubungkan Claude**. Tombol itu tampil selama provider jenis tersebut belum ada. Panduannya tampil sebagai dialog.

### Langkah 1: buat key
- Tautan ke halaman key resmi, dibuka di tab baru.
- Penjelasan kredit langganan, dengan tautan ke halaman resminya. Nilai dolarnya tidak ditulis di aplikasi karena bisa berubah.
- Untuk Gemini: "Di tingkat gratis, Google memakai isi percakapan untuk mengembangkan produknya. Jangan kirim hal pribadi." Peringatan ini selalu tampil karena aplikasi tidak bisa memastikan tingkat akun.

### Langkah 2: tempel key
- Aplikasi meminta daftar model dengan key itu sebelum menyimpan apa pun.
- Kalau gagal, tidak ada yang disimpan dan alasannya tampil di dialog. Key tetap di kolomnya supaya bisa diperbaiki.
- Kalau berhasil, provider dan modelnya disimpan bersama. Provider baru tidak pernah ditandai lokal.
- Kalau provider jenis itu ternyata sudah ada, permintaannya ditolak supaya tidak kembar.

### Langkah 3: pilih model dan coba
- Pengguna memilih satu model. Tidak ada yang dipilihkan.
- **Coba** mengirim satu pesan pendek tanpa riwayat, ingatan, alat, atau file.
- Hasilnya "Siap dipakai", atau alasan gagalnya beserta tautan ke halaman tagihan kalau perlu. Pengguna bisa memilih model lain dan mencoba lagi.
- Pilihan **Jadikan model bawaan** tidak dicentang dari awal, karena obrolan baru akan dikirim ke penyedia online kalau dinyalakan.
- Dialog boleh ditutup di langkah ini. Provider yang sudah tersimpan tetap ada.

## 5. Tes koneksi

- Provider di PC ini: tidak berubah, hanya meminta daftar model.
- Provider online: meminta daftar model, lalu mengirim satu pesan pendek seperti di langkah 3.
- Model yang dicoba, berurutan: model bawaan kalau milik provider ini, model provider ini yang terakhir menjawab di obrolan, lalu model aktif pertama.
- Pesan berhasil menyebut nama model yang dicoba.
- Kalau provider belum punya model aktif, pesannya mengatakan key diterima tetapi kreditnya belum diperiksa.

## 6. Pesan kesalahan

| Keadaan | Pesan | Tombol |
|---|---|---|
| 401, atau penyedia menyebut key tidak sah atau bocor | API key ditolak. Pastikan disalin utuh dan masih aktif. Untuk Gemini ditambah: key baru bisa butuh sekitar satu menit untuk aktif | Buka Pengaturan |
| Kredit atau batas biaya habis, termasuk status 402 | Kredit atau batas biaya habis. Isi lagi, tunggu kredit berikutnya, atau ganti model | Buka halaman tagihan |
| 429 lainnya | Terlalu banyak permintaan, atau jatahnya habis untuk sementara. Tunggu sebentar atau ganti model | - |
| 403 lainnya | Penyedia menolak akun atau proyek ini. Periksa tagihan dan verifikasinya | Buka halaman tagihan |
| Penyedia kelebihan beban, juga di tengah aliran jawaban | Server sedang sibuk | - |

- Pesan yang sama dipakai di obrolan, Tes koneksi, dan panduan.
- Tautan tagihan hanya ada untuk Gemini dan Claude yang memakai alamat resminya.
- Tautan disimpan bersama jawaban yang gagal, jadi tetap ada setelah halaman dimuat ulang.

## 7. Privasi

- Key disimpan terenkripsi, tidak dikirim balik ke browser, dan tidak ditulis ke log. Ini juga berlaku untuk key yang ditolak di langkah 2.
- Pesan percobaan tidak memuat data pengguna.
- Aturan untuk model online tidak berubah: folder rahasia, ingatan khusus lokal, jurus khusus lokal, dan jawaban rahasia tidak dikirim.
- Tes otomatis memastikan permintaan ke Gemini selalu memuat `store: false`.

## 8. Bagian kode

| Bagian | Tugas |
|---|---|
| `App\Ai\ProviderDriver` | Tambah nama pendek dan alamat halaman tagihan |
| `App\Ai\ModelProbe` | Mengirim satu pesan percobaan ke sebuah model |
| `App\Ai\ErrorTranslator`, `TranslatedError` | Pesan baru dan tautan bantuan |
| `ConnectionController` | Menyambungkan penyedia dan mencoba model, menjawab dengan JSON |
| `ProviderController::test` | Tes koneksi yang juga mencoba model |
| `ConnectWizard.vue` | Dialog tiga langkah |
| `lib/connect.js` | Isi panduan setiap penyedia |

Tidak ada tabel, kolom, atau paket baru.

## 9. Tidak termasuk

- Login langganan ChatGPT, Claude, atau Gemini.
- Penghitung biaya di aplikasi. Pemakaian dan batas biaya dilihat di halaman penyedia.
- Pembuatan gambar dan suara.
- Panduan untuk penyedia lain. Formulir **Tambah provider** tetap dipakai untuk itu.

## 10. Kriteria berhasil

1. Key yang salah tidak menyimpan provider, dan alasannya tampil di dialog.
2. Key yang benar menyimpan provider online beserta modelnya, dan key tidak pernah sampai ke browser atau log.
3. **Coba** dan **Tes koneksi** gagal dengan pesan yang tepat saat kredit habis, walaupun daftar model berhasil diambil.
4. Status 401, 402, 403, dan 429 menghasilkan pesan yang berbeda di obrolan.
5. Model bawaan tidak berubah kecuali pengguna mencentangnya.
6. Provider lokal dan formulir lama bekerja seperti sebelumnya.
7. Semua tes otomatis lulus.
8. Dengan key pengguna sendiri, Gemini dan Claude bisa mengobrol, memakai ingatan, membaca file tiruan, mengajukan rencana file, dan memakai jurus. Bagian ini diuji setelah pengguna memasukkan key dan mengizinkan ujinya.
