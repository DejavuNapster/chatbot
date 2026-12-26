<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversation_summaries', function (Blueprint $table) {
            $table->id();
            $table->string('conversation_id', 36)->index();
            $table->string('through_message_id', 36);
            $table->string('model');
            $table->boolean('is_local');
            $table->longText('text');
            $table->unsignedBigInteger('tokens_before');
            $table->unsignedBigInteger('tokens_after');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversation_summaries');
    }
};
