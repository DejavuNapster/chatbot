<?php

namespace Tests\Feature;

use App\Models\Upload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use ZipArchive;

class UploadTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(Upload::DISK);
    }

    public function test_gambar_disimpan_dan_bisa_dibuka_kembali(): void
    {
        $response = $this->upload(UploadedFile::fake()->image('Foto Panel.png'))->assertCreated()
            ->assertJsonPath('name', 'Foto Panel.png')
            ->assertJsonPath('kind', 'image');

        $this->get($response->json('url'))->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_teks_dibaca_dari_txt_md_dan_csv(): void
    {
        $this->assertSame('Halo dunia', $this->textOf('catatan.txt', 'Halo dunia'));
        $this->assertSame('# Judul', $this->textOf('catatan.md', "\xEF\xBB\xBF# Judul"));
        $this->assertSame("nama;nilai\nTrafo;é", $this->textOf('data.csv', "nama;nilai\nTrafo;\xE9"));
        $this->assertSame('Halo', $this->textOf('unicode.txt', "\xFF\xFE".mb_convert_encoding('Halo', 'UTF-16LE')));
    }

    public function test_teks_dibaca_dari_docx_termasuk_tabel(): void
    {
        $xml = '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
            .'<w:p><w:r><w:t>Laporan </w:t></w:r><w:r><w:t>Gardu</w:t></w:r></w:p>'
            .'<w:tbl><w:tr><w:tc><w:p><w:r><w:t>Alat</w:t></w:r></w:p></w:tc><w:tc><w:p><w:r><w:t>Status</w:t></w:r></w:p></w:tc></w:tr></w:tbl>'
            .'</w:body></w:document>';

        $this->assertSame("Laporan Gardu\nAlat\tStatus", $this->textOf('laporan.docx', $this->zip(['word/document.xml' => $xml])));
    }

    public function test_teks_dibaca_dari_xlsx(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Inspeksi');
        $writer->addRow(Row::fromValues(['Trafo', 12.5, true]));
        $writer->close();

        $this->assertSame("## Lembar: Inspeksi\nTrafo\t12.5\tTRUE", $this->textOf('data.xlsx', file_get_contents($path)));
    }

    public function test_teks_dibaca_dari_pdf(): void
    {
        $this->assertSame('Halo dari PDF', $this->textOf('laporan.pdf', $this->pdf('Halo dari PDF')));
    }

    public function test_pdf_tanpa_teks_ditolak_dengan_saran(): void
    {
        $this->upload(UploadedFile::fake()->createWithContent('scan.pdf', $this->pdf('')))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'PDF ini tidak berisi teks, kemungkinan hasil scan. Unggah sebagai gambar (JPG atau PNG) supaya bisa dibaca.');

        $this->assertDatabaseEmpty('uploads');
    }

    public function test_teks_panjang_dipotong_dan_ditandai(): void
    {
        config(['chat.uploads.max_document_characters' => 10]);

        $this->upload(UploadedFile::fake()->createWithContent('panjang.txt', 'abcdefghijKLMN'))->assertJsonPath('is_truncated', true);

        $this->assertSame('abcdefghij', Upload::query()->sole()->extracted_text);
    }

    #[DataProvider('fileYangDitolak')]
    public function test_file_yang_tidak_sesuai_ditolak(string $name, string $content): void
    {
        $this->upload(UploadedFile::fake()->createWithContent($name, $content))->assertJsonValidationErrors('file');

        $this->assertDatabaseEmpty('uploads');
    }

    public static function fileYangDitolak(): array
    {
        return [
            'jenis tidak didukung' => ['program.exe', 'MZ'],
            'gambar palsu' => ['foto.png', 'bukan gambar'],
            'pdf palsu' => ['laporan.pdf', 'bukan pdf'],
            'docx palsu' => ['laporan.docx', 'bukan zip'],
            'xlsx rusak' => ['data.xlsx', "PK\x03\x04rusak"],
            'biner berkedok teks' => ['catatan.txt', "abc\0def"],
            'kosong' => ['kosong.txt', '   '],
        ];
    }

    public function test_file_lebih_dari_25_mb_ditolak(): void
    {
        $this->upload(UploadedFile::fake()->create('besar.txt', 25 * 1024 + 1))
            ->assertJsonPath('message', 'Ukuran file melebihi 25 MB.');
    }

    public function test_file_yang_tidak_pernah_dikirim_dihapus_setelah_24_jam(): void
    {
        $lama = Upload::factory()->create(['created_at' => now()->subHours(25)]);
        $terkirim = Upload::factory()->create(['created_at' => now()->subHours(25), 'conversation_id' => 'abc']);
        $baru = Upload::factory()->create(['created_at' => now()->subHours(23)]);
        Storage::disk(Upload::DISK)->put($lama->path, 'isi');

        $this->upload(UploadedFile::fake()->createWithContent('pemicu.txt', 'halo'))->assertCreated();

        $this->assertModelMissing($lama);
        $this->assertModelExists($terkirim);
        $this->assertModelExists($baru);
        Storage::disk(Upload::DISK)->assertMissing($lama->path);
    }

    private function upload(UploadedFile $file)
    {
        return $this->postJson('/uploads', ['file' => $file]);
    }

    private function textOf(string $name, string $content): string
    {
        $id = $this->upload(UploadedFile::fake()->createWithContent($name, $content))->assertCreated()->json('id');

        return Upload::query()->findOrFail($id)->extracted_text;
    }

    /**
     * @param  array<string, string>  $files
     */
    private function zip(array $files): string
    {
        $path = tempnam(sys_get_temp_dir(), 'zip');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);

        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }

        $zip->close();

        return file_get_contents($path);
    }

    private function pdf(string $text): string
    {
        $stream = $text === '' ? '' : "BT /F1 12 Tf 72 720 Td ({$text}) Tj ET";
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [];

        foreach ($objects as $index => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($index + 1)." 0 obj\n{$object}\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= "xref\n0 6\n0000000000 65535 f \n";

        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";
    }
}
