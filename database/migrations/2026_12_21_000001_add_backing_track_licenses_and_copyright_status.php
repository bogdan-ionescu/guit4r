<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recordings', function (Blueprint $table) {
            $table->boolean('backing_track_available')->default(false);
            $table->string('backing_track_license_version')->nullable();
            $table->timestamp('backing_track_license_accepted_at')->nullable();
            $table->timestamp('copyright_blocked_at')->nullable();
            $table->text('copyright_block_reason')->nullable();
            $table->softDeletes();
        });

        foreach (['battle_submissions', 'battle_assets'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->timestamp('copyright_blocked_at')->nullable();
                $table->text('copyright_block_reason')->nullable();
            });
        }

        Schema::create('battle_recording', function (Blueprint $table) {
            $table->id();
            $table->foreignId('battle_id')->constrained()->restrictOnDelete();
            $table->foreignId('recording_id')->constrained()->restrictOnDelete();
            $table->foreignId('added_by_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['battle_id', 'recording_id']);
            $table->index(['recording_id', 'battle_id']);
        });

        Schema::create('recording_backing_track_license_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recording_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('event', 20);
            $table->string('license_version')->nullable();
            $table->timestamps();
            $table->index(['recording_id', 'id']);
        });

        Schema::create('copyright_audio_events', function (Blueprint $table) {
            $table->id();
            $table->string('audio_type');
            $table->unsignedBigInteger('audio_id');
            $table->string('action', 20);
            $table->text('reason');
            $table->timestamp('created_at');
            $table->index(['audio_type', 'audio_id', 'id']);
        });

        Schema::create('copyright_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recording_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('battle_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reporter_email')->nullable();
            $table->text('details');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('copyright_reports');
        Schema::dropIfExists('copyright_audio_events');
        Schema::dropIfExists('recording_backing_track_license_history');
        Schema::dropIfExists('battle_recording');

        foreach (['battle_assets', 'battle_submissions'] as $tableName) {
            Schema::table($tableName, fn (Blueprint $table) => $table->dropColumn(['copyright_blocked_at', 'copyright_block_reason']));
        }

        Schema::table('recordings', fn (Blueprint $table) => $table->dropColumn([
            'backing_track_available', 'backing_track_license_version', 'backing_track_license_accepted_at',
            'copyright_blocked_at', 'copyright_block_reason', 'deleted_at',
        ]));
    }
};
