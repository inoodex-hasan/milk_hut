<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\ImageManager;

class ImageService
{
    /**
     * Convert an uploaded image to WebP and store it on the given disk/directory.
     */
    public function storeAsWebp(UploadedFile $file, string $directory, string $disk = 'public', int $quality = 85): string
    {
        $filename = Str::uuid() . '.webp';
        $path = trim($directory, '/') . '/' . $filename;

        $encoded = ImageManager::gd()
            ->read($file->getRealPath())
            ->toWebp($quality);

        Storage::disk($disk)->put($path, (string) $encoded);

        return $path;
    }
}
