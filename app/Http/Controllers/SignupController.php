<?php

namespace App\Http\Controllers;

use App\Models\Battle;
use App\Models\Invitation;
use App\Models\User;
use App\Notifications\PlayerActivity;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use PostHog\Laravel\Facades\PostHog;
use Symfony\Component\HttpFoundation\RedirectResponse;

class SignupController extends Controller
{
    // Keep current and planned top-level application sections out of public profile URLs.
    private const RESERVED_USERNAMES = [
        'about', 'activity', 'admin', 'api', 'artists', 'auth', 'battles', 'build', 'comments',
        'contact', 'dashboard', 'events', 'explore', 'fans', 'favicon', 'feed', 'following',
        'followers', 'forgot-password', 'guitarists', 'help', 'invitations', 'judges', 'join',
        'legal', 'login', 'logout', 'media', 'members', 'messages', 'notifications', 'onboarding',
        'password', 'people', 'posts', 'privacy', 'producers', 'profile', 'register',
        'reset-password', 'robots', 'search', 'settings', 'sign-in', 'sign-out', 'sign-up',
        'sitemap', 'storage', 'terms', 'users',
    ];

    public function register(Request $request): JsonResponse
    {
        $this->requireGuest();
        $this->normalizeUsername($request);

        $data = $request->validate([
            'username' => $this->usernameRules(),
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'invite' => ['nullable', 'string', 'size:64'],
        ]);
        $token = $data['invite'] ?? null;
        unset($data['invite']);

        return $this->createAccount($request, $data + ['name' => $data['username']], $token);
    }

    public function redirectToGoogle(Request $request): RedirectResponse
    {
        $this->requireGuest();
        $request->session()->forget(['google_invite', 'google_signup']);
        $token = $request->query('invite');
        if ($token !== null) {
            abort_unless(is_string($token) && strlen($token) === 64, 422, 'This invitation is invalid.');
            $request->session()->put('google_invite', $token);
        }

        return Socialite::driver('google')->redirect();
    }

    public function googleCallback(Request $request): RedirectResponse
    {
        $this->requireGuest();
        $request->session()->forget('google_signup');

        try {
            $identity = Socialite::driver('google')->user();
        } catch (InvalidStateException) {
            abort(403, 'The Google sign-in session has expired.');
        }

        $googleId = $identity->getId();
        abort_if(blank($googleId), 422, 'Google did not return an account ID.');

        $user = User::withTrashed()->where('google_id', $googleId)->first();
        if ($user) {
            abort_if($user->trashed(), 403);
            $this->signIn($request, $user);
            PostHog::capture('user_logged_in', ['login_method' => 'google'], $user->getPostHogDistinctId());

            return redirect()->route('guitarists.show', $user->username);
        }

        $email = $identity->getEmail();
        abort_unless(is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL), 422, 'Google did not return a valid email address.');

        if (($identity->getRaw()['email_verified'] ?? false) === true && Str::endsWith(Str::lower($email), '@gmail.com')) {
            $user = $this->linkVerifiedGmail($email, $googleId);
            if ($user) {
                $request->session()->forget('google_invite');
                $this->signIn($request, $user);
                PostHog::capture('user_logged_in', ['login_method' => 'google'], $user->getPostHogDistinctId());

                return redirect()->route('guitarists.show', $user->username);
            }
        }

        $request->session()->put('google_signup', [
            'google_id' => $googleId,
            'email' => $email,
            'name' => $identity->getName(),
            'invite' => $request->session()->pull('google_invite'),
        ]);

