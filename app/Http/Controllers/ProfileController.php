<?php

namespace App\Http\Controllers;

use App\Models\Battle;
use App\Models\Recording;
use App\Models\User;
use App\Services\AudioStorage;
use App\Services\AvatarStorage;
use App\Services\CopyrightAudioRestrictions;
use App\Services\GuitaristRatings;
use App\Services\NotificationPreferences;
use App\Services\ProfileParticipationMetrics;
use App\Services\RecruitmentMetrics;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use PostHog\Laravel\Facades\PostHog;

class ProfileController extends Controller
{
    private const MEMBER_SORTS = [
        'rank' => 'Rank',
        'username' => 'Username',
        'last_seen' => 'Last seen',
        'battle_responsiveness' => 'Battle response',
        'voting_participation' => 'Voting participation',
        'recruits' => 'Recruits',
        'backing_tracks' => 'Backing tracks',
        'overall_rating' => 'Overall',
        'precision_rating' => 'Precision',
        'rhythm_rating' => 'Rhythm',
        'feel_rating' => 'Feel',
        'phrasing_rating' => 'Phrasing',
        'creativity_rating' => 'Creativity',
    ];

    public function index(Request $request, ProfileParticipationMetrics $participationMetrics, RecruitmentMetrics $recruitmentMetrics, GuitaristRatings $guitaristRatings): View
    {
        $guitarists = User::query()->whereNotNull('username');
        $sort = $request->query('sort', 'rank');
        if (! is_string($sort) || ! array_key_exists($sort, self::MEMBER_SORTS)) {
            $sort = 'rank';
        }
        $defaultDirection = in_array($sort, ['username', 'rank'], true) ? 'asc' : 'desc';
        $direction = $request->query('direction', $defaultDirection);
        if (! is_string($direction) || ! in_array($direction, ['asc', 'desc'], true)) {
            $direction = $defaultDirection;
        }

        $memberQuery = (clone $guitarists)->where('membership_pending', false);
        $allMembers = $memberQuery->orderBy('username')->get();
        $memberMetrics = $participationMetrics->calculateForMembers($allMembers);
        $ratingMetrics = $guitaristRatings->calculate();

        foreach ($allMembers as $member) {
            $member->directory_metrics = $memberMetrics[$member->id];
            $member->rating_metrics = $ratingMetrics[$member->id] ?? [
                'rank' => null, 'glicko_rating' => null, 'overall' => null, 'skills' => [], 'scored_battles' => 0,
            ];
        }
        $recruitCounts = $recruitmentMetrics->countsFor($allMembers);
        $backingTrackCounts = Recording::availableForBattles()
            ->whereIn('user_id', $allMembers->modelKeys())
            ->selectRaw('user_id, COUNT(*) AS contribution_count')
            ->groupBy('user_id')
            ->pluck('contribution_count', 'user_id');
        foreach ($allMembers as $member) {
            $member->recruits_count = $recruitCounts[$member->id];
            $member->backing_track_count = (int) ($backingTrackCounts[$member->id] ?? 0);
        }

        $allMembers = $allMembers->sort(function (User $left, User $right) use ($sort, $direction): int {
            if ($sort === 'username') {
                $comparison = strcasecmp($left->username, $right->username);

                return $direction === 'desc' ? -$comparison : $comparison;
            }

            $leftScore = $this->memberSortValue($left, $sort);
            $rightScore = $this->memberSortValue($right, $sort);

            if ($leftScore === null || $rightScore === null) {
                return match (true) {
                    $leftScore === null && $rightScore !== null => 1,
                    $leftScore !== null && $rightScore === null => -1,
                    default => strcasecmp($left->username, $right->username),
                };
            }

            $comparison = $leftScore <=> $rightScore;
            if ($direction === 'desc') {
                $comparison = -$comparison;
            }

            return $comparison ?: strcasecmp($left->username, $right->username);
        })->values();

        $perPage = 24;
        $page = LengthAwarePaginator::resolveCurrentPage();
        $members = new LengthAwarePaginator(
            $allMembers->forPage($page, $perPage)->values(),
            $allMembers->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => ['sort' => $sort, 'direction' => $direction]],
        );

