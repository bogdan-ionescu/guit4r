<?php

namespace Tests\Feature;

use App\Mail\BattleUploadMail;
use App\Models\Battle;
use App\Models\Recording;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Support\InteractsWithAudio;
use Tests\TestCase;

class CommunityBackingTracksTest extends TestCase
{
    use InteractsWithAudio, RefreshDatabase;

    private const HTML = ['Accept' => 'text/html'];

    public function test_member_backing_track_playback_has_a_live_play_count_endpoint(): void
    {
        $this->withoutVite();
        Storage::fake(config('filesystems.default'));
        $owner = User::factory()->create(['username' => 'riffmaker']);
        $recording = $this->availableRecording($owner, 'Counted loop');
        $playUrl = route('recording-audio.plays', $recording, absolute: false);

        $this->get(route('backing-tracks.index', absolute: false), self::HTML)
            ->assertOk()->assertSee('data-play-url="'.$playUrl.'"', false);
        $this->assertSame(0, (int) $recording->fresh()->play_count);
        $this->post($playUrl)->assertNoContent();
        $this->assertSame(1, (int) $recording->fresh()->play_count);
    }

    public function test_recording_availability_is_opt_in_licensed_and_listed_with_attribution(): void
    {
        $this->withoutVite();
        Storage::fake(config('filesystems.default'));
        $owner = User::factory()->create(['username' => 'riffmaker']);
        $this->actingAs($owner)->get('/riffmaker/manage?section=recordings', self::HTML)
            ->assertOk()->assertSee('Make available as a backing track for battles', false)
            ->assertSee('name="backing_track_available" value="1"', false)
            ->assertDontSeeText('By uploading, you confirm that you hold all necessary rights and permissions')
            ->assertSee('href="'.route('terms').'"', false);

        $created = $this->postJson('/riffmaker/recordings', [
            'title' => 'Pocket groove',
            'audio' => $this->wavUpload(71),
        ])->assertCreated()->assertJsonPath('data.backing_track_available', false);
        $id = $created->json('data.id');
        $recording = Recording::findOrFail($id);
        $this->assertDatabaseCount('recording_backing_track_license_history', 0);
        $this->get('/backing-tracks', self::HTML)->assertOk()->assertDontSeeText('Pocket groove');

        $this->patchJson("/riffmaker/recordings/{$id}", ['backing_track_available' => true])
            ->assertOk()->assertJsonPath('data.backing_track_available', true)
            ->assertJsonPath('data.backing_track_license_version', Recording::BACKING_TRACK_LICENSE_VERSION);
        $this->assertDatabaseHas('recording_backing_track_license_history', [
            'recording_id' => $id,
            'user_id' => $owner->id,
            'event' => 'accepted',
            'license_version' => Recording::BACKING_TRACK_LICENSE_VERSION,
        ]);
        $this->get('/backing-tracks', self::HTML)->assertOk()->assertSeeText('Pocket groove')
            ->assertSee('href="/riffmaker"', false)->assertSee('src="'.$created->json('data.audio_url').'"', false)
            ->assertSee('href="'.route('recording-audio.download', $recording, absolute: false).'"', false);

        $this->patchJson("/riffmaker/recordings/{$id}", ['backing_track_available' => false])->assertOk();
        $this->patchJson("/riffmaker/recordings/{$id}", ['backing_track_available' => true])->assertOk();
        $this->assertDatabaseCount('recording_backing_track_license_history', 3);
    }

    public function test_recording_track_type_and_genre_are_editable_and_displayed_as_metadata(): void
    {
        $this->withoutVite();
        Storage::fake(config('filesystems.default'));
        $owner = User::factory()->create(['username' => 'riffmaker']);
        $recording = $this->availableRecording($owner, 'Half Pipe');

        $this->actingAs($owner)->get('/riffmaker/manage?section=recordings', self::HTML)
            ->assertOk()->assertSee('name="track_type"', false)->assertSee('name="genre"', false);

        $this->actingAs($owner)->patchJson("/riffmaker/recordings/{$recording->id}", [
            'track_type' => 'drum_loop',
            'genre' => 'Pop rock',
        ])->assertOk()->assertJsonPath('data.track_type', 'drum_loop')->assertJsonPath('data.genre', 'Pop rock');

        $this->get('/backing-tracks', self::HTML)->assertOk()
            ->assertSeeText('Drum loop · Pop rock');
        $this->get('/backing-tracks?type=drum_loop', self::HTML)->assertOk()
            ->assertSeeText('Half Pipe')->assertSeeText('Pop rock')
            ->assertDontSee('Drum loop ·', false);
        $this->get('/riffmaker', self::HTML)->assertOk()
            ->assertSeeText('Drum loop · Pop rock');
    }

