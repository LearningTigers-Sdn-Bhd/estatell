<?php

namespace App\Enums;

/**
 * A tool the AI assistant may call. The value is the tool's class name in `app/Ai/Tools/`, which is also the name the
 * model sees. See docs/35-ai-assistant/02-agent-and-tools.md#tools.
 */
enum AiTool: string
{
    case PropertyFacts = 'PropertyFacts';
    case CheckRoomsAndPrices = 'CheckRoomsAndPrices';
    case SendQuoteLink = 'SendQuoteLink';
    case ReadMyStay = 'ReadMyStay';
    case MakeGuestRequest = 'MakeGuestRequest';
    case HandOver = 'HandOver';
    case DailyNumbers = 'DailyNumbers';
    case HowTo = 'HowTo';

    public function label(): string
    {
        return match ($this) {
            self::PropertyFacts => __('Property facts'),
            self::CheckRoomsAndPrices => __('Check rooms and prices'),
            self::SendQuoteLink => __('Send a quote link'),
            self::ReadMyStay => __('Read my stay'),
            self::MakeGuestRequest => __('Make a guest request'),
            self::HandOver => __('Hand over'),
            self::DailyNumbers => __('Daily numbers'),
            self::HowTo => __('How-to'),
        };
    }

    /**
     * One plain line on what the tool does, for the admins who build AI templates. Its `description()` is written for
     * the model instead.
     */
    public function summary(): string
    {
        return match ($this) {
            self::PropertyFacts => __('Reads one part of the property guide, such as the policies or nearby places.'),
            self::CheckRoomsAndPrices => __('Finds the rooms free for the guest\'s dates and party, and their prices.'),
            self::SendQuoteLink => __('Sends a booking link for the room and plan the guest chose.'),
            self::ReadMyStay => __('Reads the guest\'s own stay: dates, room, guests and the balance due.'),
            self::MakeGuestRequest => __('Sends a housekeeping, maintenance or complaint request to the team.'),
            self::HandOver => __('Passes the chat to the front desk.'),
            self::DailyNumbers => __('Counts today\'s arrivals, departures, in-house guests and unpaid stays.'),
            self::HowTo => __('Searches the user guide.'),
        };
    }

    /**
     * The exits of a TOOL block that calls this tool. A tool that never finds nothing has one exit.
     * See docs/35-ai-assistant/07-ai-templates.md#tool-block.
     *
     * @return list<string>
     */
    public function exits(): array
    {
        return match ($this) {
            self::HandOver, self::SendQuoteLink => ['next'],
            default => ['found', 'none'],
        };
    }

    /**
     * What the guest must tell the AI before it calls this tool, by the required `schema()` field each one fills. A NEED
     * block right before a TOOL block shows these and cannot drop them. The labels are prompt wording, so they are not
     * translated. See docs/35-ai-assistant/07-ai-templates.md#need-block.
     *
     * @return array<string, string>
     */
    public function guestNeeds(): array
    {
        return match ($this) {
            self::CheckRoomsAndPrices, self::SendQuoteLink => [
                'arrival_date' => 'the arrival date',
                'departure_date' => 'the departure date',
                'adults' => 'the number of adults',
            ],
            default => [],
        };
    }

    /**
     * The guest places that offer this tool, before the capability scopes are checked.
     *
     * @return list<AiPlace>
     */
    public function guestPlaces(): array
    {
        return array_values(array_filter(AiPlace::guestPlaces(), fn (AiPlace $place): bool => in_array($this, $place->tools(), true)));
    }

    /**
     * The tools an AI template may call: those of the guest places. Templates are for guest chats only.
     *
     * @return list<self>
     */
    public static function forTemplates(): array
    {
        return array_values(array_filter(self::cases(), fn (self $tool): bool => $tool->guestPlaces() !== []));
    }

    /**
     * The capability scope the tool needs. Null when the place scope is enough.
     */
    public function scope(): ?AiScope
    {
        return match ($this) {
            self::CheckRoomsAndPrices, self::SendQuoteLink => AiScope::RoomQuotes,
            self::ReadMyStay => AiScope::StayDetails,
            self::MakeGuestRequest => AiScope::GuestRequests,
            self::DailyNumbers => AiScope::DailyNumbers,
            self::HowTo => AiScope::HowTo,
            self::PropertyFacts, self::HandOver => null,
        };
    }
}
