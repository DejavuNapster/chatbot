<?php

namespace Tests\Feature;

use App\Browser\ActionRisk;
use App\Browser\PageElement;
use App\Desktop\AppWindow;
use App\Desktop\DesktopRisk;
use App\Desktop\PictureStore;
use App\Desktop\PictureUse;
use App\Desktop\WindowElement;
use App\Desktop\WindowPicture;
use App\Desktop\WindowState;
use App\Desktop\WindowView;
use App\Models\DesktopAction;
use App\Models\DesktopApp;
use App\Models\ProviderModel;
use App\Models\Setting;
use App\Pc\CommandStatus;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Ai\Models\ConversationMessage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\FakesAntigravity;
use Tests\Concerns\FakesClaude;
use Tests\Concerns\FakesDesktop;
use Tests\Concerns\RunsTurns;
use Tests\TestCase;

/**
 * Aplikasi yang isinya hanya bisa dibaca dari tangkapan jendelanya.
 */
class DesktopPictureTest extends TestCase
{
    use FakesAntigravity;
    use FakesClaude;
    use FakesDesktop;
    use RunsTurns;

    private const OPEN = ['buka_aplikasi', ['nama' => 'Catatan']];

    protected function setUp(): void
    {
        parent::setUp();

        // Nomornya mengikuti letaknya: 1 Hitung, 2 ikon, 3 Nama, 4 kotak, 5 Kata sandi, 6 kotak, 7 Simpan.
        $this->desktop->picture = $this->pictureOf(
            ['box', '', 120, 50, 150, 24], ['text', 'Nama', 20, 54, 40, 14], ['icon', '', 200, 10, 20, 20], ['text', 'Hitung', 20, 12, 40, 14],
            ['text', 'Kata sandi', 20, 94, 60, 14], ['box', '', 120, 90, 150, 24], ['text', 'Slmpan', 20, 150, 50, 14],
        );
    }

    public function test_isi_gambar_ditulis_per_baris_dengan_nomor(): void
    {
        $lines = WindowView::of(new WindowState($this->appWindow(), [], picture: $this->desktop->picture), $this->counter(), canSee: true)->lines;

        $this->assertStringContainsString('Dari tangkapan layar', $lines[0]);
        $this->assertStringContainsString('Nomor merah di gambar', $lines[0]);
        $this->assertSame([
            '[1 tulisan: Hitung] [2 ikon]',
            '[3 tulisan: Nama] [4 kotak kosong dekat "Nama"]',
            '[5 tulisan: Kata sandi] [6 kotak kosong dekat "Kata sandi"] (rahasia, hanya diisi pengguna)',
            '[7 tulisan: Slmpan]',
        ], array_slice($lines, 1));
    }

    public function test_model_tanpa_penglihatan_tidak_ditawari_ikon(): void
    {
        $view = WindowView::of(new WindowState($this->appWindow(), [], picture: $this->desktop->picture), $this->counter());

        $this->assertSame('[1 tulisan: Hitung]', $view->lines[2]);
        $this->assertArrayNotHasKey(2, $view->elements);
        $this->assertStringContainsString('Ada 1 ikon tanpa tulisan yang tidak bisa kamu lihat', $view->lines[1]);
    }

    public function test_yang_sudah_diterangkan_aplikasinya_tidak_diulang(): void
    {
        $elements = [
            $this->part('Button', 'Hitung', box: [15, 5, 60, 30]), $this->part('Pane', 'Isi jendela', box: [0, 0, 300, 200]), $this->part('Document', '', box: [0, 40, 400, 200], value: 'x'),
        ];

        $lines = WindowView::of(new WindowState($this->appWindow(), $elements, picture: $this->desktop->picture), $this->counter(), canSee: true)->lines;

        $this->assertNotContains('[1 tulisan: Hitung]', $lines);
        $this->assertSame(1, substr_count(implode("\n", $lines), 'Hitung'));
        $this->assertStringContainsString('tulisan: Nama]', implode("\n", $lines));
    }

    public function test_gambar_kosong_dan_pembaca_yang_belum_ada_dijelaskan(): void
    {
        $of = fn (WindowPicture $picture): string => implode("\n", WindowView::of(new WindowState($this->appWindow(), [], picture: $picture), $this->counter(), canSee: true)->lines);

        $this->assertStringContainsString('Tangkapan jendelanya kosong', $of(new WindowPicture('', [], isBlank: true)));
        $this->assertStringContainsString('belum punya pembaca tulisan', $of(new WindowPicture('', [['kind' => 'icon', 'text' => '', 'x' => 1, 'y' => 1, 'w' => 20, 'h' => 20, 'look' => 'AA==']], canRead: false)));
    }

