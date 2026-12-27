<?php

namespace App\Http\Controllers;

use App\Models\FaqCategory;
use App\Models\FaqEntry;
use Illuminate\Http\JsonResponse;

class FaqController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $locale = app()->getLocale();
        $minutes = (string) config('rental.hold_minutes');
        $categories = FaqCategory::with(['entries' => fn ($query) => $query->where('published', true)])
            ->orderBy('sort_order')->orderBy('id')->get()
            ->filter(fn (FaqCategory $category) => $category->entries->isNotEmpty())
            ->map(fn (FaqCategory $category) => [
                'id' => $category->id,
                'title' => $category->titles[$locale],
                'entries' => $category->entries->map(fn (FaqEntry $entry) => [
                    'id' => $entry->id,
                    'question' => $entry->translations[$locale]['question'],
                    'answer' => str_replace('{hold_minutes}', $minutes, $entry->translations[$locale]['answer']),
                    'link' => $entry->link,
                ]),
            ])->values();

        return response()->json(['categories' => $categories])->header('Cache-Control', 'no-store');
    }
}
