<?php

namespace App\Data\Platform;

use Spatie\LaravelData\Data;

/**
 * One line of a public blog post's table of contents.
 */
class BlogHeadingData extends Data
{
    public function __construct(
        public string $id,
        public string $text,
        public int $level,
    ) {}
}
