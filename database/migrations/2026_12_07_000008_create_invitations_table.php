<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sender_id')->constrained('users')->restrictOnDelete();
            $table->string('email');
            $table->string('token_hash', 64)->unique();
            $table->text('token');
            $table->boolean('challenge')->default(false);
            $table->foreignId('redeemed_by_id')->nullable()->unique()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index('sender_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invitations');
    }
};
