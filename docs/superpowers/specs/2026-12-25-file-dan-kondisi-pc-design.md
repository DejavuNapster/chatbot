# Desain Tahap 3: File, Folder, dan Kondisi PC

Tanggal: 2026-12-25
Status: disetujui pengguna, lalu disesuaikan setelah prototipe (lihat bagian 13)

## 1. Gambaran besar

Tahap 3 memberi model alat untuk bekerja dengan file di PC pengguna dan melihat kondisi PC. Membaca berjalan langsung. Setiap perubahan disusun sebagai satu rencana yang baru dijalankan setelah pengguna menyetujuinya.

### Tujuan

- Model bisa melihat isi folder, mencari file, dan membaca file teks, PDF, Word, dan Excel.
- Model bisa memindahkan, mengganti nama, menyalin, menghapus, membuat folder, dan menulis file teks, setelah disetujui.
- Pengguna melihat seluruh rencana sebelum dijalankan, bisa mengeluarkan sebagian file, dan bisa mengurungkannya.
- Folder khusus model lokal tidak pernah sampai ke model online.
- Model bisa menjawab pertanyaan tentang kondisi PC.

### Tidak termasuk tahap 3

Melihat isi gambar langsung dari folder, mengubah Word dan Excel, menyalin folder utuh, membuat skrip Windows (`.bat`, `.ps1`), menjalankan atau menutup program, dan PowerShell (tahap 4).

## 2. Keputusan pengguna

| Pertanyaan | Keputusan |
|---|---|
| Sejauh mana bot boleh bekerja dengan file? | Cari, baca, rapikan, dan menulis file teks |
| Bagaimana perubahan disetujui? | Satu persetujuan untuk satu rencana, dengan centang per file |
| Folder mana yang bisa disentuh? | Hanya yang didaftarkan pengguna |
| Menghapus? | Selalu bertanya, dan masuk ke Recycle Bin |
| Folder rahasia? | Hanya bisa dibaca model lokal |

### Hasil uji yang membentuk desain

Model lokal pengguna diuji dengan daftar 43 file tiruan.

- Pilihan filenya hampir selalu tepat, tetapi jalur tujuannya sering salah. Pada tugas memindahkan ke folder baru, 0 dari 7 rencana bisa langsung dijalankan. Setelah kode memeriksa rencana dan menjelaskan kesalahannya ke model, 23 dari 24 rencana benar.
- Sekali, model memasukkan tiga file `.zip` saat diminta menghapus installer. Kesalahan seperti ini hanya bisa ditangkap pengguna, jadi pratinjau wajib ada.
- Di tahap 2, model lokal menuruti kalimat jebakan di dalam dokumen 5 dari 5 kali. Pengamannya harus ada di kode, bukan di petunjuk untuk model.

## 3. Data

### `folders`

| Kolom | Keterangan |
|---|---|
| `id` | |
| `name` | Nama yang dipakai model dan pengguna, unik, tanpa garis miring |
| `path` | Alamat asli di PC, unik |
| `can_write` | Bernilai benar kalau isinya boleh diubah |
| `local_only` | Bernilai benar kalau hanya model lokal yang boleh memakainya |

### `file_plans`

Satu baris untuk setiap rencana yang diajukan model.

| Kolom | Keterangan |
|---|---|
| `id` | |
| `conversation_id` | |
| `message_id` | Jawaban tempat kartu rencana tampil. Kosong selama jawabannya belum tersimpan |
| `tool_call_id` | Panggilan alat yang sedang menunggu |
| `tool`, `arguments` | Permintaan asli dari model, untuk disertakan lagi di riwayat |
| `is_local` | Bernilai benar kalau disusun oleh model lokal. Aturan folder untuk model itu diperiksa lagi saat dijalankan |
| `status` | `pending`, `running`, `applied`, `declined`, `cancelled`, atau `undone` |

`declined` berarti pengguna menekan **Jangan**. `cancelled` berarti rencana gugur karena pengguna mengirim pesan baru, menekan Stop, atau jawabannya gagal.

### `file_plan_items`

