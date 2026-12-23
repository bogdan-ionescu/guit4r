<?php

namespace Tests\Feature;

use App\Mail\PlayerActivityMail;
use App\Models\Battle;
use App\Models\BattleBallot;
use App\Models\BattleSubmission;
use App\Models\BattleSubmissionReplacement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Support\InteractsWithAudio;
use Tests\TestCase;

class BattleSubmissionReplacementTest extends TestCase
{
    use InteractsWithAudio, RefreshDatabase;

    public function test_replacement_request_keeps_the_current_take_until_opponent_approves_and_pauses_submissions(): void
    {
        Mail::fake();
        Storage::fake(config('filesystems.default'));
        [$battle, $owner, $opponent, $submission] = $this->battleWithTake();
        Storage::disk()->put($submission->audio_path, 'original audio');

        $response = $this->actingAs($owner)->postJson($this->replacementUrl($battle, $submission), [
            'audio' => $this->wavUpload(20),
        ])->assertCreated()->assertJsonPath('data.status', BattleSubmissionReplacement::PENDING);

        $proposal = $battle->submissionReplacements()->sole();
        $this->assertSame($submission->audio_path, $submission->fresh()->audio_path);
        $this->assertTrue(Storage::disk()->exists($submission->audio_path));
        $this->assertTrue(Storage::disk()->exists($proposal->audio_path));
        Mail::assertSent(PlayerActivityMail::class, fn ($mail) => $mail->hasTo($opponent->email)
            && $mail->heading === 'Take replacement requested');

        $this->actingAs($owner)->postJson(route('battles.show', $battle, absolute: false).'/submissions', [
            'round' => 1, 'audio' => $this->wavUpload(21),
        ])->assertConflict();
        $this->actingAs($opponent)->get(route('battle-submission-replacements.audio', [$battle, $proposal], absolute: false))->assertOk();
    }

    public function test_opponent_approval_replaces_the_existing_take_and_notifies_requester(): void
    {
        Mail::fake();
        Storage::fake(config('filesystems.default'));
        [$battle, $owner, $opponent, $submission] = $this->battleWithTake();
        Storage::disk()->put($submission->audio_path, 'original audio');
        $this->actingAs($owner)->postJson($this->replacementUrl($battle, $submission), ['audio' => $this->wavUpload(22)])->assertCreated();
        $proposal = $battle->submissionReplacements()->sole();
        $proposalPath = $proposal->audio_path;

        $this->actingAs($opponent)->postJson(route('battle-submission-replacements.approve', [$battle, $proposal], absolute: false))
            ->assertOk()->assertJsonPath('data.status', BattleSubmissionReplacement::APPROVED);

        $this->assertSame($proposalPath, $submission->fresh()->audio_path);
        $this->assertFalse(Storage::disk()->exists('battle-submissions/original.mp3'));
        $this->assertTrue(Storage::disk()->exists($proposalPath));
        Mail::assertSent(PlayerActivityMail::class, fn ($mail) => $mail->hasTo($owner->email)
            && $mail->heading === 'Take replacement approved');
    }

    public function test_decline_and_requester_cancellation_preserve_original_take_and_remove_proposal_audio(): void
    {
        Storage::fake(config('filesystems.default'));
        [$battle, $owner, $opponent, $submission] = $this->battleWithTake();
        Storage::disk()->put($submission->audio_path, 'original audio');

        $this->actingAs($owner)->postJson($this->replacementUrl($battle, $submission), ['audio' => $this->wavUpload(23)])->assertCreated();
        $proposal = $battle->submissionReplacements()->sole();
        $proposalPath = $proposal->audio_path;
        $this->actingAs($opponent)->postJson(route('battle-submission-replacements.reject', [$battle, $proposal], absolute: false))
            ->assertOk()->assertJsonPath('data.status', BattleSubmissionReplacement::REJECTED);
        $this->assertSame('battle-submissions/original.mp3', $submission->fresh()->audio_path);
        $this->assertTrue(Storage::disk()->exists($submission->audio_path));
        $this->assertFalse(Storage::disk()->exists($proposalPath));

        $this->actingAs($owner)->postJson($this->replacementUrl($battle, $submission), ['audio' => $this->wavUpload(24)])->assertCreated();
        $secondProposal = $battle->submissionReplacements()->where('status', BattleSubmissionReplacement::PENDING)->sole();
        $secondPath = $secondProposal->audio_path;
        $this->actingAs($owner)->postJson(route('battle-submission-replacements.cancel', [$battle, $secondProposal], absolute: false))
            ->assertOk()->assertJsonPath('data.status', BattleSubmissionReplacement::CANCELLED);
        $this->assertFalse(Storage::disk()->exists($secondPath));
        $this->assertSame('battle-submissions/original.mp3', $submission->fresh()->audio_path);
    }

