<?php

namespace App\Http\Controllers;

use App\Models\FaqCategory;
use App\Models\FaqEntry;
use App\Support\AdminChanges;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminFaqController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'categories' => FaqCategory::with('entries')->orderBy('sort_order')->orderBy('id')->get(),
            'links' => FaqEntry::LINKS,
        ])->header('Cache-Control', 'no-store');
    }

    public function category(Request $request, ?int $id = null): JsonResponse
    {
        $rules = [
            'titles' => ['required', 'array:lv,ru,en'],
            'sort_order' => ['required', 'integer', 'between:0,65535'],
        ];
        foreach (FaqEntry::LOCALES as $locale) {
            $rules["titles.$locale"] = ['required', 'string', 'max:120'];
        }

        return $this->save($request, new FaqCategory, 'faq_category', $id, $request->validate($rules));
    }

    public function entry(Request $request, ?int $id = null): JsonResponse
    {
        $rules = [
            'category_id' => ['required', 'integer', 'exists:faq_categories,id'],
            'translations' => ['required', 'array:lv,ru,en'],
            'link' => ['present', 'nullable', 'string', Rule::in(FaqEntry::LINKS)],
            'sort_order' => ['required', 'integer', 'between:0,65535'],
            'published' => ['required', 'boolean'],
        ];
        foreach (FaqEntry::LOCALES as $locale) {
            $rules["translations.$locale"] = ['required', 'array:question,answer'];
            $rules["translations.$locale.question"] = ['required', 'string', 'max:240'];
            $rules["translations.$locale.answer"] = ['required', 'string', 'max:4000'];
        }

        return $this->save($request, new FaqEntry, 'faq_entry', $id, $request->validate($rules));
    }

    private function save(Request $request, Model $model, string $target, ?int $id, array $data): JsonResponse
    {
        $actor = $request->user();
        $record = AdminChanges::run($actor, function () use ($actor, $model, $target, $id, $data) {
            $record = $id === null ? $model : $model->newQuery()->lockForUpdate()->findOrFail($id);
            $before = $id === null ? null : $record->only(array_keys($data));
            $record->fill($data);
            if ($record->isDirty()) {
                $record->save();
                AdminChanges::record($actor, $id === null ? 'faq_created' : 'faq_updated', $target,
                    $record->getKey(), null, $before, $record->only(array_keys($data)));
            }

            return $record;
        });

        return response()->json($record, $id === null ? 201 : 200)->header('Cache-Control', 'no-store');
    }
}
