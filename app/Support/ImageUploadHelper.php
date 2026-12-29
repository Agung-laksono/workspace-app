<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

class ImageUploadHelper
{
    private const MIME_TO_EXT = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];

    public static function storeBase64Image(
        string $dataUri,
        string $directory,
        string $prefix = 'img',
        int $maxBytes = 5242880,
    ): ?string {
        if (! preg_match('/^data:image\/(png|jpeg|jpg|webp|gif);base64,([A-Za-z0-9+\/=\r\n]+)$/i', trim($dataUri), $matches)) {
            return null;
        }

        $binary = base64_decode($matches[2], true);
        if ($binary === false || strlen($binary) === 0 || strlen($binary) > $maxBytes) {
            return null;
        }

        $info = @getimagesizefromstring($binary);
        if (! is_array($info) || empty($info['mime']) || ! isset(self::MIME_TO_EXT[$info['mime']])) {
            return null;
        }

        $ext = self::MIME_TO_EXT[$info['mime']];
        $fileName = $prefix.'_'.time().'_'.uniqid('', true).'.'.$ext;
        $path = trim($directory, '/').'/'.$fileName;

        Storage::disk('public')->put($path, $binary);

        return $path;
    }

    public static function isValidHexColor(?string $color): bool
    {
        return is_string($color) && (bool) preg_match('/^#[0-9a-fA-F]{3,8}$/', trim($color));
    }
}
