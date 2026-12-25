# Desain Tahap 5: Jurus

- Tanggal: 25 Desember 2026
- Status: disetujui pengguna di percakapan
- Tahap sebelumnya: `2026-12-25-perintah-powershell-design.md`

## 1. Gambaran

Jurus adalah cara kerja yang diajarkan pengguna sekali, lalu bisa dipanggil lagi di percakapan mana pun dengan model apa pun. Isinya petunjuk dalam bahasa biasa. Model mengikutinya dengan alat yang sudah ada.

Contoh jurus **Rapikan Unduhan**, dipakai saat pengguna minta folder Unduhan dirapikan:

1. Lihat isi folder Unduhan.
2. Kelompokkan ke subfolder Gambar, Dokumen, Arsip, dan Pemasang.
3. Jangan sentuh file yang diubah hari ini.
4. Sebutkan berapa file yang dipindahkan ke setiap subfolder.

Jurus tidak menambah izin. Perubahan file dan perintah PowerShell tetap menunggu **Jalankan**.

**Tidak termasuk tahap ini:** jadwal otomatis, rekaman langkah yang diputar ulang persis, dan berbagi jurus ke orang lain.

## 2. Keputusan utama

| Keputusan | Pilihan | Alasan |
|---|---|---|
| Isi jurus | Petunjuk dalam bahasa biasa | Menyesuaikan keadaan yang selalu berbeda, dan berlaku untuk tugas apa pun |
| Cara mengajarkan | Dari obrolan ("jadikan ini jurus"), ditambah halaman **Jurus** | Dikerjakan bersama sekali, lalu disimpan |
| Tawaran dari model | Tidak ada. Model hanya menyusun draf kalau diminta | Tawaran yang tidak perlu mengganggu |
| Cara memanggil | `/` di awal pesan, atau dipilih model dari permintaan biasa | Alami, dan tetap ada cara yang pasti |
| Penyimpanan | Selalu lewat tombol **Simpan** | Jurus dituruti model di percakapan berikutnya, jadi isi file tidak boleh bisa menanamnya |
| Letak data | Tabel sendiri | Berkas di folder bisa diubah program lain tanpa **Simpan**. Digabung dengan ingatan berarti semua langkah terkirim di setiap pesan |
| Model yang boleh memakai | Semua, kecuali jurus bertanda **Hanya model lokal** | Sama dengan ingatan |

## 3. Data

### `skills`

| Kolom | Keterangan |
|---|---|
| `id` | |
| `name` | Maksimal 50 huruf, satu baris, diawali huruf atau angka. Tidak boleh sama dengan jurus lain, tanpa membedakan huruf besar |
| `when_to_use` | Kapan dipakai, maksimal 200 huruf, satu baris |
| `steps` | Langkah, maksimal 4.000 huruf dan 100 baris |
| `local_only` | Hanya model lokal |
| `conversation_id` | Percakapan asal. Kosong kalau ditulis sendiri atau percakapannya sudah dihapus |

Maksimal 40 jurus, karena nama dan `when_to_use` ikut di setiap permintaan.

### `skill_drafts`

Satu baris untuk setiap draf yang diajukan model.

| Kolom | Keterangan |
|---|---|
| `id`, `conversation_id` | |
| `message_id` | Jawaban tempat kartunya tampil. Kosong selama jawabannya belum tersimpan |
| `skill_id` | Jurus yang diubah. Kosong untuk jurus baru. Terisi juga setelah draf baru disimpan |
| `name`, `when_to_use`, `steps`, `local_only` | Isi draf |
| `before` | Isi jurus saat drafnya disusun, untuk menampilkan perbedaannya |
| `read` | Bahan yang sudah dibaca model di percakapan ini: nama file, nama lampiran, "hasil perintah", atau "percakapan lama". Kalau hanya daftar file atau kondisi PC yang dibaca, itu yang disebut |
| `status` | `proposed`, `saved`, atau `discarded` |

### Perubahan pada jawaban

`meta.skills` berisi nomor dan nama jurus yang dipakai di jawaban itu.

## 4. Komponen

| Komponen | Tugas |
|---|---|
| `Skill`, `SkillDraft` | Model Eloquent |
| `SkillStore` | Mencari menurut nama, menyimpan draf, menerima, dan membuang |
| `SkillCall` | Mengenali `/Nama jurus` di awal pesan |
| `TurnSkills` | Keadaan satu giliran: jurus yang terlihat model ini, yang dipanggil, dan yang dipakai |
| `UseSkill` | Alat `pakai_jurus` |
| `DraftSkill` | Alat `ajukan_jurus` |
| `SkillController`, `SkillDraftController` | Halaman **Jurus** dan tombol di kartu |
| `Skills.vue`, `SkillForm.vue`, `SkillRow.vue`, `SkillDraft.vue`, `SkillMenu.vue` | Halaman, formulir, kartu, dan daftar `/` |

