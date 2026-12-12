<?php

namespace App\Data\Reservations;

use App\Enums\RemarkKind;
use App\Models\ReservationRemark;
use App\Models\ReservationUnitRemark;
use Spatie\LaravelData\Data;

/**
 * One remark of a booking, or of one of its units, on the reservation page. See docs/12-reservations/16-remarks.md.
 */
class ReservationRemarkData extends Data
{
    public function __construct(
        public RemarkKind $kind,
        public string $label,
        public string $body,
    ) {}

    public static function fromModel(ReservationRemark|ReservationUnitRemark $remark): self
    {
        return new self($remark->kind, $remark->kind->label(), $remark->body);
    }

    /**
     * The remarks in `RemarkKind` order.
     *
     * @param  iterable<ReservationRemark|ReservationUnitRemark>  $remarks
     * @return list<self>
     */
    public static function inOrder(iterable $remarks): array
    {
        $byKind = collect($remarks)->keyBy(fn (ReservationRemark|ReservationUnitRemark $remark): string => $remark->kind->value);

        return array_values(array_map(
            fn (RemarkKind $kind): self => self::fromModel($byKind[$kind->value]),
            array_filter(RemarkKind::cases(), fn (RemarkKind $kind): bool => $byKind->has($kind->value)),
        ));
    }
}
