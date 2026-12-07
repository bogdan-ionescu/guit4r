<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('bio')->nullable();
            $table->string('location', 120)->nullable();
            $table->text('external_url')->nullable();
        });

        Schema::table('recordings', function (Blueprint $table) {
            $table->text('description')->nullable();
            $table->string('tuning', 100)->nullable();
            $table->string('gear', 200)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('recordings', function (Blueprint $table) {
            $table->dropColumn(['description', 'tuning', 'gear']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['bio', 'location', 'external_url']);
        });
    }
};
