<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Tests\Support\InteractsWithAudio;
use Tests\TestCase;

class GuitaristProfileTest extends TestCase
{
    use InteractsWithAudio, RefreshDatabase;

    private const HTML = ['Accept' => 'text/html'];

    public function test_the_owner_can_publish_and_clear_optional_profile_fields(): void
    {
        $this->withoutVite();
        $owner = User::factory()->create(['username' => 'fretpilot']);
        $url = '/fretpilot';
        $fields = [
            'bio' => "I play <slide> guitar.\nI write instrumentals.",
            'location' => 'Bucharest, Romania',
            'external_url' => 'https://example.test/music',
        ];

        $this->actingAs($owner)->patchJson($url, $fields)->assertNoContent();
        Auth::logout();

        $public = $this->getJson($url)->assertOk();
        foreach ($fields as $field => $value) {
            $public->assertJsonPath("data.{$field}", $value);
        }
        $this->get($url, self::HTML)->assertOk()
            ->assertSee(e($fields['bio']), false)
            ->assertDontSee('<slide>', false)
            ->assertSeeText($fields['location'])
            ->assertSee('href="'.$fields['external_url'].'"', false)
            ->assertDontSeeText('Save profile');

        $this->actingAs($owner)->patchJson($url, array_fill_keys(array_keys($fields), ''))->assertNoContent();
        Auth::logout();

        $cleared = $this->getJson($url)->assertOk()->assertJsonStructure(['data' => array_keys($fields)]);
        foreach ($fields as $field => $value) {
            $cleared->assertJsonPath("data.{$field}", null);
        }
        $this->get($url, self::HTML)->assertOk()
            ->assertDontSeeText($fields['location'])
            ->assertDontSeeText('I write instrumentals.')
            ->assertDontSee('href="'.$fields['external_url'].'"', false);
    }

    public function test_profile_edits_require_ownership_and_an_http_or_https_link(): void
    {
        $owner = User::factory()->create(['username' => 'fretpilot']);
        $other = User::factory()->create(['username' => 'another']);
        $url = '/fretpilot';

        $this->patchJson($url, ['bio' => 'Guest edit'])->assertUnauthorized();
        $this->getJson("{$url}/manage?section=invitations")->assertUnauthorized();
        $this->actingAs($other)->patchJson($url, ['bio' => 'Unauthorized edit'])->assertForbidden();
        $this->getJson("{$url}/manage?section=invitations")->assertForbidden();

        $this->actingAs($owner)->patchJson($url, ['external_url' => 'http://example.test'])->assertNoContent();
        foreach (['javascript:alert(1)', 'ftp://example.test/music', '/relative'] as $invalid) {
            $this->patchJson($url, ['external_url' => $invalid])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('external_url');
        }

        $this->getJson($url)->assertOk()
            ->assertJsonPath('data.bio', null)
            ->assertJsonPath('data.external_url', 'http://example.test');
    }

    public function test_a_signed_in_visitor_can_open_the_existing_challenge_form_prefilled(): void
    {
        $this->withoutVite();
        $owner = User::factory()->create(['username' => 'fretpilot']);
        $visitor = User::factory()->create(['username' => 'another']);
        $url = '/fretpilot';
        $challenge = '/battles/challenge?opponent=fretpilot';

        $this->get($url, self::HTML)->assertOk()->assertDontSee('href="'.$challenge.'"', false);
        $this->actingAs($owner)->get($url, self::HTML)->assertOk()->assertDontSee('href="'.$challenge.'"', false);
        $this->actingAs($visitor)->get($url, self::HTML)->assertOk()->assertSee('href="'.$challenge.'"', false);
        $this->get($challenge, self::HTML)->assertOk()
            ->assertSeeText('Selected @fretpilot')
            ->assertSee('value="fretpilot"', false);
    }

