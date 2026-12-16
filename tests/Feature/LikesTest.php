<?php

namespace Tests\Feature;

use App\Models\Battle;
use App\Models\Recording;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LikesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('filesystems.default'));
        Mail::fake();
    }

    public function test_a_comment_can_be_liked_and_unliked_and_its_author_is_notified_once(): void
    {
        $author = User::factory()->create(['username' => 'comment-author']);
        $liker = User::factory()->create(['username' => 'comment-fan']);
        $battle = Battle::issue($author->id, User::factory()->create(['username' => 'opponent'])->id);
        $comment = $battle->comments()->create(['author_id' => $author->id, 'body' => 'Great take.']);
        $endpoint = "/comments/{$comment->id}/likes";

        $this->postJson($endpoint)->assertUnauthorized();
        $this->actingAs($liker)->postJson($endpoint)->assertOk()
            ->assertJsonPath('data.like_count', 1)
            ->assertJsonPath('data.liked_by_viewer', true);
        $this->postJson($endpoint)->assertOk()->assertJsonPath('data.like_count', 1);

        $this->assertDatabaseCount('likes', 1);
        $notification = $author->notifications()->where('data->title', 'Comment liked')->sole();
        $this->assertSame('@comment-fan liked your comment.', $notification->data['message']);
        $this->assertSame("/battles/{$battle->id}#comment-{$comment->id}", $notification->data['url']);
        $this->getJson("/battles/{$battle->id}/comments")
            ->assertJsonPath('data.0.like_count', 1)
            ->assertJsonPath('data.0.liked_by_viewer', true);
        $this->get("/battles/{$battle->id}", ['Accept' => 'text/html'])->assertOk()
            ->assertSee('aria-label="Unlike comment, 1 like"', false)
            ->assertSeeText('1');
        Mail::assertNothingSent();

        $this->deleteJson($endpoint)->assertOk()
            ->assertJsonPath('data.like_count', 0)
            ->assertJsonPath('data.liked_by_viewer', false);
        $this->assertDatabaseCount('likes', 0);
        $this->assertSame(1, $author->notifications()->where('data->title', 'Comment liked')->count());
        Mail::assertNothingSent();
    }

    public function test_a_recording_can_be_liked_and_its_owner_is_notified(): void
    {
        $owner = User::factory()->create(['username' => 'recording-owner']);
        $liker = User::factory()->create(['username' => 'recording-fan']);
        $recording = $owner->recordings()->create([
            'title' => 'Midnight riff',
            'audio_path' => 'recordings/midnight-riff.wav',
            'audio_type' => 'audio/wav',
        ]);
        $endpoint = "/recordings/{$recording->getRouteKey()}/likes";

        $this->actingAs($liker)->postJson($endpoint)->assertOk()
            ->assertJsonPath('data.like_count', 1)
            ->assertJsonPath('data.liked_by_viewer', true);

        $profile = $this->getJson('/guitarists/recording-owner')->assertOk();
        $profile->assertJsonPath('data.recordings.0.like_count', 1)
            ->assertJsonPath('data.recordings.0.liked_by_viewer', true);
        $this->get('/guitarists/recording-owner', ['Accept' => 'text/html'])->assertOk()
            ->assertSee('aria-label="Unlike recording, 1 like"', false)
            ->assertSeeText('1');

        $notification = $owner->notifications()->where('data->title', 'Recording liked')->sole();
        $this->assertSame('@recording-fan liked your recording “Midnight riff”.', $notification->data['message']);
        $this->assertSame("/guitarists/recording-owner#recording-{$recording->id}", $notification->data['url']);
        Mail::assertNothingSent();
    }

    public function test_people_cannot_like_their_own_content_or_like_as_a_pending_member(): void
    {
        $author = User::factory()->create(['username' => 'author']);
        $battle = Battle::issue($author->id, User::factory()->create(['username' => 'opponent'])->id);
        $comment = $battle->comments()->create(['author_id' => $author->id, 'body' => 'My comment.']);
        $recording = $author->recordings()->create([
            'title' => 'My recording',
            'audio_path' => 'recordings/mine.wav',
            'audio_type' => 'audio/wav',
        ]);
        $pending = User::factory()->create(['username' => 'pending']);
        $pending->membership_pending = true;
        $pending->save();

        $this->actingAs($author)->postJson("/comments/{$comment->id}/likes")->assertForbidden();
        $this->postJson('/recordings/'.$recording->getRouteKey().'/likes')->assertForbidden();
        $this->actingAs($pending)->postJson("/comments/{$comment->id}/likes")->assertForbidden();
        $this->postJson('/recordings/'.$recording->getRouteKey().'/likes')->assertForbidden();

        $this->assertDatabaseCount('likes', 0);
        $this->assertSame(0, $author->notifications()->count());
    }
}
