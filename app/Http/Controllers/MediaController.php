<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class MediaController extends Controller
{
    private const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

    public function list(Request $request)
    {
        $user = $request->user();
        $isAdmin = $user && $user->hasRole(['Manager', 'Super Admin']);
        $search = strtolower(trim((string) $request->query('search', '')));
        $disk = Storage::disk('public');

        $baseDir = $isAdmin ? 'media' : 'media/'.$user->id;
        if (! $disk->exists($baseDir)) {
            return response()->json([]);
        }

        $files = collect($disk->allFiles($baseDir))
            ->filter(function ($path) use ($search) {
                $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
                if (! in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
                    return false;
                }
                if ($search !== '') {
                    return str_contains(strtolower(basename($path)), $search);
                }

                return true;
            })
            ->map(function ($path) use ($disk) {
                return [
                    'path' => $path,
                    'name' => basename($path),
                    'url' => $disk->url($path),
                    'size' => $disk->size($path),
                    'modified' => $disk->lastModified($path),
                ];
            })
            ->sortByDesc('modified')
            ->values();

        return response()->json($files);
    }

    public function upload(Request $request)
    {
        $request->validate([
            'image' => ['required', 'file', 'mimes:jpg,jpeg,png,gif,webp', 'max:5120'],
        ]);

        $path = $request->file('image')->store('media/'.$request->user()->id, 'public');

        return response()->json([
            'path' => $path,
            'location' => Storage::disk('public')->url($path),
        ]);
    }

    public function delete(Request $request)
    {
        $request->validate([
            'path' => ['required', 'string'],
        ]);

        $user = $request->user();
        $isAdmin = $user && $user->hasRole(['Manager', 'Super Admin']);
        $path = ltrim($request->input('path'), '/');

        if (! str_starts_with($path, 'media/') || str_contains($path, '..')) {
            return response()->json(['deleted' => false, 'message' => 'Invalid media path.'], 422);
        }

        if (! $isAdmin && ! str_starts_with($path, 'media/'.$user->id.'/')) {
            return response()->json(['deleted' => false, 'message' => 'Forbidden.'], 403);
        }

        $disk = Storage::disk('public');
        if (! $disk->exists($path)) {
            return response()->json(['deleted' => false, 'message' => 'File not found.'], 404);
        }

        $disk->delete($path);

        return response()->json(['deleted' => true]);
    }
}