    public function test_backing_tracks_can_be_filtered_by_type_without_repeating_the_type_on_cards(): void
    {
        $this->withoutVite();
        Storage::fake(config('filesystems.default'));
        $owner = User::factory()->create(['username' => 'riffmaker']);
        $loop = $this->availableRecording($owner, 'Half Pipe');
        $loop->update(['track_type' => 'drum_loop']);
        $song = $this->availableRecording($owner, 'Long Road');
        $song->update(['track_type' => 'song']);
        $fullTrack = $this->availableRecording($owner, 'Open Road');
        $fullTrack->update(['track_type' => 'full_backing_track']);
        $this->availableRecording($owner, 'Unsorted track');

        $this->get('/backing-tracks?type=drum_loop', self::HTML)->assertOk()
            ->assertSeeText('Half Pipe')->assertDontSeeText('Open Road')->assertDontSeeText('Unsorted track')
            ->assertSee('aria-label="Filter backing tracks"', false);
        $this->get('/backing-tracks?type=full_backing_track', self::HTML)->assertOk()
            ->assertSeeText('Open Road')->assertDontSeeText('Half Pipe')->assertDontSeeText('Unsorted track');
        $this->get('/backing-tracks?type=song', self::HTML)->assertOk()
            ->assertSeeText('Long Road')->assertDontSeeText('Half Pipe')->assertDontSeeText('Open Road');
        $this->get('/backing-tracks?type=other', self::HTML)->assertOk()
            ->assertSeeText('Unsorted track')->assertDontSeeText('Half Pipe')->assertDontSeeText('Open Road');
    }

    public function test_participants_can_attach_multiple_eligible_tracks_and_cannot_remove_after_a_take(): void
    {
        $this->withoutVite();
        Mail::fake();
        Storage::fake(config('filesystems.default'));
        $owner = User::factory()->create(['username' => 'riffmaker']);
        $challenger = User::factory()->create(['username' => 'fretpilot']);
        $challenged = User::factory()->create(['username' => 'stringpilot']);
        $challengerFollower = User::factory()->create(['username' => 'fretfan']);
        $spectator = User::factory()->create(['username' => 'listener']);
        $challengerFollower->following()->attach($challenger);
        $first = $this->availableRecording($owner, 'First loop');
        $second = $this->availableRecording($owner, 'Second loop');
        $unavailable = $owner->recordings()->create(['title' => 'Private take', 'audio_path' => 'recordings/private.mp3', 'audio_type' => 'audio/mpeg']);
        $battle = Battle::issue($challenger->id, $challenged->id);
        $base = "/battles/{$battle->id}/backing-tracks";

        $this->postJson($base, ['recording_id' => $first->id])->assertUnauthorized();
        $this->actingAs($spectator)->postJson($base, ['recording_id' => $first->id])->assertForbidden();
        $this->actingAs($challenger)->postJson($base, ['recording_id' => $unavailable->id])->assertUnprocessable();
        $this->postJson($base, ['recording_id' => $first->id])->assertCreated();
        Mail::assertSent(BattleUploadMail::class, fn ($mail) => $mail->hasTo($challenged->email) && $mail->heading === 'New backing track');
        $this->assertSame('New backing track', $challenged->unreadNotifications()->sole()->data['title']);
        $followerNotification = $challengerFollower->unreadNotifications()->sole();
        $this->assertSame('Backing track added to a battle', $followerNotification->data['title']);
        $this->assertSame(route('battles.show', $battle, absolute: false), $followerNotification->data['url']);
        Mail::assertNotSent(BattleUploadMail::class, fn ($mail) => $mail->hasTo($challengerFollower->email));
        $this->postJson($base, ['recording_id' => $first->id])->assertConflict();
        $this->actingAs($challenged)->postJson($base, ['recording_id' => $second->id])->assertCreated();
        Mail::assertSent(BattleUploadMail::class, fn ($mail) => $mail->hasTo($challenger->email) && $mail->heading === 'New backing track');
        Mail::assertSentCount(2);
        $this->assertSame('New backing track', $challenger->unreadNotifications()->sole()->data['title']);

        $this->actingAs($owner)->patchJson("/riffmaker/recordings/{$first->id}", ['backing_track_available' => false])->assertOk();
        $page = $this->get(route('battles.show', $battle, absolute: false), self::HTML)->assertOk()
            ->assertSeeText('First loop')->assertSeeText('Second loop')->assertSeeText('@riffmaker');
        $this->assertDatabaseCount('battle_recording', 2);
        $this->actingAs($challenger)->deleteJson("{$base}/{$first->id}")->assertNoContent();
        $this->assertDatabaseCount('battle_recording', 1);

        $this->actingAs($challenged)->postJson('/battles/'.$battle->id.'/accept')->assertOk();
        $this->actingAs($challenger)->postJson('/battles/'.$battle->id.'/submissions', [
            'round' => 1,
            'audio' => $this->wavUpload(72),
        ])->assertCreated();
        $this->postJson($base, ['recording_id' => $first->id])->assertUnprocessable();
        $this->actingAs($challenger)->deleteJson("{$base}/{$second->id}")->assertConflict();
    }

