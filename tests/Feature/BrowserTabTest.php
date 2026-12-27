<?php

namespace Tests\Feature;

use App\Browser\BrowserProblem;
use App\Browser\BrowserProgram;
use App\Browser\BrowserTab;
use App\Browser\PageElement;
use Closure;
use Illuminate\Filesystem\Filesystem;
use Tests\TestCase;

/**
 * Memakai Chrome atau Edge sungguhan tanpa jendela, dengan situs contoh di PC ini.
 */
class BrowserTabTest extends TestCase
{
    private static string $folder = '';

    private static string $site = '';

    /** @var resource|null */
    private static $server;

    private ?BrowserTab $tab = null;

    protected function setUp(): void
    {
        parent::setUp();

        self::$folder = self::$folder ?: sys_get_temp_dir().'\\chatbot-browser-'.bin2hex(random_bytes(6));
        config(['chat.browser' => [...config('chat.browser'), 'command' => null, 'folder' => self::$folder.'\\profil', 'arguments' => ['--headless=new']]]);

        if (! app(BrowserProgram::class)->isInstalled()) {
            $this->markTestSkipped('Chrome dan Edge tidak terpasang.');
        }

        self::$server ??= $this->serve();
        @unlink(self::$folder.'\\catatan.txt');
    }

    protected function tearDown(): void
    {
        $this->tab?->close();

        parent::tearDown();
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$server !== null) {
            proc_terminate(self::$server);
            proc_close(self::$server);
            self::$server = null;
            (new Filesystem)->deleteDirectory(self::$folder);
        }

