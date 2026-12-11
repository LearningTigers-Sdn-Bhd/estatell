<?php

namespace App\Services\Reservations;

use App\Actions\Reservations\AssignmentResult;
use App\Data\Reservations\UnitSwapOptionData;
use App\Data\Reservations\UnitSwapPreviewData;
use App\Enums\SellUnit;
use App\Models\ReservationUnit;
use App\Services\FrontDesk\UnitSwapRule;

/**
 * What the Swap room form shows. It reads only: `SwapUnitRooms` checks everything again.
 */
class UnitSwapPreview
{
    public function __construct(
        private UnitSwapRule $rule,
        private ReservationRefusals $refusals,
    ) {}

    public function build(ReservationUnit $unit, ?ReservationUnit $other): UnitSwapPreviewData
    {
        $sellsBeds = $unit->roomType()->firstOrFail()->sell_unit === SellUnit::Bed;
        $place = $this->rule->currentPlace($unit);

        if ($place === null) {
            return new UnitSwapPreviewData(null, $sellsBeds, [], $this->message(AssignmentResult::refused(AssignmentResult::REFUSAL_SWAP_NO_ROOM)));
        }

        $refusal = $other === null ? null : $this->rule->plan($unit, $other)->refusal;

        return new UnitSwapPreviewData(
            current: $this->rule->label($place),
            sellsBeds: $sellsBeds,
            options: array_values($this->rule->candidates($unit)
                ->map(fn (array $one): UnitSwapOptionData => UnitSwapOptionData::fromModel($one['unit'], $one['label'], $one['sameDates'], $one['refusal'] === null ? null : $this->message($one['refusal'])))
                ->all()),
            pickError: $refusal === null ? null : $this->message($refusal),
        );
    }

    private function message(AssignmentResult $result): string
    {
        return (string) array_first($this->refusals->swapErrors($result));
    }
}