    public function test_only_opponent_can_resolve_and_replacements_are_unavailable_after_voting_starts(): void
    {
        Storage::fake(config('filesystems.default'));
        [$battle, $owner, $opponent, $submission] = $this->battleWithTake();
        $outsider = User::factory()->create(['username' => 'spectator']);
        $this->actingAs($owner)->postJson($this->replacementUrl($battle, $submission), ['audio' => $this->wavUpload(25)])->assertCreated();
        $proposal = $battle->submissionReplacements()->sole();

        $this->actingAs($owner)->postJson(route('battle-submission-replacements.approve', [$battle, $proposal], absolute: false))->assertForbidden();
        $this->actingAs($outsider)->get(route('battle-submission-replacements.audio', [$battle, $proposal], absolute: false))->assertForbidden();
        $this->actingAs($opponent)->postJson(route('battle-submission-replacements.reject', [$battle, $proposal], absolute: false))->assertOk();

        $battle->forceFill(['status' => Battle::VOTING, 'voting_ends_at' => now()->subSecond()])->save();
        $this->actingAs($owner)->postJson($this->replacementUrl($battle, $submission), ['audio' => $this->wavUpload(26)])->assertConflict();
    }

    public function test_take_four_can_be_replaced_during_voting_after_votes_have_started(): void
    {
        Storage::fake(config('filesystems.default'));
        [$battle, $challenger, $opponent] = $this->battleWithTake();
        $battle->submissions()->create([
            'guitarist_id' => $opponent->id,
            'turn' => 2,
            'audio_path' => 'battle-submissions/take-2.mp3',
            'audio_type' => 'audio/mpeg',
        ]);
        $battle->submissions()->create([
            'guitarist_id' => $challenger->id,
            'turn' => 3,
            'audio_path' => 'battle-submissions/take-3.mp3',
            'audio_type' => 'audio/mpeg',
        ]);
        $takeFour = $battle->submissions()->create([
            'guitarist_id' => $opponent->id,
            'turn' => 4,
            'audio_path' => 'battle-submissions/take-4.mp3',
            'audio_type' => 'audio/mpeg',
        ]);
        $battle->forceFill(['status' => Battle::VOTING, 'voting_ends_at' => now()->addHour()])->save();
        $voter = User::factory()->create(['username' => 'voter']);
        $battle->ballots()->create([
            'voter_id' => $voter->id,
            'skills' => array_fill_keys(BattleBallot::SKILLS, [$challenger->id => 4, $opponent->id => 3]),
            'challenger_points' => 20,
            'challenged_points' => 15,
        ]);

        $this->actingAs($opponent)->postJson($this->replacementUrl($battle, $takeFour), [
            'audio' => $this->wavUpload(28),
        ])->assertCreated();
        $proposal = $battle->submissionReplacements()->sole();
        $proposalPath = $proposal->audio_path;
        $this->actingAs($challenger)->postJson(route('battle-submission-replacements.approve', [$battle, $proposal], absolute: false))
            ->assertOk()->assertJsonPath('data.status', BattleSubmissionReplacement::APPROVED);

        $this->assertSame($proposalPath, $takeFour->fresh()->audio_path);
        $this->assertSame(Battle::VOTING, $battle->fresh()->status);
    }

    public function test_a_player_cannot_request_a_replacement_for_the_opponents_take(): void
    {
        Storage::fake(config('filesystems.default'));
        [$battle, $owner, $opponent] = $this->battleWithTake();
        $opponentTake = $battle->submissions()->create([
            'guitarist_id' => $opponent->id,
            'turn' => 2,
            'audio_path' => 'battle-submissions/opponent.mp3',
            'audio_type' => 'audio/mpeg',
        ]);

        $this->actingAs($owner)->postJson($this->replacementUrl($battle, $opponentTake), [
            'audio' => $this->wavUpload(27),
        ])->assertForbidden();
        $this->assertDatabaseCount('battle_submission_replacements', 0);
    }

    private function battleWithTake(): array
    {
        $owner = User::factory()->create(['username' => 'guitarist']);
        $opponent = User::factory()->create(['username' => 'opponent']);
        $battle = Battle::issue($owner->id, $opponent->id);
        $battle->forceFill(['status' => Battle::IN_PROGRESS])->save();
        $submission = $battle->submissions()->create([
            'guitarist_id' => $owner->id,
            'turn' => 1,
            'audio_path' => 'battle-submissions/original.mp3',
            'audio_type' => 'audio/mpeg',
        ]);

        return [$battle, $owner, $opponent, $submission];
    }

    private function replacementUrl(Battle $battle, BattleSubmission $submission): string
    {
        return route('battle-submission-replacements.store', [$battle, $submission], absolute: false);
    }
}
