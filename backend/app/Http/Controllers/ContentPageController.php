<?php

namespace App\Http\Controllers;

use App\Models\ContentPage;
use Illuminate\Http\JsonResponse;

class ContentPageController extends Controller
{
    public function __invoke(string $slug): JsonResponse
    {
        $page = ContentPage::with('latestPublication')->where('slug', $slug)->firstOrFail();
        $publication = $page->latestPublication;

        return response()->json($publication ? [
            'status' => 'published',
            'legal' => $page->legal,
            ...$publication->translations[app()->getLocale()],
            'version' => $publication->number,
            'updated_at' => $publication->published_at,
        ] : [
            'status' => 'draft',
            'legal' => $page->legal,
        ])->header('Cache-Control', 'no-store');
    }
}
