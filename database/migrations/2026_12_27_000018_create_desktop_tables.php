<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('desktop_actions', function (Blueprint $table) {
            $table->id();
            $table->string('conversation_id', 36)->index();
            $table->string('message_id', 36)->nullable()->index();
            $table->string('tool_call_id');
            $table->string('kind', 20);
            $table->text('arguments');
            // Kosong kalau langsung dikerjakan. Selain itu, alasan pengguna ditanya.
            $table->string('asks', 20)->nullable();
            $table->text('reason')->nullable();
            $table->string('app');
            $table->string('app_name');
            // Nomor aplikasi di menu Start, untuk membukanya.
            $table->text('launch')->nullable();
            // Nomor jendela dari Windows. Nol kalau sudah tertutup.
            $table->unsignedBigInteger('handle')->nullable();
            $table->text('window')->nullable();
            $table->text('target')->nullable();
            $table->text('label')->nullable();
            $table->text('fields');
            $table->boolean('is_local');
            $table->string('status', 20);
            $table->text('note')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('desktop_apps', function (Blueprint $table) {
            $table->id();
            $table->string('conversation_id', 36);
            $table->string('app');
            $table->string('name');
            // Benar kalau isinya juga boleh dikirim ke model online.
            $table->boolean('for_online');
            $table->timestamps();
            $table->unique(['conversation_id', 'app']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('desktop_apps');
        Schema::dropIfExists('desktop_actions');
    }
};
