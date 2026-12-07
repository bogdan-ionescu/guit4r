<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('battle_ballots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('battle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('voter_id')->constrained('users')->restrictOnDelete();
            $table->json('skills');
            $table->unsignedTinyInteger('challenger_points');
            $table->unsignedTinyInteger('challenged_points');
            $table->timestamps();

            $table->unique(['battle_id', 'voter_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('battle_ballots');
    }
};
