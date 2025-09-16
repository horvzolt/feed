<?php

namespace App\Http\Controllers;

use App\Models\Feed;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use OpenApi\Annotations as OA;

/**
 * @OA\Tag(
 *     name="Feeds",
 *     description="Operations related to social feed posts"
 * )
 *
 * @OA\SecurityScheme(
 *     securityScheme="sanctum",
 *     type="http",
 *     scheme="bearer",
 *     bearerFormat="JWT",
 *     description="Use Bearer token issued by Sanctum"
 * )
 *
 * @OA\Schema(
 *     schema="Feed",
 *     type="object",
 *     @OA\Property(property="id", type="integer", format="int64"),
 *     @OA\Property(property="user_id", type="integer"),
 *     @OA\Property(property="type", type="string", enum={"text","image","video"}),
 *     @OA\Property(property="title", type="string"),
 *     @OA\Property(property="description", type="string", nullable=true),
 *     @OA\Property(property="image_path", type="string", nullable=true),
 *     @OA\Property(property="image_url", type="string", nullable=true),
 *     @OA\Property(property="video_url", type="string", format="uri", nullable=true),
 *     @OA\Property(property="likes_count", type="integer"),
 *     @OA\Property(property="liked_by_me", type="boolean", nullable=true),
 *     @OA\Property(
 *         property="user",
 *         type="object",
 *         nullable=true,
 *         @OA\Property(property="id", type="integer"),
 *         @OA\Property(property="name", type="string")
 *     ),
 *     @OA\Property(property="created_at", type="string", format="date-time"),
 *     @OA\Property(property="updated_at", type="string", format="date-time")
 * )
 */
