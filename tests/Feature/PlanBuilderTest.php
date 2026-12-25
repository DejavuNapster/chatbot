<?php

namespace Tests\Feature;

use App\Files\InvalidPlan;
use App\Files\PlanBuilder;
use App\Files\PlanItemStatus;
use App\Files\TextChange;
use App\Files\TurnFiles;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\RunsTurns;
use Tests\Concerns\UsesFolders;
use Tests\TestCase;

class PlanBuilderTest extends TestCase
{
    use RunsTurns;
    use UsesFolders;

    public function test_tanda_bintang_diuraikan_menjadi_file_satu_per_satu(): void
    {
        $this->folder('Unduhan', ['a.pdf' => 'x', 'b 日本.PDF' => 'xy', 'c.txt' => 'x', 'Arsip.pdf/' => '', 'desktop.ini' => 'x']);

        $items = $this->arrange([['aksi' => 'pindah', 'dari' => 'Unduhan/*.pdf', 'ke' => 'Unduhan/PDF/']]);

        $this->assertSame(['Unduhan/a.pdf → Unduhan/PDF/a.pdf', 'Unduhan/b 日本.PDF → Unduhan/PDF/b 日本.PDF'], $this->lines($items));
        $this->assertSame([2, filemtime($this->disk.'\Unduhan\b 日本.PDF')], [$items[1]['size'], $items[1]['modified_at']]);
    }

    /**
     * @param  array<string, string>  $step
     * @param  list<string>  $expected
     */
    #[DataProvider('targets')]
    public function test_tujuan_dikenali_sebagai_folder_atau_nama_baru(array $step, array $expected): void
    {
        $this->folder('Unduhan', ['a.txt' => 'x', 'b.txt' => 'x', 'c.jpg' => 'x', 'README' => 'x', 'Arsip/lama.txt' => 'x', 'v1.0/' => '']);

        $this->assertSame($expected, $this->lines($this->arrange([['aksi' => 'pindah', ...$step]])));
    }

    /**
     * @return array<string, array{array<string, string>, list<string>}>
     */
    public static function targets(): array
    {
        return [
            'nama baru' => [['dari' => 'Unduhan/a.txt', 'ke' => 'Unduhan/baru.txt'], ['Unduhan/a.txt → Unduhan/baru.txt']],
            'nama tanpa ekstensi adalah folder' => [['dari' => 'Unduhan/a.txt', 'ke' => 'Unduhan/Teks'], ['Unduhan/a.txt → Unduhan/Teks/a.txt']],
            'folder yang sudah ada' => [['dari' => 'Unduhan/a.txt', 'ke' => 'Unduhan/v1.0'], ['Unduhan/a.txt → Unduhan/v1.0/a.txt']],
            'file tanpa ekstensi diganti namanya' => [['dari' => 'Unduhan/README', 'ke' => 'Unduhan/BACA'], ['Unduhan/README → Unduhan/BACA']],
            'folder diganti namanya' => [['dari' => 'Unduhan/Arsip', 'ke' => 'Unduhan/Arsip Lama'], ['Unduhan/Arsip → Unduhan/Arsip Lama']],
            'folder masuk ke folder lain' => [['dari' => 'Unduhan/Arsip', 'ke' => 'Unduhan/v1.0'], ['Unduhan/Arsip → Unduhan/v1.0/Arsip']],
            'tujuan mengulang pola asalnya' => [['dari' => 'Unduhan/*.txt', 'ke' => 'Unduhan/Teks/*.txt'], ['Unduhan/a.txt → Unduhan/Teks/a.txt', 'Unduhan/b.txt → Unduhan/Teks/b.txt']],
            'beberapa jenis sekaligus' => [['dari' => 'Unduhan/*.{txt,jpg}', 'ke' => 'Unduhan/Lain'], ['Unduhan/a.txt → Unduhan/Lain/a.txt', 'Unduhan/b.txt → Unduhan/Lain/b.txt', 'Unduhan/c.jpg → Unduhan/Lain/c.jpg']],
            'garis miring Windows' => [['dari' => 'Unduhan\a.txt', 'ke' => 'Unduhan\Teks\\'], ['Unduhan/a.txt → Unduhan/Teks/a.txt']],
            'hanya huruf besar' => [['dari' => 'Unduhan/a.txt', 'ke' => 'Unduhan/A.txt'], ['Unduhan/a.txt → Unduhan/A.txt']],
            'huruf besar pada folder' => [['dari' => 'Unduhan/Arsip', 'ke' => 'Unduhan/ARSIP'], ['Unduhan/Arsip → Unduhan/ARSIP']],
        ];
    }