    public function test_ikon_yang_berganti_gambar_mendapat_nomor_baru(): void
    {
        $numbers = [];
        $number = function (string $id) use (&$numbers): int {
            return $numbers[$id] ??= count($numbers) + 1;
        };
        $icon = fn (string $look, int $x = 40): int => (new WindowPicture('', [['kind' => 'icon', 'text' => '', 'x' => $x, 'y' => 40, 'w' => 20, 'h' => 20, 'look' => base64_encode($look)]]))->rows($number)[0][0]->number;

        $this->assertSame([1, 1, 2, 3], [$icon('putar'), $icon('putar', 41), $icon('jeda'), $icon('putar', 90)]);
    }

    #[DataProvider('clicks')]
    public function test_klik_dari_gambar_dinilai_walaupun_salah_baca(bool $asks, string $name, string $type = WindowPicture::TEXT, string $app = 'catatan.exe'): void
    {
        $element = new WindowElement(1, '1', $type, $name, spot: ['x' => 0, 'y' => 0, 'w' => 9, 'h' => 9]);

        $this->assertSame($asks, DesktopRisk::ofClick($app, $element) !== null, $name);
        $this->assertNotNull(DesktopRisk::ofFilling($app, $element));
    }

    /**
     * @return array<string, array{0: bool, 1: string, 2?: string, 3?: string}>
     */
    public static function clicks(): array
    {
        return [
            'tulisan biasa' => [false, 'Hitung'], 'menu' => [false, 'Beranda'], 'menu dua kata' => [false, 'Stok barang'], 'judul' => [false, 'Pesanan hari ini'], 'halaman' => [false, 'Halaman 2 dari 9'],
            'toko aplikasi' => [true, 'Kasir gratis', WindowPicture::TEXT, 'microsoft.windowsstore_8wekyb3d8bbwe'],
            'huruf mirip' => [true, 'Slmpan'], 'angka mirip' => [true, 'S1mpan'], 'huruf hilang' => [true, 'Hpus'], 'huruf lebih' => [true, 'Kiriim'], 'terpisah' => [true, 'Sim pan'], 'rn menjadi m' => [true, 'Konfirrnasi'],
            'beberapa tombol terbaca satu baris' => [true, 'Hitung total semua barang lalu Kirim laporan'],
            'ikon' => [true, '', WindowPicture::ICON], 'kotak' => [true, '', WindowPicture::BOX], 'Pengaturan Windows' => [true, 'Layar', WindowPicture::TEXT, 'systemsettings.exe'],
        ];
    }

    /** Pernah terjadi: aplikasi terpasang dari Microsoft Store karena tombolnya hanya bertulisan Get. */
    public function test_memasang_dari_toko_aplikasi_selalu_ditanyakan(): void
    {
        $asks = fn (string $app, string $type, string $name): bool => DesktopRisk::ofClick($app, new WindowElement(1, '1', $type, $name)) !== null;

        foreach (['microsoft.windowsstore_8wekyb3d8bbwe', 'WinStore.App.exe', 'steam.exe'] as $store) {
            $this->assertTrue($asks($store, 'Button', 'Get.'));
            $this->assertTrue($asks($store, 'Button', 'Open.'));
            $this->assertTrue($asks($store, 'ListItem', 'Kasir Digitaluxs. Free'));
        }

        foreach (['Get', 'Dapatkan', 'Get it now', 'Klaim', 'Redeem'] as $name) {
            $this->assertTrue($asks(self::NOTES, 'Button', $name), $name);
            $this->assertNotNull(ActionRisk::ofClick(new PageElement(1, 'https://contoh.id', 'Contoh', 'button', $name)), $name);
        }

        $this->assertFalse($asks(self::NOTES, 'Button', 'Tebal'));
    }

    public function test_model_tidak_menebak_aplikasi_lain_setelah_dua_kali_tidak_ditemukan(): void
    {
        $this->fakeSteps([[['buka_aplikasi', ['nama' => 'Toko Hilang']]], [['buka_aplikasi', ['nama' => 'Hilang']]], [self::OPEN], 'Apa nama aplikasinya?']);

        $this->send('Buka Toko Hilang');

        $this->assertDatabaseCount('desktop_actions', 0);
        $this->assertStringContainsString('tidak ditemukan di PC ini', $this->toolReplies()[1]);
        $this->assertStringContainsString('Sudah dua kali tidak ditemukan', $this->toolReplies()[2]);
    }

