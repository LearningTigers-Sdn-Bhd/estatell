<?php

namespace App\Services\AiAssistant;

use Carbon\CarbonImmutable;

/**
 * Writes the dates of an AI test case. A case keeps its dates as tokens, offsets from today such as `{in 19 days}` or
 * `{in 19 to 21 days:short}`, so it does not expire. Text that is not a known token stays as it is. See
 * docs/35-ai-assistant/08-ai-templates-admin.md#date-tokens.
 */
class AiTestDates
{
    /** One day: the form after the colon and its date format. */
    private const array DAY_FORMATS = [
        '' => 'j F Y',
        'no-year' => 'j F',
        'short' => 'j M',
        'day' => 'j',
        'month' => 'F',
        'year' => 'Y',
        'zh' => 'Y年n月j号',
    ];

    /** The forms a range can have. */
    private const array RANGE_FORMS = ['', 'no-year', 'short'];

    /** Month names a guest may write, in English and Malay, short or in full. */
    private const string MONTHS = 'jan(?:uary|uari)?|feb(?:ruary|ruari)?|mar(?:ch)?|mac|apr(?:il)?|may|mei|june?|julai|july?|jul|aug(?:ust)?|ogos|sept?(?:ember)?|oct(?:ober)?|okt(?:ober)?|nov(?:ember)?|dec(?:ember)?|dis(?:ember)?';

    /**
     * Whether the text has a date that is not a token, such as "2-4 nov" or 11月2号. Such a date passes one day, and the
     * test case then fails. It only warns the admin, so a rare wrong guess does no harm.
     */
    public function hasFixedDate(string $text): bool
    {
        $text = (string) preg_replace('/\{in [^}]*\}/', '', $text);
        $months = self::MONTHS;

        return preg_match("/\\b\\d{1,2}(?:st|nd|rd|th)?(?: of)?[ -]?(?:{$months})\\b|\\b(?:{$months}) \\d{1,2}\\b|\\b\\d{4}-\\d{2}-\\d{2}\\b|\\b\\d{1,2}\\/\\d{1,2}\\/\\d{2,4}\\b|\\d{1,2}月/iu", $text) === 1;
    }

    public function expand(string $text, CarbonImmutable $today): string
    {
        return (string) preg_replace_callback(
            '/\{in (\d+)(?: to (\d+))? days(?::([a-z-]+))?\}/',
            function (array $match) use ($today): string {
                $from = $today->addDays((int) $match[1]);
                $form = $match[3] ?? '';

                if (($match[2] ?? '') === '') {
                    return $this->day($from, $form) ?? $match[0];
                }

                return $this->range($from, $today->addDays((int) $match[2]), $form) ?? $match[0];
            },
            $text,
        );
    }

    private function day(CarbonImmutable $date, string $form): ?string
    {
        $format = self::DAY_FORMATS[$form] ?? null;

        if ($format === null) {
            return null;
        }

        return $form === 'short' ? strtolower($date->format($format)) : $date->format($format);
    }

    /**
     * Writes a shared month and year once: "2 to 4 November 2026", but "31 January to 2 February 2027".
     */
    private function range(CarbonImmutable $from, CarbonImmutable $to, string $form): ?string
    {
        if (! in_array($form, self::RANGE_FORMS, true) || $to->lessThanOrEqualTo($from)) {
            return null;
        }

        $start = match (true) {
            $from->isSameMonth($to) => 'day',
            $form === '' && $from->isSameYear($to) => 'no-year',
            default => $form,
        };

        return $this->day($from, $start).($form === 'short' ? '-' : ' to ').$this->day($to, $form);
    }
}
