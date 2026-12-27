<?php

namespace Database\Seeders;

use App\Models\FaqCategory;
use App\Models\FaqEntry;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class FaqSeeder extends Seeder
{
    public function run(): void
    {
        $content = require __DIR__.'/faq-content.php';

        DB::transaction(function () use ($content) {
            $categoryOrder = 0;
            foreach ($content as $key => [$titles, $entries]) {
                $category = FaqCategory::firstOrCreate(['seed_key' => $key], [
                    'titles' => array_combine(FaqEntry::LOCALES, $titles),
                    'sort_order' => $categoryOrder += 10,
                ]);
                $entryOrder = 0;
                foreach ($entries as $entryKey => [$link, $lv, $ru, $en]) {
                    $translations = [];
                    foreach (array_combine(FaqEntry::LOCALES, [$lv, $ru, $en]) as $locale => [$question, $answer]) {
                        $translations[$locale] = compact('question', 'answer');
                    }
                    FaqEntry::firstOrCreate(['seed_key' => $entryKey], [
                        'category_id' => $category->id,
                        'translations' => $translations,
                        'link' => $link,
                        'sort_order' => $entryOrder += 10,
                        'published' => true,
                    ]);
                }
            }
        });
    }
}
