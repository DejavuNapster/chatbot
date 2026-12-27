<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permission_requests', function (Blueprint $table) {
            $table->id();
            $table->string('conversation_id', 36)->index();
            $table->string('message_id', 36)->nullable()->index();
            $table->string('tool_call_id');
            $table->string('kind', 20);
            $table->text('reason');
            $table->foreignId('folder_id')->nullable()->constrained()->nullOnDelete();
            // Nama saat diminta, supaya catatannya tetap terbaca setelah foldernya dicabut.
            $table->string('folder_name', 60)->nullable();
            $table->text('read');
            $table->boolean('is_local');
            $table->string('status', 20);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('permission_requests');
    }
};