        return redirect('/onboarding/username');
    }

    private function linkVerifiedGmail(string $email, string $googleId): ?User
    {
        $matches = User::withTrashed()->withEmail($email)->limit(2)->get();
        $match = $matches->first();
        if ($match === null) {
            return null;
        }

        abort_if($matches->count() !== 1 || $match->trashed(), 403);

        try {
            return DB::transaction(function () use ($match, $email, $googleId) {
                $user = User::lockForMutation($match->id);
                abort_if(blank($user->username) || Str::lower($user->email) !== Str::lower($email), 403);
                abort_if($user->google_id !== null && $user->google_id !== $googleId, 403,
                    'This account is already linked to a different Google account.');

                $user->google_id = $googleId;
                $user->saveOrFail();

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            abort(403, 'This Google account could not be linked.');
        }
    }

    public function claimUsername(Request $request): JsonResponse
    {
        $this->requireGuest();
        $identity = $request->session()->get('google_signup');
        abort_unless($identity, 401);
        $this->normalizeUsername($request);
        $data = $request->validate(['username' => $this->usernameRules()]);

        return $this->createAccount($request, [
            'username' => $data['username'],
            'name' => Str::limit($identity['name'] ?: $data['username'], 255, ''),
            'email' => $identity['email'],
            'google_id' => $identity['google_id'],
            'password' => Str::random(64),
        ], $identity['invite'] ?? null);
    }

    private function createAccount(Request $request, array $data, ?string $token): JsonResponse
    {
        $invitation = Invitation::unredeemed($token);
        if ($token !== null && ! $invitation) {
            throw ValidationException::withMessages(['invite' => 'This invitation is invalid or has already been used.']);
        }

        $data['email'] = Str::lower($data['email']);
        $rules = [
            'username' => ['unique:users,username'],
            'email' => ['unique:users,email'],
            'google_id' => ['sometimes', 'unique:users,google_id'],
        ];

        try {
            [$user, $battle] = DB::transaction(function () use ($invitation, $data, $rules) {
                $invite = $invitation ? Invitation::lockForMutation($invitation->id) : null;
                if ($invite?->redeemed_by_id !== null) {
                    throw ValidationException::withMessages(['invite' => 'This invitation has already been used.']);
                }
                if ($invite && $data['email'] !== $invite->email) {
                    throw ValidationException::withMessages(['email' => 'Use the email address this invitation was sent to.']);
                }

                Validator::make($data, $rules)->validate();
                if (User::withTrashed()->withEmail($data['email'])->exists()) {
                    throw ValidationException::withMessages(['email' => 'This email address already belongs to an account.']);
                }

                $user = new User($data);
                $user->membership_pending = $invite === null;
                $user->saveOrFail();
                if ($invite) {
                    $invite->recipient()->associate($user);
                    $invite->redeemed_at = now();
                    $invite->saveOrFail();
                }
                $battle = $invite?->challenge ? Battle::issue($invite->sender_id, $user->id) : null;
                if ($battle) {
                    $user->notify(PlayerActivity::challenge($invite->sender, $battle, activated: true));
                }

                return [$user, $battle];
            });
        } catch (UniqueConstraintViolationException) {
            Validator::make($data, $rules)->validate();
            abort(409, 'An account already uses these credentials.');
        }

        $this->signIn($request, $user);
        PostHog::capture('user_signed_up', [
            'signup_method' => isset($data['google_id']) ? 'google' : 'form',
            'invited' => $invitation !== null,
            'challenge_invite' => $battle !== null,
            'membership_pending' => $user->membership_pending,
        ], $user->getPostHogDistinctId());

        $payload = ['username' => $user->username, 'membership_pending' => $user->membership_pending];
        if ($battle) {
            $payload['battle_url'] = $battle->shareUrl();
        }

        return response()->json(['data' => $payload], 201);
    }

    private function signIn(Request $request, User $user): void
    {
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->forget(['google_signup', 'google_invite']);

        // Identity changes mid-request here, so identify explicitly with the stable primary key.
        PostHog::identify([
            'distinctId' => $user->getPostHogDistinctId(),
            'properties' => $user->getPostHogProperties(),
        ]);
    }

    private function requireGuest(): void
    {
        abort_if(Auth::check(), 403);
    }

    private function usernameRules(): array
    {
        return [
            'required',
            'string',
            'max:32',
            'regex:/\A[a-z0-9][a-z0-9_-]*\z/',
            Rule::notIn(self::RESERVED_USERNAMES),
        ];
    }

    private function normalizeUsername(Request $request): void
    {
        if (is_string($request->input('username'))) {
            $request->merge(['username' => Str::lower($request->input('username'))]);
        }
    }
}
