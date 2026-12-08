<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('battle_assets', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 32)->unique();
            $table->foreignId('battle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('guitarist_id')->constrained('users')->restrictOnDelete();
            $table->string('title', 120);
            $table->string('audio_path');
            $table->string('audio_type');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('battle_assets');
    }
};
