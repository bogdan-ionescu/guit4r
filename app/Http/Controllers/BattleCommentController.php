<?php

namespace App\Http\Controllers;

use App\Models\Battle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BattleCommentController extends Controller
{
    public function index(Battle $battle): JsonResponse
    {
        $comments = $battle->comments()->with('author')->orderBy('id')->get();

        return response()->json(['data' => $comments->map->publicData()]);
    }

    public function store(Request $request, Battle $battle): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $comment = $battle->comments()->create($data + ['author_id' => $request->user()->id]);

        return response()->json(['data' => $comment->publicData()], 201);
    }
}
