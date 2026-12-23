<?php

namespace App\Http\Controllers;

use App\Mail\BattleChallengeMail;
use App\Models\Battle;
use App\Models\BattleBallot;
use App\Models\BattleSubmission;
use App\Models\BattleSubmissionReplacement;
use App\Models\Recording;
use App\Models\User;
use App\Notifications\PlayerActivity;
use App\Services\AudioStorage;
use App\Services\CopyrightAudioRestrictions;
use App\Services\GuitaristInvitations;
use App\Services\NotificationEmailDelivery;
use App\Services\ProfileActivityNotifications;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use PostHog\Laravel\Facades\PostHog;

class BattleController extends Controller
{
    public function create(Request $request): View
    {
        $opponent = $request->query('opponent');
        $selectedOpponent = is_string($opponent)
            ? User::query()
                ->where('username', $opponent)
                ->where('accepts_challenges', true)
                ->where('id', '<>', $request->user()->id)
                ->first()
            : null;

        return view('battles.challenge', [
            'selectedOpponent' => $selectedOpponent,
        ]);
    }

    public function opponents(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['required', 'string', 'min:1', 'max:32'],
        ]);
        $query = trim($data['q']);

        if ($query === '') {
            return response()->json(['data' => []]);
        }

        $opponents = User::query()
            ->whereNotNull('username')
            ->where('accepts_challenges', true)
            ->where('id', '<>', $request->user()->id)
            ->where('username', 'like', '%'.$query.'%')
            ->orderByRaw('CASE WHEN last_seen_at IS NULL THEN 1 ELSE 0 END')
            ->orderByDesc('last_seen_at')
            ->orderBy('username')
            ->limit(8)
            ->get();

        return response()->json(['data' => $opponents->map(fn (User $opponent) => [
            'username' => $opponent->username,
            'avatar_url' => $opponent->avatarUrl(),
            'initials' => strtoupper(substr($opponent->username, 0, 2)),
            'active_recently' => $opponent->last_seen_at?->gte(now()->subDays(7)) ?? false,
        ])]);
    }

    public function index(Request $request): JsonResponse|View
    {
        $html = $request->prefers(['application/json', 'text/html']) === 'text/html';
        $statusValues = array_keys(Battle::STATUS_LABELS);
        if ($html) {
            $statusValues[] = 'all';
        }
        $filters = $request->validate([
            'status' => $html
                ? ['nullable', Rule::in($statusValues)]
                : [Rule::in(array_keys(Battle::STATUS_LABELS))],
        ]);
        $time = now();
        $query = Battle::query();
        $mine = $html && $request->boolean('mine') && (bool) $request->user()?->isActiveGuitarist();

        $status = $filters['status'] ?? ($html ? 'all' : null);
        if ($status !== null && $status !== 'all') {
            $query->withStatus($status, $time);
        }

        if ($mine) {
            $userId = $request->user()->id;
            $query->where(fn ($battles) => $battles
                ->where('challenger_id', $userId)
                ->orWhere('challenged_id', $userId));
        }

        $query->latest('id');

        if ($html) {
            $query->with(['challenger', 'challenged'])->withCount(['submissions', 'comments', 'ballots']);

            return view('battles.index', [
                'myBattleTasks' => $request->user()?->isActiveGuitarist()
                    ? $this->myBattleTasks($request->user())
                    : collect(),
                'myActiveBattleCount' => $request->user()?->isActiveGuitarist()
                    ? $this->myActiveBattleCount($request->user())
                    : 0,
                'battles' => $query->paginate(20)->withQueryString(),
                'statuses' => Battle::STATUS_LABELS,
                'status' => $status ?? 'all',
                'mine' => $mine,
                'canFilterMine' => (bool) $request->user()?->isActiveGuitarist(),
                'time' => $time,
            ]);
        }

        $battles = $query->get()->map(fn (Battle $battle) => [
            'id' => $battle->id,
            'status' => $battle->statusAt($time),
        ]);

        return response()->json(['data' => $battles]);
    }

    public function store(Request $request, GuitaristInvitations $invitations, NotificationEmailDelivery $emails, ProfileActivityNotifications $activity): JsonResponse
    {
        $data = $request->validate([
            'opponent_username' => ['nullable', 'required_without:opponent_email', 'prohibits:opponent_email', 'string'],
            'opponent_email' => ['nullable', 'required_without:opponent_username', 'email', 'max:255'],
        ]);
        $challenger = $request->user();
        $email = isset($data['opponent_email']) ? Str::lower($data['opponent_email']) : null;

        if ($email !== null) {
            $challenged = User::withTrashed()->withEmail($email)->first();
            if (! $challenged) {
                PostHog::capture('battle_challenge_sent', ['opponent_type' => 'email_invitee']);

                return response()->json(['data' => $invitations->issue($challenger, $email, challenge: true)], 201);
            }
        } else {
            $challenged = User::where('username', $data['opponent_username'])->first();
        }

        if (! $challenged || $challenged->trashed() || $challenged->is($challenger)) {
            throw ValidationException::withMessages([
                $email === null ? 'opponent_username' : 'opponent_email' => 'Choose another guitarist with a public profile.',
            ]);
        }

        [$battle, $activated] = DB::transaction(function () use ($challenger, $challenged, $email, $invitations) {
            $opponent = User::lockForMutation($challenged->id);
            if (! $opponent->accepts_challenges) {
                throw ValidationException::withMessages([
                    $email === null ? 'opponent_username' : 'opponent_email' => 'This guitarist is not accepting battle challenges.',
                ]);
            }

            $activated = $invitations->activate($challenger, $opponent, challenge: true);

            $battle = Battle::issue($challenger->id, $opponent->id);

            return [$battle, $activated];
        });
        $challengeNotification = PlayerActivity::challenge($challenger, $battle, $activated);
        $challenged->notify($challengeNotification);
        $activity->challengedSomeone($challenger, $challenged, $battle);
        $link = $battle->shareUrl();
        $sent = $emails->send($challenged, $challengeNotification, new BattleChallengeMail($challenger->username, $link, $activated));
        PostHog::capture('battle_challenge_sent', [
            'opponent_type' => 'member',
            'battle_id' => $battle->id,
            'activated_pending_member' => $activated,
        ]);

        return response()->json(['data' => $this->summary($battle) + ['battle_url' => $link, 'mail_sent' => $sent]], 201);
    }

    public function show(Request $request, Battle $battle, AudioStorage $audio, CopyrightAudioRestrictions $restrictions): JsonResponse|View
    {
        // A later upload cannot change the turn history in this response.
        $battle = Battle::whereKey($battle->id)->with(['challenger', 'challenged'])->withCount('submissions')->firstOrFail();
        $submissions = $battle->submissions()->where('turn', '<=', $battle->submissions_count)->orderBy('turn')->get();
        $replacementRequest = $battle->submissionReplacements()
            ->where('status', BattleSubmissionReplacement::PENDING)
            ->with(['submission', 'requester'])
            ->first();
        $summary = $this->summary($battle);
        $hasBlockedBackingTracks = $restrictions->battleHasBlockedBackingTracks($battle);
        $backingTracks = $battle->backingTracks()->get()->map(function (Recording $recording) use ($restrictions, $hasBlockedBackingTracks): array {
            $blocked = $hasBlockedBackingTracks || $restrictions->isBlocked($recording);
            $owner = $recording->owner;

            return [
                'id' => $recording->id,
                'title' => $recording->title,
                'description' => $recording->description,
                'tuning' => $recording->tuning,
                'musical_key' => $recording->musical_key,
                'bpm' => $recording->bpm,
                'gear' => $recording->gear,
                'copyright_blocked' => $blocked,
                'audio_url' => $blocked ? null : route('recording-audio.show', $recording, absolute: false),
                'play_url' => $blocked ? null : route('recording-audio.plays', $recording, absolute: false),
                'download_url' => $blocked ? null : route('recording-audio.download', $recording, absolute: false),
                'author_username' => $owner?->username ?? 'Deleted guitarist',
                'author_url' => $owner?->username ? route('guitarists.show', $owner->username, absolute: false) : null,
            ];
        });
        $attachedRecordingIds = $backingTracks->pluck('id');
        $eligibleBackingTracks = $battle->allowsAssetUploads() && ! $hasBlockedBackingTracks
            ? Recording::availableForBattles()->with('owner')->orderBy('title')->get()
            : collect();
        $eligibleBackingTracks = $eligibleBackingTracks->reject(fn (Recording $recording) => $attachedRecordingIds->contains($recording->id))->values();
        $nextTurn = $summary['status'] === Battle::IN_PROGRESS
            ? $battle->turnDetails($battle->submissions_count + 1)
            : null;
        $data = $summary + [
            'participants' => [
                'challenger' => $this->credit($battle->challenger),
                'challenged' => $this->credit($battle->challenged),
            ],
            'view_count' => (int) $battle->view_count,
            'submissions' => $submissions->map(function (BattleSubmission $take) use ($hasBlockedBackingTracks): array {
                $blocked = $hasBlockedBackingTracks || $take->isCopyrightBlocked();

                return array_merge($take->publicData(), [
                    'copyright_blocked' => $blocked,
                    'audio_url' => $blocked ? null : $take->publicData()['audio_url'],
                ]);
            }),
            'backing_tracks' => $backingTracks,
            'next_turn' => $nextTurn,
            'result' => null,
        ];

        if ($summary['status'] === Battle::CONCLUDED) {
            $scores = Battle::whereKey($battle->id)->withResultTotals()->firstOrFail();
            $data['result'] = $scores->result();
            $data['vote_count'] = (int) $scores->ballots_count;
        }

        if ($request->prefers(['application/json', 'text/html']) === 'text/html') {
            if ($request->isMethod('GET')) {
                $counter = Battle::whereKey($battle->id)->toBase();
                $counter->increment('view_count');
                $data['view_count'] = (int) $counter->value('view_count');
            }

            $data['submissions'] = $submissions->map(function (BattleSubmission $take) use ($audio, $hasBlockedBackingTracks): array {
                $blocked = $hasBlockedBackingTracks || $take->isCopyrightBlocked();

                return array_merge($take->publicData(), [
                    'copyright_blocked' => $blocked,
                    'audio_url' => $blocked ? null : $take->publicData()['audio_url'],
                    'play_url' => $blocked ? null : route('battle-audio.plays', $take, absolute: false),
                    'wav_url' => ! $blocked && $audio->hasOriginalWav($take->audio_path, $take->audio_type)
                        ? route('battle-audio.original', $take, absolute: false)
                        : null,
                    'submission_id' => $take->id,
                ]);
            });
            $viewer = $request->user();
            $canVote = $summary['status'] === Battle::VOTING
                && $viewer?->isActiveGuitarist()
                && ! $battle->hasParticipant($viewer->id);

            return view('battles.show', [
                'battle' => $battle,
                'data' => $data,
                'assets' => $battle->assets()->orderBy('id')->get()->map(function ($asset) use ($restrictions): array {
                    $blocked = $restrictions->isBlocked($asset);

                    return array_merge($asset->publicData(), [
                        'copyright_blocked' => $blocked,
                        'audio_url' => $blocked ? null : $asset->publicData()['audio_url'],
                        'download_url' => $blocked ? null : $asset->publicData()['download_url'],
                    ]);
                }),
                'backingTracks' => $backingTracks,
                'eligibleBackingTracks' => $eligibleBackingTracks,
                'hasBlockedBackingTracks' => $hasBlockedBackingTracks,
                'canAttachBackingTracks' => $battle->allowsAssetUploads() && ! $hasBlockedBackingTracks && $battle->hasParticipant((int) $viewer?->id),
                'hasSubmissions' => $submissions->isNotEmpty(),
                'replacementRequest' => $viewer && $battle->hasParticipant($viewer->id) ? $replacementRequest : null,
                'isBattlePlayer' => $viewer && $battle->hasParticipant($viewer->id),
                'comments' => $battle->comments()->with('author')->withCount('likes')
                    ->when($viewer, fn ($query) => $query->withExists([
                        'likes as liked_by_viewer' => fn ($likes) => $likes->where('user_id', $viewer->id),
                    ]))
                    ->orderBy('id')->get(),
                'names' => [
                    $battle->challenger_id => '@'.$battle->challenger->username,
                    $battle->challenged_id => '@'.$battle->challenged->username,
                ],
                'canVote' => $canVote,
                'hasVoted' => $canVote && $battle->ballots()->where('voter_id', $viewer->id)->exists(),
                'skills' => BattleBallot::SKILL_DESCRIPTIONS,
            ]);
        }

        return response()->json(['data' => $data]);
    }

    public function accept(Request $request, Battle $battle, ProfileActivityNotifications $activity): JsonResponse
    {
        return $this->decide($request, $battle, Battle::IN_PROGRESS, $activity);
    }

    public function decline(Request $request, Battle $battle, ProfileActivityNotifications $activity): JsonResponse
    {
        return $this->decide($request, $battle, Battle::DECLINED, $activity);
    }

    private function decide(Request $request, Battle $battle, string $status, ProfileActivityNotifications $activity): JsonResponse
    {
        abort_unless($request->user()->id === $battle->challenged_id, 403);

        $changed = Battle::whereKey($battle->id)
            ->where('status', Battle::PENDING)
            ->update(['status' => $status]);

        abort_unless($changed, 409, 'The challenge has already been answered.');

        $battle->status = $status;
        if ($status === Battle::IN_PROGRESS) {
            $activity->joinedBattle($request->user(), $battle->challenger, $battle);
        }
        PostHog::capture('battle_challenge_answered', [
            'battle_id' => $battle->id,
            'answer' => $status === Battle::IN_PROGRESS ? 'accepted' : 'declined',
        ]);

        return response()->json(['data' => $this->summary($battle)]);
    }

    private function credit(User $guitarist): array
    {
        return [
            'username' => $guitarist->username,
            'profile_url' => $guitarist->trashed()
                ? null
                : route('guitarists.show', $guitarist->username, absolute: false),
        ];
    }

    private function summary(Battle $battle): array
    {
        return ['id' => $battle->id, 'status' => $battle->statusAt(now())];
    }

    private function myBattleTasks(User $viewer): Collection
    {
        $tasks = Battle::query()
            ->where('status', Battle::PENDING)
            ->where('challenged_id', $viewer->id)
            ->with(['challenger', 'challenged'])
            ->latest('id')
            ->get()
            ->map(fn (Battle $battle) => [
                'battle' => $battle,
                'action' => 'Accept or decline challenge',
            ]);

        Battle::query()
            ->where('status', Battle::IN_PROGRESS)
            ->where(fn ($query) => $query->where('challenger_id', $viewer->id)->orWhere('challenged_id', $viewer->id))
            ->with(['challenger', 'challenged'])
            ->withCount('submissions')
            ->latest('id')
            ->get()
            ->each(function (Battle $battle) use ($tasks, $viewer) {
                $next = $battle->turnDetails($battle->submissions_count + 1);
                if ($next['guitarist_id'] === $viewer->id) {
                    $tasks->push([
                        'battle' => $battle,
                        'action' => "Upload Round {$next['round']} take",
                    ]);
                }
            });

        return $tasks->sortByDesc(fn (array $task) => $task['battle']->id)->values();
    }

    private function myActiveBattleCount(User $viewer): int
    {
        return Battle::query()
            ->where(function ($query) {
                $query->whereIn('status', [Battle::PENDING, Battle::IN_PROGRESS])
                    ->orWhere(fn ($voting) => $voting->where('status', Battle::VOTING)->where('voting_ends_at', '>', now()));
            })
            ->where(fn ($query) => $query->where('challenger_id', $viewer->id)->orWhere('challenged_id', $viewer->id))
            ->count();
    }
}
