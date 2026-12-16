<?php

namespace App\Http\Controllers;

use App\Support\Media;
use Illuminate\Support\Facades\Storage;

class MediaController extends Controller
{
    // Serves an uploaded photo or logo from storage/app/public
    public function show(string $path)
    {
        $disk = Storage::disk('public');
        abort_unless(Media::allowed($path) && $disk->exists($path), 404);

        return response()->file($disk->path($path), [
            'Cache-Control' => 'public, max-age=604800',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