    public function test_deleting_a_recording_or_account_preserves_audio_needed_by_associated_battles(): void
    {
        Storage::fake(config('filesystems.default'));
        $owner = User::factory()->create(['username' => 'riffmaker']);
        $challenger = User::factory()->create(['username' => 'fretpilot']);
        $challenged = User::factory()->create(['username' => 'stringpilot']);
        $recording = $this->availableRecording($owner, 'Licensed loop');
        $path = $recording->audio_path;
        $battle = Battle::issue($challenger->id, $challenged->id);
        $battle->backingTracks()->attach($recording, ['added_by_id' => $challenger->id]);

        $this->actingAs($owner)->get('/riffmaker/manage?section=recordings', self::HTML)
            ->assertOk()->assertSeeText('Existing battles keep their licensed backing track and attribution if you remove this recording or delete your account.');
        $this->actingAs($owner)->deleteJson("/riffmaker/recordings/{$recording->id}")->assertNoContent();
        $this->assertSoftDeleted('recordings', ['id' => $recording->id]);
        Storage::disk()->assertExists($path);
        $this->assertSame(1, $battle->backingTracks()->count());
        $this->get('/riffmaker', self::HTML)->assertOk()->assertDontSeeText('Licensed loop');
        $this->get(route('battles.show', $battle, absolute: false), self::HTML)->assertOk()->assertSeeText('Licensed loop');
        $this->get(route('recording-audio.show', $recording, absolute: false))->assertOk();

        $accountTrack = $this->availableRecording($owner, 'Account loop');
        $accountPath = $accountTrack->audio_path;
        $otherBattle = Battle::issue($challenger->id, $challenged->id);
        $otherBattle->backingTracks()->attach($accountTrack, ['added_by_id' => $challenged->id]);
        $this->actingAs($owner)->deleteJson('/riffmaker')->assertNoContent();
        $this->assertSoftDeleted('users', ['id' => $owner->id]);
        $this->assertSoftDeleted('recordings', ['id' => $accountTrack->id]);
        Storage::disk()->assertExists($accountPath);
        $this->get(route('battles.show', $otherBattle, absolute: false), self::HTML)->assertOk()->assertSeeText('Account loop');
    }

