<?php

namespace App\Services\Landing;

use App\Models\BlogPost;
use League\CommonMark\Exception\CommonMarkException;
use League\CommonMark\Extension\FrontMatter\Data\SymfonyYamlFrontMatterParser;
use League\CommonMark\Extension\FrontMatter\FrontMatterParser;
use Symfony\Component\Yaml\Yaml;

/**
 * A blog post as a `.md` file: YAML front matter with the Details fields, then the Markdown text. `category` holds the
 * category's URL slug; `keywords` is a list. Used to import and
 * export posts from the editor.
 */
class BlogPostFile
{
    /** The front matter keys a file may hold, in the order export writes them. Other keys are ignored. */
    public const array KEYS = ['title', 'slug', 'excerpt', 'category', 'seo_title', 'seo_description', 'keywords'];

    /**
     * Read a file. Only the known keys come back, and only those the file has, so a missing key can keep the post's
     * value. A file without front matter is all text. Null when the front matter is not a valid YAML map.
     *
     * @return array{fields: array<string, mixed>, markdown: string}|null
     */
    public function read(string $contents): ?array
    {
        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents) ?? $contents;

        try {
            $input = new FrontMatterParser(new SymfonyYamlFrontMatterParser)->parse($contents);
        } catch (CommonMarkException) {
            return null;
        }

        $frontMatter = $input->getFrontMatter() ?? [];

        if (! is_array($frontMatter)) {
            return null;
        }

        $fields = [];

        foreach (self::KEYS as $key) {
            if (array_key_exists($key, $frontMatter)) {
                $value = $frontMatter[$key];
                $fields[$key] = is_int($value) || is_float($value) ? (string) $value : $value;
            }
        }

        return ['fields' => $fields, 'markdown' => trim($input->getContent())];
    }

    /**
     * Write the saved post as a file. Empty search fields, a missing category and an empty keyword list are left out.
     * Load `category` and `keywords` first.
     */
    public function write(BlogPost $post): string
    {
        $keywords = $post->keywords->pluck('keyword')->all();
        $frontMatter = array_filter([
            'title' => $post->title,
            'slug' => $post->slug,
            'excerpt' => $post->excerpt,
            'category' => $post->category?->slug,
            'seo_title' => $post->seo_title,
            'seo_description' => $post->seo_description,
            'keywords' => $keywords === [] ? null : $keywords,
        ], fn (string|array|null $value): bool => filled($value));

        $markdown = trim((string) $post->body_markdown);

        return "---\n".Yaml::dump($frontMatter)."---\n".($markdown === '' ? '' : "\n".$markdown."\n");
    }

    public function fileName(BlogPost $post): string
    {
        return $post->slug.'.md';
    }
}
