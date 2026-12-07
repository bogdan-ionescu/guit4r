<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\GuitaristInvitations;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InvitationController extends Controller
{
    public function store(Request $request, GuitaristInvitations $invitations): JsonResponse
    {
        $email = Str::lower($request->validate(['email' => ['required', 'email', 'max:255']])['email']);

        if (User::withTrashed()->withEmail($email)->exists()) {
            throw ValidationException::withMessages(['email' => 'This email address already belongs to a GUIT4R account.']);
        }

        return response()->json(['data' => $invitations->issue($request->user(), $email)], 201);
    }
}
