<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invitations', function (Blueprint $table) {
            $table->timestamp('redeemed_at')->nullable()->after('redeemed_by_id');
        });

        DB::table('invitations')->whereNotNull('redeemed_by_id')->update([
            'redeemed_at' => DB::raw('updated_at'),
        ]);
    }

    public function down(): void
    {
        Schema::table('invitations', function (Blueprint $table) {
            $table->dropColumn('redeemed_at');
        });
    }
};