    public function test_langkah_berikutnya_memperhitungkan_langkah_sebelumnya(): void
    {
        $this->folder('Unduhan', ['invoice.pdf' => 'x', 'b.pdf' => 'x', 'Arsip/tua.txt' => 'x', 'Arsip/sisa.txt' => 'abc']);

        $items = $this->arrange([
            ['aksi' => 'pindah', 'dari' => 'Unduhan/invoice*.pdf', 'ke' => 'Unduhan/Invoice/'],
            ['aksi' => 'pindah', 'dari' => 'Unduhan/*.pdf', 'ke' => 'Unduhan/PDF/'],
            ['aksi' => 'buat_folder', 'ke' => 'Unduhan/v2.0'],
            ['aksi' => 'pindah', 'dari' => 'Unduhan/Arsip/tua.txt', 'ke' => 'Unduhan/v2.0'],
            ['aksi' => 'hapus', 'dari' => 'Unduhan/Arsip'],
        ]);

        $this->assertSame([
            'Unduhan/invoice.pdf → Unduhan/Invoice/invoice.pdf',
            'Unduhan/b.pdf → Unduhan/PDF/b.pdf',
            ' → Unduhan/v2.0',
            'Unduhan/Arsip/tua.txt → Unduhan/v2.0/tua.txt',
            'Unduhan/Arsip → ',
        ], $this->lines($items));
        $this->assertSame([1, 3], [$items[4]['file_count'], $items[4]['size']]);
    }

    public function test_file_yang_bentrok_ditandai_tanpa_menggagalkan_yang_lain(): void
    {
        $this->folder('Unduhan', ['a.txt' => 'x', 'b.txt' => 'x', 'Lain/a.txt' => 'x', 'Teks/a.txt' => 'x']);

        $items = $this->arrange([
            ['aksi' => 'pindah', 'dari' => 'Unduhan/*.txt', 'ke' => 'Unduhan/Teks/'],
            ['aksi' => 'salin', 'dari' => 'Unduhan/Lain/a.txt', 'ke' => 'Unduhan/Teks/b.txt'],
        ]);

        $this->assertSame([PlanItemStatus::Blocked, PlanItemStatus::Pending, PlanItemStatus::Blocked], array_column($items, 'status'));
        $this->assertSame(['sudah ada file bernama sama di tujuan', null, 'ada file lain di rencana ini dengan nama tujuan yang sama'], array_column($items, 'note'));
        $this->assertRejected('Unduhan/a.txt: sudah ada file bernama sama di tujuan (Unduhan/Teks/a.txt)', [['aksi' => 'pindah', 'dari' => 'Unduhan/a.txt', 'ke' => 'Unduhan/Teks/']]);
    }

    public function test_keluar_dari_folder_khusus_lokal_diberi_keterangan(): void
    {
        $this->folder('Brankas', ['gaji.txt' => 'x'], ['local_only' => true]);
        $this->folder('Unduhan');

        $this->assertSame('keluar dari folder khusus model lokal', $this->arrange([['aksi' => 'salin', 'dari' => 'Brankas/gaji.txt', 'ke' => 'Unduhan/']])[0]['note']);
    }

