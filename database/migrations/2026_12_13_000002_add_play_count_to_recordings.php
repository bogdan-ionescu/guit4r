<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recordings', fn (Blueprint $table) => $table->unsignedBigInteger('play_count')->default(0));
    }

    public function down(): void
    {
        Schema::table('recordings', fn (Blueprint $table) => $table->dropColumn('play_count'));
    }
};
