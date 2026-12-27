<?php

namespace App\Http\Controllers;

use App\Models\ContentPage;
use App\Support\AdminChanges;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminContentPageController extends Controller
{
    public function index(): JsonResponse
    {
        $pages = ContentPage::with('latestPublication')->orderBy('id')->get()->map($this->details(...));

        return response()->json(['pages' => $pages]);
    }

    public function update(Request $request, ContentPage $page): JsonResponse
    {
        $rules = [
            'revision' => ['required', 'integer', 'min:1'],
            'translations' => ['required', 'array:lv,ru,en'],
        ];
        foreach (['lv', 'ru', 'en'] as $locale) {
            $rules["translations.$locale"] = ['required', 'array:title,body'];
            $rules["translations.$locale.title"] = ['required', 'string', 'max:160'];
            $rules["translations.$locale.body"] = ['required', 'string', 'max:18000'];
        }
        $data = $request->validate($rules);
        $actor = $request->user();
        $result = AdminChanges::run($actor, function () use ($actor, $page, $data) {
            $record = $this->lockDraft($page, (int) $data['revision']);
            $stored = $record->translations;
            $changed = collect($data['translations'])->contains(fn (array $text, string $locale) => $stored[$locale]['title'] !== $text['title'] || $stored[$locale]['body'] !== $text['body']);
            if ($changed) {
                $before = $record->only(['slug', 'draft_revision', 'translations']);
                $record->update([
                    'translations' => $data['translations'],
                    'draft_revision' => $record->draft_revision + 1,
                ]);
                AdminChanges::record($actor, 'content_draft_updated', 'content_page', $record->id, null,
                    $before, $record->only(array_keys($before)));
            }

            return $this->details($record);
        });

        return response()->json($result);
    }

    public function publish(Request $request, ContentPage $page): JsonResponse
    {
        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:1'],
            'legal_reviewed' => $page->legal ? ['required', 'accepted'] : ['sometimes', 'boolean'],
        ]);
        $actor = $request->user();
        $result = AdminChanges::run($actor, function () use ($actor, $page, $data) {
            $record = $this->lockDraft($page, (int) $data['revision']);
            $previous = $record->latestPublication;
            if ($previous?->draft_revision !== $record->draft_revision) {
                $publication = $record->publish();
                $record->setRelation('latestPublication', $publication);
                AdminChanges::record($actor, 'content_published', 'content_page', $record->id, null,
                    ['slug' => $record->slug, 'version' => $previous?->number],
                    ['slug' => $record->slug, 'version' => $publication->number,
                        'draft_revision' => $record->draft_revision, 'legal_reviewed' => $record->legal]);
            }

            return $this->details($record);
        });

        return response()->json($result);
    }

    public function versions(ContentPage $page): JsonResponse
    {
        return response()->json([
            'versions' => $page->versions()->latest('number')->get(['number', 'published_at']),
        ]);
    }

    public function version(ContentPage $page, int $number): JsonResponse
    {
        return response()->json($page->versions()->where('number', $number)->firstOrFail(['number', 'published_at', 'translations']));
    }

    private function lockDraft(ContentPage $page, int $revision): ContentPage
    {
        $record = ContentPage::lockForUpdate()->findOrFail($page->id);
        abort_if($record->draft_revision !== $revision, 409);

        return $record;
    }

    private function details(ContentPage $page): array
    {
        $publication = $page->latestPublication;

        return [
            'slug' => $page->slug,
            'legal' => $page->legal,
            'translations' => $page->translations,
            'revision' => $page->draft_revision,
            'updated_at' => $page->updated_at,
            'version' => $publication?->number,
            'published_at' => $publication?->published_at,
            'has_draft' => $publication?->draft_revision !== $page->draft_revision,
        ];
    }
}