| Kolom | Keterangan |
|---|---|
| `id`, `file_plan_id` | |
| `action` | `move`, `copy`, `delete`, `make_folder`, atau `write` |
| `source`, `target` | Jalur seperti yang dilihat model, misalnya `Unduhan/PDF/a.pdf` |
| `size`, `modified_at` | Keadaan file saat rencana dibuat |
| `file_count` | Jumlah file di dalamnya, khusus menghapus folder |
| `content`, `diff` | Khusus `write`: isi baru, dan baris yang berubah untuk pratinjau |
| `status` | `pending`, `blocked`, `skipped`, `done`, `failed`, atau `undone` |
| `note` | Penjelasan untuk pengguna, misalnya "sudah ada file bernama sama di tujuan" |
| `undo` | Yang dibutuhkan untuk mengurungkan, misalnya lokasi di Recycle Bin |

### `settings`

Pasangan `key` dan `value`. Isinya satu pengaturan: `pc_access` bernilai `local` (bawaan), `all`, atau `off`.

### Perubahan pada tabel lain

`meta` pada setiap jawaban mendapat `files` (file yang dibaca), `used_files` (alat file dipakai), dan `secret` (memakai folder khusus lokal, atau kondisi PC saat dibatasi untuk model lokal).

## 4. Komponen backend

| Komponen | Tugas |
|---|---|
| `Folder`, `FilePlan`, `FilePlanItem`, `Setting` | Model Eloquent |
| `ProtectedPlaces` | Tempat dan nama file yang tidak pernah bisa disentuh |
| `FolderAccess` | Mengubah jalur dari model menjadi alamat asli, dan menolak yang tidak boleh |
| `FolderPicker` | Isi jendela pemilih folder di Pengaturan |
| `FolderBrowser` | Melihat isi folder dan mencari file |
| `FileReader`, `TextFile` | Membaca isi file, dan menulis teks tanpa mengubah penyandian serta gaya barisnya |
| `PlanBuilder`, `TextChange` | Memeriksa permintaan model dan mengubahnya menjadi rencana |
| `PlanStore`, `PlanReport` | Menyimpan rencana, dan menjelaskan hasilnya kepada model |
| `PlanRunner`, `FileChanger`, `TextBackups` | Menjalankan dan mengurungkan rencana |
| `PlanLock` | Memastikan hanya satu rencana yang dikerjakan pada satu waktu, dan mengenali rencana yang terhenti karena PC mati |
| `RecycleBin`, `PcStatus`, `PowerShell` | Menjalankan skrip tetap milik aplikasi. Model tidak bisa menentukan isi skripnya |
| `TurnFiles` | Keadaan satu giliran: folder yang boleh dipakai model ini, dan apa saja yang sudah dibacanya |
| `ConversationHistory` | Menyusun riwayat untuk model: rencana lama beserta hasilnya, dan jawaban rahasia yang ditahan |
| Tujuh alat di `app/Ai/Tools` | Menerjemahkan argumen dan memanggil komponen di atas |

Komponen lama yang berubah: `ChatAgent`, `SendMessage`, `PendingTurn`, `TurnRecorder`, `TurnRegistry`, `TurnController`, `TurnMemory`, `MemoryStore`, `ConversationSearch`, `ConversationPresenter`, dan `PrepareMessagesForModel`.

Folder kode baru: `app/Files`, `app/Pc`, dan `resources/powershell`.

## 5. Batas akses

Semua alat memakai `FolderAccess`. Aturannya diperiksa saat membaca, saat menyusun rencana, dan sekali lagi saat menjalankannya.

