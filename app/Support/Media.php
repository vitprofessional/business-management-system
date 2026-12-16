<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Links to uploaded images (profile photos, business logos).
 * Files are served by a route instead of the public/storage shortcut,
 * so they show up on XAMPP/Windows without running `php artisan storage:link`.
 */
class Media
{
    public const FOLDERS = ['avatars', 'logos'];

    public static function url(?string $path): ?string
    {
        $path = ltrim(trim((string) $path), '/');
        if ($path === '') {
            return null;
        }
        if (Str::startsWith($path, ['http://', 'https://'])) {
            return $path;
        }
        $version = @filemtime(Storage::disk('public')->path($path)) ?: null;

        return route('media.show', ['path' => $path]).($version ? '?v='.$version : '');
    }

    /** True for a file inside one of the upload folders, with no way to climb out of them. */
    public static function allowed(string $path): bool
    {
        $path = str_replace('\\', '/', $path);
        if ($path === '' || str_contains($path, '..') || str_starts_with($path, '/')) {
            return false;
        }

        return in_array(Str::before($path, '/'), self::FOLDERS, true) && substr_count($path, '/') === 1;
    }
}
