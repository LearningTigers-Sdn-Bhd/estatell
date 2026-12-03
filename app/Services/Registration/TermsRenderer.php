<?php

namespace App\Services\Registration;

use App\Enums\Locale;
use App\Enums\SystemTransactionCode;
use App\Enums\TaxRateType;
use App\Enums\TermsDocumentKind;
use App\Enums\TermsPlaceholder;
use App\Models\Property;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Fills placeholders in a terms text, renders its markdown and lists its checklist items.
 *
 * A checklist item is a task-list line (`- [ ] text`). Its position in the list is its identity.
 */
class TermsRenderer
{
    /** The most tick boxes one version can have. */
    public const MAX_CHECKLIST_ITEMS = 10;

    private const PLACEHOLDER_PATTERN = '/\{\{\s*([a-z_]+)\s*\}\}/';

    private const ITEM_PATTERN = '/^[ \t]*[-*+][ \t]+\[[ xX]\][ \t]+(.+?)[ \t]*$/m';

    /**
     * The values the placeholders take for a property. Needs the property settings. A letter prints 24-hour times, like
     * its booking details.
     *
     * @return array<string, string> keyed by `TermsPlaceholder` value
     */
    public function valuesFor(Property $property, TermsDocumentKind $kind = TermsDocumentKind::RegistrationTerms): array
    {
        $settings = $property->settings;
        $timeFormat = $kind === TermsDocumentKind::ConfirmationLetter ? 'H:i' : 'g:i A';

        return [
            TermsPlaceholder::PropertyName->value => $property->name,
            TermsPlaceholder::CheckInTime->value => $settings === null ? '' : Carbon::parse($settings->check_in_time)->format($timeFormat),
            TermsPlaceholder::CheckOutTime->value => $settings === null ? '' : Carbon::parse($settings->check_out_time)->format($timeFormat),
            TermsPlaceholder::SecurityDeposit->value => $settings === null ? '' : "{$settings->currency->getCurrencyCode()} {$settings->security_deposit_amount}",
            TermsPlaceholder::TourismTaxRate->value => $settings === null ? '' : $this->tourismTax($property, $settings->currency->getCurrencyCode()),
        ];
    }

    /**
     * The values the editor preview fills in: the property's own, plus sample booking details for a letter.
     * The real booking fills a letter when it is printed.
     *
     * @return array<string, string> keyed by `TermsPlaceholder` value
     */
    public function previewValuesFor(Property $property, TermsDocumentKind $kind, Locale $locale): array
    {
        $values = $this->valuesFor($property, $kind);

        if ($kind !== TermsDocumentKind::ConfirmationLetter) {
            return $values;
        }

        $arrival = now()->addDays(10)->settings(['locale' => $locale->value]);

        return $values + [
            TermsPlaceholder::GuestName->value => 'Tan Wei Ming',
            TermsPlaceholder::Reference->value => 'WA1-0142',
            TermsPlaceholder::ArrivalDate->value => $arrival->translatedFormat('l, j F Y'),
            TermsPlaceholder::DepartureDate->value => $arrival->addDays(3)->translatedFormat('l, j F Y'),
            TermsPlaceholder::Nights->value => '3',
        ];
    }

    /**
     * Fill the placeholders, render the markdown and list the checklist items.
     * The checklist lines are left out of the html, because the card draws them as checkboxes.
     *
     * @param  array<string, string>  $values  keyed by `TermsPlaceholder` value
     * @return array{html: string, text: string, items: list<array{position: int, text: string}>}
     */
    public function render(string $body, array $values): array
    {
        $filled = $this->fill($body, $values);

        $items = $this->items($filled);

        return [
            'html' => Str::markdown(preg_replace(self::ITEM_PATTERN, '', $filled) ?? $filled, ['html_input' => 'strip', 'allow_unsafe_links' => false]),
            'text' => $filled,
            'items' => array_map(
                fn (string $text, int $position): array => ['position' => $position, 'text' => $text],
                $items,
                array_keys($items),
            ),
        ];
    }