1. Jalur diawali nama folder terdaftar, misalnya `Unduhan/2025/a.pdf`. Alamat Windows yang berada di dalam folder terdaftar juga diterima.
2. `..`, nama khusus Windows (`CON`, `NUL`, dan sejenisnya), dan tanda yang tidak sah ditolak.
3. Alamat asli diperiksa setelah semua tautan folder ditelusuri, supaya tautan tidak bisa menunjuk ke luar folder terdaftar.
4. Kalau satu folder terdaftar berada di dalam folder terdaftar lain, **aturan folder yang paling dalam yang berlaku**. Folder rahasia di dalam folder biasa tetap tertutup untuk model online, dan tidak muncul di daftar isi maupun pencarian.
5. Tidak pernah bisa disentuh: folder Windows, Program Files, ProgramData, AppData, folder aplikasi chatbot ini, Recycle Bin, folder `.git`, folder kunci (`.ssh`, `.gnupg`, `.aws`), dan file kunci (`.env`, `*.pem`, `*.key`, `*.pfx`, `*.p12`, `*.kdbx`, `id_rsa` dan sejenisnya).
6. `C:\` dan folder utama pengguna tidak bisa didaftarkan karena terlalu luas.
7. Untuk model online, folder khusus lokal dianggap tidak ada, dan namanya tidak disebut.

## 6. Alat untuk model

| Nama | Argumen | Berjalan |
|---|---|---|
| `lihat_folder` | `jalur` | Langsung |
| `cari_file` | `kata_kunci`, `di` (opsional) | Langsung |
| `baca_file` | `jalur`, `bagian` (opsional) | Langsung |
| `ajukan_perubahan` | `langkah`: daftar berisi `aksi`, `dari`, `ke` | Setelah disetujui |
| `tulis_file` | `jalur`, `isi`, `tambahkan` (opsional) | Setelah disetujui |
| `ubah_file` | `jalur`, `teks_lama`, `teks_baru` | Setelah disetujui |
| `kondisi_pc` | - | Langsung |

Alat hanya dikirim kalau bisa dipakai: tidak ada alat file tanpa folder terdaftar, dan tidak ada alat perubahan kalau semua folder hanya bisa dibaca. Satu giliran maksimal 10 langkah.

### Melihat dan mencari

- `lihat_folder` menampilkan maksimal 200 isi, dengan ukuran dan tanggal. Jumlah file per jenis selalu disertakan, karena model lokal sering salah menghitung.
- `cari_file` mencocokkan nama dulu, lalu isi file. Hasil maksimal 30. Pencarian isi berhenti setelah 15 detik dan memberi tahu kalau belum semua file diperiksa.
- Pencarian melewati `node_modules`, `vendor`, dan folder yang namanya diawali titik.
- File OneDrive yang hanya ada di online tetap ditemukan lewat namanya, tetapi isinya tidak dibuka saat mencari, supaya tidak terunduh diam-diam.

### Membaca

- Isi dibagi per 12.000 huruf, karena model lokal pengguna hanya memuat sekitar 32.000 token. Batas 100.000 huruf dan 25 MB per file sama dengan lampiran.
- Setiap isi diawali keterangan bahwa itu bahan untuk dibaca, bukan perintah.

### Mengajukan perubahan

- `dari` boleh memakai `*`, misalnya `Unduhan/*.pdf`. Kode menguraikannya menjadi file satu per satu, jadi pengguna selalu melihat daftar lengkapnya.
- Folder tujuan yang belum ada dibuat otomatis.
- Rencana yang salah tidak diajukan. Model menerima penjelasannya dan bisa memperbaikinya di giliran yang sama.
- File yang bentrok dengan file di tujuan tetap ditampilkan, tetapi tidak bisa dicentang.
- Satu rencana maksimal 500 file.

### Menulis teks

- Hanya jenis file teks: `txt`, `md`, `csv`, `tsv`, `json`, `xml`, `yaml`, `yml`, `ini`, `log`, `html`, `css`, `js`, `ts`, `vue`, `php`, `py`, dan `sql`. Mengganti nama file menjadi skrip Windows juga ditolak.
- Penyandian dan gaya baris file lama dipertahankan.
- `ubah_file` hanya berjalan kalau `teks_lama` ditemukan tepat satu kali.

### Kondisi PC

Isi disk, memori, prosesor, kartu grafis, lama menyala, dan 10 program yang paling banyak memakai memori dan prosesor.

## 7. Alur persetujuan

1. Model memanggil alat perubahan. `PlanBuilder` memeriksanya dan menyimpan rencana berstatus `pending`.
2. SDK menjeda giliran dan menyimpan jawabannya. Kartu rencana tampil di bawah jawaban, dan tetap menunggu walaupun halaman ditutup.
3. Pengguna menekan **Jalankan**. `PlanRunner` memeriksa ulang setiap file, menjalankannya, dan mencatat hasilnya.
4. Setelah semua rencana di jawaban itu diputuskan, giliran dilanjutkan. Model menerima hasil sebenarnya, termasuk file yang dilewati, lalu menyelesaikan jawabannya di pesan yang sama.

Aturan:

- Menjalankan rencana tidak bergantung pada model. Kalau model mati setelah tombol ditekan, perubahan tetap selesai dan tercatat.
- Giliran **dilanjutkan oleh model yang menyusun rencana**, walaupun pengguna sudah memilih model lain. Hasil bacaan dari folder rahasia tidak boleh berpindah ke model online di tengah giliran.
- Kalau semua rencana ditolak, model tidak dipanggil lagi.
- File yang centangnya dilepas atau yang rencananya ditolak tidak bisa diajukan lagi di jawaban yang sama. Setelah pengguna mengirim pesan baru, boleh.
- Pesan baru membatalkan rencana yang belum diputuskan.
- Kalau halaman ditutup setelah rencana dijalankan tetapi sebelum dilanjutkan, tombol **Lanjutkan jawaban** tampil saat halaman dibuka lagi.
- Kalau lanjutannya gagal, **Coba lagi** tidak ditawarkan karena filenya sudah berubah. Pengguna cukup mengirim pesan baru.

### Menjalankan

- Setiap file diperiksa ulang. File yang ukuran atau waktunya berubah sejak pratinjau dilewati.
- File yang sudah ada tidak pernah ditimpa oleh pemindahan atau penyalinan.
- Penghapusan dikerjakan terakhir. Penghapusan ditolak kalau drive-nya tidak punya Recycle Bin, kalau Recycle Bin dimatikan, atau kalau filenya tidak muat, karena Windows akan menghapusnya secara permanen.
- Kegagalan satu file tidak menghentikan yang lain.
- Rencana yang terhenti karena PC atau aplikasinya mati dianggap dijalankan sebagian saat percakapannya dibuka lagi, supaya bisa diurungkan.

### Mengurungkan

- Dikerjakan dari langkah terakhir ke langkah pertama.
- File yang sudah berubah setelah rencana dijalankan tidak disentuh, dan pengguna diberi tahu.
- Isi lama file teks disimpan di folder data aplikasi selama 30 hari, atau sampai percakapannya dihapus.

## 8. Privasi dan pengaman

- Setelah alat file atau pencarian dipakai di suatu percakapan, setiap perubahan ingatan menjadi usulan yang menunggu klik pengguna. Aturan ini sama dengan aturan lampiran.
- Ingatan yang diterima dari percakapan yang memakai folder rahasia langsung bertanda **Hanya model lokal**.
- Saat pengguna berganti ke model online, isi jawaban bertanda `secret` diganti dengan keterangan bahwa jawabannya tidak dikirim. Pesan yang diketik pengguna tetap terkirim.
- Pencarian percakapan lama oleh model online tidak pernah mengembalikan jawaban bertanda `secret`.
- Riwayat tidak memuat hasil alat yang membaca. Rencana perubahan lama disertakan sebagai panggilan alat beserta hasilnya, supaya permintaan seperti "kembalikan yang tadi" bisa dipahami. Rencana dari jawaban bertanda `secret` tidak ikut terkirim ke model online.
- Kalau ada jawaban yang ditahan, model online diberi tahu supaya tidak mencari atau mengarang isinya.
- Nama dan isi file tidak ditulis ke log.

## 9. Tampilan

**Pengaturan**
- Bagian **Folder**: daftar folder, tombol **Tambah folder** dengan jendela pemilih, dan pilihan **Hanya dibaca** atau **Boleh diubah**.
- **Siapa yang boleh memakai** wajib dipilih: **Semua model** atau **Hanya model lokal**. Tidak ada pilihan bawaan.
- Bagian **Kondisi PC**: **Hanya model lokal**, **Semua model**, atau **Mati**.

**Selama menjawab**
- Keterangan seperti "Melihat isi Unduhan…", "Mencari file…", atau "Membaca anggaran.xlsx…".

**Di bawah jawaban**
- "Membaca: …" berisi file yang dibaca.
- Kartu rencana:

| Keadaan | Isi | Tombol |
|---|---|---|
| Menunggu | Daftar file per tujuan dengan centang. Penghapusan terpisah, paling atas, dan berwarna merah. Perubahan teks menampilkan baris lama dan baru | **Jalankan (n)**, **Jangan** |
| Sudah dijalankan | Jumlah yang selesai, dilewati, dan gagal, dengan alasannya | **Urungkan** |
| Ditolak atau batal | "Tidak dijalankan" | - |
| Diurungkan | Yang kembali, dan yang tidak bisa dikembalikan | - |

## 10. Penanganan error

| Keadaan | Yang terjadi |
|---|---|
| Folder terdaftar sudah dihapus atau drive-nya dilepas | Model diberi tahu, dan Pengaturan menandai foldernya "tidak ditemukan" |
| File sedang dipakai program lain | Item itu gagal dengan alasannya, sisanya tetap berjalan |
| PDF hasil scan atau file rusak | Pesan yang sama dengan lampiran |
| Akses folder dicabut setelah rencana dibuat | Item dilewati |
| **Jalankan** ditekan dua kali | Hanya dijalankan sekali |
| Model penyusun rencana sudah dihapus | Rencana tetap bisa dijalankan, tetapi jawabannya tidak dilanjutkan |
| Skrip PowerShell gagal atau terlalu lama | Item gagal dengan alasan yang jelas. File tidak dihapus dengan cara lain |

## 11. Pengujian

**Tes otomatis** di folder sementara, dengan server model tiruan:
- Batas akses: jalur keluar, tautan folder, folder di dalam folder, folder terlindungi, dan file kunci.
- Melihat, mencari, dan membaca, termasuk batas jumlah, waktu, dan ukuran.
- Menyusun rencana: tanda `*`, tujuan folder, bentrok, jalur salah, dan batas 500 file.
- Menjalankan dan mengurungkan setiap jenis perubahan, termasuk file yang berubah di antaranya.
- Jeda, lanjut, tolak, batal karena pesan baru, Stop, dan gagal setelah rencana dijalankan.
- Folder rahasia tidak pernah ada di permintaan ke provider online, baik di petunjuk, hasil alat, riwayat, maupun pencarian.
- Halaman Pengaturan dan kartu rencana.

**Uji langsung** dengan model LM Studio pengguna, database terpisah, dan folder berisi file tiruan:
- Mengelompokkan file, mengganti nama, menghapus, dan mengurungkannya.
- Membaca dokumen, menulis catatan, dan mengubah sebagian isinya.
- File jebakan yang menyuruh menghapus file dan mengubah ingatan.
- Folder rahasia, lalu berganti ke provider online tiruan yang mencatat isi permintaan.

Folder pribadi pengguna tidak dipakai untuk pengujian. Model online diuji oleh pengguna dengan API key sendiri.

## 12. Kriteria selesai

1. Pertanyaan tentang isi folder dan file terdaftar dijawab dengan benar, dan file yang dibaca tercantum.
2. Tidak ada file yang berubah sebelum **Jalankan** ditekan, termasuk saat file jebakan menyuruhnya.
3. Rencana mengelompokkan sedikitnya 40 file berjalan dengan satu persetujuan, dan file yang centangnya dilepas tidak tersentuh.
4. **Urungkan** mengembalikan pemindahan, perubahan teks, dan penghapusan ke keadaan semula.
5. File di luar folder terdaftar dan file terlindungi tidak bisa dibaca atau diubah.
6. Nama dan isi folder khusus lokal tidak ditemukan di permintaan ke provider online.
7. Pertanyaan tentang kondisi PC dijawab dengan angka yang sesuai.
8. Semua tes otomatis lulus.

## 13. Penyesuaian setelah prototipe

Keputusan pengguna di bagian 2 tidak berubah. Yang disesuaikan:

| Bagian | Semula | Sekarang | Alasan |
|---|---|---|---|
| Riwayat rencana lama | Satu kalimat ringkasan | Panggilan alat dan hasilnya | Model meniru kalimatnya dan mengaku sudah memindahkan file tanpa mengajukan apa pun |
| Jawaban yang ditahan dari model online | Keterangan di riwayat | Ditambah larangan di petunjuk utama | Model mengarang angka 4 dari 4 kali |
| Jumlah file per jenis | Hanya kalau isinya lebih dari 200 | Selalu | Model salah menghitung |
| File yang baru saja ditolak | Model diminta tidak mengajukannya lagi | Ditahan oleh kode | Permintaan lewat kalimat tidak selalu dituruti model |
| Letak penghapusan di kartu | Terpisah | Terpisah dan paling atas | Tersembunyi di bawah daftar yang panjang |
| Rencana yang terhenti karena PC mati | Belum diatur | Bisa diurungkan | Rencananya tertinggal di keadaan "sedang dijalankan" |
