<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CopyrightReportController extends Controller
{
    public function create(Request $request): View
    {
        return view('legal.copyright-report', [
            'recordingId' => $request->query('recording'),
            'battleId' => $request->query('battle'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'recording_id' => ['nullable', 'integer', 'exists:recordings,id'],
            'battle_id' => ['nullable', 'integer', 'exists:battles,id'],
            'reporter_email' => ['nullable', 'email', 'max:255'],
            'details' => ['required', 'string', 'min:20', 'max:5000'],
        ]);

        DB::table('copyright_reports')->insert([
            'recording_id' => $data['recording_id'] ?? null,
            'battle_id' => $data['battle_id'] ?? null,
            'reporter_email' => $data['reporter_email'] ?? null,
            'details' => $data['details'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()->route('copyright-reports.create')->with('status', 'Your copyright report has been submitted.');
    }
}
