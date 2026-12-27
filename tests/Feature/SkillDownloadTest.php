<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SkillDownloadTest extends TestCase
{
    private const SKILL = "---\nname: pdf\ndescription: Dipakai untuk PDF.\n---\n1. Baca [panduan](FORMS.md).";

    public function test_folder_skill_diambil_beserta_berkasnya_tanpa_disimpan(): void
    {
        $this->fakeRepository([
            'README.md' => 'Bukan bagian skill',
            'skills/pdf/SKILL.md' => self::SKILL,
            'skills/pdf/FORMS.md' => 'Isi panduan',
            'skills/pdf/scripts/isi formulir.py' => 'print(1)',
            'skills/pdf/logo.png' => "\x89PNG\0",
            'skills/xlsx/SKILL.md' => 'Lain',
        ]);

        $this->download('https://github.com/contoh/skills/tree/main/skills/pdf')->assertOk()->assertExactJson(['skills' => [[
            'name' => 'pdf', 'when_to_use' => 'Dipakai untuk PDF.', 'steps' => '1. Baca [panduan](FORMS.md).',
            'files' => [['path' => 'FORMS.md', 'content' => 'Isi panduan'], ['path' => 'scripts/isi formulir.py', 'content' => 'print(1)']],
            'notes' => ['Tidak ikut diimpor: logo.png (bukan teks).'],
        ]], 'choices' => []]);

        $this->assertDatabaseEmpty('skills');
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'README') || str_contains($request->url(), 'xlsx'));
    }

    #[DataProvider('links')]
    public function test_bentuk_tautan_yang_diterima(string $url, string $ref): void
    {
        $this->fakeRepository(['skills/pdf/SKILL.md' => self::SKILL]);

        $this->download($url)->assertOk()->assertJsonPath('skills.0.name', 'pdf');

        Http::assertSent(fn (Request $request): bool => $request->url() === "https://api.github.com/repos/contoh/skills/git/trees/{$ref}?recursive=1");
        Http::assertSent(fn (Request $request): bool => $request->url() === "https://raw.githubusercontent.com/contoh/skills/{$ref}/skills/pdf/SKILL.md");
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function links(): array
    {
        return [
            'repo' => ['https://github.com/contoh/skills', 'HEAD'],
            'repo dengan .git' => ['https://github.com/contoh/skills.git', 'HEAD'],
            'cabang' => ['https://github.com/contoh/skills/tree/main', 'main'],
            'folder dengan garis miring di akhir' => ['https://www.github.com/contoh/skills/tree/v1.2/skills/pdf/?tab=readme#isi', 'v1.2'],
            'berkas' => ['https://github.com/contoh/skills/blob/main/skills/pdf/SKILL.md', 'main'],
            'berkas mentah' => ['https://raw.githubusercontent.com/contoh/skills/main/skills/pdf/SKILL.md', 'main'],
            'berkas mentah bentuk panjang' => ['https://raw.githubusercontent.com/contoh/skills/refs/heads/main/skills/pdf/SKILL.md', 'main'],
        ];
    }

    #[DataProvider('foreignLinks')]
    public function test_alamat_lain_ditolak_tanpa_dihubungi(string $url): void
    {
        Http::fake();

        $this->download($url)->assertJsonValidationErrors(['url' => 'Tautannya harus menuju repo, folder, atau SKILL.md di GitHub.']);

        Http::assertNothingSent();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function foreignLinks(): array
    {
        return [
            'situs lain' => ['https://contoh.com/contoh/skills'],
            'nama yang mirip' => ['https://github.com.contoh.com/contoh/skills'],
            'nama pengguna di alamat' => ['https://github.com@127.0.0.1/contoh/skills'],
            'tanpa enkripsi' => ['http://github.com/contoh/skills'],
            'naik folder' => ['https://github.com/contoh/..'],
            'halaman lain' => ['https://github.com/contoh/skills/issues/1'],
            'berkas lain' => ['https://github.com/contoh/skills/blob/main/README.md'],
            'halaman pengguna' => ['https://github.com/contoh'],
        ];
    }

    public function test_beberapa_skill_ditawarkan_untuk_dipilih(): void
    {
        $this->fakeRepository(['skills/pdf/SKILL.md' => self::SKILL, 'skills/tabel é/SKILL.md' => 'Lain', 'SKILL-lama.md' => '']);

        $this->download('https://github.com/contoh/skills')->assertOk()->assertExactJson(['skills' => [], 'choices' => [
            ['name' => 'pdf', 'url' => 'https://github.com/contoh/skills/tree/HEAD/skills/pdf'],
            ['name' => 'tabel é', 'url' => 'https://github.com/contoh/skills/tree/HEAD/skills/tabel%20%C3%A9'],
        ]]);
        Http::assertSentCount(1);
    }

    public function test_alamat_pilihan_bisa_diambil_lagi(): void
    {
        $this->fakeRepository(['skills/pdf/SKILL.md' => self::SKILL, 'skills/tabel é/SKILL.md' => "---\nname: tabel\ndescription: T\n---\nIsi"]);

        $this->download('https://github.com/contoh/skills/tree/HEAD/skills/tabel%20%C3%A9')->assertOk()->assertJsonPath('skills.0.name', 'tabel');
    }

    public function test_tautan_simbolis_submodul_dan_berkas_tersembunyi_dilewati(): void
    {
        $this->fakeRepository(['pdf/SKILL.md' => self::SKILL, 'pdf/.env' => 'RAHASIA=1'], [
            ['path' => 'pdf/tautan.md', 'mode' => '120000', 'type' => 'blob', 'size' => 10],
            ['path' => 'pdf/lain', 'mode' => '160000', 'type' => 'commit'],
        ]);

        $this->download('https://github.com/contoh/skills')->assertOk()->assertJsonPath('skills.0.files', []);
        Http::assertSentCount(2);
    }

    public function test_berkas_yang_terlalu_besar_atau_terlalu_banyak_tidak_diunduh(): void
    {
        config(['chat.skills.max_files' => 1, 'chat.skills.max_file_length' => 100]);
        $this->fakeRepository(['pdf/SKILL.md' => self::SKILL, 'pdf/besar.md' => str_repeat('a', 5000), 'pdf/satu.md' => '1', 'pdf/tiga.md' => '3', 'pdf/zz.md' => '4']);

        $this->download('https://github.com/contoh/skills')->assertOk()
            ->assertJsonPath('skills.0.files', [['path' => 'satu.md', 'content' => '1']])
            ->assertJsonPath('skills.0.notes', ['Tidak ikut diimpor: besar.md (terlalu panjang), tiga.md (lebih dari 1 berkas), zz.md (lebih dari 1 berkas).']);
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'besar.md') || str_contains($request->url(), 'zz.md'));
    }

    #[DataProvider('failures')]
    public function test_kegagalan_github_dijelaskan(int $status, string $message): void
    {
        Http::fake(['api.github.com/*' => Http::response(['message' => 'x'], $status, ['Location' => 'http://127.0.0.1/rahasia'])]);

        $this->download('https://github.com/contoh/skills')->assertJsonValidationErrors(['url' => $message]);

        Http::assertSentCount(1);
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function failures(): array
    {
        return [
            'tidak ada atau privat' => [404, 'Repo atau cabang ini tidak ditemukan, atau bersifat privat.'],
            'pindah' => [301, 'Repo atau cabang ini tidak ditemukan, atau bersifat privat.'],
            'jatah habis' => [403, 'GitHub sedang membatasi permintaan.'],
            'terlalu sering' => [429, 'GitHub sedang membatasi permintaan.'],
            'gangguan' => [500, 'GitHub sedang bermasalah.'],
        ];
    }

    public function test_tanpa_internet_dijelaskan(): void
    {
        Http::fake(['api.github.com/*' => Http::failedConnection()]);

        $this->download('https://github.com/contoh/skills')->assertJsonValidationErrors(['url' => 'GitHub tidak bisa dihubungi.']);
    }

    public function test_berkas_yang_gagal_diunduh_membatalkan_semuanya(): void
    {
        Http::fake([
            'api.github.com/*' => Http::response(['tree' => [['path' => 'SKILL.md', 'mode' => '100644', 'type' => 'blob', 'size' => 5]], 'truncated' => false]),
            'raw.githubusercontent.com/*' => Http::response('', 500),
        ]);

        $this->download('https://github.com/contoh/skills')->assertJsonValidationErrors(['url' => 'Sebagian berkasnya gagal diunduh.']);
    }

    public function test_repo_tanpa_skill_dan_repo_yang_terlalu_besar_dijelaskan(): void
    {
        $this->fakeRepository(['README.md' => 'Halo']);
        $this->download('https://github.com/contoh/skills')->assertJsonValidationErrors(['url' => 'Tidak ada SKILL.md di tautan ini.']);

        Http::swap(new Factory);
        Http::fake(['api.github.com/*' => Http::response(['tree' => [], 'truncated' => true])]);
        $this->download('https://github.com/contoh/skills')->assertJsonValidationErrors(['url' => 'Repo ini terlalu besar.']);
    }

    private function download(string $url): TestResponse
    {
        return $this->postJson('/skills/download', ['url' => $url]);
    }

    /**
     * @param  array<string, string>  $files
     * @param  list<array<string, mixed>>  $extra  isi lain di daftar repo
     */
    private function fakeRepository(array $files, array $extra = []): void
    {
        ksort($files);
        $tree = array_map(fn (string $path, string $content): array => ['path' => $path, 'mode' => '100644', 'type' => 'blob', 'size' => strlen($content)], array_keys($files), $files);

        Http::fake([
            'api.github.com/repos/contoh/skills/git/trees/*' => Http::response(['tree' => [...$tree, ...$extra], 'truncated' => false]),
            'raw.githubusercontent.com/contoh/skills/*' => function (Request $request) use ($files) {
                $path = implode('/', array_slice(explode('/', rawurldecode((string) parse_url($request->url(), PHP_URL_PATH))), 4));

                return isset($files[$path]) ? Http::response($files[$path]) : Http::response('', 404);
            },
        ]);
    }
}
