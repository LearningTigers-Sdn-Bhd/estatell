<?php

namespace App\Actions\EInvoice;

use App\Models\EInvoiceSubmission;

class EInvoiceResult
{
    public const string REFUSAL_NOT_ENABLED = 'e_invoicing_not_enabled';

    public const string REFUSAL_FOLIO_NOT_CLOSED = 'folio_not_closed';

    public const string REFUSAL_CREDENTIALS_MISSING = 'credentials_missing';

    public const string REFUSAL_ALREADY_EXISTS = 'submission_already_exists';

    public const string REFUSAL_WINDOW_CLOSED = 'cancellation_window_closed';

    public const string REFUSAL_REFERENCED_BY_ADJUSTMENT = 'referenced_by_adjustment';

    public const string REFUSAL_NOT_CANCELLABLE = 'not_cancellable';

    public const string REFUSAL_REASON_REQUIRED = 'reason_required';

    public const string REFUSAL_ORIGINAL_NOT_VALID = 'original_not_valid';

    public const string REFUSAL_SUPPLIER_PROFILE_INCOMPLETE = 'supplier_profile_incomplete';

    public const string REFUSAL_BUYER_TIN_REQUIRED = 'buyer_tin_required';

    public const string REFUSAL_BUYER_DETAILS_INCOMPLETE = 'buyer_details_incomplete';

    public const string REFUSAL_PASSPORT_REQUIRED = 'passport_required';

    public const string REFUSAL_NOT_EMAILABLE = 'not_emailable';

    public const string REFUSAL_ADDRESS_REFUSED = 'address_refused';

    public const string REFUSAL_CREDIT_EXCEEDS_REMAINING = 'credit_exceeds_remaining';

    public const string REFUSAL_BILLED_TO_CITY_LEDGER = 'billed_to_city_ledger';

    public const string REFUSAL_NOTHING_TO_REPORT = 'nothing_to_report';

    public const string REFUSAL_ALREADY_REPORTED = 'already_reported';

    private function __construct(
        public readonly bool $ok,
        public readonly ?EInvoiceSubmission $submission = null,
        public readonly ?string $refusal = null,
        public readonly ?string $message = null
    ) {}

    public static function done(EInvoiceSubmission $submission): self
    {
        return new self(true, $submission);
    }

    public static function refused(string $refusal, ?string $message = null): self
    {
        return new self(false, null, $refusal, $message);
    }
}
