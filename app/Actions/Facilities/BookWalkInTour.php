<?php

namespace App\Actions\Facilities;

use App\Actions\Events\CreateEvent;
use App\Actions\Events\CreateEventResult;
use App\Data\Facilities\TourInputData;
use App\Enums\EventStatus;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

class BookWalkInTour
{
    public function __construct(
        private CreateEvent $createEvent,
        private BookTour $bookTour,
    ) {}

    /**
     * Book a tour (a day package) for a walk-in: one save makes a Confirmed non-room reservation (an event) named after
     * the guest on the tour date, its folio, and the tour, which is charged to that folio. Without a company the payer
     * is a new guest from the typed name and phone. A company or agent is the only payer (an event has one), so no guest
     * is made and the phone goes in the reservation's notes. Every refusal of `BookTour` rolls it all back, the event
     * number included. See docs/09-packages/05-day-packages.md#book-a-tour-for-a-walk-in.
     *
     * @param  array<string, mixed>  $guestProfile  The validated name and phone, the phone in E.164.
     * @param  ?int  $companyId  An Active company of the property, checked by the caller.
     */
    public function __invoke(Property $property, User $actor, array $guestProfile, ?int $companyId, TourInputData $tour): CreateEventResult
    {
        $paidByCompany = $companyId !== null;
        $phone = $guestProfile['phone'] ?? null;

        DB::beginTransaction();

        try {
            $created = $this->createEvent->withBookings($property, $actor, [
                'name' => (string) $guestProfile['full_name'],
                'payer_guest_id' => null,
                'payer_company_id' => $companyId,
                'guest' => $paidByCompany ? null : ['guest_id' => null, 'profile' => $guestProfile, 'update_profile' => false, 'identity' => null],
                'starts_on' => $tour->tourDate,
                'ends_on' => $tour->tourDate,
                'status' => EventStatus::Confirmed,
                'notes' => $paidByCompany && filled($phone) ? __('Guest phone: :phone', ['phone' => $phone]) : null,
            ], []);

            if ($created->event === null) {
                DB::rollBack();

                return $created;
            }

            $booked = $this->bookTour->forEvent($actor, $created->event, $tour);

            if ($booked->isRefused()) {
                DB::rollBack();

                return CreateEventResult::refused(0, $booked);
            }

            DB::commit();

            return $created;
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }
}
