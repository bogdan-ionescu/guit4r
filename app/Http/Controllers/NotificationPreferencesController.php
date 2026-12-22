<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\NotificationPreferences;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NotificationPreferencesController extends Controller
{
    public function update(Request $request, User $guitarist, NotificationPreferences $preferences): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'preferences' => ['required', 'array'],
            'preferences.*' => ['required', 'array:in_app,email'],
            'preferences.*.in_app' => ['required', 'boolean'],
            'preferences.*.email' => ['required', 'boolean'],
        ]);

        $values = [];
        foreach (array_keys($preferences->forUser($guitarist)) as $key) {
            abort_unless(array_key_exists($key, $data['preferences']), 422, 'Choose both notification channels for every notification type.');
            $values[$key] = $data['preferences'][$key];
        }
        abort_unless(count($data['preferences']) === count($values), 422, 'Unknown notification type.');

        $preferences->save($guitarist, $values);

        if ($request->expectsJson()) {
            return response()->json(['data' => ['preferences' => $preferences->forUser($guitarist)]]);
        }

        return redirect()->route('guitarists.manage', ['guitarist' => $guitarist->username, 'section' => 'notifications'])
            ->with('status', 'Notification preferences saved.');
    }
}
