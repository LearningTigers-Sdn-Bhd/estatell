<?php

namespace App\Actions\AiAssistant;

use App\Models\Property;
use App\Models\ReservationUnit;

/**
 * The hidden AI test hotel after `BuildAiTestHotel`: the property, its in-house stay and that stay's guest link token
 * (plaintext, issued fresh on each build).
 */
final readonly class AiTestHotel
{
    public function __construct(
        public Property $property,
        public ReservationUnit $stay,
        public string $stayToken,
    ) {}
}
