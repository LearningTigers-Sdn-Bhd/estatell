<?php

namespace App\Services\Reservations;

use App\Models\BookingSummarySetting;
use App\Models\Company;
use App\Models\Guest;
use App\Services\CityLedger\CompanyBillTo;
use App\Services\Guests\GuestBillTo;

/**
 * The lines under the payer's name in the booking summary's Bill to cell, by the two switches of Settings › Booking
 * summary: the address (a company's billing address, else the guest's), then a company's tax numbers. A guest has no
 * tax numbers. See docs/12-reservations/08-booking-summary.md#info-strip.
 */
class BillToLines
{
    public function __construct(private CompanyBillTo $companyBillTo, private GuestBillTo $guestBillTo) {}

    /**
     * @return list<string>
     */
    public function for(?Company $company, ?Guest $guest, BookingSummarySetting $settings): array
    {
        if ($company !== null) {
            return [
                ...($settings->show_bill_to_address ? $this->companyBillTo->addressLines($company) : []),
                ...($settings->show_company_tax_numbers ? $this->companyBillTo->taxNumberLines($company) : []),
            ];
        }

        return $guest !== null && $settings->show_bill_to_address ? $this->guestBillTo->addressLines($guest) : [];
    }
}