    /**
     * @param  array<string, string>  $step
     */
    #[DataProvider('mistakes')]
    public function test_langkah_yang_salah_dijelaskan_kepada_model(array $step, string $expected): void
    {
        $this->folder('Unduhan', ['a.txt' => 'x', 'b.txt' => 'x', 'Arsip/x.txt' => 'x', 'proyek/.git/config' => 'x', 'Kunci/server.pem' => 'x']);
        $this->folder('Unduhan/Foto', [], ['name' => 'Foto']);
        $this->folder('Dokumen', ['c.txt' => 'x'], ['can_write' => false]);

        $this->assertRejected($expected, [$step]);
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function mistakes(): array
    {
        $move = fn (string $from, string $to): array => ['aksi' => 'pindah', 'dari' => $from, 'ke' => $to];

        return [
            'aksi tidak dikenal' => [['aksi' => 'zip', 'dari' => 'Unduhan/a.txt'], 'Aksi "zip" tidak dikenal.'],
            'file tidak ada' => [$move('Unduhan/z.txt', 'Unduhan/Teks/'), 'Unduhan/z.txt tidak ada.'],
            'tidak ada yang cocok' => [$move('Unduhan/*.zip', 'Unduhan/Zip/'), 'Tidak ada file yang cocok dengan "Unduhan/*.zip".'],
            'tujuan di luar folder' => [$move('Unduhan/a.txt', 'Keuangan/'), 'Contoh: Dokumen/Keuangan'],
            'tanpa tujuan' => [$move('Unduhan/a.txt', ''), 'belum punya tujuan'],
            'bintang di tengah' => [$move('Unduhan/*/a.txt', 'Unduhan/Teks/'), 'hanya bisa dipakai untuk nama file'],
            'bintang di tujuan' => [$move('Unduhan/*.txt', 'Unduhan/*.md'), 'tidak boleh memakai *'],
            'mengubah folder yang hanya dibaca' => [$move('Dokumen/c.txt', 'Unduhan/'), 'Folder Dokumen hanya boleh dibaca.'],
            'tujuan hanya dibaca' => [['aksi' => 'salin', 'dari' => 'Unduhan/a.txt', 'ke' => 'Dokumen/'], 'Folder Dokumen hanya boleh dibaca.'],
            'menyalin folder' => [['aksi' => 'salin', 'dari' => 'Unduhan/Arsip', 'ke' => 'Unduhan/Baru'], 'Folder Unduhan/Arsip tidak bisa disalin.'],
            'ke dalam dirinya sendiri' => [$move('Unduhan/Arsip', 'Unduhan/Arsip/Dalam/'), 'ke dalam dirinya sendiri'],
            'folder terdaftar' => [['aksi' => 'hapus', 'dari' => 'Unduhan'], 'adalah folder terdaftar'],
            'folder terdaftar di dalamnya' => [$move('Unduhan/Foto', 'Unduhan/Gambar'), 'adalah folder terdaftar'],
            'memuat folder terlindungi' => [['aksi' => 'hapus', 'dari' => 'Unduhan/proyek'], 'memuat file atau folder yang dilindungi'],
            'memuat file kunci' => [$move('Unduhan/Kunci', 'Unduhan/Baru'), 'memuat file atau folder yang dilindungi'],
            'menjadi skrip' => [$move('Unduhan/a.txt', 'Unduhan/a.bat'), 'tidak bisa diganti menjadi .bat'],
            'sudah di tempatnya' => [$move('Unduhan/*.txt', 'Unduhan/'), 'Tidak ada yang perlu diubah.'],
            'folder sudah ada' => [['aksi' => 'buat_folder', 'ke' => 'Unduhan/Arsip'], 'Tidak ada yang perlu diubah.'],
            'nama folder dipakai file' => [['aksi' => 'buat_folder', 'dari' => 'Unduhan/a.txt'], 'sudah ada file dengan nama itu'],
        ];
    }

    public function test_kesalahan_yang_banyak_diringkas(): void
    {
        $this->folder('Unduhan');
        $steps = array_map(fn (int $number): array => ['aksi' => 'hapus', 'dari' => "Unduhan/{$number}.txt"], range(1, 8));

        $message = $this->assertRejected('- dan 3 masalah lain', $steps);

        $this->assertStringContainsString('Unduhan/5.txt', $message);
        $this->assertStringNotContainsString('Unduhan/6.txt', $message);
    }

    public function test_file_yang_dipakai_dua_kali_ditolak(): void
    {
        $this->folder('Unduhan', ['Arsip/a.txt' => 'x']);

        $this->assertRejected('Unduhan/Arsip/a.txt sudah dipindahkan atau dihapus oleh langkah lain', [
            ['aksi' => 'hapus', 'dari' => 'Unduhan/Arsip'],
            ['aksi' => 'pindah', 'dari' => 'Unduhan/Arsip/a.txt', 'ke' => 'Unduhan/b.txt'],
        ]);
    }

    public function test_rencana_yang_terlalu_besar_ditolak(): void
    {
        config(['chat.files.max_plan_items' => 2]);
        $this->folder('Unduhan', ['a.txt' => 'x', 'b.txt' => 'x', 'c.txt' => 'x']);

        $this->assertRejected('lebih dari 2 file', [['aksi' => 'hapus', 'dari' => 'Unduhan/*']]);
    }

    public function test_menulis_file_menampilkan_baris_yang_berubah(): void
    {
        $this->folder('Catatan', ['a.md' => "satu\r\ndua\r\ntiga"]);

        [$new] = $this->text()->write('Catatan/baru/b.md', "halo\n", append: false);
        [$append] = $this->text()->write('Catatan/a.md', 'empat', append: true);
        [$edit] = $this->text()->replace('Catatan/a.md', "dua\n", "DUA\n");

        $this->assertSame(['Catatan/baru/b.md', null, "halo\n"], [$new['target'], $new['size'], $new['content']]);
        $this->assertSame(["satu\ndua\ntiga\nempat", 15], [$append['content'], $append['size']]);
        $this->assertSame("satu\nDUA\ntiga", $edit['content']);
        $this->assertSame([['same', 'satu'], ['remove', 'dua'], ['add', 'DUA'], ['same', 'tiga']], array_map(array_values(...), $edit['diff']));
    }

    public function test_menambah_baris_tidak_mengubah_akhir_file(): void
    {
        $this->folder('Catatan', ['a.md' => "satu\ndua\n"]);

        [$append] = $this->text()->write('Catatan/a.md', 'tiga', append: true);

        $this->assertSame("satu\ndua\ntiga\n", $append['content']);
        $this->assertSame([['add', 'tiga']], array_values(array_filter(array_map(array_values(...), $append['diff']), fn (array $line): bool => $line[0] !== 'same')));
    }

    public function test_perubahan_teks_yang_salah_dijelaskan_kepada_model(): void
    {
        $this->folder('Catatan', ['a.md' => 'dua dua', 'b.txt' => "a\0b", 'Sub/' => '']);
        $this->folder('Dokumen', attributes: ['can_write' => false]);

        foreach ([
            'teks_lama tidak ditemukan di Catatan/a.md' => fn () => $this->text()->replace('Catatan/a.md', 'tiga', 'x'),
            'teks_lama ditemukan 2 kali' => fn () => $this->text()->replace('Catatan/a.md', 'dua', 'x'),
            'File Catatan/z.md tidak ada.' => fn () => $this->text()->replace('Catatan/z.md', 'a', 'b'),
            'Isi Catatan/a.md sudah sama' => fn () => $this->text()->write('Catatan/a.md', 'dua dua', append: false),
            'Jenis file Catatan/a.ps1 tidak bisa ditulis.' => fn () => $this->text()->write('Catatan/a.ps1', 'x', append: false),
            'Jenis file Catatan/laporan.docx tidak bisa ditulis.' => fn () => $this->text()->write('Catatan/laporan.docx', 'x', append: false),
            'Catatan/Sub adalah folder.' => fn () => $this->text()->write('Catatan/Sub', 'x', append: false),
            'Isi file Catatan/b.txt bukan teks.' => fn () => $this->text()->write('Catatan/b.txt', 'x', append: true),
            'Folder Dokumen hanya boleh dibaca.' => fn () => $this->text()->write('Dokumen/a.md', 'x', append: false),
            'berada di luar folder' => fn () => $this->text()->write('Lain/a.md', 'x', append: false),
        ] as $expected => $attempt) {
            $this->assertInvalid($expected, $attempt);
        }
    }

    public function test_isi_dari_folder_khusus_lokal_diberi_keterangan(): void
    {
        $this->folder('Brankas', ['gaji.txt' => 'x'], ['local_only' => true]);
        $this->folder('Catatan');
        $turn = TurnFiles::for($this->pendingTurn());
        $turn->open('Brankas/gaji.txt');

        $this->assertStringContainsString('memuat data khusus model lokal', (new TextChange($turn))->write('Catatan/a.md', 'x', append: false)[0]['note']);
        $this->assertNull((new TextChange($turn))->write('Brankas/a.md', 'x', append: false)[0]['note']);
    }

    /**
     * @param  list<array<string, string>>  $steps
     * @return list<array<string, mixed>>
     */
    private function arrange(array $steps): array
    {
        return app(PlanBuilder::class, ['turn' => TurnFiles::for($this->pendingTurn())])->arrange($steps);
    }

    private function text(): TextChange
    {
        return new TextChange(TurnFiles::for($this->pendingTurn()));
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<string>
     */
    private function lines(array $items): array
    {
        return array_map(fn (array $item): string => "{$item['source']} → {$item['target']}", $items);
    }

    /**
     * @param  list<array<string, string>>  $steps
     */
    private function assertRejected(string $expected, array $steps): string
    {
        return $this->assertInvalid($expected, fn () => $this->arrange($steps));
    }

    private function assertInvalid(string $expected, Closure $attempt): string
    {
        try {
            $attempt();
        } catch (InvalidPlan $exception) {
            $this->assertStringContainsString($expected, $exception->getMessage());

            return $exception->getMessage();
        }

        $this->fail("Seharusnya ditolak: {$expected}");
    }
}
