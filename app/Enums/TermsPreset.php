<?php

namespace App\Enums;

use InvalidArgumentException;

/**
 * A ready-made text shipped with the app, per document kind: registration terms in `resources/terms/{preset}/{locale}.md`,
 * confirmation letters in `resources/letters/{preset}/{locale}.md`.
 * The first lines of each file hold `version: N` between `---` marks.
 */
enum TermsPreset: string
{
    case StandardHotel = 'standard_hotel';
    case Hostel = 'hostel';
    case Resort = 'resort';
    case ServicedApartment = 'serviced_apartment';
    case Homestay = 'homestay';

    public function label(): string
    {
        return match ($this) {
            self::StandardHotel => __('Standard hotel'),
            self::Hostel => __('Hostel'),
            self::Resort => __('Resort'),
            self::ServicedApartment => __('Serviced apartment'),
            self::Homestay => __('Homestay'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $preset): array => ['value' => $preset->value, 'label' => $preset->label()],
            self::cases(),
        );
    }

    public static function forPropertyType(PropertyType $type): self
    {
        return match ($type) {
            PropertyType::Hotel => self::StandardHotel,
            PropertyType::Hostel => self::Hostel,
            PropertyType::Resort => self::Resort,
            PropertyType::ServicedApartment => self::ServicedApartment,
            PropertyType::Homestay => self::Homestay,
        };
    }

    public function path(Locale $locale, TermsDocumentKind $kind = TermsDocumentKind::RegistrationTerms): string
    {
        return resource_path("{$kind->presetFolder()}/{$this->value}/{$locale->value}.md");
    }

    /** The template version written in the file. */
    public function version(Locale $locale, TermsDocumentKind $kind = TermsDocumentKind::RegistrationTerms): int
    {
        return $this->read($locale, $kind)['version'];
    }

    /**
     * The template text without the version lines.
     * The English text can leave out its Malaysian items, for a property in another country.
     */
    public function body(Locale $locale, bool $withMalaysianItems = true, TermsDocumentKind $kind = TermsDocumentKind::RegistrationTerms): string
    {
        $body = $this->read($locale, $kind)['body'];

        if ($withMalaysianItems || $locale !== Locale::English || $kind !== TermsDocumentKind::RegistrationTerms) {
            return $body;
        }

        $body = preg_replace('/^- Tourism tax of \{\{tourism_tax_rate\}\}.*\n/m', '', $body) ?? $body;

        return str_replace(', under the Personal Data Protection Act 2010', '', $body);
    }

    /**
     * @return array{version: int, body: string}
     */
    private function read(Locale $locale, TermsDocumentKind $kind): array
    {
        $contents = file_get_contents($this->path($locale, $kind));

        if ($contents === false || ! preg_match('/\A---\nversion: (\d+)\n---\n(.*)\z/s', $contents, $matches)) {
            throw new InvalidArgumentException("The {$kind->presetFolder()} template [{$this->value}/{$locale->value}] has no version line.");
        }

        return ['version' => (int) $matches[1], 'body' => trim($matches[2])];
    }
}
