<?php

use Inertia\Testing\AssertableInertia as Assert;

/**
 * A staff navigation group found by its context key and label, not by its position, so moving menu items does not
 * break unrelated tests.
 *
 * @return array{label: string, items: list<array<string, mixed>>}|null
 */
function navGroup(Assert $page, string $context, string $label): ?array
{
    $groups = collect($page->toArray()['props']['navigation']['contexts'])->firstWhere('key', $context)['groups'] ?? [];

    return collect($groups)->firstWhere('label', $label);
}

/**
 * A staff navigation item found by its context key and title in any of the context's groups.
 *
 * @return array<string, mixed>|null
 */
function navItem(Assert $page, string $context, string $title): ?array
{
    $groups = collect($page->toArray()['props']['navigation']['contexts'])->firstWhere('key', $context)['groups'] ?? [];

    return collect($groups)->flatMap(fn (array $group): array => $group['items'])->firstWhere('title', $title);
}
