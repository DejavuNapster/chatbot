<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('browser_actions', function (Blueprint $table) {
            $table->id();
            $table->string('conversation_id', 36)->index();
            $table->string('message_id', 36)->nullable()->index();
            $table->string('tool_call_id');
            $table->string('kind', 20);
            $table->text('arguments');
            // Kosong kalau langsung dikerjakan. Selain itu, alasan pengguna ditanya.
            $table->string('asks', 20)->nullable();
            $table->text('reason')->nullable();
            $table->string('site')->nullable();
            $table->text('url')->nullable();
            $table->text('label')->nullable();
            $table->text('target')->nullable();
            $table->text('fields');
            $table->boolean('is_local');
            $table->string('status', 20);
            $table->text('note')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('browser_sites', function (Blueprint $table) {
            $table->id();
            $table->string('conversation_id', 36);
            $table->string('site');
            // Benar kalau isinya juga boleh dikirim ke model online.
            $table->boolean('for_online');
            $table->timestamps();
            $table->unique(['conversation_id', 'site']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('browser_sites');
        Schema::dropIfExists('browser_actions');
    }
};