class FeedController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @OA\Get(
     *     path="/api/feeds",
     *     operationId="listFeeds",
     *     summary="List feeds",
     *     description="Returns a paginated list of feeds. If authenticated, each item may include a liked_by_me flag.",
     *     tags={"Feeds"},
     *     @OA\Parameter(
     *         name="type",
     *         in="query",
     *         required=false,
     *         description="Filter by feed type",
     *         @OA\Schema(type="string", enum={"text","image","video"})
     *     ),
     *     @OA\Parameter(
     *         name="user_id",
     *         in="query",
     *         required=false,
     *         description="Filter by author user id",
     *         @OA\Schema(type="integer")
     *     ),
     *     @OA\Parameter(
     *         name="per_page",
     *         in="query",
     *         required=false,
     *         description="Items per page",
     *         @OA\Schema(type="integer", default=10, minimum=1, maximum=100)
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Paginated list of feeds",
     *         @OA\JsonContent(
     *             type="object",
     *             @OA\Property(
     *                 property="data",
     *                 type="array",
     *                 @OA\Items(ref="#/components/schemas/Feed")
     *             ),
     *             @OA\Property(property="links", type="object"),
     *             @OA\Property(property="meta", type="object")
     *         )
     *     )
     * )
     */
    public function index(Request $request)
    {
        $type = $request->query('type');
        $userId = $request->query('user_id');

        $query = Feed::query()
            ->with('user')
            ->withCount('likes')
            ->latest()
            ->type($type)
            ->userId($userId);

        $user = auth('sanctum')->user();
        if ($user) {
            $authId = $user->id;
            $query->withExists(['likes as liked_by_me' => function ($q) use ($authId) {
                $q->where('user_id', $authId);
            }]);
        }

        return $query->get();
    }

    /**
     * Store a newly created resource in storage.
     *
     * @OA\Post(
     *     path="/api/feeds",
     *     operationId="createFeed",
     *     summary="Create a feed",
     *     tags={"Feeds"},
     *     security={{"sanctum": {}}},
     *     @OA\RequestBody(
     *         required=true,
     *         description="Use JSON for text/video posts or multipart/form-data for image posts. Type-specific requirements: description is required for text; image file is required for image; video_url is required for video.",
     *         @OA\MediaType(
     *             mediaType="application/json",
     *             @OA\Schema(
     *                 required={"type","title"},
     *                 @OA\Property(property="type", type="string", enum={"text","image","video"}),
     *                 @OA\Property(property="title", type="string", maxLength=255),
     *                 @OA\Property(property="description", type="string", nullable=true),
     *                 @OA\Property(property="video_url", type="string", format="uri", nullable=true)
     *             )
     *         ),
     *         @OA\MediaType(
     *             mediaType="multipart/form-data",
     *             @OA\Schema(
     *                 required={"type","title"},
     *                 @OA\Property(property="type", type="string", enum={"text","image","video"}),
     *                 @OA\Property(property="title", type="string", maxLength=255),
     *                 @OA\Property(property="description", type="string", nullable=true),
     *                 @OA\Property(property="image", type="string", format="binary", nullable=true, description="Required when type=image"),
     *                 @OA\Property(property="video_url", type="string", format="uri", nullable=true)
     *             )
     *         )
     *     ),
     *     @OA\Response(
     *         response=201,
     *         description="Feed created",
     *         @OA\JsonContent(ref="#/components/schemas/Feed")
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=422, description="Validation error")
     * )
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in([Feed::TYPE_TEXT, Feed::TYPE_IMAGE, Feed::TYPE_VIDEO])],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'image' => ['nullable', 'image', 'max:2048'],
            'video_url' => ['nullable', 'url'],
        ]);

        // type-specific requirements
        if ($data['type'] === Feed::TYPE_TEXT) {
            $request->validate(['description' => ['required', 'string']]);
        } elseif ($data['type'] === Feed::TYPE_IMAGE) {
            $request->validate(['image' => ['required', 'image', 'max:2048']]);
        } elseif ($data['type'] === Feed::TYPE_VIDEO) {
            $request->validate(['video_url' => ['required', 'url']]);
        }

        $imagePath = null;
        if ($data['type'] === Feed::TYPE_IMAGE && $request->hasFile('image')) {
            $imagePath = $request->file('image')->store('feeds', 'public');
        }

        $feed = Feed::create([
            'user_id' => Auth::id(),
            'type' => $data['type'],
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'image_path' => $imagePath,
            'video_url' => $data['type'] === Feed::TYPE_VIDEO ? ($data['video_url'] ?? null) : null,
        ]);

        return response()->json(
            $feed->load('user')->loadCount('likes'),
            201
        );
    }

    /**
     * Display the specified resource.
     *
     * @OA\Get(
     *     path="/api/feeds/{id}",
     *     operationId="getFeed",
     *     summary="Get a feed by ID",
     *     tags={"Feeds"},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         description="Feed ID",
     *         @OA\Schema(type="integer")
     *     ),
     *     @OA\Response(response=200, description="Feed found", @OA\JsonContent(ref="#/components/schemas/Feed")),
     *     @OA\Response(response=404, description="Feed not found")
     * )
     */
    public function show(string $id)
    {
        $feed = Feed::with('user')
            ->withCount('likes')
            ->findOrFail($id);

        $user = auth('sanctum')->user();
        if ($user) {
            $feed->setAttribute(
                'liked_by_me',
                $feed->likes()->where('user_id', $user->id)->exists()
            );
        }

        return $feed;
    }

    /**
     * Update the specified resource in storage.
     *
     * @OA\Put(
     *     path="/api/feeds/{id}",
     *     operationId="updateFeed",
     *     summary="Update a feed",
     *     tags={"Feeds"},
     *     security={{"sanctum": {}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         description="Feed ID",
     *         @OA\Schema(type="integer")
     *     ),
     *     @OA\RequestBody(
     *         required=false,
     *         description="Provide only the fields you want to update. Type-specific constraints apply as in creation.",
     *         @OA\MediaType(
     *             mediaType="application/json",
     *             @OA\Schema(
     *                 @OA\Property(property="type", type="string", enum={"text","image","video"}),
     *                 @OA\Property(property="title", type="string", maxLength=255, nullable=true),
     *                 @OA\Property(property="description", type="string", nullable=true),
     *                 @OA\Property(property="video_url", type="string", format="uri", nullable=true)
     *             )
     *         ),
     *         @OA\MediaType(
     *             mediaType="multipart/form-data",
     *             @OA\Schema(
     *                 @OA\Property(property="type", type="string", enum={"text","image","video"}),
     *                 @OA\Property(property="title", type="string", maxLength=255, nullable=true),
     *                 @OA\Property(property="description", type="string", nullable=true),
     *                 @OA\Property(property="image", type="string", format="binary", nullable=true),
     *                 @OA\Property(property="video_url", type="string", format="uri", nullable=true)
     *             )
     *         )
     *     ),
     *     @OA\Response(response=200, description="Feed updated", @OA\JsonContent(ref="#/components/schemas/Feed")),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Feed not found"),
     *     @OA\Response(response=422, description="Validation error")
     * )
     *
     * @OA\Patch(
     *     path="/api/feeds/{id}",
     *     operationId="patchFeed",
     *     summary="Partially update a feed",
     *     tags={"Feeds"},
     *     security={{"sanctum": {}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         description="Feed ID",
     *         @OA\Schema(type="integer")
     *     ),
     *     @OA\RequestBody(
     *         required=false,
     *         @OA\MediaType(
     *             mediaType="application/json",
     *             @OA\Schema(
     *                 @OA\Property(property="type", type="string", enum={"text","image","video"}),
     *                 @OA\Property(property="title", type="string", maxLength=255, nullable=true),
     *                 @OA\Property(property="description", type="string", nullable=true),
     *                 @OA\Property(property="video_url", type="string", format="uri", nullable=true)
     *             )
     *         ),
     *         @OA\MediaType(
     *             mediaType="multipart/form-data",
     *             @OA\Schema(
     *                 @OA\Property(property="type", type="string", enum={"text","image","video"}),
     *                 @OA\Property(property="title", type="string", maxLength=255, nullable=true),
     *                 @OA\Property(property="description", type="string", nullable=true),
     *                 @OA\Property(property="image", type="string", format="binary", nullable=true),
     *                 @OA\Property(property="video_url", type="string", format="uri", nullable=true)
     *             )
     *         )
     *     ),
     *     @OA\Response(response=200, description="Feed updated", @OA\JsonContent(ref="#/components/schemas/Feed")),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Feed not found"),
     *     @OA\Response(response=422, description="Validation error")
     * )
     */
    public function update(Request $request, string $id)
    {
        $feed = Feed::findOrFail($id);

        abort_if($feed->user_id !== Auth::id(), 403, 'You can only update your own feed.');

        $data = $request->validate([
            'type' => [Rule::in([Feed::TYPE_TEXT, Feed::TYPE_IMAGE, Feed::TYPE_VIDEO])],
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'image' => ['nullable', 'image', 'max:2048'],
            'video_url' => ['nullable', 'url'],
        ]);

        $type = $data['type'] ?? $feed->type;

        if ($type === Feed::TYPE_TEXT) {
            $request->validate(['description' => ['sometimes', 'required', 'string']]);
            $data['video_url'] = null;
        } elseif ($type === Feed::TYPE_IMAGE) {
            if ($request->hasFile('image')) {
                $request->validate(['image' => ['image', 'max:2048']]);
            }
            $data['video_url'] = null;
        } elseif ($type === Feed::TYPE_VIDEO) {
            $request->validate(['video_url' => ['sometimes', 'required', 'url']]);
            $data['image'] = null;
            $data['image_path'] = null;
        }

        // Handle new image upload
        if ($type === Feed::TYPE_IMAGE && $request->hasFile('image')) {
            if ($feed->image_path) {
                Storage::disk('public')->delete($feed->image_path);
            }
            $data['image_path'] = $request->file('image')->store('feeds', 'public');
        }

        $feed->fill([
            'type' => $type,
            'title' => $data['title'] ?? $feed->title,
            'description' => array_key_exists('description', $data) ? $data['description'] : $feed->description,
            'image_path' => $data['image_path'] ?? $feed->image_path,
            'video_url' => array_key_exists('video_url', $data) ? $data['video_url'] : $feed->video_url,
        ])->save();

        return $feed->fresh()->load('user')->loadCount('likes')->append('image_url');
    }

    /**
     * Remove the specified resource from storage.
     *
     * @OA\Delete(
     *     path="/api/feeds/{id}",
     *     operationId="deleteFeed",
     *     summary="Delete a feed",
     *     tags={"Feeds"},
     *     security={{"sanctum": {}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         description="Feed ID",
     *         @OA\Schema(type="integer")
     *     ),
     *     @OA\Response(response=204, description="Feed deleted"),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Feed not found")
     * )
     */
    public function destroy(string $id)
    {
        $feed = Feed::findOrFail($id);

        abort_if($feed->user_id !== Auth::id(), 403, 'You can only delete your own feed.');

        if ($feed->image_path) {
            Storage::disk('public')->delete($feed->image_path);
        }

        $feed->delete();

        return response()->noContent();
    }
}