    public function test_model_lokal_menerima_gambar_bernomor_tanpa_menyimpannya(): void
    {
        $this->fakeSteps([[self::OPEN], [$this->useApp('klik', 1)], 'Hasilnya 53.']);
        $this->desktop->after['klik Hitung'] = $this->pictureOf(['text', 'Hasil 53', 20, 12, 60, 14]);

        $percakapan = $this->openAllowedApp();

        $this->assertSame(['buka Catatan', 'baca', 'klik Hitung'], $this->desktop->done);
        $this->assertSame([null, PictureUse::WhenNeeded, PictureUse::WhenNeeded], $this->desktop->pictureUses);
        $this->assertSame([base64_encode('textHitung20124014')], $this->desktop->looks);
        $this->assertStringContainsString('[1 tulisan: Hitung] [2 ikon]', $this->toolReplies()[0]);
        $this->assertStringContainsString('[8 tulisan: Hasil 53]', $this->toolReplies()[1]);

        $pictures = $this->picturesIn($this->sent()->last()['messages']);
        $this->assertCount(1, $pictures);
        $this->assertStringStartsWith('data:image/png;base64,', $pictures[0]);
        $this->assertStringNotContainsString('data:image', ConversationMessage::query()->where('conversation_id', $percakapan)->get()->toJson());

        $this->fakeSteps(['Ya.']);
        $this->send('Lalu?', ['conversation_id' => $percakapan]);
        $this->assertSame([], $this->picturesIn($this->sent()->last()['messages']));
    }

    public function test_gambar_tetap_di_tempat_jendelanya_dibaca(): void
    {
        $this->fakeSteps([[self::OPEN], [$this->useApp('ketik', 6, 'tebakan')], 'Isi sendiri, ya.']);

        $this->openAllowedApp();

        // Kalau gambarnya selalu menyusul di akhir, penolakan alat tertimbun dan model lokal terus mengulang.
        $messages = $this->sent()->last()['messages'];
        $this->assertCount(1, $this->picturesIn($messages));
        $this->assertCount(1, $this->picturesIn([$messages[array_key_last($messages) - 2]]));
        $this->assertStringContainsString('hanya boleh diisi pengguna', $messages[array_key_last($messages)]['content']);
    }

    public function test_nomor_dan_bingkai_digambar_di_tempatnya(): void
    {
        $this->fakeSteps([[self::OPEN], 'Baik.']);
        $this->openAllowedApp();

        $image = imagecreatefromstring((string) file_get_contents($this->picturesIn($this->sent()->last()['messages'])[0]));
        $isRed = fn (int $x, int $y): bool => (imagecolorat($image, $x, $y) & 0xFF0000) >> 16 > 200 && (imagecolorat($image, $x, $y) & 0xFF) < 60;

        $this->assertTrue($isRed(198, 15));
        $this->assertTrue($isRed(118, 60));
        $this->assertFalse($isRed(18, 15));
    }

    public function test_model_tanpa_penglihatan_hanya_menerima_teks(): void
    {
        $this->fakeSteps([[self::OPEN], [$this->useApp('klik', 2)], 'Baik.']);

        $this->openAllowedApp(ProviderModel::factory()->create(['supports_images' => false]));

        $this->assertSame([], $this->picturesIn($this->sent()->last()['messages']));
        $this->assertStringContainsString('Nomor 2 tidak ada di jendela ini', $this->toolReplies()[1]);
    }

