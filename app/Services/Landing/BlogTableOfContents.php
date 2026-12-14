<?php

namespace App\Services\Landing;

use App\Data\Platform\BlogHeadingData;
use Dom\HTMLDocument;

/**
 * The table of contents of a public blog post: every `h2` and `h3` in the rendered HTML, in order. `BlogMarkdown` gives
 * each of them an id, so the links need nothing else. Built on the server, so the SSR page already holds it.
 */
class BlogTableOfContents
{
    /**
     * @return list<BlogHeadingData>
     */
    public function fromHtml(string $html): array
    {
        if (trim($html) === '') {
            return [];
        }

        $document = HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$html.'</body></html>', LIBXML_NOERROR);
        $headings = [];

        foreach ($document->querySelectorAll('h2[id], h3[id]') as $heading) {
            $text = trim((string) preg_replace('/\s+/u', ' ', $heading->textContent ?? ''));

            if ($text === '') {
                continue;
            }

            $headings[] = new BlogHeadingData(
                id: (string) $heading->getAttribute('id'),
                text: $text,
                level: $heading->localName === 'h2' ? 2 : 3,
            );
        }

        return $headings;
    }
}
