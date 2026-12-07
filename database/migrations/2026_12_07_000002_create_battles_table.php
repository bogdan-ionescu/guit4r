<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('battles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('challenger_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('challenged_id')->constrained('users')->restrictOnDelete();
            $table->string('status')->default('pending');
            $table->timestamp('voting_ends_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'voting_ends_at']);
            $table->index('challenger_id');
            $table->index('challenged_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('battles');
    }
};