    /**
     * The terms in reading order, split where the checklist lines are: each part is the rendered text
     * followed by the checklist items that come right after it. A PDF draws the boxes where the author wrote them.
     *
     * @param  array<string, string>  $values  keyed by `TermsPlaceholder` value
     * @return list<array{html: string, items: list<array{position: int, text: string}>}>
     */
    public function parts(string $body, array $values): array
    {
        $pieces = preg_split('/((?:^[ \t]*[-*+][ \t]+\[[ xX]\][ \t]+.+?[ \t]*(?:\R|$))+)/m', $this->fill($body, $values), -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        $position = 0;
        $parts = [];

        for ($index = 0; $index < count($pieces); $index += 2) {
            $items = [];

            foreach ($this->items($pieces[$index + 1] ?? '') as $text) {
                $items[] = ['position' => $position++, 'text' => $text];
            }

            $parts[] = [
                'html' => Str::markdown($pieces[$index], ['html_input' => 'strip', 'allow_unsafe_links' => false]),
                'items' => $items,
            ];
        }

        return $parts;
    }

    /**
     * The checklist items of a terms text, in order, as written.
     *
     * @return list<string>
     */
    public function items(string $body): array
    {
        preg_match_all(self::ITEM_PATTERN, $body, $matches);

        return $matches[1];
    }

    /**
     * Whether `{{booking_details}}` appears at most once, and only on a line of its own. A letter prints the
     * booking details at that line.
     */
    public function placesBookingDetailsOnce(string $body): bool
    {
        $token = TermsPlaceholder::BookingDetails->value;
        $anywhere = preg_match_all('/\{\{\s*'.$token.'\s*\}\}/', $body);
        $ownLine = preg_match_all('/^[ \t]*\{\{\s*'.$token.'\s*\}\}[ \t]*$/m', $body);

        return $anywhere <= 1 && $anywhere === $ownLine;
    }

    /**
     * The placeholder names in a text that a document of this kind may not use.
     *
     * @return list<string>
     */
    public function unknownPlaceholders(string $body, TermsDocumentKind $kind = TermsDocumentKind::RegistrationTerms): array
    {
        preg_match_all(self::PLACEHOLDER_PATTERN, $body, $matches);

        $known = array_column(TermsPlaceholder::forKind($kind), 'value');

        return array_values(array_unique(array_diff($matches[1], $known)));
    }

    /**
     * Why a text cannot be saved as a document of this kind: an unknown placeholder, tick boxes in a letter, a misplaced
     * `{{booking_details}}` or too many tick boxes. Empty when it can. Publishing a version and editing one booking's
     * letter both check this.
     *
     * @return list<string>
     */
    public function bodyErrors(string $body, TermsDocumentKind $kind): array
    {
        $errors = [];
        $unknown = $this->unknownPlaceholders($body, $kind);
        $items = $this->items($body);

        if ($unknown !== []) {
            $errors[] = __('Unknown placeholder: :names.', ['names' => implode(', ', array_map(fn (string $name): string => '{{'.$name.'}}', $unknown))]);
        }

        if (! $kind->allowsChecklistItems() && $items !== []) {
            $errors[] = __('A letter has no tick boxes. Remove the lines that start with "- [ ]".');
        }

        if (! $this->placesBookingDetailsOnce($body)) {
            $errors[] = __('Put {{booking_details}} on a line of its own, once at most.');
        }

        if (count($items) > self::MAX_CHECKLIST_ITEMS) {
            $errors[] = __('A version can have at most :max checklist items.', ['max' => self::MAX_CHECKLIST_ITEMS]);
        }

        return $errors;
    }

    /**
     * @param  array<string, string>  $values
     */
    private function fill(string $body, array $values): string
    {
        return preg_replace_callback(
            self::PLACEHOLDER_PATTERN,
            fn (array $match): string => $values[$match[1]] ?? $match[0],
            $body,
        ) ?? $body;
    }

    private function tourismTax(Property $property, string $currency): string
    {
        $tax = $property->taxes()
            ->enabled()
            ->whereHas('transactionCode', fn ($query) => $query->where('system_key', SystemTransactionCode::TourismTax->value))
            ->first();

        if ($tax === null) {
            return __('the applicable amount');
        }

        $rate = rtrim(rtrim($tax->rate, '0'), '.');

        return $tax->rate_type === TaxRateType::Percent
            ? "{$rate}%"
            : __(':currency :rate per night', ['currency' => $currency, 'rate' => $tax->rate]);
    }
}
