<?php

namespace Tests\Feature;

use App\Models\Skill;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use ZipArchive;

class SkillImportTest extends TestCase
{
    private const SKILL = "---\nname: olah-pdf\ndescription: Dipakai saat pengguna meminta PDF diolah.\n---\n\n# Olah PDF\n\n1. Baca [panduan](references/panduan.md).\n";

    public function test_satu_berkas_skill_diperiksa_tanpa_disimpan(): void
    {
        $this->preview(UploadedFile::fake()->createWithContent('SKILL.md', "\u{FEFF}".str_replace("\n", "\r\n", self::SKILL)))
            ->assertOk()
            ->assertExactJson(['skills' => [[
                'name' => 'olah-pdf',
                'when_to_use' => 'Dipakai saat pengguna meminta PDF diolah.',
                'steps' => "# Olah PDF\n\n1. Baca [panduan](references/panduan.md).",
                'files' => [],
                'notes' => [],
            ]]]);

        $this->assertDatabaseEmpty('skills');
    }

    /**
     * @param  array{string, string, string}  $expected  nama, kapan dipakai, langkah
     */
    #[DataProvider('texts')]
    public function test_bentuk_tulisan_yang_dikenali(string $text, array $expected): void
    {
        $skill = $this->postJson('/skills/preview', ['text' => $text])->assertOk()->json('skills.0');

        $this->assertSame($expected, [$skill['name'], $skill['when_to_use'], $skill['steps']]);
    }

    /**
     * @return array<string, array{string, array{string, string, string}}>
     */
    public static function texts(): array
    {
        return [
            'penjelasan beberapa baris' => ["---\nname: rapat\ndescription: >\n  Ringkas rapat\n  jadi tiga poin.\n---\nIsi", ['rapat', 'Ringkas rapat jadi tiga poin.', 'Isi']],
            'titik dua tanpa tanda kutip' => ["---\nname: rapat\ndescription: Pakai untuk: rapat, notulen\n---\nIsi", ['rapat', 'Pakai untuk: rapat, notulen', 'Isi']],
            'garis pemisah di dalam isi' => ["---\nname: rapat\ndescription: Rapat\n---\nSatu\n\n---\n\nDua", ['rapat', 'Rapat', "Satu\n\n---\n\nDua"]],
            'tanpa bagian awal' => ["Pembuka.\n\n# Ringkas Rapat\n\n1. Baca.", ['Ringkas Rapat', '', "Pembuka.\n\n# Ringkas Rapat\n\n1. Baca."]],
            'tanpa bagian awal dan judul' => ['1. Baca.', ['', '', '1. Baca.']],
        ];
    }

    public function test_izin_yang_diminta_skill_diabaikan_dan_disebutkan(): void
    {
        $this->postJson('/skills/preview', ['text' => "---\nname: git\ndescription: Git\ncompatibility: Perlu git dan jq\nallowed-tools: Bash(git:*) Read\n---\nIsi"])
            ->assertJsonPath('skills.0.notes', [
                'Catatan dari pembuatnya: Perlu git dan jq',
                'Skill ini meminta izin alat (Bash(git:*) Read). Permintaan itu diabaikan: perubahan dan perintah tetap menunggu persetujuan Anda.',
            ]);
    }

    public function test_zip_berisi_beberapa_skill_beserta_berkasnya(): void
    {
        config(['chat.skills.max_file_length' => 50]);
        $response = $this->preview($this->zip([
            'kumpulan/README.md' => 'Bukan bagian dari skill mana pun',
            'kumpulan/olah-pdf/SKILL.md' => self::SKILL,
            'kumpulan/olah-pdf/references/panduan.md' => "Panduan\r\n",
            'kumpulan/olah-pdf/scripts/isi.py' => "print('halo')\n",
            'kumpulan/olah-pdf/assets/logo.png' => "\x89PNG\x00\x01",
            'kumpulan/olah-pdf/panjang.txt' => str_repeat('a', 51),
            'kumpulan/olah-pdf/.git/config' => 'x',
            '__MACOSX/kumpulan/olah-pdf/._SKILL.md' => 'x',
            'kumpulan/rapat/skill.md' => "Isi rapat\n",
        ]));

        $response->assertOk()->assertJsonCount(2, 'skills')
            ->assertJsonPath('skills.0.files', [
                ['path' => 'references/panduan.md', 'content' => "Panduan\n"],
                ['path' => 'scripts/isi.py', 'content' => "print('halo')\n"],
            ])
            ->assertJsonPath('skills.0.notes', ['Tidak ikut diimpor: assets/logo.png (bukan teks), panjang.txt (terlalu panjang).'])
            ->assertJsonPath('skills.1.name', 'rapat')
            ->assertJsonPath('skills.1.files', []);
    }

