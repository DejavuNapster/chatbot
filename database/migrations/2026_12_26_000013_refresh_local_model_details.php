<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Keterangan model lokal yang belum dimuat pernah terhapus, jadi halaman obrolan diminta mengambilnya lagi. */
    public function up(): void
    {
        DB::table('provider_models')
            ->whereIn('provider_id', DB::table('providers')->where('is_local', true)->select('id'))
            ->update(['details_at' => null]);
    }
};
