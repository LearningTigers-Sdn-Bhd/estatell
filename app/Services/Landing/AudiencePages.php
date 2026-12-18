<?php

namespace App\Services\Landing;

/**
 * The public /for/* pages, one per kind of property Estatell is built for. Their copy lives in one JSON file that the
 * React pages import too (resources/js/components/landing/audiences.json), so the routes, sitemap.xml and llms.txt can
 * never drift from the pages. Add a page by adding an entry to that file.
 */
final class AudiencePages
{
    private const SOURCE = 'js/components/landing/audiences.json';

    /**
     * @return list<array{slug: string, name: string, description: string, keywords: list<string>, blurb: string}>
     */
    public static function all(): array
    {
        /** @var list<array{slug: string, name: string, description: string, keywords: list<string>, blurb: string}> */
        return json_decode((string) file_get_contents(resource_path(self::SOURCE)), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @return list<string>
     */
    public static function slugs(): array
    {
        return array_column(self::all(), 'slug');
    }
}
