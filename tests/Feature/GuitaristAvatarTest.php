<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class GuitaristAvatarTest extends TestCase
{
    use RefreshDatabase;

    private const HTML = ['Accept' => 'text/html'];

    private const API = ['Accept' => 'application/json'];

    public function test_guests_and_other_guitarists_cannot_upload_replace_or_remove_an_avatar(): void
    {
        $this->withoutVite();
        $disk = Storage::fake(config('filesystems.default'));
        $owner = User::factory()->create(['username' => 'fretpilot']);
        $other = User::factory()->create(['username' => 'listener']);
        $profile = '/guitarists/fretpilot';
        $endpoint = "{$profile}/avatar";

        $this->post($endpoint, ['avatar' => $this->photo('png')], self::API)->assertUnauthorized();
        $this->actingAs($other)->post($endpoint, ['avatar' => $this->photo('png')], self::API)->assertForbidden();
        $this->get($profile, self::HTML)->assertOk()->assertDontSee('name="avatar"', false);
        $this->assertSame([], $disk->allFiles());

        $this->actingAs($owner)->post($endpoint, ['avatar' => $this->photo('png')], self::API)->assertNoContent();
        $original = $owner->fresh()->avatar_path;
        $disk->assertExists($original);
        Auth::logout();

        $this->post($endpoint, ['avatar' => $this->photo('jpg')], self::API)->assertUnauthorized();
        $this->deleteJson($endpoint)->assertUnauthorized();
        $this->actingAs($other)->post($endpoint, ['avatar' => $this->photo('jpg')], self::API)->assertForbidden();
        $this->deleteJson($endpoint)->assertForbidden();
        $this->assertSame($original, $owner->fresh()->avatar_path);
        $this->assertEqualsCanonicalizing([$original, 'originals/'.$original], $disk->allFiles());
    }

    public function test_an_owner_can_publish_replace_and_remove_a_public_avatar(): void
    {
        $this->withoutVite();
        $disk = Storage::fake(config('filesystems.default'));
        $owner = User::factory()->create(['username' => 'fretpilot']);
        $profile = '/guitarists/fretpilot';
        $endpoint = "{$profile}/avatar";

        $this->assertInitials($this->get($profile, self::HTML), 'FR');
        $this->actingAs($owner)->get($profile, self::HTML)->assertOk()->assertDontSee('name="avatar"', false);
        $this->get("{$profile}/manage?section=photo", self::HTML)->assertOk()->assertSee('name="avatar"', false);

        $this->post($endpoint, ['avatar' => UploadedFile::fake()->createWithContent('notes.txt', 'Not an image')], self::API)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('avatar');
        $this->post($endpoint, ['avatar' => $this->photo('png')->size(5121)], self::API)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('avatar');
        $this->assertSame([], $disk->allFiles());

        $previousUrl = null;
        $previousPath = null;
        foreach (['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'] as $extension => $type) {
            $photo = $this->photo($extension);
            if ($extension === 'png') {
                $photo->size(5120);
            }
            $this->actingAs($owner)->post($endpoint, ['avatar' => $photo], self::API)->assertNoContent();
            Auth::logout();

            $url = $this->getJson($profile)->assertOk()->json('data.avatar_url');
            $this->assertIsString($url);
            $this->get($profile, self::HTML)->assertOk()
                ->assertSee('src="'.$url.'"', false)
                ->assertDontSee('name="avatar"', false);
            $image = $this->get($url)->assertOk()->assertHeader('Content-Type', $type);
            $this->assertSame(file_get_contents(base_path("tests/Fixtures/avatar.{$extension}")), $image->streamedContent());

            $path = $owner->fresh()->avatar_path;
            $disk->assertExists($path);
            if ($previousUrl !== null) {
                $disk->assertMissing([$previousPath, 'originals/'.$previousPath]);
                $this->get($previousUrl)->assertNotFound();
            }
            $previousUrl = $url;
            $previousPath = $path;
        }

        $this->actingAs($owner)->deleteJson($endpoint)->assertNoContent();
        Auth::logout();
        $disk->assertMissing([$previousPath, 'originals/'.$previousPath]);
        $this->get($previousUrl)->assertNotFound();
        $this->getJson($profile)->assertJsonPath('data.avatar_url', null);
        $this->assertInitials($this->get($profile, self::HTML), 'FR');
    }

    private function photo(string $extension): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            "avatar.{$extension}",
            file_get_contents(base_path("tests/Fixtures/avatar.{$extension}")),
        );
    }

    private function assertInitials(TestResponse $profile, string $initials): void
    {
        $profile->assertOk()->assertDontSee('data-avatar-image', false);
        $this->assertMatchesRegularExpression('/<span[^>]*>\s*'.preg_quote($initials, '/').'\s*<\/span>/', $profile->getContent());
    }
}
