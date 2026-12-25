<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('skills', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50);
            $table->string('when_to_use', 200);
            $table->text('steps');
            $table->boolean('local_only')->default(false);
            $table->string('conversation_id', 36)->nullable()->index();
            $table->timestamps();
        });

        Schema::create('skill_drafts', function (Blueprint $table) {
            $table->id();
            $table->string('conversation_id', 36)->index();
            $table->string('message_id', 36)->nullable()->index();
            $table->foreignId('skill_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 50);
            $table->string('when_to_use', 200);
            $table->text('steps');
            $table->boolean('local_only');
            $table->json('before')->nullable();
            $table->json('read');
            $table->string('status', 20);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('skill_drafts');
        Schema::dropIfExists('skills');
    }
};
