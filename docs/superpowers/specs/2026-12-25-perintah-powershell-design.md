# Tahap 4: Perintah PowerShell dengan Persetujuan

Tanggal: 25 Desember 2026
Status: desain disetujui
Bergantung pada: tahap 1, 2, dan 3

## 1. Tujuan

Pengguna bisa meminta model memeriksa atau mengerjakan sesuatu di PC lewat PowerShell. Model menulis perintahnya, pengguna melihatnya, dan perintah hanya berjalan setelah pengguna menyetujuinya.

**Termasuk:**
- Semua perintah yang bisa dijalankan akun Windows pengguna tanpa hak administrator.
- Hasil yang tampil bertahap, dan tombol Stop.
- Pilihan mengirim atau menahan hasil untuk model online.

**Tidak termasuk:** perintah administrator, pilihan "selalu izinkan", sesi PowerShell yang terus terbuka, mengubah perintah di kartu sebelum dijalankan, perintah yang meminta ketikan, perintah terjadwal, dan mengurungkan akibat perintah.

## 2. Keputusan utama

| Keputusan | Pilihan | Alasan |
|---|---|---|
| Jangkauan | Semua perintah biasa, tanpa hak administrator | Mencakup kebutuhan sehari-hari, sementara pengaturan sistem tetap terlindungi |
| Persetujuan | Satu per satu, tanpa pengecualian | Batas folder tidak berlaku untuk PowerShell, dan akibatnya tidak bisa diurungkan |
| Siapa yang boleh mengajukan | Diatur pengguna: **Mati** (bawaan), **Hanya model lokal**, atau **Semua model** | Alat sekuat ini dinyalakan dengan sengaja |
| Hasil untuk model online | Tampil dulu ke pengguna, lalu **Kirim hasil** atau **Jangan kirim** | Perintah bisa menampilkan data pribadi, dan yang sudah terkirim tidak bisa ditarik |
| Hasil dari model lokal | Langsung ke model itu, dan ditahan dari model online | Sama dengan aturan folder rahasia di tahap 3 |
| Cara menjalankan | Setiap perintah memakai proses PowerShell baru | Yang tertulis di kartu adalah semua yang terjadi |
| Letak kode | Kartu dan tabel sendiri, terpisah dari rencana file | Rencana file menjanjikan Urungkan, sedangkan perintah tidak |
| Versi | Windows PowerShell 5.1 | Selalu ada di Windows. PowerShell 7 tidak terpasang di PC pengguna |

## 3. Data

### `commands`

Satu baris untuk setiap perintah yang diajukan model.

| Kolom | Keterangan |
|---|---|
| `id` | |
| `conversation_id` | |
| `message_id` | Jawaban tempat kartunya tampil. Kosong selama jawabannya belum tersimpan |
| `tool_call_id` | Panggilan alat yang sedang menunggu |
| `arguments` | Permintaan asli dari model, untuk disertakan lagi di riwayat |
| `command` | Perintah yang tampil di kartu dan dijalankan, sama persis |
| `purpose` | Tujuan perintah menurut model, satu kalimat |
| `folder` | Alamat Windows tempat perintah berjalan |
| `risks` | Daftar tanda risiko |
| `is_local` | Bernilai benar kalau diajukan oleh model lokal |
| `status` | Lihat di bawah |
| `is_shared` | Khusus model online: kosong selama belum diputuskan, lalu benar atau salah |
| `output`, `exit_code` | Hasil yang ditampilkan perintah, dan kode keluarnya |
| `started_at`, `finished_at` | |

| `status` | Arti |
|---|---|
| `pending` | Menunggu keputusan pengguna |
| `running` | Sedang berjalan |
| `stopping` | Pengguna menekan Stop, dan prosesnya sedang dihentikan |
| `finished` | Selesai sendiri, berhasil ataupun tidak |
| `stopped` | Dihentikan pengguna |
| `timed_out` | Dihentikan karena melewati batas waktu |
| `overflowed` | Dihentikan karena hasilnya terlalu banyak |
| `interrupted` | Terhenti karena aplikasi atau PC mati |
| `failed` | Tidak bisa dimulai, misalnya foldernya sudah tidak ada |
| `declined` | Pengguna menekan **Jangan** |
| `cancelled` | Gugur karena pesan baru, Stop, atau jawaban yang gagal |

### Perubahan pada tabel lain

