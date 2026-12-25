<?php

namespace Tests\Feature;

use App\Models\Folder;
use App\Models\Setting;
use App\Pc\PcAccess;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\UsesFolders;
use Tests\TestCase;

class FolderSettingsTest extends TestCase
{
    use UsesFolders;

    public function test_folder_didaftarkan_diubah_dan_dicabut_tanpa_menghapus_isinya(): void
    {
        mkdir($this->disk.'\Kerja');
        file_put_contents($this->disk.'\Kerja\a.txt', 'x');

        $this->submit(['path' => $this->disk.'/kerja/', 'name' => ' Kerja '])->assertSessionHasNoErrors();

        $folder = Folder::query()->sole();
        $this->assertSame(['Kerja', $this->disk.'\Kerja', false, true], [$folder->name, $folder->path, $folder->can_write, $folder->local_only]);

        $this->patch("/settings/folders/{$folder->id}", ['name' => 'Proyek', 'path' => $folder->path, 'can_write' => true, 'local_only' => false])->assertSessionHasNoErrors();
        $this->assertSame(['Proyek', true, false], [$folder->refresh()->name, $folder->can_write, $folder->local_only]);

        $this->delete("/settings/folders/{$folder->id}");
        $this->assertModelMissing($folder);
        $this->assertFileExists($this->disk.'\Kerja\a.txt');
    }

    public function test_siapa_yang_boleh_memakai_wajib_dipilih(): void
    {
        mkdir($this->disk.'\Kerja');

        $this->submit(['local_only' => null, 'can_write' => null])->assertSessionHasErrors([
            'local_only' => 'Pilih siapa yang boleh memakai folder ini.',
            'can_write' => 'Pilih apakah isinya boleh diubah.',
        ]);
    }

    /**
     * @param  array<string, mixed>  $details
     */
    #[DataProvider('foldersThatCannotBeRegistered')]
    public function test_folder_yang_tidak_cocok_ditolak(array $details, string $field, string $message): void
    {
        $this->folder('Unduhan');
        mkdir($this->disk.'\Kerja');

        $details = array_map(fn (mixed $value): mixed => is_string($value) ? str_replace(['{disk}', '{home}'], [$this->disk, getenv('USERPROFILE')], $value) : $value, $details);

        $this->submit($details)->assertSessionHasErrors([$field => $message]);
        $this->assertDatabaseCount('folders', 1);
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function foldersThatCannotBeRegistered(): array
    {
        return [
            'tidak ada' => [['path' => '{disk}\tidak-ada'], 'path', 'Folder ini tidak ditemukan.'],
            'sudah terdaftar' => [['path' => '{disk}\UNDUHAN'], 'path', 'Folder ini sudah terdaftar.'],
            'terlindungi' => [['path' => '{disk}\terlindungi'], 'path', 'Folder ini dilindungi dan tidak bisa didaftarkan.'],
            'drive Windows' => [['path' => 'C:\\'], 'path', 'Folder ini terlalu luas. Pilih folder yang lebih khusus di dalamnya.'],
            'folder utama pengguna' => [['path' => '{home}'], 'path', 'Folder ini terlalu luas. Pilih folder yang lebih khusus di dalamnya.'],
            'nama sama' => [['name' => 'unduhan'], 'name', 'Nama ini sudah dipakai folder lain.'],
            'nama dengan garis miring' => [['name' => 'Kerja/2025'], 'name', 'Nama tidak boleh memuat garis miring atau tanda khusus.'],
        ];
    }

    public function test_pemilih_hanya_menampilkan_folder_yang_boleh_didaftarkan(): void
    {
        $this->folder('Unduhan', ['b/' => '', 'A/' => '', 'file.txt' => 'x', '.git/' => '']);

        $this->getJson('/settings/folders/browse?path='.urlencode($this->disk.'\Unduhan'))->assertExactJson([
            'path' => $this->disk.'\Unduhan',
            'parent' => $this->disk,
            'folders' => [
                ['name' => 'A', 'path' => $this->disk.'\Unduhan\A'],
                ['name' => 'b', 'path' => $this->disk.'\Unduhan\b'],
            ],
        ]);

        $names = $this->getJson('/settings/folders/browse?path='.urlencode($this->disk))->json('folders.*.name');
        $this->assertSame(['Unduhan'], $names);
    }

    public function test_pemilih_diawali_folder_umum_dan_semua_drive(): void
    {
        $start = $this->getJson('/settings/folders/browse')->assertJsonPath('path', '')->assertJsonPath('parent', null);

        $this->assertContains('C:\\', $start->json('folders.*.path'));
        $this->assertContains('Downloads', $start->json('folders.*.name'));
        $this->getJson('/settings/folders/browse?path='.urlencode('C:\\'))->assertJsonPath('parent', '');
    }

    public function test_pengaturan_menandai_folder_yang_hilang(): void
    {
        $this->folder('Unduhan');
        Folder::factory()->localOnly()->create(['name' => 'Arsip', 'path' => 'Q:\tidak-ada']);

        $this->get('/settings/computer')->assertInertia(fn (Assert $page) => $page
            ->where('folders.0.name', 'Arsip')->where('folders.0.exists', false)->where('folders.0.local_only', true)
            ->where('folders.1.name', 'Unduhan')->where('folders.1.exists', true)->where('folders.1.can_write', true)
            ->where('pcAccess', 'local'));
    }

    public function test_kondisi_pc_awalnya_hanya_untuk_model_lokal(): void
    {
        $this->assertSame(PcAccess::Local, Setting::pcAccess());

        $this->put('/settings/pc-access', ['access' => 'all'])->assertSessionHasNoErrors();
        $this->assertSame(PcAccess::All, Setting::pcAccess());

        $this->put('/settings/pc-access', ['access' => 'semua'])->assertSessionHasErrors('access');
    }

    public function test_perintah_powershell_mati_sampai_dinyalakan_pengguna(): void
    {
        $this->assertSame(PcAccess::Off, Setting::commandAccess());

        $this->put('/settings/command-access', ['access' => 'local'])->assertSessionHasNoErrors();
        $this->assertSame([PcAccess::Local, PcAccess::Local], [Setting::commandAccess(), Setting::pcAccess()]);
        $this->get('/settings/computer')->assertInertia(fn (Assert $page) => $page->where('commandAccess', 'local'));

        $this->put('/settings/command-access', ['access' => 'semua'])->assertSessionHasErrors('access');
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function submit(array $details): TestResponse
    {
        return $this->post('/settings/folders', ['name' => 'Kerja', 'path' => $this->disk.'\Kerja', 'can_write' => false, 'local_only' => true, ...$details]);
    }
}
