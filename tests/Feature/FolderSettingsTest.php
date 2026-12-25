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

    public function test_a_folder_can_be_registered_changed_and_removed(): void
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

    public function test_the_audience_has_no_default(): void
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
    public function test_unsuitable_folders_are_refused(array $details, string $field, string $message): void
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

    public function test_the_picker_lists_folders_but_not_files_or_protected_places(): void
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

    public function test_the_picker_starts_with_common_folders_and_drives(): void
    {
        $start = $this->getJson('/settings/folders/browse')->assertJsonPath('path', '')->assertJsonPath('parent', null);

        $this->assertContains('C:\\', $start->json('folders.*.path'));
        $this->assertContains('Downloads', $start->json('folders.*.name'));
        $this->getJson('/settings/folders/browse?path='.urlencode('C:\\'))->assertJsonPath('parent', '');
    }

    public function test_the_settings_page_shows_folders_and_marks_missing_ones(): void
    {
        $this->folder('Unduhan');
        Folder::factory()->localOnly()->create(['name' => 'Arsip', 'path' => 'Q:\tidak-ada']);

        $this->get('/settings')->assertInertia(fn (Assert $page) => $page
            ->where('folders.0.name', 'Arsip')->where('folders.0.exists', false)->where('folders.0.local_only', true)
            ->where('folders.1.name', 'Unduhan')->where('folders.1.exists', true)->where('folders.1.can_write', true)
            ->where('pcAccess', 'local'));
    }

    public function test_access_to_the_pc_condition_starts_local_and_can_be_changed(): void
    {
        $this->assertSame(PcAccess::Local, Setting::pcAccess());

        $this->put('/settings/pc-access', ['access' => 'all'])->assertSessionHasNoErrors();
        $this->assertSame(PcAccess::All, Setting::pcAccess());

        $this->put('/settings/pc-access', ['access' => 'semua'])->assertSessionHasErrors('access');
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function submit(array $details): TestResponse
    {
        return $this->post('/settings/folders', ['name' => 'Kerja', 'path' => $this->disk.'\Kerja', 'can_write' => false, 'local_only' => true, ...$details]);
    }
}
