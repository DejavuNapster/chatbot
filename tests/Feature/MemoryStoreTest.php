<?php

namespace Tests\Feature;

use App\Memory\MemoryAction;
use App\Memory\MemoryChangeStatus;
use App\Memory\MemoryStore;
use App\Models\Memory;
use App\Models\MemoryChange;
use Tests\TestCase;

class MemoryStoreTest extends TestCase
{
    private MemoryStore $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->store = app(MemoryStore::class);
    }

    public function test_fakta_baru_langsung_tersimpan_dan_bisa_dibatalkan(): void
    {
        $change = $this->store->save('percakapan', 'Pengguna bekerja di shift malam.');

        $this->assertSame(MemoryChangeStatus::Applied, $change->status);
        $this->assertSame(['Pengguna bekerja di shift malam.', 'percakapan'], [$change->memory->text, $change->memory->conversation_id]);

        $this->assertTrue($this->store->cancel($change));

        $this->assertDatabaseEmpty('memories');
        $this->assertSame(MemoryChangeStatus::Cancelled, $change->refresh()->status);
    }

    public function test_membatalkan_penggantian_mengembalikan_teks_lama(): void
    {
        $memory = Memory::factory()->localOnly()->create(['text' => 'Pengguna bekerja di shift malam.']);

        $change = $this->store->save('percakapan', 'Pengguna bekerja di shift pagi.', $memory);

        $this->assertSame([MemoryAction::Replace, 'Pengguna bekerja di shift malam.'], [$change->action, $change->before]);
        $this->assertSame('Pengguna bekerja di shift pagi.', $memory->refresh()->text);
        $this->assertTrue($memory->local_only);

        $this->store->cancel($change);

        $this->assertSame('Pengguna bekerja di shift malam.', $memory->refresh()->text);
    }

    public function test_ingatan_yang_sudah_berubah_lagi_tidak_bisa_dibatalkan(): void
    {
        $change = $this->store->save('percakapan', 'Miko berumur 3 tahun.');
        $this->store->save('percakapan', 'Miko berumur 4 tahun.', $change->memory);

        $this->assertFalse($this->store->cancel($change->refresh()));

        $this->assertSame('Miko berumur 4 tahun.', Memory::query()->sole()->text);
        $this->assertSame(MemoryChangeStatus::Applied, $change->refresh()->status);
    }

    public function test_usulan_tidak_mengubah_apa_pun_sebelum_diterima(): void
    {
        $lama = Memory::factory()->create(['text' => 'Lama']);

        $baru = $this->store->save('percakapan', 'Baru', confirm: true);
        $ganti = $this->store->save('percakapan', 'Pengganti', $lama, confirm: true);
        $lupakan = $this->store->proposeForgetting('percakapan', $lama);

        $this->assertSame(['Lama'], Memory::query()->pluck('text')->all());

        $this->store->accept($baru);
        $this->store->accept($ganti);
        $this->assertSame(['Pengganti', 'Baru'], Memory::query()->orderBy('id')->pluck('text')->all());

        $this->store->accept($lupakan);
        $this->assertSame(['Baru'], Memory::query()->pluck('text')->all());
        $this->assertSame([MemoryChangeStatus::Applied], MemoryChange::query()->pluck('status')->unique()->all());
    }

    public function test_usulan_yang_ditolak_tidak_bisa_diterima_lagi(): void
    {
        $change = $this->store->save('percakapan', 'Baru', confirm: true);

        $this->store->cancel($change);
        $this->store->accept($change->refresh());

        $this->assertDatabaseEmpty('memories');
        $this->assertSame(MemoryChangeStatus::Cancelled, $change->refresh()->status);
    }

    public function test_usulan_mengganti_ingatan_yang_sudah_dihapus_disimpan_sebagai_ingatan_baru(): void
    {
        $memory = Memory::factory()->create();
        $change = $this->store->save('percakapan', 'Pengganti', $memory, confirm: true);
        $memory->delete();

        $this->store->accept($change->refresh());

        $this->assertSame('Pengganti', Memory::query()->sole()->text);
    }

    public function test_ingatan_penuh_tidak_disimpan_dan_tidak_membuang_yang_lama(): void
    {
        config(['chat.memory.max_total_length' => 20]);
        $lama = Memory::factory()->create(['text' => str_repeat('a', 15)]);

        $penuh = $this->store->save('percakapan', str_repeat('b', 10));
        $ganti = $this->store->save('percakapan', str_repeat('c', 20), $lama);

        $this->assertSame(MemoryChangeStatus::Full, $penuh->status);
        $this->assertSame(MemoryChangeStatus::Applied, $ganti->status);
        $this->assertSame([str_repeat('c', 20)], Memory::query()->pluck('text')->all());
    }

    public function test_fakta_yang_sama_dikenali_walaupun_beda_penulisan(): void
    {
        $memory = Memory::factory()->create(['text' => 'Pengguna alergi udang.']);

        $this->assertTrue($memory->is($this->store->findSame('pengguna  alergi UDANG')));
        $this->assertNull($this->store->findSame('Pengguna alergi kepiting.'));
        $this->assertNull($this->store->findSame('Pengguna alergi udang', except: $memory));
    }

    public function test_ingatan_mirip_dikenali_dari_kata_penting(): void
    {
        $shift = Memory::factory()->create(['text' => 'Pengguna bekerja di shift malam.']);
        $kucing = Memory::factory()->create(['text' => 'Kucing pengguna bernama Miko.']);
        $semua = Memory::query()->get();

        $this->assertSame([$shift->id], $this->store->similar('Sekarang pengguna sudah pindah ke shift pagi', $semua)->modelKeys());
        $this->assertSame([$kucing->id], $this->store->similar('Miko berumur 4 tahun', $semua)->modelKeys());
        $this->assertCount(0, $this->store->similar('Pengguna alergi udang yang di laut', $semua));
    }

    public function test_menghapus_percakapan_membuang_keterangan_tetapi_menjaga_ingatan(): void
    {
        $this->store->save('dihapus', 'Tetap diingat');
        $lain = $this->store->save('lain', 'Percakapan lain');

        $this->store->releaseConversation('dihapus');

        $this->assertSame([null, 'lain'], Memory::query()->orderBy('id')->pluck('conversation_id')->all());
        $this->assertSame([$lain->id], MemoryChange::query()->pluck('id')->all());
    }
}
