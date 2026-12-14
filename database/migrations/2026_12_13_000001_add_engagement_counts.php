<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('battles', function (Blueprint $table) {
            $table->unsignedBigInteger('view_count')->default(0);
        });

        Schema::table('battle_submissions', function (Blueprint $table) {
            $table->unsignedBigInteger('play_count')->default(0);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('profile_visit_count')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('battles', fn (Blueprint $table) => $table->dropColumn('view_count'));
        Schema::table('battle_submissions', fn (Blueprint $table) => $table->dropColumn('play_count'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('profile_visit_count'));
    }
};
