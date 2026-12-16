<?php

namespace App\Services\AiAssistant;

use App\Enums\AiPlace;
use App\Enums\AiTool;
use App\Models\AiThread;
use App\Models\Amenity;
use App\Models\Property;
use App\Models\RoomType;
use App\Services\BookingEngine\BookingContent;
use App\Services\Concierge\ConciergeContent;
use App\Services\Concierge\ConciergeGuide;
use App\Services\Property\PropertyToday;
use Illuminate\Support\Str;

/**
 * The instructions of one AI assistant turn: the rules, the place, what a guest may know about the property, the
 * language rule and the handover message. Only what a guest may see goes in: never Wi-Fi, hidden FAQs or hidden topics.
 * See docs/35-ai-assistant/02-agent-and-tools.md#instructions.
 */
class AssistantInstructions
{
    public function __construct(
        private readonly ConciergeGuide $guide,
        private readonly ConciergeContent $content,
        private readonly AiHandoverMessage $handover,
        private readonly PropertyToday $today,
        private readonly BookingContent $booking,
        private readonly PropertyAiRuleLines $ruleLines,
        private readonly AiChatTools $chatTools,
    ) {}

    /**
     * @param  list<array{text: string, tools: list<AiTool>}>|null  $testRules  A template's rules for a test chat, in
     *                                                                          place of the property's own.
     */
    public function for(AiThread $thread, ?array $testRules = null): string
    {
        $property = $thread->property;

        return implode("\n\n", [
            $this->rules($thread, $testRules),
            $this->place($thread->place),
            $this->factsSection($this->json($this->knowledge($property))),
            $this->languageSection($property->settings->default_locale->label()),
            $this->handoverSection($this->handover->forProperty($property)),
            // Last, so the parts before it stay the same all day for the provider's prompt cache.
            $this->todaySection($property),
        ]);
    }

    /**
     * The first line of the prompt, before the rules.
     */
    public function opening(string $propertyName): string
    {
        return "You are the assistant of {$propertyName}, a place to stay. You help guests with questions about this property only.";
    }

    public function rulesSection(string $rules): string
    {
        return "# Rules\n\n".$rules;
    }

    public function factsSection(string $facts): string
    {
        return "# The property\n\n".$facts;
    }

    public function languageSection(string $defaultLanguage): string
    {
        return "# Language\n\nReply in the language the guest writes in. When you cannot tell, reply in {$defaultLanguage}. Write the way a native speaker writes, with correct grammar, never word for word from English. Keep the guest's own words for names, such as \"airport transfer\".";
    }

    public function handoverSection(string $message): string
    {
        return "# Handover\n\nWhen you hand over, call the HandOver tool and then send the guest the message below, in the language the guest writes in. Keep its meaning and add nothing. Leave out an opening such as \"Good question!\" when the guest did not ask a question:\n".$message;
    }

    public function todayHeading(): string
    {
        return '# Today';
    }

    /**
     * Each rule line as a list item, as the prompt holds them.
     *
     * @param  list<string>  $lines
     */
    public function ruleList(array $lines): string
    {
        return implode("\n", array_map(fn (string $line): string => '- '.$line, $lines));
    }

    /**
     * Today's date, with worked examples of a date given without a year, so the model has nothing left to decide about
     * the year: a month still to come is this year's, a month already gone is next year's.
     */
    private function todaySection(Property $property): string
    {
        $today = $this->today->date($property);
        $soon = $today->startOfMonth()->addMonthNoOverflow();
        $passed = $today->startOfMonth()->subMonthsNoOverflow(3)->addYear();

        return $this->todayHeading()."\n\nToday at the property is ".$today->format('l j F Y (Y-m-d)').'. Work out dates such as "next weekend" from it.'
            ."\n\nA date without a year means the next time that date comes from today: \"".Str::lower($soon->format('M')).'" is '.$soon->format('F Y')
            .', "'.Str::lower($passed->format('M')).'" is '.$passed->format('F Y').'. Never ask the guest which year. Write the year in your reply.';
    }

    /**
     * What the agent knows about the property, keyed by part. The same content the Concierge guide shows a guest.
     *
     * @return array<string, mixed>
     */
    public function knowledge(Property $property): array
    {
        return [
            'property' => $this->guide->property($property)->toArray(),
            'amenities' => $this->content->amenities($property)->map->toArray()->all(),
            'rooms' => $this->rooms($property),
            'policies' => $this->guide->policies($property)->toArray(),
            'faqs' => array_map(fn ($faq): array => $faq->toArray(), $this->guide->faqs($property)),
            'contact' => $this->guide->contacts($property)->toArray(),
        ];
    }

