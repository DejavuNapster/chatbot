# Tahap 11: Edit, Salin, dan Hapus Pesan

Tanggal: 26 Desember 2026
Status: rancangan disetujui, prototipe selesai diuji dan menunggu persetujuan tampilannya

## 1. Tujuan

Di halaman obrolan, pengguna bisa menyalin pesan dan jawaban, mengubah pesannya lalu mengirimnya lagi, dan menghapus pesan beserta jawabannya.

### Di luar cakupan

- Menyimpan versi lama pesan yang diedit (`‹ 1/2 ›`).
- Mengubah atau menghapus jawaban saja.
- Menambah atau membuang lampiran saat mengedit.
- Mengembalikan pesan yang sudah dihapus.
- Paket baru dan perubahan tabel.

## 2. Tombol di bawah pesan

| Tombol | Ada di | Cara kerja |
|---|---|---|
| **Salin** | Pesan pengguna, dan jawaban yang punya teks | Menyalin teks aslinya. Untuk jawaban, itu berarti Markdown. Ikonnya menjadi centang selama dua detik |
| **Edit** | Pesan pengguna | Teksnya berubah menjadi kotak tulis di tempat yang sama |
| **Hapus** | Pesan pengguna | Meminta konfirmasi di tempat yang sama |

- Tombolnya muncul saat kursor atau fokus keyboard ada di pesan itu, dan selalu terlihat di layar sentuh.
- **Edit** dan **Hapus** tidak tampil selama ada jawaban, perintah, atau rencana file yang berjalan.
- Kalau browser menolak menyalin, aplikasi mengatakannya.

## 3. Edit

- Enter mengirim, Shift+Enter membuat baris baru, dan Esc membatalkan. Kalau ada peringatan, pengirimannya harus lewat tombol **Ya, kirim**, supaya Enter kedua tidak melewatinya.
- Lampirannya tetap ikut. Yang sudah tidak tersedia dilewati, seperti di **Coba lagi**.
- Yang menjawab adalah model dan effort yang sedang dipilih. Pemeriksaannya sama dengan pesan baru: model tersedia, effort didukung, gambar bisa dibaca, dan skill khusus lokal tidak dikirim ke model online.
- Pesan itu dan semua pesan sesudahnya dihapus, lalu teks barunya dikirim sebagai giliran biasa. Penghapusannya baru terjadi setelah semua pemeriksaan lolos.
- Aplikasi bertanya dulu kalau lebih dari satu jawaban akan hilang, atau kalau ada tombol **Urungkan** yang ikut hilang.
- Kalau pengirimannya ditolak, pesan lama tetap ada dan teks yang sudah diubah tidak hilang.
- Judul percakapan tidak berubah.

## 4. Hapus

- Yang dihapus adalah pesan itu dan jawabannya. Pesan lain tetap ada.
- Selalu ada konfirmasi, karena tidak bisa dikembalikan.
- Percakapan yang pesannya habis tetap ada dan bisa dilanjutkan.
- Urutan daftar percakapan tidak berubah.

## 5. Yang terjadi pada data lain

Berlaku untuk hapus, dan untuk semua pesan yang diganti saat mengedit.

| Data | Perlakuan |
|---|---|
| Lampiran | File dan catatannya dihapus, kecuali yang dibawa ke pesan yang diedit |
| Ringkasan yang memuat pesan itu | Dihapus, supaya isinya tidak tetap terkirim ke model. Ringkasan yang berakhir sebelum pesan itu tetap dipakai |
| Usulan file dan perintah yang belum dijalankan | Dihapus |
| Perubahan file dan perintah yang sudah dijalankan | Tetap tercatat di **Riwayat tindakan**. Filenya tidak dikembalikan, dan tidak bisa diurungkan lagi |
| Ingatan dan skill yang sudah disimpan | Tetap ada. Usulan yang belum disetujui dihapus |

Semua perubahan database dilakukan dalam satu transaksi.

## 6. Kode

- `MessageRemover` menghapus satu giliran, atau semua mulai dari sebuah pesan. Dipakai oleh hapus dan edit.
- `ConversationActivity` memuat pemeriksaan "masih bekerja" yang sekarang ada di `ConversationRemover`, supaya dipakai bersama.
- `ProposalStore::discard()` sekarang hanya menghapus usulan yang belum dijalankan. **Coba lagi** tidak terpengaruh, karena memang ditolak kalau sudah ada yang dijalankan.
- `POST /c/{conversation}/messages/{message}/edit` mengalirkan jawaban seperti pesan baru. `DELETE /c/{conversation}/messages/{message}` menghapus satu giliran. Keduanya hanya menerima pesan pengguna di percakapan itu.
- `CopyButton.vue` dan `MessageEditor.vue` untuk tampilannya, dan `lib/message.js` untuk isi peringatannya. Teks yang sedang diedit disimpan di `Chat.vue`, karena pesannya hilang dari layar selama dikirim.

## 7. Kesalahan

| Keadaan | Yang terjadi |
|---|---|
| Percakapan masih bekerja, misalnya di tab lain | Ditolak dengan penjelasan, dan tidak ada yang dihapus |
| Pesannya sudah tidak ada | Ditolak, dan halaman menyarankan untuk dimuat ulang |
| Model gagal menjawab pesan yang diedit | Tersimpan sebagai giliran gagal dengan **Coba lagi**, seperti pesan biasa |

## 8. Kriteria berhasil

1. Pesan dan jawaban tersalin persis seperti teks aslinya. Akhir baris mengikuti Windows.
2. Pesan yang diedit dijawab model yang sedang dipilih, dengan lampirannya, dan model tidak lagi menerima pesan yang diganti.
3. Menghapus pesan di tengah hanya menghilangkan pesan itu dan jawabannya, dan model tidak lagi menerima isinya, termasuk lewat ringkasan.
4. Aplikasi bertanya sebelum menghapus, dan sebelum edit yang menghilangkan lebih dari satu jawaban atau tombol **Urungkan**.
5. Kiriman yang ditolak tidak menghapus apa pun.
6. Perubahan file dan perintah yang sudah dijalankan tetap ada di **Riwayat tindakan**.
7. Bisa dipakai dengan keyboard, di layar 390 piksel, dan di mode gelap.
8. Semua tes lama tetap lolos.