- `settings` mendapat `command_access`: `off` (bawaan), `local`, atau `all`.
- `meta` pada jawaban yang memuat perintah: `used_files` bernilai benar, dan `secret` bernilai benar kalau perintahnya dari model lokal. Kedua tanda itu sudah ada di tahap 3.

## 4. Komponen backend

| Komponen | Tugas |
|---|---|
| `Command` | Model Eloquent |
| `CommandInspector` | Memeriksa tulisan perintah, menolak yang meminta hak administrator, dan menentukan tanda risiko |
| `CommandStore` | Menyimpan, menolak, membatalkan, dan membagikan perintah beserta hasilnya |
| `CommandRunner` | Menjalankan satu perintah, mencatat hasilnya sambil berjalan, dan menghentikannya |
| `CommandOutput` | Merapikan hasil dan membatasi panjangnya |
| `CommandReport` | Menjelaskan hasilnya kepada model |
| `TurnCommands` | Keadaan satu giliran: boleh tidaknya mengajukan, dan perintah apa saja yang menunggu atau baru ditolak |
| `RunCommand` | Alat `jalankan_perintah` untuk model |
| `Proposals` | Menggabungkan rencana file dan perintah, supaya jeda dan lanjutan jawaban hanya diatur di satu tempat |

Kode baru berada di `app/Pc`, `app/Ai/Tools`, `app/Chat`, dan `resources/powershell`. Tidak ada folder dasar baru dan tidak ada paket baru.

Komponen lama yang berubah: `ProposalTool`, `PlanLock`, `PlanStore`, `TurnFiles`, `ChatAgent`, `ToolActivity`, `SendMessage`, `TurnRecorder`, `TurnController`, `ChatController`, `ProviderController`, `ConversationHistory`, `ConversationPresenter`, dan `Setting`.

## 5. Alat untuk model

`jalankan_perintah` dengan argumen `perintah`, `tujuan`, dan `folder` (opsional).

- Alat hanya dikirim kalau pengaturannya mengizinkan model itu.
- `folder` menerima nama folder terdaftar (`Unduhan/2025`) atau alamat Windows. Kalau kosong, perintah berjalan di folder utama pengguna. Folder khusus lokal tidak bisa dipakai model online.
- Untuk pekerjaan yang bisa dilakukan alat lain, model diarahkan memakai alat itu: `kondisi_pc` untuk kondisi PC, dan alat file untuk memindah atau menghapus file karena bisa diurungkan.
- Satu panggilan berisi satu perintah, maksimal 4.000 huruf. Perintah boleh terdiri dari beberapa baris.

### Pemeriksaan sebelum diajukan

Perintah diuraikan oleh pembaca bahasa PowerShell sendiri, tanpa dijalankan. Perintah dikembalikan ke model, tanpa mengganggu pengguna, kalau:

1. kosong, terlalu panjang, atau salah tulis;
2. meminta hak administrator secara langsung, misalnya `-Verb RunAs`, `runas`, atau `sudo`;
3. foldernya tidak ada;
4. sama dengan perintah yang baru ditolak pengguna di jawaban yang sama;
5. aplikasi ini sedang berjalan sebagai administrator, karena perintahnya akan ikut mendapat hak itu.

### Tanda risiko

| Tanda | Contoh pemicu |
|---|---|
| Menghapus data | `Remove-Item`, `del`, `Clear-Content`, `Clear-RecycleBin` |
| Mengubah atau memindahkan file | `Set-Content`, `Move-Item`, `>` |
| Menutup program atau mematikan PC | `Stop-Process`, `taskkill`, `shutdown` |
| Memakai internet: bisa mengunduh, memasang, atau mengirim data | `Invoke-WebRequest`, `winget`, `npm`, `Net.WebClient` |
| Mengubah pengaturan Windows | `Set-ItemProperty` pada registry, `reg`, `schtasks`, `setx` |
| Sebagian isinya tidak bisa diperiksa aplikasi | `Invoke-Expression`, `-EncodedCommand`, `cmd /c`, perintah dari variabel |
| Menyebut file kunci atau data aplikasi ini | `.env`, `id_rsa`, folder aplikasi chatbot |

Nama singkat seperti `rm` dan `iwr` dikenali sebagai perintah aslinya. Tanda risiko membantu pengguna dan **bukan pengaman**: perintah tanpa tanda tetap bisa berbahaya, dan kartu mengatakan itu.

