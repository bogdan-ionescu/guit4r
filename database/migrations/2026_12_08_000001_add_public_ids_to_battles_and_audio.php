<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['battles', 'battle_submissions', 'recordings'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->char('public_id', 32)->nullable()->unique();
            });

            DB::table($name)->select('id')->chunkById(500, function ($records) use ($name) {
                foreach ($records as $record) {
                    DB::table($name)->where('id', $record->id)->update([
                        'public_id' => bin2hex(random_bytes(16)),
                    ]);
                }
            });

            Schema::table($name, function (Blueprint $table) {
                $table->char('public_id', 32)->change();
            });
        }
    }

    public function down(): void
    {
        foreach (['battles', 'battle_submissions', 'recordings'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropUnique(['public_id']);
                $table->dropColumn('public_id');
            });
        }
    }
};
