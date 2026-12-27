<?php

namespace App\Handover;

use App\Models\NodosanasAkts;
use App\Support\PhotoJpeg;
use Illuminate\Http\UploadedFile;

final class Photos
{
    public static function add(NodosanasAkts $act, UploadedFile $file, array $meta): array
    {
        $bytes = PhotoJpeg::fromUpload($file);
        $hash = hash('sha256', $bytes);
        $row = $act->foto()->forceCreate(['sha256' => $hash, 'saturs' => $bytes]);

        return $meta + ['id' => $row->getKey(), 'sha256' => $hash];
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

        $jpeg = PhotoJpeg::resize($image, 1200, 84);
        if (strlen($jpeg) > 450000) {
            $jpeg = PhotoJpeg::resize($image, 960, 78);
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