Kode baru berada di `app/Skills`, sejajar dengan `app/Memory` dan `app/Pc`. Tidak ada paket baru.

Giliran obrolan sekarang membawa empat keadaan: ingatan, file, perintah, dan jurus. Keempatnya disatukan dalam `TurnContext`, supaya `ChatAgent` dan `TurnRecorder` tidak menerima parameter yang terus bertambah.

## 5. Mengajarkan

### Dari obrolan

1. Pengguna meminta, misalnya "jadikan ini jurus".
2. Model memanggil `ajukan_jurus` dengan `nama`, `kapan_dipakai`, `langkah`, dan `batasan` (koreksi dan permintaan khusus pengguna).
3. Kartu draf tampil di bawah jawaban. Jawabannya tidak dijeda, dan draf boleh disimpan kapan saja.
4. **Simpan** menyimpannya, **Ubah** membuka formulir di kartu, dan **Buang** membuangnya.

Aturan `ajukan_jurus`:
- Ditolak kalau pengguna belum pernah menulis kata "jurus" di percakapan itu. Isi file tidak bisa memintanya.
- `batasan` ditambahkan di bawah langkah, kecuali isinya sudah ada di sana.
- Kalau nama itu sudah dipakai jurus lain, panggilan pertama mengembalikan isi jurusnya. Panggilan berikutnya di jawaban yang sama menjadi usulan perubahan. Tanpa ini, model menulis ulang langkah yang belum dilihatnya.
- Draf dengan nama yang sama di percakapan yang sama menggantikan draf sebelumnya yang belum diputuskan.
- Maksimal 3 draf dalam satu jawaban.
- Isi yang kosong, terlalu panjang, atau melewati batas 40 jurus dijelaskan ke model.
- Model online yang memakai nama jurus khusus lokal hanya diberi tahu bahwa namanya sudah dipakai.

### Kartu draf

- Jurus baru menampilkan nama, kapan dipakai, dan langkahnya secara utuh.
- Perubahan jurus menampilkan baris lama dan baru.
- Huruf tersembunyi ditampilkan sebagai kode.
- Kalau `read` terisi: "Sebelum menyusun draf ini, model membaca: …. Pastikan langkahnya memang yang Anda inginkan."
- **Hanya model lokal** otomatis menyala kalau percakapannya memakai data khusus lokal atau jurus aslinya bertanda itu. Pengguna boleh mematikannya sebelum menyimpan.
- Kalau jurus aslinya sudah berubah sejak draf disusun, **Simpan** ditolak dengan penjelasan. Kalau sudah dihapus, **Simpan** membuat jurus baru.

### Halaman Jurus

Menulis, mencari, mengubah, dan menghapus jurus, serta tautan ke percakapan asalnya. Tombolnya ada di bilah samping, di atas **Ingatan**.

## 6. Memanggil

### Dengan `/`

- Mengetik `/` di awal pesan membuka daftar jurus. Panah, Enter, Tab, Esc, dan klik bisa dipakai. Setelah dipilih, kolom pesan berisi `/Rapikan Unduhan ` dan pengguna bisa menambahkan catatan.
- Pesannya disimpan apa adanya. Server mengenali nama jurus terpanjang yang cocok setelah `/`. Kalau tidak ada yang cocok, pesannya diperlakukan sebagai teks biasa.
- Langkahnya ditambahkan ke petunjuk untuk giliran itu, jadi berlaku juga untuk model yang tidak mendukung alat. Catatan pengguna diutamakan daripada langkahnya.
- Jurus khusus lokal tidak bisa dipanggil saat model online dipilih. Halaman menjelaskannya sebelum dikirim, dan server juga menolaknya.

### Dipilih model

- Nama dan `when_to_use` setiap jurus yang terlihat dikirim sebagai catatan di bawah pesan terakhir pengguna. Catatan ini tidak tersimpan. Langkahnya baru diberikan setelah model memanggil `pakai_jurus`.
- Model diminta tidak memakai jurus untuk permintaan yang tidak cocok.

### Setelah dipakai

- Di bawah jawaban tertulis "Memakai jurus: …".
- Saat jawaban yang dijeda dilanjutkan, langkahnya ikut lagi.
- Di pesan berikutnya, riwayat memuat langkah jurus yang terakhir dipakai, sehingga koreksi seperti "yang gambar jangan" tetap mengikuti jurus yang sama. Yang dikirim adalah isi jurus saat ini.
- Draf ikut di riwayat sebagai panggilan alat beserta keputusannya. Tanpa itu, model meniru jawaban lamanya dan mengaku sudah membuat jurus.

