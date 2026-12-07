<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('battle_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('battle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('guitarist_id')->constrained('users')->restrictOnDelete();
            $table->unsignedTinyInteger('turn');
            $table->string('audio_path');
            $table->string('audio_type');
            $table->timestamps();

            $table->unique(['battle_id', 'turn']);
        });

        Schema::create('battle_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('battle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->text('body');
            $table->timestamps();

            $table->index(['battle_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('battle_comments');
        Schema::dropIfExists('battle_submissions');
    }
};
