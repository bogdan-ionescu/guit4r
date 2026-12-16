<?php

namespace Tests\Feature;

use App\Models\Battle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Support\InteractsWithAudio;
use Tests\TestCase;

class ProfileFollowNotificationsTest extends TestCase
{
    use InteractsWithAudio, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('filesystems.default'));
        Mail::fake();
    }

    public function test_active_guitarists_can_follow_and_unfollow_and_profiles_show_their_network(): void
    {
        $guitarist = User::factory()->create(['username' => 'guitarist']);
        $follower = User::factory()->create(['username' => 'follower']);
        $this->get('/guitarists/guitarist/followers')->assertOk()
            ->assertSeeText('@guitarist')
            ->assertSeeText('Followers 0')
            ->assertSeeText('Following 0')
            ->assertDontSee('<h1>Followers', false)
            ->assertSeeText('No followers yet.');

        $this->postJson('/guitarists/guitarist/follow')->assertUnauthorized();
        $this->actingAs($follower)->post('/guitarists/guitarist/follow')->assertRedirect();
        $this->post('/guitarists/guitarist/follow')->assertRedirect();
        $this->assertTrue($follower->fresh()->following()->whereKey($guitarist->id)->exists());
        $newFollower = $guitarist->notifications()->where('data->title', 'New follower')->sole();
        $this->assertSame('@follower started following you.', $newFollower->data['message']);
        $this->assertSame('/guitarists/follower', $newFollower->data['url']);
        $this->assertSame(1, $guitarist->notifications()->count());
        Mail::assertNothingSent();

        $this->getJson('/guitarists/guitarist')->assertOk()
            ->assertJsonPath('data.follower_count', 1)
            ->assertJsonPath('data.following_count', 0);
        $this->get('/guitarists/guitarist', ['Accept' => 'text/html'])->assertOk()
            ->assertSeeText('1 follower')->assertSeeText('Follow');
        $this->get('/guitarists/guitarist/followers')->assertOk()
            ->assertSeeText('@follower')
            ->assertSeeText('Followers 1')
            ->assertDontSee('<h1>Followers', false);
        $this->get('/guitarists/follower/following')->assertOk()->assertSeeText('@guitarist');

        $this->delete('/guitarists/guitarist/follow')->assertRedirect();
        $this->assertFalse($follower->fresh()->following()->whereKey($guitarist->id)->exists());
        $this->getJson('/guitarists/guitarist')->assertJsonPath('data.follower_count', 0);
    }

    public function test_publishing_a_profile_recording_notifies_followers_only(): void
    {
        $guitarist = User::factory()->create(['username' => 'guitarist']);
        $follower = User::factory()->create(['username' => 'follower']);
        $stranger = User::factory()->create(['username' => 'stranger']);
        $follower->following()->attach($guitarist);

        $this->actingAs($guitarist)->post('/guitarists/guitarist/recordings', [
            'title' => 'New riff',
            'audio' => $this->wavUpload(8),
        ], ['Accept' => 'application/json'])->assertCreated();

        $notification = $follower->notifications()->where('data->title', 'New profile recording')->sole();
        $this->assertSame('@guitarist published a new recording: “New riff”.', $notification->data['message']);
        $this->assertSame('/guitarists/guitarist#recordings-title', $notification->data['url']);
        $this->assertSame(0, $stranger->notifications()->count());
        $this->assertSame(0, $guitarist->notifications()->count());
    }

    public function test_challenge_and_acceptance_notify_each_players_followers_at_their_entry_point(): void
    {
        $challenger = User::factory()->create(['username' => 'challenger']);
        $challenged = User::factory()->create(['username' => 'challenged']);
        $challengerFollower = User::factory()->create(['username' => 'challenger-fan']);
        $challengedFollower = User::factory()->create(['username' => 'challenged-fan']);
        $challengerFollower->following()->attach($challenger);
        $challengedFollower->following()->attach($challenged);

        $challenge = $this->actingAs($challenger)->postJson('/battles', [
            'opponent_username' => $challenged->username,
        ])->assertCreated();
        $battleId = $challenge->json('data.id');
        $battlePath = route('battles.show', Battle::findOrFail($battleId), absolute: false);

        $sent = $challengerFollower->notifications()->where('data->title', 'Battle challenge sent')->sole();
        $this->assertSame("@challenger challenged @challenged to a battle.", $sent->data['message']);
        $this->assertSame($battlePath, $sent->data['url']);
        $this->assertSame(0, $challengedFollower->notifications()->count());

        $this->actingAs($challenged)->postJson("/battles/{$battleId}/accept")->assertOk();
        $joined = $challengedFollower->notifications()->where('data->title', 'Joined a battle')->sole();
        $this->assertSame("@challenged joined a battle with @challenger.", $joined->data['message']);
        $this->assertSame($battlePath, $joined->data['url']);
        $this->assertSame(1, $challengerFollower->notifications()->count());

        $declined = $this->actingAs($challenger)->postJson('/battles', [
            'opponent_username' => $challenged->username,
        ])->assertCreated()->json('data.id');
        $this->actingAs($challenged)->postJson("/battles/{$declined}/decline")->assertOk();
        $this->assertSame(1, $challengedFollower->notifications()->where('data->title', 'Joined a battle')->count());
    }

    public function test_published_takes_and_voting_start_notify_followers_once_per_battle_event(): void
    {
        $challenger = User::factory()->create(['username' => 'challenger']);
        $challenged = User::factory()->create(['username' => 'challenged']);
        $challengerFollower = User::factory()->create(['username' => 'challenger-fan']);
        $challengedFollower = User::factory()->create(['username' => 'challenged-fan']);
        $sharedFollower = User::factory()->create(['username' => 'shared-fan']);
        $challengerFollower->following()->attach($challenger);
        $challengedFollower->following()->attach($challenged);
        $sharedFollower->following()->attach([$challenger->id, $challenged->id]);

        $battle = Battle::issue($challenger->id, $challenged->id);
        $this->actingAs($challenged)->postJson("/battles/{$battle->id}/accept")->assertOk();
        $challengerFollower->notifications()->delete();
        $challengedFollower->notifications()->delete();
        $sharedFollower->notifications()->delete();

        $turns = [[$challenger, 1], [$challenged, 1], [$challenger, 2], [$challenged, 2]];
        foreach ($turns as $index => [$guitarist, $round]) {
            $this->actingAs($guitarist)->post("/battles/{$battle->id}/submissions", [
                'round' => $round,
                'audio' => $this->wavUpload($index + 1),
            ], ['Accept' => 'application/json'])->assertCreated();
            if ($index === 2) {
                foreach ([$challengerFollower, $challengedFollower, $sharedFollower] as $follower) {
                    $this->assertSame(0, $follower->notifications()->where('data->title', 'Voting is open')->count());
                }
            }
        }

        $path = route('battles.show', $battle, absolute: false);
        foreach ([[$challengerFollower, 2], [$challengedFollower, 2], [$sharedFollower, 4]] as [$follower, $expectedTakeCount]) {
            $takeNotifications = $follower->notifications()->where('data->title', 'New battle take')->get();
            $this->assertCount($expectedTakeCount, $takeNotifications);
            $this->assertSame($path, $takeNotifications->last()->data['url']);
            $this->assertSame(1, $follower->notifications()->where('data->title', 'Voting is open')->count());
            $voting = $follower->notifications()->where('data->title', 'Voting is open')->sole();
            $this->assertSame('@challenger and @challenged’s battle.', substr($voting->data['message'], strlen('Voting is open for ')));
            $this->assertSame($path, $voting->data['url']);
        }
    }
}