    public function test_zip_dengan_skill_di_akarnya_dan_berkas_yang_terlalu_banyak(): void
    {
        config(['chat.skills.max_files' => 1]);

        $this->preview($this->zip(['SKILL.md' => self::SKILL, 'a.md' => 'A', 'b.md' => 'B', '../luar.md' => 'C']))
            ->assertOk()
            ->assertJsonPath('skills.0.name', 'olah-pdf')
            ->assertJsonPath('skills.0.files', [['path' => 'a.md', 'content' => 'A']])
            ->assertJsonPath('skills.0.notes', ['Tidak ikut diimpor: b.md (lebih dari 1 berkas).']);
    }

    public function test_berkas_yang_tidak_bisa_dipakai_dijelaskan(): void
    {
        config(['chat.skills.max_import' => 1, 'chat.skills.max_unpacked_bytes' => 1000]);
        $cases = [
            'Berkas zip ini tidak bisa dibuka.' => UploadedFile::fake()->createWithContent('rusak.zip', "PK\x03\x04rusak"),
            'Tidak ada SKILL.md di dalam zip ini.' => $this->zip(['README.md' => 'x']),
            'Zip ini berisi 2 skill. Maksimal 1 sekali impor.' => $this->zip(['a/SKILL.md' => 'A', 'b/SKILL.md' => 'B']),
            'Isi zip ini terlalu besar.' => $this->zip(['SKILL.md' => 'A', 'bom.txt' => str_repeat('a', 2000)]),
            'Berkas ini bukan teks atau zip.' => UploadedFile::fake()->createWithContent('gambar.png', "\x89PNG\x00\x01"),
            'Berkas maksimal 5 MB.' => UploadedFile::fake()->create('besar.zip', 5121),
        ];

        foreach ($cases as $message => $file) {
            $this->preview($file)->assertUnprocessable()->assertJsonPath('message', $message);
        }

        $this->postJson('/skills/preview', ['text' => ' '])->assertUnprocessable()->assertJsonPath('message', 'Pilih berkas atau tempel isinya dulu.');
    }

    public function test_skill_disimpan_bersama_berkasnya_lalu_diganti(): void
    {
        $input = ['name' => 'olah-pdf', 'when_to_use' => 'Olah PDF', 'steps' => 'Baca.', 'files' => [['path' => 'scripts/isi.py', 'content' => "  print('<b>')\n"], ['path' => 'kosong.txt', 'content' => '']]];

        $this->post('/skills', $input)->assertSessionHasNoErrors();

        $skill = Skill::query()->sole();
        $this->assertSame([['scripts/isi.py', "  print('<b>')\n"], ['kosong.txt', '']], $skill->files->map(fn ($file) => [$file->path, $file->content])->all());
        $this->get('/skills')->assertInertia(fn (Assert $page) => $page
            ->where('skills.0.files', $skill->files->map(fn ($file) => ['id' => $file->id, 'path' => $file->path])->all()));
        $response = $this->get("/skills/{$skill->id}/files/{$skill->files[0]->id}")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame("  print('<b>')\n", $response->getContent());
        $this->assertStringStartsWith('text/plain', $response->headers->get('Content-Type'));
        $this->get('/skills/'.Skill::factory()->create()->id."/files/{$skill->files[0]->id}")->assertNotFound();

        // Mengubah tulisannya saja tidak menghapus berkasnya.
        $this->patch("/skills/{$skill->id}", ['name' => 'olah-pdf', 'when_to_use' => 'Olah PDF', 'steps' => 'Baca dua kali.'])->assertSessionHasNoErrors();
        $this->assertCount(2, $skill->refresh()->files);

        $this->patch("/skills/{$skill->id}", [...$input, 'files' => [['path' => 'baru.md', 'content' => 'Baru']]])->assertSessionHasNoErrors();
        $this->assertSame(['baru.md'], $skill->refresh()->files->pluck('path')->all());

        $this->delete("/skills/{$skill->id}");
        $this->assertDatabaseEmpty('skill_files');
    }

    public function test_berkas_yang_melewati_batas_tidak_tersimpan(): void
    {
        config(['chat.skills.max_files' => 1, 'chat.skills.max_file_length' => 5]);
        $input = ['name' => 'a', 'when_to_use' => 'b', 'steps' => 'c'];

        $this->post('/skills', [...$input, 'files' => [['path' => 'a', 'content' => 'x'], ['path' => 'b', 'content' => 'x']]])->assertSessionHasErrors('files');
        $this->post('/skills', [...$input, 'files' => [['path' => 'a', 'content' => '123456']]])->assertSessionHasErrors('files.0.content');

        $this->assertDatabaseEmpty('skills');
    }

    private function preview(UploadedFile $file): TestResponse
    {
        return $this->post('/skills/preview', ['file' => $file], ['Accept' => 'application/json']);
    }

    /**
     * @param  array<string, string>  $entries
     */
    private function zip(array $entries): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'skill');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);

        foreach ($entries as $name => $content) {
            $zip->addFromString($name, $content);
        }

        $zip->close();
        $content = (string) file_get_contents($path);
        unlink($path);

        return UploadedFile::fake()->createWithContent('kumpulan.zip', $content);
    }
}
