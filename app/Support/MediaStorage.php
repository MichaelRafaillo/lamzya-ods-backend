<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

final class MediaStorage
{
    public static function diskName(): string
    {
        return (string) config('filesystems.media_disk', 'public');
    }

    public static function store(UploadedFile $file, string $directory): string
    {
        $stored = $file->store(trim($directory, '/'), self::diskName());

        return is_string($stored) ? $stored : '';
    }

    public static function delete(?string $path): void
    {
        if (blank($path) || self::isExternalUrl($path)) {
            return;
        }

        Storage::disk(self::diskName())->delete(ltrim($path, '/'));
    }

    public static function url(?string $path): ?string
    {
        if (blank($path)) {
            return null;
        }

        if (self::isExternalUrl($path)) {
            return $path;
        }

        $normalized = ltrim($path, '/');
        $diskName = self::diskName();

        if ($diskName === 'public') {
            $storagePath = '/storage/'.$normalized;

            if (! app()->runningInConsole() && request()) {
                return request()->getSchemeAndHttpHost().$storagePath;
            }

            return rtrim((string) config('app.url'), '/').$storagePath;
        }

        return Storage::disk($diskName)->url($normalized);
    }

    private static function isExternalUrl(string $path): bool
    {
        return str_starts_with($path, 'http://') || str_starts_with($path, 'https://');
    }
}
