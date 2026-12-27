<?php

namespace App\Http\Controllers;

use App\Models\PakalpojumuSniedzejs;
use App\Support\ProviderTrust;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProviderProfileController extends Controller
{
    public function show(int $id): JsonResponse
    {
        $profile = ProviderTrust::summary($id);
        abort_unless($profile, 404, __('app.notFound'));

        return response()->json($profile)->header('Cache-Control', 'no-store');
    }

    public function reviews(Request $request, int $id): JsonResponse
    {
        $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);
        $provider = PakalpojumuSniedzejs::publicProfile()->findOrFail($id);
        $reviews = $provider->reviews()->visible()->fromCompletedRental()
            ->with(['klients:klients_id,persona_id', 'klients.persona:persona_id,vards'])
            ->orderByDesc('atsauksme.created_at')->orderByDesc('atsauksme_id')
            ->simplePaginate(12, ['atsauksme_id', 'klients_id', 'vertejums', 'komentars', 'datums', 'atsauksme.created_at']);

        return response()->json([
            'reviews' => $reviews->getCollection()->map(fn ($review) => [
                'id' => $review->getKey(),
                'author' => $review->klients?->persona?->vards,
                'rating' => (int) $review->vertejums,
                'comment' => $review->komentars,
                'published_on' => $review->datums->toDateString(),
            ]),
            'has_more' => $reviews->hasMorePages(),
        ])->header('Cache-Control', 'no-store');
    }
}