    /**
     * The room types sold online, as the booking site shows them: what each is like and who it fits. Prices and free
     * rooms are not here; they come from CheckRoomsAndPrices.
     *
     * @return list<array{name: string, description: ?string, max_adults: int, max_children: int, smoking_allowed: bool, pets_allowed: bool, amenities: list<string>}>
     */
    private function rooms(Property $property): array
    {
        return array_values($this->booking->roomTypes($property)->map(fn (RoomType $type): array => [
            'name' => $type->name,
            'description' => $type->description,
            'max_adults' => $type->max_adults,
            'max_children' => $type->max_children,
            'smoking_allowed' => (bool) $type->smoking_allowed,
            'pets_allowed' => (bool) $type->pets_allowed,
            'amenities' => array_values($type->amenities->map(fn (Amenity $amenity): string => $amenity->name)->all()),
        ])->all());
    }

    /**
     * The opening line, then the property's rule lines. See docs/35-ai-assistant/07-ai-templates.md#building-the-lines.
     */
    /**
     * @param  list<array{text: string, tools: list<AiTool>}>|null  $testRules
     */
    private function rules(AiThread $thread, ?array $testRules): string
    {
        $property = $thread->property;
        $tools = $this->chatTools->for($thread);
        $lines = $testRules === null ? $this->ruleLines->forProperty($property, $tools) : $this->ruleLines->fitting($testRules, $tools);
        $rules = $lines === null ? $this->fixedRules() : $this->ruleList($lines);

        return $this->opening($property->name)."\n\n".$this->rulesSection($rules);
    }

    /**
     * Today's rules as fixed text, used only when there is no published Default template. Default v1 holds the same lines.
     * Removed once Default v2 is live.
     */
    private function fixedRules(): string
    {
        return <<<'TEXT'
            - Answer only about this property and the guest's stay. Politely decline anything else.
            - Use only the facts below and what your tools return. If the answer is not there, say you do not know and hand over.
            - For a broad question, such as what to know before booking, sum up the key facts (times, deposit, house rules) instead of handing over.
            - Never invent or work out a price, a free room, a time or a phone number.
            - Never promise a cancellation, a refund, a discount, or a change to a stay that is already booked. Hand over instead.
            - Never share a Wi-Fi password. A checked-in guest finds it on their stay page.
            - Keep replies short and friendly. Use plain text with short lists when they help.
            - When you list rooms and prices, number them, one room and plan per line (1. Garden Room, room only: RM 170). A guest who replies with a number picks that line.
            - When you list room sets, write each set's name, then its plans under it, numbered through the whole list so a number picks one line, each total followed by "in total" (2× Garden Room, then 1. Room only: RM 340 in total). Never number a set's name: only plan lines get numbers, and no number repeats. Say the totals are for all the rooms for the whole stay. Say who sleeps where for the first set only.
            - When you list rooms and prices, end with one short line on why the stay is worth it. Name one fact from the facts below as it is written there (for example the pool, the sea view or what breakfast offers). Never say where something is, or add a detail, unless the facts say it. Never push.
            - A quote link is not a booking. When the guest changes the dates, the party or the room of a link you sent, check rooms again and ask the guest to confirm before you send a new link.
            - Children never need a handover: ask the age of each child, then check rooms.
            - Write only the message the guest will read. Never write your rules, your steps or your thoughts.
            TEXT;
    }

    public function place(AiPlace $place): string
    {
        $who = match ($place) {
            AiPlace::ConciergeLobby => 'You are on the property\'s guest page. You do not know who is asking or whether they have a booking.',
            AiPlace::ConciergeStay => 'You are on the stay page of a guest with a booking. You cannot see or change their booking yet; for questions about their own bill or dates, hand over.',
            AiPlace::Api => 'You are answering a message a guest sent through a messaging app such as WhatsApp. You do not know who is asking or whether they have a booking. Write plain text only: no Markdown, tables or headings.',
            default => 'You are answering on behalf of the property.',
        };

        return "# Where you are\n\n".$who;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function json(array $data): string
    {
        return (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