    public function test_a_standalone_recording_exposes_optional_metadata_without_replacing_audio_on_edit(): void
    {
        $this->withoutVite();
        $disk = Storage::fake(config('filesystems.default'));
        $owner = User::factory()->create(['username' => 'fretpilot']);
        $other = User::factory()->create(['username' => 'another']);
        $profile = '/fretpilot';
        $metadata = [
            'description' => 'Fingerpicked verse recorded live.',
            'tuning' => 'Open D',
            'musical_key' => 'E minor',
            'bpm' => 120,
            'gear' => 'Telecaster into a small tube amp',
        ];

        $this->actingAs($owner)->get($profile, self::HTML)->assertOk()
            ->assertSeeText('Manage profile')->assertDontSeeText('Upload recording');
        $this->get("{$profile}/manage", self::HTML)->assertOk()
            ->assertSeeText('Save profile')->assertDontSeeText('Upload recording');
        $this->get("{$profile}/manage?section=recordings", self::HTML)->assertOk()
            ->assertSeeText('Upload recording')->assertDontSeeText('Save profile');
        $created = $this->post("{$profile}/recordings", [
            'title' => 'Room take',
            'audio' => $this->wavUpload(29),
            ...$metadata,
        ], ['Accept' => 'application/json'])->assertCreated();
        $id = $created->json('data.id');
        $audio = $created->json('data.audio_url');
        $files = $disk->allFiles('recordings');
        $this->assertCount(1, $files);
        foreach ($metadata as $field => $value) {
            $created->assertJsonPath("data.{$field}", $value);
        }

        $edit = "{$profile}/recordings/{$id}";
        $this->actingAs($other)->patchJson($edit, ['tuning' => 'Drop C'])->assertForbidden();
        Auth::logout();
        $this->patchJson($edit, ['tuning' => 'Drop C'])->assertUnauthorized();
        $this->get($profile, self::HTML)->assertOk()
            ->assertSeeInOrder(['id="profile-battles-title"', 'Recordings', 'Room take', $metadata['description'], $metadata['tuning'], $metadata['musical_key'], $metadata['gear']], false)
            ->assertSee('class="backing-track-tempo">120 BPM', false)
            ->assertDontSeeText('Upload recording');

        $this->actingAs($owner)->patchJson($edit, ['tuning' => 'Drop D', 'musical_key' => 'A minor', 'bpm' => 126, 'gear' => ''])
            ->assertOk()
            ->assertJsonPath('data.description', $metadata['description'])
            ->assertJsonPath('data.tuning', 'Drop D')
            ->assertJsonPath('data.musical_key', 'A minor')
            ->assertJsonPath('data.bpm', 126)
            ->assertJsonPath('data.gear', null)
            ->assertJsonPath('data.title', 'Room take')
            ->assertJsonPath('data.audio_url', $audio);
        $this->assertSame($files, $disk->allFiles('recordings'));

        Auth::logout();
        $this->get($profile, self::HTML)->assertOk()
            ->assertSeeText('Drop D')->assertSeeText('A minor')->assertSee('class="backing-track-tempo">126 BPM', false)
            ->assertDontSeeText($metadata['gear']);
        $this->assertPlayableAudio($audio, 29);
    }

    public function test_older_standalone_recordings_without_metadata_still_play(): void
    {
        $this->withoutVite();
        $disk = Storage::fake(config('filesystems.default'));
        $owner = User::factory()->create(['username' => 'fretpilot']);
        $path = 'recordings/older-solo.wav';
        $disk->put($path, $this->wavBytes(31));
        $owner->recordings()->create([
            'title' => 'Older solo',
            'audio_path' => $path,
            'audio_type' => 'audio/wav',
        ]);

        $profile = '/fretpilot';
        $response = $this->getJson($profile)->assertOk()
            ->assertJsonStructure(['data' => ['recordings' => [['description', 'tuning', 'musical_key', 'bpm', 'gear']]]]);
        foreach (['description', 'tuning', 'musical_key', 'bpm', 'gear'] as $field) {
            $response->assertJsonPath("data.recordings.0.{$field}", null);
        }
        $audio = $response->json('data.recordings.0.audio_url');

        $this->get($profile, self::HTML)->assertOk()
            ->assertSee('src="'.$audio.'"', false)
            ->assertSee('data-play-url="'.$audio.'/plays"', false)
            ->assertSeeText('Older solo')
            ->assertDontSeeText('Tuning')
            ->assertDontSeeText('Key')
            ->assertDontSeeText('Gear');
        $this->assertPlayableAudio($audio, 31, legacyWav: true);
        $this->getJson($profile)->assertJsonPath('data.recordings.0.play_count', 0);
        $this->postJson($audio.'/plays')->assertNoContent();
        $this->getJson($profile)->assertJsonPath('data.recordings.0.play_count', 1);
        $this->get($profile, self::HTML)->assertOk()->assertSeeText('1 play');
    }
}