    public function test_copyright_blocking_is_audited_and_restricts_direct_and_associated_audio_access(): void
    {
        Storage::fake(config('filesystems.default'));
        $owner = User::factory()->create(['username' => 'riffmaker']);
        $challenger = User::factory()->create(['username' => 'fretpilot']);
        $challenged = User::factory()->create(['username' => 'stringpilot']);
        $track = $this->availableRecording($owner, 'Blocked loop');
        $battle = Battle::issue($challenger->id, $challenged->id);
        $battle->update(['status' => Battle::IN_PROGRESS]);
        $battle->backingTracks()->attach($track, ['added_by_id' => $challenger->id]);
        $submission = $battle->submissions()->create([
            'guitarist_id' => $challenger->id, 'turn' => 1, 'audio_path' => 'battle-submissions/take.mp3', 'audio_type' => 'audio/mpeg',
        ]);
        $asset = $battle->assets()->create([
            'guitarist_id' => $challenger->id, 'title' => 'Reference', 'audio_path' => 'battle-assets/reference.mp3', 'audio_type' => 'audio/mpeg',
        ]);
        Storage::disk()->put($track->audio_path, 'track-audio');
        Storage::disk()->put($submission->audio_path, 'take-audio');
        Storage::disk()->put($asset->audio_path, 'asset-audio');

        Artisan::call('audio:copyright-block', ['type' => 'recording', 'id' => $track->id, 'reason' => 'Rights holder notice']);
        $this->assertDatabaseHas('copyright_audio_events', [
            'audio_type' => Recording::class, 'audio_id' => $track->id, 'action' => 'blocked', 'reason' => 'Rights holder notice',
        ]);
        $this->get(route('recording-audio.show', $track, absolute: false))->assertNotFound();
        $this->get(route('recording-audio.download', $track, absolute: false))->assertNotFound();
        $this->get(route('battle-audio.show', $submission, absolute: false))->assertNotFound();
        $this->get(route('battle-assets.play', $asset, absolute: false))->assertNotFound();
        $this->get(route('battle-assets.download', $asset, absolute: false))->assertNotFound();
        $this->get(route('battles.show', $battle, absolute: false), self::HTML)->assertOk()
            ->assertSeeText('This backing track is unavailable due to a copyright restriction.');
        $this->actingAs($challenged)->postJson('/battles/'.$battle->id.'/submissions', [
            'round' => 2, 'audio' => $this->wavUpload(73),
        ])->assertConflict();

        Artisan::call('audio:copyright-restore', ['type' => 'recording', 'id' => $track->id, 'reason' => 'Claim resolved']);
        $this->get(route('recording-audio.show', $track, absolute: false))->assertOk();
        $this->get(route('battle-audio.show', $submission, absolute: false))->assertOk();
        $this->get(route('battle-assets.play', $asset, absolute: false))->assertOk();
    }

    public function test_copyright_blocks_apply_to_each_uploaded_audio_type_and_restore_does_not_unblock_other_restrictions(): void
    {
        Storage::fake(config('filesystems.default'));
        $owner = User::factory()->create(['username' => 'riffmaker']);
        $other = User::factory()->create(['username' => 'fretpilot']);
        $track = $this->availableRecording($owner, 'One loop');
        $trackTwo = $this->availableRecording($owner, 'Another loop');
        $battle = Battle::issue($owner->id, $other->id);
        $battle->update(['status' => Battle::IN_PROGRESS]);
        $battle->backingTracks()->attach([$track->id => ['added_by_id' => $owner->id], $trackTwo->id => ['added_by_id' => $owner->id]]);
        $submission = $battle->submissions()->create([
            'guitarist_id' => $owner->id, 'turn' => 1, 'audio_path' => 'battle-submissions/blocked.mp3', 'audio_type' => 'audio/mpeg',
        ]);
        $asset = $battle->assets()->create([
            'guitarist_id' => $owner->id, 'title' => 'Blocked reference', 'audio_path' => 'battle-assets/blocked.mp3', 'audio_type' => 'audio/mpeg',
        ]);
        Storage::disk()->put($submission->audio_path, 'take-audio');
        Storage::disk()->put($asset->audio_path, 'asset-audio');

        Artisan::call('audio:copyright-block', ['type' => 'submission', 'id' => $submission->id, 'reason' => 'Rights claim']);
        Artisan::call('audio:copyright-block', ['type' => 'asset', 'id' => $asset->id, 'reason' => 'Rights claim']);
        $this->get(route('battle-audio.show', $submission, absolute: false))->assertNotFound();
        $this->get(route('battle-assets.play', $asset, absolute: false))->assertNotFound();
        Artisan::call('audio:copyright-restore', ['type' => 'submission', 'id' => $submission->id, 'reason' => 'Cleared']);
        Artisan::call('audio:copyright-restore', ['type' => 'asset', 'id' => $asset->id, 'reason' => 'Cleared']);
        $this->get(route('battle-audio.show', $submission, absolute: false))->assertOk();
        $this->get(route('battle-assets.play', $asset, absolute: false))->assertOk();

        Artisan::call('audio:copyright-block', ['type' => 'recording', 'id' => $track->id, 'reason' => 'First claim']);
        Artisan::call('audio:copyright-block', ['type' => 'recording', 'id' => $trackTwo->id, 'reason' => 'Second claim']);
        Artisan::call('audio:copyright-restore', ['type' => 'recording', 'id' => $track->id, 'reason' => 'First cleared']);
        $this->get(route('battle-audio.show', $submission, absolute: false))->assertNotFound();
        $this->actingAs($owner)->patchJson("/riffmaker/recordings/{$track->id}", ['backing_track_available' => false])->assertOk();
        Artisan::call('audio:copyright-restore', ['type' => 'recording', 'id' => $trackTwo->id, 'reason' => 'Second cleared']);
        $this->get(route('recording-audio.show', $track, absolute: false))->assertOk();
        $this->get(route('backing-tracks.index', absolute: false))->assertDontSeeText('One loop');
    }

