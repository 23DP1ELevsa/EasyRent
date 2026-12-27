<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;

final class PhotoJpeg
{
    public static function fromUpload(UploadedFile $file): string
    {
        $path = $file->getRealPath();
        $size = @getimagesize($path);
        abort_unless($size && $size['mime'] === $file->getMimeType() && $size[0] <= 4096 && $size[1] <= 4096
            && $size[0] * $size[1] <= 8000000, 422);
        abort_unless(extension_loaded('gd'), 503);
        $image = @imagecreatefromstring($file->getContent());
        abort_unless($image, 422);
        // Re-encode decoded pixels so metadata and appended data are never served.
        $bytes = self::resize($image, 2048, 92);
        if (strlen($bytes) > 2500000) {
            $bytes = self::resize($image, 2048, 86);
        }
        abort_if(strlen($bytes) > 2500000, 422);

        return $bytes;
    }

    public static function resize(\GdImage $image, int $limit, int $quality): string
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, $limit / max($width, $height));
        $w = max(1, (int) round($width * $scale));
        $h = max(1, (int) round($height * $scale));
        $result = imagecreatetruecolor($w, $h);
        imagefill($result, 0, 0, 0xFFFFFF);
        imagecopyresampled($result, $image, 0, 0, 0, 0, $w, $h, $width, $height);
        ob_start();
        try {
            abort_unless(imagejpeg($result, null, $quality), 422);

            return ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }
}
