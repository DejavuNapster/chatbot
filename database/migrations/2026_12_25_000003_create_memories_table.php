<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('memories', function (Blueprint $table) {
            $table->id();
            $table->text('text');
            $table->boolean('local_only')->default(false);
            $table->string('conversation_id', 36)->nullable()->index();
            $table->timestamps();
        });

        Schema::create('memory_changes', function (Blueprint $table) {
            $table->id();
            $table->string('conversation_id', 36)->index();
            $table->string('message_id', 36)->nullable()->index();
            $table->foreignId('memory_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 20);
            $table->string('status', 20);
            $table->text('text')->nullable();
            $table->text('before')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('memory_changes');
        Schema::dropIfExists('memories');
    }
};