    public function test_ordinary_audio_uploads_rely_on_the_terms_and_backing_track_opt_in_links_to_them(): void
    {
        $this->withoutVite();
        $owner = User::factory()->create(['username' => 'riffmaker']);
        $opponent = User::factory()->create(['username' => 'stringpilot']);
        $battle = Battle::issue($owner->id, $opponent->id);
        $this->actingAs($owner)->get('/riffmaker/manage?section=recordings', self::HTML)->assertOk()
            ->assertSee('href="'.route('terms').'"', false)
            ->assertDontSeeText('By uploading, you confirm that you hold all necessary rights and permissions');
        $this->actingAs($opponent)->get(route('battles.show', $battle, absolute: false), self::HTML)->assertOk()
            ->assertDontSeeText('By uploading, you confirm that you hold all necessary rights and permissions');
        $battle->update(['status' => Battle::IN_PROGRESS]);
        $this->actingAs($owner)->get(route('battles.show', $battle, absolute: false), self::HTML)->assertOk()
            ->assertDontSeeText('By uploading, you confirm that you hold all necessary rights and permissions');
        $this->get('/terms-of-service', self::HTML)->assertOk()
            ->assertSeeText('hold all necessary rights and permissions')
            ->assertSeeText('non-exclusive, worldwide, royalty-free license to host, store, reproduce, stream, display and publish')
            ->assertSeeText('When you mark a recording as available as a backing track')
            ->assertSeeText('royalty-free');
    }

    public function test_copyright_reports_are_submitted_and_blocked_profile_audio_is_not_rendered(): void
    {
        $this->withoutVite();
        $owner = User::factory()->create(['username' => 'riffmaker']);
        $listener = User::factory()->create(['username' => 'listener']);
        $recording = $this->availableRecording($owner, 'Restricted riff');

        Artisan::call('audio:copyright-block', ['type' => 'recording', 'id' => $recording->id, 'reason' => 'Reported claim']);
        $this->get('/riffmaker', self::HTML)->assertOk()
            ->assertSeeText('This audio is unavailable due to a copyright restriction.')
            ->assertDontSee('src="/media/recordings/'.$recording->id.'"', false);

        $this->from('/copyright-reports?recording='.$recording->id)->post('/copyright-reports', [
            'recording_id' => $recording->id,
            'reporter_email' => 'listener@example.com',
            'details' => 'I own the original recording and can provide documentation.',
        ])->assertRedirect(route('copyright-reports.create'))
            ->assertSessionHas('status');
        $this->assertDatabaseHas('copyright_reports', [
            'recording_id' => $recording->id,
            'reporter_email' => 'listener@example.com',
        ]);
    }

    private function availableRecording(User $owner, string $title): Recording
    {
        Storage::disk()->put("recordings/{$title}.mp3", "audio:{$title}");

        $recording = $owner->recordings()->create([
            'title' => $title,
            'audio_path' => "recordings/{$title}.mp3",
            'audio_type' => 'audio/mpeg',
            'backing_track_available' => true,
            'backing_track_license_version' => Recording::BACKING_TRACK_LICENSE_VERSION,
        ]);

        return $recording;
    }
}
