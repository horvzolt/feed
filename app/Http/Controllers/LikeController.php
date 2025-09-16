<?php

namespace App\Http\Controllers;

use App\Models\Feed;
use App\Models\Like;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LikeController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        //
    }

    // ... existing code ...

    /**
     * Store a newly created resource in storage.
     * Idempotent "like": creates if missing, no-op if already exists.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'feed_id' => ['required', 'integer', 'exists:feeds,id'],
        ]);

        $userId = Auth::id();
        $feed   = Feed::findOrFail($data['feed_id']);

        Like::firstOrCreate([
            'user_id' => $userId,
            'feed_id' => $feed->id,
        ]);

        return response()->json([
            'liked'       => true,
            'like_count'  => $feed->likes()->count(),
            'feed_id'     => $feed->id,
        ], 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        //
    }

    // ... existing code ...

    /**
     * Remove the specified resource from storage.
     * Idempotent "unlike": deletes if exists, no-op otherwise.
     */
    public function destroy(string $id)
    {
        $feed = Feed::findOrFail((int) $id);

        Like::where('user_id', Auth::id())
            ->where('feed_id', $feed->id)
            ->delete();

        return response()->json([
            'liked'       => false,
            'like_count'  => $feed->likes()->count(),
            'feed_id'     => $feed->id,
        ]);
    }
}
