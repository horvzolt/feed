<?php

namespace App\Http\Controllers;

use App\Models\Feed;
use App\Models\Like;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use OpenApi\Annotations as OA;

/**
 * @OA\Tag(
 *     name="Likes",
 *     description="Endpoints to like and unlike feeds"
 * )
 *
 * @OA\Schema(
 *     schema="LikeStatus",
 *     type="object",
 *     required={"liked","like_count","feed_id"},
 *     @OA\Property(property="liked", type="boolean", example=true),
 *     @OA\Property(property="like_count", type="integer", example=5),
 *     @OA\Property(property="feed_id", type="integer", example=123)
 * )
 */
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
     *
     * @OA\Post(
     *     path="/api/likes",
     *     operationId="likeFeed",
     *     summary="Like a feed",
     *     tags={"Likes"},
     *     security={{"sanctum": {}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             type="object",
     *             required={"feed_id"},
     *             @OA\Property(property="feed_id", type="integer", example=123)
     *         ),
     *         @OA\MediaType(
     *             mediaType="application/x-www-form-urlencoded",
     *             @OA\Schema(
     *                 type="object",
     *                 required={"feed_id"},
     *                 @OA\Property(property="feed_id", type="integer", example=123)
     *             )
     *         )
     *     ),
     *     @OA\Response(
     *         response=201,
     *         description="Like recorded (idempotent)",
     *         @OA\JsonContent(ref="#/components/schemas/LikeStatus")
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=404, description="Feed not found"),
     *     @OA\Response(response=422, description="Validation error")
     * )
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
     *
     * @OA\Delete(
     *     path="/api/likes/{id}",
     *     operationId="unlikeFeed",
     *     summary="Unlike a feed",
     *     description="The {id} is the feed ID to be unliked.",
     *     tags={"Likes"},
     *     security={{"sanctum": {}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         description="Feed ID",
     *         @OA\Schema(type="integer", example=123)
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Unlike recorded (idempotent)",
     *         @OA\JsonContent(ref="#/components/schemas/LikeStatus")
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=404, description="Feed not found")
     * )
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
