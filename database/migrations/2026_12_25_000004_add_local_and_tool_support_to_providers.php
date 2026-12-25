<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('providers', function (Blueprint $table) {
            $table->boolean('is_local')->default(false);
        });

        Schema::table('provider_models', function (Blueprint $table) {
            // Kosong berarti belum diketahui dan dianggap mendukung.
            $table->boolean('supports_tools')->nullable();
        });

        foreach (DB::table('providers')->pluck('url', 'id') as $id => $url) {
            if (preg_match('#^https?://(localhost|127\.0\.0\.1|\[::1\])([:/]|$)#i', (string) $url) === 1) {
                DB::table('providers')->where('id', $id)->update(['is_local' => true]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('provider_models', fn (Blueprint $table) => $table->dropColumn('supports_tools'));
        Schema::table('providers', fn (Blueprint $table) => $table->dropColumn('is_local'));
    }
};
