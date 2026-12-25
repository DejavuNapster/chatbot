<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('file_plans', function (Blueprint $table) {
            $table->id();
            $table->string('conversation_id', 36)->index();
            $table->string('message_id', 36)->nullable()->index();
            $table->string('tool_call_id');
            $table->string('tool');
            $table->longText('arguments');
            $table->boolean('is_local');
            $table->string('status', 20);
            $table->timestamps();
        });

        Schema::create('file_plan_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('file_plan_id')->constrained()->cascadeOnDelete();
            $table->string('action', 20);
            $table->text('source')->nullable();
            $table->text('target')->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->unsignedBigInteger('modified_at')->nullable();
            $table->unsignedInteger('file_count')->nullable();
            $table->longText('content')->nullable();
            $table->longText('diff')->nullable();
            $table->string('status', 20);
            $table->text('note')->nullable();
            $table->text('undo')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('file_plan_items');
        Schema::dropIfExists('file_plans');
    }
};
