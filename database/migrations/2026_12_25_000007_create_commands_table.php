<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commands', function (Blueprint $table) {
            $table->id();
            $table->string('conversation_id', 36)->index();
            $table->string('message_id', 36)->nullable()->index();
            $table->string('tool_call_id');
            $table->longText('arguments');
            $table->text('command');
            $table->text('purpose');
            $table->string('folder', 1000);
            $table->text('risks');
            $table->boolean('is_local');
            $table->string('status', 20);
            $table->boolean('is_shared')->nullable();
            $table->longText('output')->nullable();
            $table->bigInteger('exit_code')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commands');
    }
};
