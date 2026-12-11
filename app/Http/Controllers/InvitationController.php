<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\GuitaristInvitations;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PostHog\Laravel\Facades\PostHog;

class InvitationController extends Controller
{
    public function store(Request $request, GuitaristInvitations $invitations): JsonResponse
    {
        $email = Str::lower($request->validate(['email' => ['required', 'email', 'max:255']])['email']);

        $recipient = User::withTrashed()->withEmail($email)->first();
        if (! $recipient) {
            $invitation = $invitations->issue($request->user(), $email);
            PostHog::capture('guitarist_invited', ['invite_type' => 'email', 'recipient_activated' => false]);

            return response()->json(['data' => $invitation], 201);
        }

        if ($recipient->trashed() || ! $recipient->membership_pending) {
            throw ValidationException::withMessages(['email' => 'This email address already belongs to a GUIT4R account.']);
        }

        return $this->activate($request->user(), $recipient, $invitations);
    }

    public function inviteProfile(Request $request, User $guitarist, GuitaristInvitations $invitations): JsonResponse
    {
        return $this->activate($request->user(), $guitarist, $invitations);
    }

    private function activate(User $sender, User $recipient, GuitaristInvitations $invitations): JsonResponse
    {
        $activated = DB::transaction(function () use ($sender, $recipient, $invitations) {
            $recipient = User::lockForMutation($recipient->id);

            return $invitations->activate($sender, $recipient);
        });

        PostHog::capture('guitarist_invited', [
            'invite_type' => 'pending_member',
            'recipient_activated' => $activated,
        ]);

        return response()->json(['data' => [
            'activated' => $activated,
            'mail_sent' => $activated && $invitations->sendActivation($sender, $recipient),
        ]], $activated ? 201 : 200);
    }
}
