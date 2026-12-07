<?php

namespace App\Http\Controllers;

use App\Models\Battle;
use App\Models\User;
use App\Services\AudioStorage;
use App\Services\AvatarStorage;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ProfileController extends Controller
{
    public function show(Request $request, User $guitarist): JsonResponse|View
    {
        $html = $request->prefers(['application/json', 'text/html']) === 'text/html';
        $inviter = $guitarist->receivedInvitation()->with('sender')->first()?->sender;
        $attribution = [
            'username' => $guitarist->username,
            'deleted' => $guitarist->trashed(),
            'invited_by' => $inviter ? $this->profileLink($inviter) : null,
            'invitations' => $guitarist->sentInvitations()
                ->whereNotNull('redeemed_by_id')->with('recipient')->orderBy('id')->get()
                ->map(fn ($invitation) => $this->profileLink($invitation->recipient)),
        ];

        if ($guitarist->trashed()) {
            return $html
                ? view('guitarists.deleted', ['profile' => $attribution])
                : response()->json(['data' => $attribution]);
        }

        $completed = Battle::query()
            ->where(fn (Builder $query) => $query
                ->where('challenger_id', $guitarist->id)
                ->orWhere('challenged_id', $guitarist->id))
            ->withStatus(Battle::CONCLUDED, now())
            ->withResultTotals()
            ->latest('id')
            ->get();

        $data = $attribution + $this->details($guitarist) + [
            'recordings' => $this->recordings($guitarist),
            'completed_battles' => $completed->map(fn (Battle $battle) => [
                'id' => $battle->id,
                'url' => route('battles.show', $battle, absolute: false),
                'result' => $battle->result(),
            ]),
        ];

        if ($html) {
            return view('guitarists.show', [
                'profile' => $data,
                'guitarist' => $guitarist,
            ]);
        }

        return response()->json(['data' => $data]);
    }

    public function manage(Request $request, User $guitarist): View
    {
        $sections = [
            'profile' => 'Profile',
            'photo' => 'Photo',
            'recordings' => 'Recordings',
            'invitations' => 'Invitations',
        ];
        $section = $request->query('section', 'profile');
        abort_unless(is_string($section) && isset($sections[$section]), 404);

        $data = match ($section) {
            'recordings' => ['profile' => ['recordings' => $this->recordings($guitarist)]],
            'invitations' => ['pendingInvitations' => $guitarist->sentInvitations()
                ->whereNull('redeemed_by_id')->latest('id')->get()],
            default => ['profile' => $this->details($guitarist)],
        };

        return view('guitarists.manage', $data + compact('guitarist', 'sections', 'section'));
    }

    private function details(User $guitarist): array
    {
        return [
            'avatar_url' => $guitarist->avatarUrl(),
            'bio' => $guitarist->bio,
            'location' => $guitarist->location,
            'external_url' => $guitarist->external_url,
        ];
    }

    private function recordings(User $guitarist): Collection
    {
        return $guitarist->recordings()->latest('id')->get()->map->publicData();
    }

    private function profileLink(User $guitarist): array
    {
        return [
            'username' => $guitarist->username,
            'url' => route('guitarists.show', $guitarist->username, absolute: false),
        ];
    }

    public function update(Request $request, User $guitarist): Response
    {
        $data = $request->validate([
            'bio' => ['nullable', 'string', 'max:2000'],
            'location' => ['nullable', 'string', 'max:120'],
            'external_url' => ['nullable', 'string', 'max:2048', 'url:http,https'],
        ]);

        DB::transaction(fn () => User::lockForMutation($guitarist->id)->update($data));

        return response()->noContent();
    }

    public function destroy(Request $request, User $guitarist, AudioStorage $audio, AvatarStorage $avatars): Response
    {
        [$paths, $avatar] = DB::transaction(function () use ($guitarist) {
            $owner = User::lockForMutation($guitarist->id);
            $paths = $owner->recordings()->pluck('audio_path')->all();
            $avatar = $owner->avatar_path;
            $owner->recordings()->delete();
            $owner->avatar_path = null;
            $owner->avatar_mime_type = null;
            $owner->save();
            $owner->delete();

            return [$paths, $avatar];
        });

        $audio->delete($paths);
        $avatars->delete($avatar);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