        return view('guitarists.index', [
            'members' => $members,
            'pendingCount' => $guitarists->where('membership_pending', true)->count(),
            'sort' => $sort,
            'sorts' => self::MEMBER_SORTS,
            'direction' => $direction,
        ]);
    }

    public function show(Request $request, User $guitarist, AudioStorage $audio, ProfileParticipationMetrics $participationMetrics, RecruitmentMetrics $recruitmentMetrics, GuitaristRatings $guitaristRatings): JsonResponse|View
    {
        $html = $request->prefers(['application/json', 'text/html']) === 'text/html';
        $inviter = $guitarist->receivedInvitation()->with('sender')->first()?->sender;
        $recruitsCount = $recruitmentMetrics->countsFor(collect([$guitarist]))[$guitarist->id];
        $attribution = [
            'username' => $guitarist->username,
            'deleted' => $guitarist->trashed(),
            'invited_by' => $inviter ? $this->profileLink($inviter) : null,
            'invitations' => $guitarist->sentInvitations()
                ->whereNotNull('redeemed_by_id')->whereNotNull('redeemed_at')
                ->whereHas('recipient', fn (Builder $query) => $query
                    ->whereNotNull('username')
                    ->where('membership_pending', false)
                    ->whereNull('deleted_at'))
                ->with('recipient')->orderBy('id')->get()
                ->map(fn ($invitation) => $this->profileLink($invitation->recipient)),
            'recruits_count' => $recruitsCount,
        ];

        if ($guitarist->trashed()) {
            return $html
                ? view('guitarists.deleted', ['profile' => $attribution])
                : response()->json(['data' => $attribution]);
        }

        $time = now();
        $battles = Battle::query()
            ->where(fn (Builder $query) => $query
                ->where('challenger_id', $guitarist->id)
                ->orWhere('challenged_id', $guitarist->id))
            ->whereIn('status', [Battle::IN_PROGRESS, Battle::VOTING])
            ->with(['challenger', 'challenged'])
            ->withResultTotals()
            ->latest('id')
            ->get()
            ->map(function (Battle $battle) use ($guitarist, $time, $html) {
                $status = $battle->statusAt($time);
                $opponent = $battle->challenger_id === $guitarist->id ? $battle->challenged : $battle->challenger;

                return [
                    'id' => $battle->id,
                    'url' => route('battles.show', $battle, absolute: false),
                    'opponent' => $opponent->username,
                    'status' => $status,
                    'result' => $status === Battle::CONCLUDED ? $battle->result() : null,
                ] + ($html ? ['players' => [$battle->challenger, $battle->challenged]] : []);
            })
            ->sortBy(fn (array $battle) => match ($battle['status']) {
                Battle::VOTING => 0,
                Battle::IN_PROGRESS => 1,
                Battle::CONCLUDED => 2,
            })
            ->values();

        $data = $attribution + $this->details($guitarist) + [
            'visit_count' => (int) $guitarist->profile_visit_count,
            'follower_count' => $guitarist->followers()->count(),
            'following_count' => $guitarist->following()->count(),
            'is_following' => $request->user()
                ? $request->user()->following()->whereKey($guitarist->id)->exists()
                : false,
            'recordings' => $this->recordings($guitarist, $html ? $audio : null),
            'battles' => $battles,
            'completed_battles' => $battles->where('status', Battle::CONCLUDED)
                ->map(fn (array $battle) => Arr::only($battle, ['id', 'url', 'result']))->values(),
            'participation' => $participationMetrics->calculate($guitarist),
            'ratings' => $guitaristRatings->calculate()[$guitarist->id] ?? [
                'rank' => null, 'glicko_rating' => null, 'overall' => null, 'skills' => [], 'scored_battles' => 0,
            ],
        ];

        if ($html) {
            if ($request->isMethod('GET')) {
                $counter = User::whereKey($guitarist->id)->toBase();
                $counter->increment('profile_visit_count');
                $data['visit_count'] = (int) $counter->value('profile_visit_count');
            }

            return view('guitarists.show', [
                'profile' => $data,
                'guitarist' => $guitarist,
            ]);
        }

        return response()->json(['data' => $data]);
    }

    private function memberSortValue(User $member, string $sort): int|float|null
    {
        if ($sort === 'last_seen') {
            return $member->last_seen_at?->getTimestamp();
        }
        if ($sort === 'recruits') {
            return $member->recruits_count;
        }
        if ($sort === 'backing_tracks') {
            return $member->backing_track_count;
        }
        if ($sort === 'battle_responsiveness' || $sort === 'voting_participation') {
            return $member->directory_metrics[$sort]['percentage'];
        }
        if ($sort === 'rank') {
            return $member->rating_metrics['rank'];
        }
        if ($sort === 'overall_rating') {
            return $member->rating_metrics['overall'];
        }
        $skill = str_replace('_rating', '', $sort);

        return $member->rating_metrics['skills'][$skill] ?? null;
    }

    public function network(Request $request, User $guitarist, string $direction): View
    {
        abort_unless(in_array($direction, ['followers', 'following'], true), 404);

        $members = ($direction === 'followers' ? $guitarist->followers() : $guitarist->following())
            ->whereNotNull('users.username')
            ->orderBy('users.username')
            ->simplePaginate(24);

        return view('guitarists.network', [
            'guitarist' => $guitarist,
            'direction' => $direction,
            'members' => $members,
            'followerCount' => $guitarist->followers()->count(),
            'followingCount' => $guitarist->following()->count(),
        ]);
    }

    public function manage(Request $request, User $guitarist, AudioStorage $audio, NotificationPreferences $notificationPreferences): View
    {
        $sections = [
            'profile' => 'Profile',
            'photo' => 'Photo',
            'recordings' => 'Recordings',
            'invitations' => 'Invitations',
            'password' => 'Password',
            'notifications' => 'Notifications',
        ];
        if (! $guitarist->isActiveGuitarist()) {
            unset($sections['invitations']);
        }

        $section = $request->query('section', 'profile');
        abort_unless(is_string($section) && isset($sections[$section]), 404);

        $data = match ($section) {
            'recordings' => ['profile' => ['recordings' => $this->recordings($guitarist, $audio)]],
            'invitations' => ['pendingInvitations' => $guitarist->sentInvitations()
                ->whereNull('redeemed_by_id')->latest('id')->get()],
            'password' => [],
            'notifications' => ['notificationPreferences' => $notificationPreferences->forUser($guitarist)],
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
            'accepts_challenges' => $guitarist->accepts_challenges,
            'membership_pending' => $guitarist->membership_pending,
        ];
    }

    private function recordings(User $guitarist, ?AudioStorage $audio): Collection
    {
        $recordings = $guitarist->recordings()->withCount('likes');
        if ($viewerId = Auth::id()) {
            $recordings->withExists(['likes as liked_by_viewer' => fn (Builder $query) => $query->where('user_id', $viewerId)]);
        }

        $restrictions = app(CopyrightAudioRestrictions::class);

        return $recordings->latest('id')->get()->map(function (Recording $recording) use ($restrictions, $audio): array {
            $canAccess = $restrictions->canAccessRecording($recording);
            $data = array_merge($recording->publicData(), [
                'like_url' => route('recordings.likes.store', $recording, absolute: false),
                'copyright_blocked' => ! $canAccess,
                'audio_url' => $canAccess ? route('recording-audio.show', $recording, absolute: false) : null,
                'backing_track_battles' => $recording->battles()->with(['challenger', 'challenged'])->get()->map(fn (Battle $battle) => [
                    'id' => $battle->id,
                    'url' => route('battles.show', $battle, absolute: false),
                    'challenger' => $battle->challenger->username,
                    'challenged' => $battle->challenged->username,
                ])->all(),
            ]);

            if ($audio && $canAccess) {
                $data['play_url'] = route('recording-audio.plays', $recording, absolute: false);
                $data['wav_url'] = route('recording-audio.original', $recording, absolute: false);
            }

            return $data;
        });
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
            'accepts_challenges' => ['sometimes', 'required', 'boolean'],
        ]);

        DB::transaction(fn () => User::lockForMutation($guitarist->id)->update($data));

        return response()->noContent();
    }

    public function destroy(Request $request, User $guitarist, AudioStorage $audio, AvatarStorage $avatars): Response
    {
        [$paths, $avatar] = DB::transaction(function () use ($guitarist) {
            $owner = User::lockForMutation($guitarist->id);
            $recordings = $owner->recordings()->get();
            $paths = $recordings->filter(fn (Recording $recording) => ! $recording->battles()->exists())
                ->pluck('audio_path')->all();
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

        // Capture before logout, while the request still has a signed-in user.
        PostHog::capture('account_deleted', [
            'recordings_deleted' => count($paths),
            'had_avatar' => $avatar !== null,
        ]);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
