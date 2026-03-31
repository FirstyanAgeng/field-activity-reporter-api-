<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ActivityController extends Controller
{
    public function index(Request $request)
    {
        $activities = $request->user('api')
            ->activities()
            ->latest()
            ->get()
            ->map(fn (Activity $activity) => $this->toResponse($activity));

        return response()->json([
            'data' => $activities,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            // Accept both API spellings:
            // - Spec: lat / long
            // - Canon: latitude / longitude
            'lat' => ['sometimes', 'required', 'numeric', 'between:-90,90'],
            'long' => ['sometimes', 'required', 'numeric', 'between:-180,180'],
            'latitude' => ['sometimes', 'required', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'required', 'numeric', 'between:-180,180'],
            'photo' => ['required', 'image', 'max:5120'],
        ]);

        $latitude = $validated['latitude'] ?? $validated['lat'] ?? null;
        $longitude = $validated['longitude'] ?? $validated['long'] ?? null;

        if ($latitude === null || $longitude === null) {
            return response()->json([
                'message' => 'Latitude and longitude are required.',
                'errors' => [
                    'latitude' => ['Latitude is required.'],
                    'longitude' => ['Longitude is required.'],
                ],
            ], 422);
        }

        $path = $request->file('photo')->store('activities', 'public');

        // Build a host-aware photo URL so clients behind ngrok or proxies receive
        // an absolute URL matching the incoming request host.
        $host = rtrim($request->getSchemeAndHttpHost(), '/');
        $photoUrl = $host.'/storage/'.$path;

        $activity = Activity::create([
            'user_id' => $request->user('api')->id,
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'photo_url' => $photoUrl,
        ]);

        return response()->json([
            'data' => $this->toResponse($activity),
        ], 201);
    }

    private function toResponse(Activity $activity): array
    {
        $photo = $activity->photo_url;

        $currentHost = rtrim(request()->getSchemeAndHttpHost(), '/');

        // If stored photo_url is a relative storage path (e.g. "storage/.." or "/storage/.."),
        // convert to absolute using current request host.
        if ($photo && (!str_starts_with($photo, 'http://') && !str_starts_with($photo, 'https://'))) {
            $photo = (str_starts_with($photo, '/')) ? $currentHost.$photo : $currentHost.'/'.ltrim($photo, '/');
        }

        // If stored photo_url is absolute but points to a different host (e.g. localhost)
        // and the path is under /storage, rewrite it to the current request host.
        if ($photo && (str_starts_with($photo, 'http://') || str_starts_with($photo, 'https://'))) {
            $parsed = parse_url($photo);
            if ($parsed && isset($parsed['path']) && str_starts_with($parsed['path'], '/storage/')) {
                $photo = $currentHost.$parsed['path'];
                if (isset($parsed['query']) && $parsed['query'] !== '') {
                    $photo .= '?'.$parsed['query'];
                }
            }
        }

        return [
            'id' => $activity->id,
            'title' => $activity->title,
            'description' => $activity->description,
            'latitude' => $activity->latitude,
            'longitude' => $activity->longitude,
            // Alias for challenge spec which expects `photo` in the response.
            'photo' => $photo,
            'photo_url' => $photo,
            'created_at' => $activity->created_at?->toISOString(),
        ];
    }
}
