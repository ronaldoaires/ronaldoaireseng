<?php

namespace Database\Seeders\Support;

use Illuminate\Support\Facades\Storage;

/**
 * Initial long sales page content shipped with the site. It is copied into the
 * product once (migration or seeder); from then on the admin edits it.
 */
class SalesPageContent
{
    public const CONCRETE_EBOOK_SLUG = 'concreto-armado-sem-misterio';

    /**
     * Sales page of "Concreto Armado sem Mistério", with its gallery images
     * copied to the public disk so the admin upload field can show and replace them.
     *
     * @return array<string, mixed>
     */
    public static function concreteEbook(): array
    {
        $page = require database_path('seeders/data/concreto-armado-sem-misterio-sales-page.php');

        $page['gallery'] = collect($page['gallery'])
            ->map(function (array $item): ?array {
                $source = public_path($item['image']);
                $target = 'products/sales/'.basename($item['image']);

                if (! is_file($source)) {
                    return null;
                }

                if (! Storage::disk('public')->exists($target)) {
                    Storage::disk('public')->put($target, file_get_contents($source));
                }

                return ['image' => $target, 'caption' => $item['caption']];
            })
            ->filter()
            ->values()
            ->all();

        return $page;
    }
}