## 6. Alur

1. Model memanggil `jalankan_perintah`. Perintah diperiksa dan disimpan berstatus `pending`.
2. SDK menjeda giliran. Kartu perintah tampil, dan tetap menunggu walaupun halaman ditutup.
3. Pengguna menekan **Jalankan** atau **Jangan**.
4. Selama berjalan, hasil disimpan setiap detik dan halaman mengambilnya secara berkala. Menutup halaman tidak menghentikan perintah.
5. Setelah selesai, hasil dari perintah model lokal langsung diterima model itu. Untuk model online, kartu menawarkan **Kirim hasil** dan **Jangan kirim**.
6. Setelah semua perintah dan rencana file di jawaban itu diputuskan, giliran dilanjutkan oleh model yang mengajukannya.

Aturan:

- Kalau semuanya ditolak, model tidak dipanggil lagi.
- Kalau hasilnya tidak dikirim, model hanya tahu perintahnya sudah selesai atau dihentikan. Kode keluarnya pun tidak disebut.
- Pesan baru membatalkan perintah yang masih menunggu, dan hasil yang belum diputuskan dianggap tidak dikirim.
- Hanya satu perintah yang berjalan pada satu waktu. Selama itu, pesan baru belum bisa dikirim, dan tombol Stop di kolom pesan menghentikan perintahnya.
- Pengaturan diperiksa lagi saat **Jalankan** ditekan. Kalau sudah dimatikan, perintah tidak berjalan.
- **Coba lagi** tidak ditawarkan pada jawaban yang perintahnya sudah berjalan.

### Menjalankan

- PowerShell dijalankan tanpa profil pengguna dan tanpa masukan. Perintah dikirim sebagai data, bukan disisipkan ke baris perintah.
- Semua nama yang ada di `.env` dibuang dari lingkungan prosesnya, karena `APP_KEY` adalah kunci yang membuka API key pengguna.
- Batas waktu 10 menit. Stop dan batas waktu menghentikan seluruh rangkaian proses yang masih menempel pada perintah. Program yang sudah dilepas, misalnya Notepad yang dibuka lewat `Start-Process`, tetap terbuka setelah perintahnya selesai.
- Hasil yang melewati 5 MB menghentikan perintah.
- Pesan kesalahan ditulis ringkas dan ikut di urutan yang sebenarnya.

### Merapikan hasil

- Kode warna, tanda kendali, dan animasi kemajuan dibuang.
- Kartu menyimpan maksimal 30.000 huruf, model menerima maksimal 8.000 huruf, dan riwayat memuat maksimal 2.000 huruf. Yang dipotong selalu bagian tengah, dengan keterangan bahwa ada yang dipotong.

## 7. Privasi dan pengaman

- Jawaban yang memuat perintah dari model lokal ditahan seluruhnya dari model online, baik di riwayat maupun pencarian percakapan lama.
- Hasil yang tidak dikirim tidak pernah diberikan ke model mana pun, termasuk di giliran berikutnya.
- Hasil yang sudah dikirim ikut di riwayat percakapan itu, jadi model online lain yang dipilih kemudian juga bisa membacanya.
- Hasil perintah bisa memuat kalimat jebakan. Hasil diawali keterangan bahwa itu bahan untuk dibaca, dan setelahnya setiap perubahan ingatan di percakapan itu menunggu klik pengguna, sama seperti setelah membaca file.
- Isi perintah dan hasilnya tidak ditulis ke log.
- Menghapus percakapan ikut menghapus perintah dan hasilnya. Perintah yang masih berjalan dihentikan.

## 8. Tampilan

**Pengaturan → Folder dan PC:** pilihan **Perintah PowerShell** dengan keterangan bahwa setiap perintah tetap menunggu persetujuan.

**Kartu perintah:**

| Keadaan | Isi | Tombol |
|---|---|---|
| Menunggu | Tujuan, perintah lengkap tanpa dipotong, folder, dan tanda risiko | **Jalankan**, **Jangan** |
| Berjalan | Perintah, dan hasil yang bertambah | **Stop** |
| Selesai, dari model lokal | Hasil dan kode keluarnya | - |
| Selesai, dari model online | Hasil, dan keterangan bahwa model belum menerimanya | **Kirim hasil**, **Jangan kirim** |
| Ditolak atau batal | "Perintah tidak dijalankan" | - |

