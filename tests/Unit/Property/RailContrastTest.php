<?php

/**
 * The staff rail labels sit on the theme package's primary. Strict 4.5:1 for the label on the rail and on the darker
 * active block (`color-mix(in oklch, var(--rail) 80%, black)`), in light and dark mode, for every package.
 * See docs/02-property/06-appearance.md#what-a-package-changes.
 */
function railCss(): string
{
    return file_get_contents(dirname(__DIR__, 3).'/resources/css/app.css')
        .file_get_contents(dirname(__DIR__, 3).'/resources/css/theme-packages.css');
}

/**
 * The oklch tokens of the first block whose selector list starts with this selector.
 *
 * @return array<string, array{float, float, float}>
 */
function railBlock(string $selector): array
{
    $css = railCss();
    $at = strpos($css, $selector.' {');
    $at = $at === false ? strpos($css, $selector.',') : $at;

    expect($at)->not->toBeFalse("No CSS block for {$selector}");

    $start = strpos($css, '{', $at) + 1;
    $body = substr($css, $start, strpos($css, '}', $start) - $start);
    preg_match_all('/--([\w-]+):\s*oklch\(([\d.]+) ([\d.]+) ([\d.]+)/', $body, $matches, PREG_SET_ORDER);

    $tokens = [];
    foreach ($matches as [, $name, $lightness, $chroma, $hue]) {
        $tokens[$name] = [(float) $lightness, (float) $chroma, (float) $hue];
    }

    return $tokens;
}

/**
 * @param  array{float, float, float}  $colour
 */
function railLuminance(array $colour): float
{
    [$lightness, $chroma, $hue] = $colour;
    $a = $chroma * cos(deg2rad($hue));
    $b = $chroma * sin(deg2rad($hue));
    $l = ($lightness + 0.3963377774 * $a + 0.2158037573 * $b) ** 3;
    $m = ($lightness - 0.1055613458 * $a - 0.0638541728 * $b) ** 3;
    $s = ($lightness - 0.0894841775 * $a - 1.2914855480 * $b) ** 3;
    $clamp = fn (float $value): float => min(max($value, 0), 1);

    return 0.2126 * $clamp(4.0767416621 * $l - 3.3077115913 * $m + 0.2309699292 * $s)
        + 0.7152 * $clamp(-1.2684380046 * $l + 2.6097574011 * $m - 0.3413193965 * $s)
        + 0.0722 * $clamp(-0.0041960863 * $l - 0.7034186147 * $m + 1.7076147010 * $s);
}

/**
 * @param  array{float, float, float}  $one
 * @param  array{float, float, float}  $two
 */
function railContrast(array $one, array $two): float
{
    $luminances = [railLuminance($one), railLuminance($two)];

    return (max($luminances) + 0.05) / (min($luminances) + 0.05);
}

it('keeps rail labels at 4.5:1 on the rail and the active block', function (string $mode, ?string $selector) {
    $base = railBlock($mode === 'light' ? ':root' : '.dark');
    $tokens = $selector === null ? [] : railBlock($selector);
    $rail = $tokens['rail'] ?? $tokens['primary'] ?? $base['primary'];
    $label = $tokens['rail-foreground'] ?? $tokens['primary-foreground'] ?? $base['primary-foreground'];
    $active = [$rail[0] * 0.8, $rail[1] * 0.8, $rail[2]];

    expect(railContrast($rail, $label))->toBeGreaterThanOrEqual(4.5)
        ->and(railContrast($active, $label))->toBeGreaterThanOrEqual(4.5);
})->with(function (): array {
    $cases = ['default, light' => ['light', null], 'default, dark' => ['dark', null]];

    foreach (['emerald', 'blue', 'violet', 'indigo', 'sky', 'neutral', 'pink'] as $theme) {
        $cases["{$theme}, light"] = ['light', ":root[data-theme='{$theme}']"];
        $cases["{$theme}, dark"] = ['dark', ":root.dark[data-theme='{$theme}']"];
    }

    $cases['high contrast, light'] = ['light', ":root[data-contrast='high']"];
    $cases['high contrast, dark'] = ['dark', ":root.dark[data-contrast='high']"];

    return $cases;
});

it('gives Graphite and High contrast a dark rail in dark mode', function (string $selector) {
    expect(railBlock($selector)['rail'][0])->toBeLessThan(0.5);
})->with([":root.dark[data-theme='neutral']", ":root.dark[data-contrast='high']"]);
