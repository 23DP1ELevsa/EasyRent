<?php

namespace App\Handover;

use App\Models\NodosanasAkts;
use Illuminate\Http\UploadedFile;

final class Photos
{
    public static function add(NodosanasAkts $act, UploadedFile $file, array $meta): array
    {
        $path = $file->getRealPath();
        $size = @getimagesize($path);
        abort_unless($size && $size['mime'] === $file->getMimeType() && $size[0] <= 4096 && $size[1] <= 4096
            && $size[0] * $size[1] <= 8000000, 422);
        abort_unless(extension_loaded('gd'), 503);
        $image = @imagecreatefromstring($file->getContent());
        abort_unless($image, 422);
        // Keep only decoded pixels. The stored JPEG is the immutable evidence.
        $bytes = self::jpeg($image, 2048, 92);
        if (strlen($bytes) > 2500000) {
            $bytes = self::jpeg($image, 2048, 86);
        }
        abort_if(strlen($bytes) > 2500000, 422);
        $hash = hash('sha256', $bytes);
        $row = $act->foto()->forceCreate(['sha256' => $hash, 'saturs' => $bytes]);

        return $meta + ['id' => $row->getKey(), 'sha256' => $hash];
    }

    private static function jpeg(\GdImage $image, int $limit, int $quality): string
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

    public static function load(NodosanasAkts $act, array $meta): string
    {
        $photo = $act->foto()->find($meta['id']);
        abort_unless($photo, 409);

        return $photo->bytes($meta['sha256']);
    }

    public static function forPdf(NodosanasAkts $act, array $meta): string
    {
        abort_unless(extension_loaded('gd'), 503);
        $image = imagecreatefromstring(self::load($act, $meta));

        $jpeg = self::jpeg($image, 1200, 84);
        if (strlen($jpeg) > 450000) {
            $jpeg = self::jpeg($image, 960, 78);
        }

        return 'data:image/jpeg;base64,'.base64_encode($jpeg);
    }

    /** Remove unused draft bytes, never references from a frozen version. */
    public static function discard(NodosanasAkts $act, int $id): void
    {
        foreach ($act->versijas()->select(['rezervacija_id', 'versija', 'saturs', 'sha256'])->cursor() as $version) {
            if (in_array($id, array_column($version->snapshot()['inspection']['photos'], 'id'), true)) {
                return;
            }
        }
        $act->foto()->whereKey($id)->delete();
    }
}
