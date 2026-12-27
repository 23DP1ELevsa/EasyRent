<?php

namespace Database\Seeders;

use App\Models\ContentPage;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ContentPageSeeder extends Seeder
{
    public function run(): void
    {
        $information = require __DIR__.'/content/information.php';
        $legal = require __DIR__.'/content/legal.php';

        DB::transaction(function () use ($information, $legal) {
            foreach ($information + $legal as $slug => $copy) {
                $translations = [];
                foreach ($copy as $locale => [$title, $body]) {
                    $translations[$locale] = compact('title', 'body');
                }

                $page = ContentPage::firstOrCreate(['slug' => $slug], [
                    'legal' => isset($legal[$slug]),
                    'translations' => $translations,
                    'draft_revision' => 1,
                ]);
                if ($page->wasRecentlyCreated && ! $page->legal) {
                    $page->publish();
                }
            }
        });
    }
}