        parent::tearDownAfterClass();
    }

    public function test_halaman_dibaca_sebagai_teks_bernomor_dengan_isi_utama_lebih_dulu(): void
    {
        $text = implode("\n", $this->open()->read()->lines);

        $this->assertStringStartsWith('# Barang', $text);
        $this->assertStringContainsString('Stok tersisa 5.', $text);
        $this->assertMatchesRegularExpression('~\[\d+ kolom: Nama = Budi\]~', $text);
        $this->assertMatchesRegularExpression('~\[\d+ pilihan: Kota = Jakarta; opsi: Jakarta, Pontianak\]~', $text);
        $this->assertMatchesRegularExpression('~\[\d+ kolom: Kata sandi = \(isi disembunyikan\)\]~', $text);
        $this->assertStringNotContainsString('sangat-rahasia', $text);
        $this->assertGreaterThan(strpos($text, 'Di luar isi utama'), strpos($text, 'tautan: Beranda'));
    }

    public function test_formulir_diisi_dikirim_dan_dijelaskan_untuk_kartunya(): void
    {
        $tab = $this->open();

        $tab->type($this->number('Nama'), 'Sari');
        $this->assertTrue($tab->choose($this->number('Kota'), 'pontianak'));
        $this->assertFalse($tab->choose($this->number('Kota'), 'Bulan'));
        $button = $this->find('Pesan sekarang');

        $this->assertSame(['submit', self::$site.'/pesan', false], [$button->kind, $button->target, $button->isSearch]);
        $this->assertSame([['name' => 'Nama', 'value' => 'Sari'], ['name' => 'Kota', 'value' => 'Pontianak'], ['name' => 'Kata sandi', 'value' => '(diisi, disembunyikan)']], $button->fields);
        $this->assertTrue($this->find('Kata sandi')->isPrivate);

        $tab->click($button->number);

        $this->assertStringContainsString('Terima kasih, Sari, kota Pontianak.', implode("\n", $tab->read()->lines));
    }

    public function test_kolom_pencarian_dikenali_dan_enter_mengirimnya(): void
    {
        $tab = $this->open();
        $field = $this->find('Cari barang');

        $this->assertTrue($field->isSearch);
        $tab->type($field->number, 'ssd 1 tb');
        $tab->pressEnter($field->number);

        $this->assertSame(self::$site.'/?q=ssd+1+tb', $tab->url());
        $this->assertSame(self::$site.'/', $tab->previousUrl());
        $tab->back();
        $this->assertSame(self::$site.'/', $tab->url());
    }

    public function test_pindah_ke_situs_lain_ditahan_sebelum_terkirim(): void
    {
        $tab = $this->open();

        $tab->click($this->number('Mitra'));

        $this->assertStringContainsString('localhost', (string) $tab->blocked());
        $this->assertSame(self::$site.'/', $tab->url());
        $this->assertStringNotContainsString('localhost', (string) file_get_contents(self::$folder.'\\catatan.txt'));
    }

    public function test_dialog_dibatalkan_kecuali_tindakannya_disetujui(): void
    {
        $tab = $this->open();

        $tab->click($this->number('Tanya'));
        $this->assertStringContainsString('Yakin?', (string) $tab->dialog());
        $this->assertContains('Dibatalkan', $tab->read()->lines);

        $tab->trust(fn (): bool => true);
        $tab->click($this->number('Tanya'));
        $this->assertContains('Diterima', $tab->read()->lines);
    }

    public function test_nomor_tetap_sama_dan_hanya_perubahan_yang_dilaporkan(): void
    {
        $tab = $this->open();
        $before = $tab->read();
        $number = $this->number('Muat');

        $tab->click($number);
        usleep(500_000);
        $changes = (string) $tab->read()->changesSince($before, 6_000);

        $this->assertSame($number, $this->number('Muat'));
        $this->assertStringContainsString('Muncul belakangan', $changes);
        $this->assertStringNotContainsString('Stok', $changes);
    }

    public function test_tab_baru_bisa_diikuti_dan_elemen_yang_hilang_dilaporkan(): void
    {
        $tab = $this->open();
        $number = $this->number('Nama');
        $tab->click($this->number('Buka jendela'));

        $this->assertSame(self::$site.'/kontak', $tab->opened()['url'] ?? null);
        $tab->closeTab($tab->opened()['id']);

        // Tautan ke tab baru dibuka di tab yang sama, supaya tujuannya tetap diperiksa sebelum terkirim.
        $tab->click($this->number('Kontak di tab baru'));
        $this->assertNull($tab->opened());
        $this->assertSame(self::$site.'/kontak', $tab->url());
        $this->expectException(BrowserProblem::class);
        $tab->click($number);
    }

    public function test_jendelanya_dipakai_lagi_dan_datanya_bisa_dihapus(): void
    {
        $program = app(BrowserProgram::class);
        $first = $this->open()->id;
        $this->tab->close();

        $this->assertTrue($program->hasTab('percakapan'));
        $this->assertSame($first, $this->connect()->id);
        $this->tab->close();
        $this->assertTrue($program->forget());

        $this->assertFalse($program->isOpen());
        $this->assertDirectoryDoesNotExist(self::$folder.'\\profil');
    }

    private function open(?Closure $mayOpen = null): BrowserTab
    {
        $this->connect($mayOpen)->open(self::$site.'/');

        return $this->tab;
    }

    private function connect(?Closure $mayOpen = null): BrowserTab
    {
        return $this->tab = app(BrowserProgram::class)->tab('percakapan', $mayOpen ?? fn (string $url): bool => str_starts_with($url, self::$site.'/'), fn (): bool => false);
    }

    private function number(string $label): int
    {
        preg_match('~\[(\d+) [^\]:]+: '.preg_quote($label, '~').'(?: =|\])~', implode("\n", $this->tab->read()->lines), $found);

        return (int) ($found[1] ?? $this->fail("Elemen {$label} tidak ada."));
    }

    private function find(string $label): PageElement
    {
        return $this->tab->find($this->number($label));
    }

    /**
     * @return resource
     */
    private function serve()
    {
        mkdir(self::$folder);
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $address = stream_socket_get_name($socket, false);
        fclose($socket);
        self::$site = "http://{$address}";

        $server = proc_open([PHP_BINARY, '-S', $address, base_path('tests/Fixtures/situs/index.php')], [['file', 'NUL', 'r'], ['file', 'NUL', 'w'], ['file', 'NUL', 'w']], $pipes, null, [...getenv(), 'CATATAN' => self::$folder.'\\catatan.txt']);

        for ($tries = 0; $tries < 50 && ! @fsockopen('127.0.0.1', (int) parse_url(self::$site, PHP_URL_PORT)); $tries++) {
            usleep(100_000);
        }

        return $server;
    }
}