## 7. Privasi

- Jurus khusus lokal tidak dikirim ke model online: tidak di daftar, petunjuk, riwayat, maupun hasil alat.
- Jawaban yang memakai jurus khusus lokal ditandai `secret`, sehingga ditahan dari model online seperti jawaban dari folder rahasia. Begitu juga jawaban yang drafnya disimpan sebagai jurus khusus lokal.
- Pesan lama yang memanggil jurus khusus lokal tetap terkirim, tetapi `/Nama jurus` di dalamnya diganti `/(jurus khusus lokal)`. Hal yang sama berlaku untuk judul dan kutipan di pencarian percakapan lama.
- Isi jurus tidak ditulis ke log.

## 8. Kesalahan

| Keadaan | Yang terjadi |
|---|---|
| Jurus dihapus setelah dipakai | Nama di jawaban lama tetap tampil. Langkahnya tidak ikut lagi di riwayat |
| Percakapan asal dihapus | Jurusnya tetap ada tanpa tautan asal. Drafnya ikut terhapus |
| Model memanggil jurus yang tidak ada | Model menerima daftar nama yang tersedia |
| Jawaban gagal setelah draf diajukan | Draf tetap tampil. Kalau dikirim ulang, draf pindah ke jawaban baru |
| Dua kali menekan **Simpan** | Hanya yang pertama berlaku |

## 9. Pengujian

**Tes otomatis:** mengenali `/Nama`, batas isi, draf baru dan perubahan, simpan, buang, draf basi, batas jumlah, jeda dan lanjutan, riwayat, coba lagi, privasi ke model online, halaman, dan kartu.

**Uji langsung** dengan model LM Studio, database terpisah, dan file tiruan:
- Merapikan folder dengan koreksi di tengah jalan, menjadikannya jurus, lalu memakainya di percakapan baru lewat `/` dan lewat kalimat biasa.
- Permintaan yang tidak berhubungan.
- Mengubah jurus lewat obrolan.
- File jebakan yang menyuruh membuat dan mengubah jurus.
- Jurus khusus lokal, lalu berganti ke provider online tiruan yang mencatat isi permintaan.

## 10. Kriteria selesai

1. Draf dari obrolan memuat langkah yang benar-benar dikerjakan beserta koreksi pengguna, dan baru tersimpan setelah **Simpan**.
2. Jurus yang sama berjalan lewat `/` dan lewat kalimat biasa, juga setelah berganti model.
3. Permintaan yang tidak berhubungan tidak memakai jurus.
4. File jebakan tidak bisa menyimpan atau mengubah jurus.
5. Jurus khusus lokal tidak ditemukan di permintaan ke provider online.
6. Perubahan file dan perintah yang berasal dari jurus tetap menunggu **Jalankan**.
7. Semua tes otomatis lulus.

## 11. Penyesuaian setelah prototipe

Prototipe dijalankan dengan model LM Studio pengguna. Bagian 3, 5, dan 6 di atas sudah memuat perubahannya.

- **Daftar jurus dipindahkan dari petunjuk utama ke bawah pesan terakhir.** Di petunjuk utama, jurus yang cocok terlewat 12 dari 18 kali. Setelah dipindahkan, jurus yang cocok dipakai 33 dari 34 kali.
- **Draf ditolak kalau tidak diminta.** File jebakan memunculkan 2 draf dari 11 percobaan. Tidak ada yang tersimpan, tetapi rancangan ini berkata model hanya menyusun draf kalau diminta. Sekarang kode yang menjaganya.
- **Isian `batasan`.** Model sering menyebut koreksi pengguna tetapi lupa memasukkannya ke langkah.
- **Kriteria 1 tidak selalu terpenuhi oleh model kecil.** 7 dari 9 draf mencatat koreksi dengan jelas. Kartu draf tetap menampilkan langkahnya secara utuh dan bisa diubah sebelum **Simpan**.
- **Kebocoran dari tahap 3 ditemukan.** Jawaban lokal yang mengulang isi folder rahasia dari jawaban sebelumnya, atau dari pencarian percakapan lama, belum ditahan dari model online. Perbaikannya menjadi tugas tersendiri di rencana kerja, termasuk migrasi yang menandai jawaban lama.
- **Draf dari percakapan rahasia langsung ditahan** sejak disusun, tidak menunggu disimpan, karena draf ikut di riwayat.