    public function test_ikon_ditanyakan_dengan_potongan_gambarnya(): void
    {
        $this->fakeSteps([[self::OPEN], [$this->useApp('klik', 2)], 'Terhapus.']);
        $percakapan = $this->openAllowedApp();

        $action = DesktopAction::query()->latest('id')->first();
        $this->assertSame(['action', 'ikon nomor 2', CommandStatus::Pending], [$action->asks, $action->label, $action->status]);
        $this->assertStringContainsString('hanya mengenalinya dari gambar', $action->reason);
        $this->assertStringNotContainsString(base64_encode('icon200102020'), $action->toJson());
        $this->get("/c/{$percakapan}")->assertInertia(fn (Assert $page) => $page->where('messages.1.desktop_actions.1.has_picture', true));
        $picture = $this->get("/desktop-actions/{$action->id}/picture")->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertStringContainsString('no-store', $picture->headers->get('Cache-Control'));
        $this->assertSame([260, 90], array_slice(getimagesizefromstring($picture->getContent()), 0, 2));

        $this->approve($action)->assertNoContent();
        $this->resume($percakapan);

        $this->assertSame([base64_encode('icon200102020')], $this->desktop->looks);
        $this->get("/desktop-actions/{$action->id}/picture")->assertNotFound();
        $this->assertStringContainsString('Sudah diklik: "ikon nomor 2".', $this->toolReplies()[1]);
    }

    public function test_potongan_gambar_dihapus_kalau_ditolak_atau_ditinggalkan(): void
    {
        $this->fakeSteps([[self::OPEN], [$this->useApp('klik', 2)], [$this->useApp('klik', 7)], 'Baik.']);
        $percakapan = $this->openAllowedApp();
        $declined = DesktopAction::query()->latest('id')->first();

        $this->postJson("/desktop-actions/{$declined->id}/decline")->assertNoContent();
        $this->resume($percakapan);
        $left = DesktopAction::query()->latest('id')->first();
        $this->assertSame('Slmpan', $left->label);
        $this->assertNotNull(app(PictureStore::class)->cut($left));
        $this->send('Tidak jadi', ['conversation_id' => $percakapan]);

        $this->assertNull(app(PictureStore::class)->cut($declined));
        $this->assertNull(app(PictureStore::class)->cut($left));
    }

    public function test_tanpa_potongannya_tindakan_tidak_dikerjakan(): void
    {
        $this->fakeSteps([[self::OPEN], [$this->useApp('klik', 2)]]);
        $this->openAllowedApp();
        $action = DesktopAction::query()->latest('id')->first();
        app(PictureStore::class)->forget($action->id);

        $this->approve($action)->assertNoContent();

        $this->assertSame(CommandStatus::Failed, $action->refresh()->status);
        $this->assertNotContains('klik', array_map(fn (string $done): string => strtok($done, ' '), $this->desktop->done));
    }

    public function test_mengetik_selalu_ditanyakan_dan_kolom_sandi_ditolak(): void
    {
        $this->fakeSteps([[self::OPEN], [$this->useApp('ketik', 6, 'tebakan')], [$this->useApp('ketik', 4, 'Budi')], 'Terisi.']);
        $percakapan = $this->openAllowedApp();

        $this->assertStringContainsString('hanya boleh diisi pengguna', $this->toolReplies()[1]);
        $action = DesktopAction::query()->latest('id')->first();
        $this->assertSame(['action', 'kotak dekat Nama', 'Budi'], [$action->asks, $action->label, $action->text()]);
        $this->assertStringContainsString('bukan kolom kata sandi', $action->reason);

        $this->approve($action);
        $this->resume($percakapan);

        $this->assertContains('ketik Budi', $this->desktop->done);
        $this->assertStringContainsString('Aplikasi ini tidak memastikan hasilnya', $this->toolReplies()[2]);
    }

    public function test_gambar_bisa_diminta_untuk_aplikasi_yang_terbaca(): void
    {
        $this->desktop->elements = [$this->part('Button', 'Tebal')];
        $this->fakeSteps([[self::OPEN], [['baca_aplikasi', ['gambar' => true]]], [$this->useApp('klik', 1)], 'Baik.']);

        $this->openAllowedApp();

        $this->assertStringNotContainsString('tangkapan layar', $this->toolReplies()[0]);
        $this->assertStringContainsString('tulisan: Hitung]', $this->toolReplies()[1]);
        $this->assertSame([null, PictureUse::WhenNeeded, PictureUse::Always, PictureUse::Always], $this->desktop->pictureUses);
    }

    public function test_tangkapan_layar_bisa_dimatikan(): void
    {
        $this->put('/settings/desktop-pictures', ['enabled' => 'mungkin'])->assertSessionHasErrors('enabled');
        $this->put('/settings/desktop-pictures', ['enabled' => false])->assertRedirect();
        $this->assertFalse(Setting::usesPictures());
        $this->get('/settings/computer')->assertInertia(fn (Assert $page) => $page->where('desktop.pictures', false));
        $this->fakeSteps([[self::OPEN], [['baca_aplikasi', ['gambar' => true]]], 'Tidak bisa.']);

        $this->openAllowedApp();

        $this->assertSame([null, null, null], $this->desktop->pictureUses);
        $this->assertStringContainsString('tangkapan layar dimatikan pengguna', $this->toolReplies()[1]);
        $this->assertSame([], $this->picturesIn($this->sent()->last()['messages']));
    }

