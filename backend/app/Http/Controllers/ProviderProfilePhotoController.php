<?php

namespace App\Http\Controllers;

use App\Models\PakalpojumuSniedzejs;
use App\Models\Persona;
use App\Models\ProviderProfilePhoto;
use App\Models\TransportlidzeklaFoto;
use App\Support\AccountRestrictions;
use App\Support\ProviderTrust;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProviderProfilePhotoController extends Controller
{
    public function show(int $id): Response
    {
        $photo = ProviderProfilePhoto::whereIn('sniedzejs_id', PakalpojumuSniedzejs::publicProfile()
            ->whereKey($id)->select('sniedzejs_id'))->first();
        abort_unless($photo, 404, '', ['Cache-Control' => 'no-store']);

        return response(base64_decode($photo->image), 200, [
            'Content-Type' => 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->loma === 'pakalpojumu_sniedzejs', 403, __('app.providerOnly'));
        $data = $request->validate([
            'photo' => [...TransportlidzeklaFoto::fileRules(), 'dimensions:max_width=3000,max_height=3000'],
        ], TransportlidzeklaFoto::fileMessages('photo') + ['photo.dimensions' => __('trust.photo_dimensions')]);
        $image = $this->normalize($data['photo']->getContent());

        $id = DB::transaction(function () use ($request, $image) {
            $provider = $this->lockOwner($request->user());
            $provider->profilePhoto()->updateOrCreate([], ['image' => $image]);

            return $provider->getKey();
        }, 3);

        return response()->json(['photo_url' => ProviderTrust::photoUrl($id)])->header('Cache-Control', 'no-store');
    }

    public function destroy(Request $request): Response
    {
        DB::transaction(fn () => $this->lockOwner($request->user())->profilePhoto()->delete(), 3);

        return response()->noContent();
    }

    private function lockOwner(Persona $actor): PakalpojumuSniedzejs
    {
        $account = Persona::lockActiveAccounts($actor->getKey())[$actor->getKey()];
        AccountRestrictions::assertCurrent($actor, $account);
        AccountRestrictions::assertUnblocked($account);
        abort_unless($account->loma === 'pakalpojumu_sniedzejs', 403, __('app.providerOnly'));

        return $account->pakalpojumuSniedzejs()->firstOrFail();
    }

    private function normalize(string $contents): string
    {
        $source = @imagecreatefromstring($contents);
        if (! $source) {
            throw ValidationException::withMessages(['photo' => __('vehicle.photo_invalid')]);
        }

        // Crop and re-encode so the public photo contains no source metadata.
        $size = min(imagesx($source), imagesy($source));
        $avatar = imagecreatetruecolor(320, 320);
        imagefill($avatar, 0, 0, imagecolorallocate($avatar, 255, 255, 255));
        imagecopyresampled($avatar, $source, 0, 0, intdiv(imagesx($source) - $size, 2),
            intdiv(imagesy($source) - $size, 2), 320, 320, $size, $size);

        ob_start();
        try {
            imagejpeg($avatar, null, 85);

            return base64_encode(ob_get_contents());
        } finally {
            ob_end_clean();
        }
    }
}
