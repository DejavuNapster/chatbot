# Tahap 12: Tingkat Berpikir dan Isi Pikiran

Tanggal: 26 Desember 2026
Status: rancangan disetujui, prototipe selesai diuji dan menunggu persetujuan tampilannya

## 1. Tujuan

Pengguna bisa mengatur seberapa lama model lokal berpikir, dan melihat apa yang dipikirkan model sebelum menjawab.

### Di luar cakupan

- Batas token yang ditulis sendiri oleh pengguna.
- Mengubah tingkat effort Claude dan Gemini, yang sudah ditentukan penyedianya.
- Mencari di dalam isi pikiran, atau menyalinnya dengan tombol **Salin**.
- Paket baru dan kolom baru.

## 2. Tingkat berpikir model lokal

LM Studio hanya melaporkan `off` dan `on` untuk model seperti Qwen. Untuk model itu, aplikasi menawarkan lima tingkat:

| Pilihan | Batas berpikir setiap langkah |
|---|---|
| **Langsung jawab** | Tidak berpikir |
| **Rendah** | 512 token |
| **Sedang** | 2.048 token |
| **Tinggi** | 8.192 token |
| **Maks** | Tanpa batas |

- Bawaannya **Sedang**, sama dengan model lain. Pilihan terakhir setiap model tetap diingat browser.
- Pilihan lama **Berpikir**, di browser dan di percakapan lama, dianggap **Maks**.
- Model yang melaporkan tingkatnya sendiri, seperti `low`, `medium`, dan `high`, tetap memakai tingkat itu.
- Di samping judul **Effort** ada keterangan singkat untuk tingkat yang dipilih.

Batasnya dikirim sebagai `thinking_budget_tokens`. Hasil uji pada satu soal hitungan:

| Batas | Token berpikir | Waktu |
|---|---|---|
| 0 | 0 | 5 detik |
| 128 | 121, jawabannya salah | 7 detik |
| 256 | 246 dan 246 | 8 dan 9 detik |
| 1.024 | 982 dan 982 | 25 dan 26 detik |
| Tidak dikirim | 1.107 | 29 detik |

Lewat aplikasi, dengan soal yang lebih berat, **Rendah** berhenti di 495 token (11 detik) dan **Sedang** di 2.014 token (46 detik).

`reasoning_effort` dengan nilai `low`, `medium`, atau `high` tidak membatasi apa pun pada model ini. `thinking_budget_tokens` tidak ditemukan di dokumentasi LM Studio. Kalau versi mendatang mengabaikannya, model berpikir tanpa batas seperti sebelumnya.

## 3. Model lokal yang belum dimuat

Alamat `/v1/models` LM Studio bisa hanya menyebut model yang sedang dimuat. Karena itu keterangan model lain, termasuk pilihan berpikirnya, terhapus menjadi kosong.

- Keterangan model yang tidak disebut di sana diambil dari `/api/v1/models`.
- Model yang tidak disebut di mana pun mempertahankan keterangan lamanya.
- Satu migrasi menandai model lokal supaya keterangannya diambil ulang saat halaman obrolan dibuka.

## 4. Isi pikiran

Di atas jawaban ada satu baris yang bisa dibuka:

- **Sedang berpikir…** selama model berpikir. Kalau dibuka, isinya bertambah langsung.
- **Berpikir selama 12 detik** setelah selesai. Untuk satu menit atau lebih: **Berpikir selama 1 menit 5 detik**.
- **Proses berpikir** untuk jawaban lama yang lamanya tidak tercatat.

Aturannya:

- Awalnya tertutup. Yang dibuka saat model bekerja tetap terbuka setelah jawabannya selesai.
- Kalau modelnya berpikir tetapi tidak mengirim isinya, lamanya tetap ditulis dan barisnya tidak bisa dibuka.
- Lamanya adalah jumlah waktu berpikir di semua langkah, tanpa waktu memuat model dan menjalankan alat.
- Pikiran dari beberapa langkah dipisahkan satu baris kosong.
- Jawaban yang dihentikan atau gagal tetap menyimpan pikirannya, juga kalau belum ada teksnya.
- **Salin** hanya menyalin jawabannya.
- Isi pikiran tidak dikirim lagi sebagai riwayat ke model lain, tidak ikut diringkas, dan tidak ikut dicari.

| Penyedia | Isi pikiran |
|---|---|
| LM Studio dan OpenRouter | Lengkap, termasuk untuk jawaban lama |
| Claude langganan | Ringkasan yang ditulis Claude, lewat pengaturan resmi `showThinkingSummaries` |
| Gemini langganan | Tidak dikirim oleh Antigravity, jadi barisnya tidak ada |

## 5. Bagian kode

- `Effort::requestOptions(ProviderModel)` menerjemahkan tingkat ke isian permintaan. `Effort::On` tetap ada sebagai laporan LM Studio, bukan sebagai pilihan.
- `ProviderModel::choices()` memberi tingkat yang bisa dipilih.
- `ModelCatalog::describe()` melengkapi model yang tidak disebut `/v1/models`.
- `App\Chat\Thinking` mengumpulkan isi dan lamanya selama satu giliran, dan disimpan bersama `meta` jawabannya.
- Kejadian `thinking` membawa `delta`. Kejadian `thought` membawa `seconds` saat model selesai berpikir.
- `ThoughtBlock.vue` menampilkannya. Isinya melewati `toSafeHtml`, sama dengan jawaban.

## 6. Kriteria berhasil

1. Dengan model lokal, token berpikir di tingkat **Rendah** tidak melewati 512, dan jawabannya tetap utuh.
2. **Langsung jawab** tidak berpikir, dan **Maks** tidak dibatasi.
3. Model DeepSeek yang belum dimuat punya pilihan berpikir.
4. Isi pikiran bertambah langsung saat dibuka, dan tetap ada setelah halaman dimuat ulang.
5. Jawaban Claude menampilkan ringkasan pikirannya.
6. Jawaban lama yang menyimpan pikirannya bisa dibuka.
7. Isi pikiran tidak ada di permintaan ke model berikutnya.
8. Semua tes lama tetap lolos, dan tampilannya rapi di mode terang, mode gelap, dan lebar 390 piksel.
