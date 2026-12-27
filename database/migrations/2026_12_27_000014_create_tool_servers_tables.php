<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tool_servers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 40);
            $table->string('transport', 20);
            $table->string('command', 1000)->nullable();
            // Terenkripsi, karena bisa memuat key.
            $table->longText('args')->nullable();
            $table->string('folder', 1000)->nullable();
            $table->longText('env')->nullable();
            $table->text('url')->nullable();
            $table->longText('headers')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('local_only')->default(false);
            $table->timestamp('connected_at')->nullable();
            $table->text('problem')->nullable();
            $table->timestamps();
        });

        Schema::create('server_tools', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tool_server_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('alias', 60)->unique();
            $table->string('title')->nullable();
            $table->text('description');
            $table->longText('input_schema');
            $table->text('annotations');
            $table->boolean('is_active')->default(false);
            $table->boolean('runs_directly')->default(false);
            $table->timestamps();
            $table->unique(['tool_server_id', 'name']);
        });

        Schema::create('tool_uses', function (Blueprint $table) {
            $table->id();
            $table->string('conversation_id', 36)->index();
            $table->string('message_id', 36)->nullable()->index();
            $table->string('tool_call_id');
            $table->foreignId('server_tool_id')->nullable()->constrained()->nullOnDelete();
            // Nama saat dipakai, supaya catatannya tetap terbaca setelah servernya dihapus.
            $table->string('alias', 60);
            $table->string('server_name', 40);
            $table->string('tool_name');
            $table->longText('arguments');
            $table->boolean('is_local');
            $table->boolean('is_direct');
            $table->string('status', 20);
            $table->boolean('is_error')->default(false);
            $table->longText('output')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tool_uses');
        Schema::dropIfExists('server_tools');
        Schema::dropIfExists('tool_servers');
    }
};