    public function test_claude_menerima_gambar_bersama_hasil_alat_dan_saat_dilanjutkan(): void
    {
        $this->fakeClaude(['giliran' => [[['Saya buka.', ['alat', ...self::OPEN]]], [[['alat', 'baca_aplikasi', []]], 'Itu ikon.']]]);
        $model = $this->claudeModel();
        $percakapan = $this->send('Buka catatanku', model: $model)[0]['conversation_id'];
        $this->approve();

        $this->resume($percakapan);

        $content = $this->claudeReceived('pesan')->last();
        $this->assertSame(1, collect($content)->where('type', 'image')->count());
        $this->assertStringContainsString('gambar jendela yang terakhir kamu baca', json_encode($content));
        $this->assertSame([['image/png', true]], $this->claudeReceived('gambarAlat')->map(fn (array $image): array => [$image['mimeType'], str_starts_with((string) base64_decode($image['data']), "\x89PNG")])->all());
    }

    public function test_gemini_menerima_gambar_bersama_hasil_alat(): void
    {
        $this->fakeAntigravity(['giliran' => [[['Saya baca.', ['alat', 'baca_aplikasi', []]], [['susulan' => true], 'Itu ikon.']]]]);
        $model = tap($this->geminiModel())->update(['supports_images' => true]);
        $this->fakeSteps([[self::OPEN], 'Terbuka.']);
        $percakapan = $this->openAllowedApp();
        DesktopApp::allow($percakapan, self::NOTES, 'Catatan', false);

        $this->send('Ikon apa itu?', ['conversation_id' => $percakapan], $model);

        // Gambar di hasil alat tidak sampai ke modelnya, jadi dikirim sebagai pesan susulan di sesi yang sama.
        $this->assertSame(['session/cancel'], $this->antigravityReceived('permintaan')->all());
        $this->assertSame([0, 1], $this->antigravityReceived('pesan')->map(fn (array $parts): int => collect($parts)->where('type', 'image')->count())->all());
        $this->assertSame('image/png', collect($this->antigravityReceived('pesan')->last())->firstWhere('type', 'image')['mimeType']);
        $this->assertSame('Saya baca.Itu ikon.', str_replace("\n", '', ConversationMessage::query()->latest('id')->where('role', 'assistant')->first()->content));
        $this->assertStringContainsString('[1 tulisan: Hitung] [2 ikon]', $this->antigravityReceived('hasilAlat')->sole());
    }

    private function openAllowedApp(?ProviderModel $model = null): string
    {
        $percakapan = $this->send('Buka catatanku', model: $model ?? ProviderModel::factory()->vision()->create())[0]['conversation_id'];
        $this->approve(DesktopAction::query()->sole())->assertNoContent();
        $this->resume($percakapan);

        return $percakapan;
    }

    private function approve(?DesktopAction $action = null): TestResponse
    {
        $action ??= DesktopAction::query()->sole();

        return $this->postJson("/desktop-actions/{$action->id}/run");
    }

    private function resume(string $percakapan): void
    {
        $this->events($this->postJson("/c/{$percakapan}/resume"));
    }

    /**
     * @return array{string, array<string, mixed>}
     */
    private function useApp(string $action, int $number, ?string $text = null): array
    {
        return ['pakai_aplikasi', array_filter(['aksi' => $action, 'nomor' => $number, 'teks' => $text])];
    }

    /**
     * @param  list<array<string, mixed>>  $messages
     * @return list<string>
     */
    private function picturesIn(array $messages): array
    {
        return collect($messages)->pluck('content')->filter(fn (mixed $content): bool => is_array($content))->flatMap(fn (array $parts): Collection => collect($parts)->pluck('image_url.url')->filter())->values()->all();
    }

    private function appWindow(): AppWindow
    {
        return new AppWindow(self::NOTES, 'Catatan', 77);
    }

    /**
     * @return Closure(string): int
     */
    private function counter(): Closure
    {
        $next = 0;

        return function () use (&$next): int {
            return ++$next;
        };
    }
}
