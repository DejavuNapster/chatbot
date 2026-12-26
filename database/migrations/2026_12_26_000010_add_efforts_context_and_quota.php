<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('provider_models', function (Blueprint $table) {
            $table->text('efforts')->nullable();
            $table->unsignedBigInteger('context_window')->nullable();
            $table->boolean('is_extra')->default(false);
            $table->timestamp('details_at')->nullable();
        });

        Schema::table('providers', function (Blueprint $table) {
            $table->text('quota')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('provider_models', function (Blueprint $table) {
            $table->dropColumn(['efforts', 'context_window', 'is_extra', 'details_at']);
        });

        Schema::table('providers', function (Blueprint $table) {
            $table->dropColumn('quota');
        });
    }
};
