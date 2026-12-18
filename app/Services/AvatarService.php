<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AvatarService
{
    private const MAX_DIMENSION = 6000;

    /**
     * Validate real image headers/dimensions, strip metadata via GD/Imagick when available,
     * and store under a randomized safe filename on the public disk.
     *
     * @return array{path: string, url: string}
     */
    public function storeSanitized(UploadedFile $file, int $userId, ?string $previousPath = null): array
    {
        $realPath = $file->getRealPath();
        if (! $realPath || ! is_file($realPath)) {
            throw ValidationException::withMessages([
                'avatar' => ['Uploaded file could not be read.'],
            ]);
        }

        $info = @getimagesize($realPath);
        if ($info === false || empty($info[0]) || empty($info[1])) {
            throw ValidationException::withMessages([
                'avatar' => ['The uploaded file is not a valid image.'],
            ]);
        }

        [$width, $height, $imageType] = $info;
        if ($width > self::MAX_DIMENSION || $height > self::MAX_DIMENSION) {
            throw ValidationException::withMessages([
                'avatar' => ['Image dimensions exceed the maximum allowed size.'],
            ]);
        }

        $mimeMap = [
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_PNG  => 'png',
            IMAGETYPE_WEBP => 'webp',
        ];

        if (! isset($mimeMap[$imageType])) {
            throw ValidationException::withMessages([
                'avatar' => ['Only JPG, PNG, and WebP images are supported.'],
            ]);
        }

        $ext = $mimeMap[$imageType];
        $relativePath = "avatars/{$userId}/" . Str::random(24) . ".{$ext}";

        $encoded = $this->reencodeImage($realPath, $imageType);

        if ($encoded !== null) {
            Storage::disk('public')->put($relativePath, $encoded);
        } else {
            Storage::disk('public')->putFileAs(
                "avatars/{$userId}",
                $file,
                basename($relativePath)
            );
        }

        if ($previousPath && str_starts_with($previousPath, 'avatars/') && Storage::disk('public')->exists($previousPath)) {
            Storage::disk('public')->delete($previousPath);
        }

        return [
            'path' => $relativePath,
            'url'  => asset('storage/' . $relativePath),
        ];
    }

    private function reencodeImage(string $realPath, int $imageType): ?string
    {
        if (extension_loaded('gd')) {
            $raw = @file_get_contents($realPath);
            if ($raw === false) {
                return null;
            }

            $src = @imagecreatefromstring($raw);
            if ($src === false) {
                throw ValidationException::withMessages([
                    'avatar' => ['The uploaded image appears corrupted or unreadable.'],
                ]);
            }

            ob_start();
            $ok = false;

            if ($imageType === IMAGETYPE_JPEG) {
                $ok = imagejpeg($src, null, 88);
            } elseif ($imageType === IMAGETYPE_PNG) {
                imagealphablending($src, false);
                imagesavealpha($src, true);
                $ok = imagepng($src, null, 6);
            } elseif ($imageType === IMAGETYPE_WEBP && function_exists('imagewebp')) {
                $ok = imagewebp($src, null, 88);
            }

            $bytes = ob_get_clean();
            imagedestroy($src);

            if ($ok && is_string($bytes) && $bytes !== '') {
                return $bytes;
            }
        }

        if (class_exists(\Imagick::class)) {
            try {
                $img = new \Imagick($realPath);
                $img->stripImage();
                $format = match ($imageType) {
                    IMAGETYPE_JPEG => 'jpeg',
                    IMAGETYPE_PNG  => 'png',
                    IMAGETYPE_WEBP => 'webp',
                    default        => 'jpeg',
                };
                $img->setImageFormat($format);
                $blob = $img->getImageBlob();
                $img->clear();
                $img->destroy();
                return $blob ?: null;
            } catch (\Throwable) {
                throw ValidationException::withMessages([
                    'avatar' => ['The uploaded image could not be processed.'],
                ]);
            }
        }

        return null;
    }
}
