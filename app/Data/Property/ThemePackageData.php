<?php

namespace App\Data\Property;

use App\Enums\ThemePackage;
use Spatie\LaravelData\Data;

/**
 * A theme package with its shadcn colour names. The page sets them as `data-base`, `data-theme` and `data-contrast`, on `<html>` for
 * the staff shell and on each preview card of the Appearance tab. See docs/02-property/06-appearance.md.
 */
class ThemePackageData extends Data
{
    public function __construct(
        public ThemePackage $value,
        public string $label,
        public string $description,
        public string $baseColor,
        public string $themeColor,
        public bool $highContrast,
    ) {}

    public static function fromEnum(ThemePackage $package): self
    {
        return new self($package, $package->label(), $package->description(), $package->baseColor(), $package->themeColor(), $package->isHighContrast());
    }
}
