<?php

namespace App\Http\Controllers;

use App\Models\Feed;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class FeedController extends Controller
{
    /**
     * Display a listing of the resource.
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
