<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Izin aplikasi sekarang mencakup tangkapan jendelanya. Izin yang diberikan sebelumnya tidak, jadi ditanyakan sekali lagi.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('desktop_apps')->delete();
    }
};