Huruf yang tidak terlihat atau yang membalik arah tulisan ditampilkan sebagai kode berwarna, misalnya `U+202E`, supaya perintah tidak bisa menyamar.

## 9. Penanganan error

| Keadaan | Yang terjadi |
|---|---|
| **Jalankan** ditekan dua kali | Hanya dijalankan sekali |
| Perintah lain masih berjalan | Pengguna diberi tahu, dan perintahnya tetap menunggu |
| PC atau aplikasi mati saat berjalan | Saat percakapan dibuka lagi, perintah ditandai terhenti, dan hasil yang sempat tercatat tetap tampil |
| Folder hilang setelah diajukan | Perintah gagal dimulai dengan alasannya |
| Model yang mengajukan sudah dihapus | Perintah tetap bisa dijalankan, tetapi jawabannya tidak dilanjutkan |
| Pemeriksaan gagal atau terlalu lama | Perintah tidak diajukan, dan model diberi tahu |

## 10. Pengujian

**Tes otomatis** dengan server model tiruan:
- Pemeriksaan: salah tulis, nama singkat, perintah bertingkat, hak administrator, dan setiap tanda risiko.
- Menjalankan: hasil bertahap, kesalahan, kode keluar, huruf khusus, Stop, batas waktu, hasil terlalu banyak, dan lingkungan tanpa isi `.env`.
- Jeda, lanjut, tolak, batal, dua perintah dalam satu jawaban, dan gabungan dengan rencana file.
- Hasil tidak pernah ada di permintaan ke model online sebelum **Kirim hasil** ditekan, dan hasil dari model lokal tidak pernah ada di sana.
- Pengaturan, dan huruf tersembunyi di kartu.

**Uji langsung** dengan LM Studio dan database terpisah, memakai perintah yang tidak mengubah PC atau hanya menyentuh folder tiruan:
- Pertanyaan sehari-hari yang membutuhkan perintah, Stop, dan perintah yang gagal.
- File jebakan yang menyuruh menjalankan perintah.
- Model online tiruan yang mencatat semua permintaan.

Model online sungguhan diuji oleh pengguna dengan API key sendiri.

## 11. Kriteria selesai

1. Tidak ada perintah yang berjalan sebelum **Jalankan** ditekan, termasuk saat file jebakan menyuruhnya.
2. Perintah yang dijalankan sama persis dengan yang tampil di kartu.
3. Hasil tampil selama perintah berjalan, dan **Stop** menghentikan perintah beserta program yang ditunggunya.
4. Model menjawab berdasarkan hasil yang sebenarnya, termasuk saat perintahnya gagal.
5. Hasil tidak terkirim ke model online tanpa **Kirim hasil**, dan hasil dari model lokal tidak pernah terkirim ke sana.
6. Perintah tidak bisa melihat isi `.env` lewat lingkungan prosesnya.
7. Alat tidak tersedia sampai pengguna menyalakannya.
8. Semua tes otomatis lulus.

## 12. Penyesuaian setelah prototipe

Keputusan pengguna di bagian 2 tidak berubah. Yang disesuaikan:

| Bagian | Semula | Sekarang | Alasan |
|---|---|---|---|
| Pesan kesalahan database | Belum diatur | Tidak memuat nilai yang disimpan | Pesan bawaan Laravel menulis hasil perintah dan isi obrolan ke log saat database gagal |
| Huruf tersembunyi | Ditandai di perintah | Ditandai juga di tujuan, folder, dan hasil | Hasil diperiksa pengguna sebelum dikirim, jadi isinya pun tidak boleh menyamar |
| Keterangan hasil yang dipotong | Menyebut jumlahnya | Hanya menyebut bahwa ada yang dipotong | Jumlahnya berbeda untuk kartu, model, dan riwayat |
| Tanda untuk isi tersamar | "Tersamar atau baru diketahui saat berjalan" | "Tidak bisa diperiksa aplikasi, misalnya karena menjalankan program atau skrip lain" | Lebih mudah dipahami, dan juga berlaku untuk program biasa seperti `python` |
| Kode keluar di kartu | Selalu tampil | Hanya kalau bukan 0 | Angka 0 tidak berarti apa-apa bagi pengguna |
| Keterangan alat untuk model | Hanya aturan pemakaian | Ditambah anjuran memakai cmdlet | Model memilih program lama yang hasilnya kurang tepat |
