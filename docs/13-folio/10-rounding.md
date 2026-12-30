# Rounding

## Purpose

Clear the last few sen of a folio without a payment or a discount.

A price before tax and its tax are each rounded to the sen, so some totals cannot be reached. Example: 3,510.18 with 8% tax is 3,790.99, and 3,510.19 is 3,791.01. No price gives 3,791.00. A rounding of -0.01 does.

## Rules

- **One line, no tax.** The line is an Adjustment with the system **Rounding** code (`rounding`), a signed amount and no parent. A negative amount lowers the balance. Tax never changes.
- **At most 0.05, up or down** (`FolioRounding::LIMIT`). A larger amount is a [discount](04-folio-discounts.md) or a correction.
- **One rounding per folio.** Remove it to post another.
- **It moves with its charges.** [Move charges](07-move-charges.md) and [group check-out](../18-front-desk/05-group-check-out.md) can bring the roundings of several rooms to one folio. Each stays a rounding with its own **Remove rounding**, so the total stays what each room agreed. Documents and the e-invoice show their sum. Post rounding stays off until all are removed.
- **Any Open folio**, also before its charges are posted. A price that changes later does not change the rounding.
- **Own code**, so finance sees it apart from other adjustments. Daily report counts it in Adjustments. Commission leaves it out, because it has no charge above it.
- **Accounting first.** A property that sends daily journals must map the code to an account first (`MissingAccount`). An unmapped code would stop the whole [daily journal](../26-accounting/01-daily-journal.md).
- POS cash rounding is separate: it sits on the POS payment and uses the outlet's own code.

## `PostRounding`

`(User $actor, Folio $folio, string $amount): PostingResult`.

| Check, in order                                                 | Refusal                                          |
| --------------------------------------------------------------- | ------------------------------------------------ |
| A business date exists                                          | `no_business_date`                               |
| The folio is Open                                               | `folio_not_open`, `folio_settled_to_city_ledger` |
| The amount is from -0.05 to 0.05, not 0, with two decimals      | `rounding_amount_invalid`                        |
| The folio has no rounding, or it was removed                    | `rounding_exists`                                |
| The code has an account, when the property sends daily journals | `rounding_not_mapped`                            |

- The folio row is locked first, so a second click is refused. The key is `rounding:{folio_id}:{n}`, where `n` counts the folio's roundings.
- The line uses the business date. It logs `folio.rounding_posted`.

## `RemoveRounding`

`(User $actor, FolioLine $roundingLine): PostingResult`. It reverses the line and logs `folio.rounding_removed`.

| Check, in order                                                                                                   | Refusal                                          |
| ----------------------------------------------------------------------------------------------------------------- | ------------------------------------------------ |
| A business date exists                                                                                            | `no_business_date`                               |
| The line is a rounding, no reversal                                                                               | `not_a_rounding`                                 |
| The line was not removed already                                                                                  | `already_reversed`                               |
| The folio is Open                                                                                                 | `folio_not_open`, `folio_settled_to_city_ledger` |
| The code has an account, when the property sends daily journals and the rounding is from an earlier business date | `rounding_not_mapped`                            |

A rounding posted on the current business date nets to zero in that day's journal, so it can be removed without an account.

Both Actions end with `CloseSettledUnitFolio`, like every other posting.

## On the Folio tab

- **Post rounding…** is in More actions, in the **Charges** group. It opens a Dialog with one signed amount. The amount starts as the one that brings the projected total to 0.00, when 0.05 or less is left (`FolioData::suggestedRounding`), else it starts empty. The projected total counts the charges not posted yet, so it also works before check-in.
- A rounding is a row of its own, with **Remove rounding** in its row menu. It opens an AlertDialog.
- Both need `folio.discount`. While the folio has a rounding, Post rounding is not shown. An event folio has no rounding.

## At check-in

[Collect now](../18-front-desk/01-check-in-and-check-out.md#collect-now) asks for the rounded total. The rounding of the unit folio is part of the first charge on that folio (the Room, when it is there) and of the full bill. No room owns the rounding of a Master folio, so the last room to pay takes it: a rounding down lowers what the Master still owes, and a rounding up joins the payment that would leave only the rounding (`CheckInCollectionData::masterPart()`, shown by `masterPart()` in `collect-rows.tsx`). While another room still owes its share, the rounding stays on the Master with it. A Master a company pays is not collected at check-in.

## Cancel and no-show

A rounding with no charge, adjustment or tax left on its folio goes when the unit is cancelled or marked as a no-show (`RemoveRoundingWithoutCharges`), so a free cancellation gives back all that was paid and leaves the folio at 0.00. It looks at the folios of the unit, and at every folio of the reservation once no unit is live.

- A fee is a charge, so the rounding stays with it.
- The refund preview leaves the same rounding out (`RoundingWithoutCharges`), so it equals what the cancel refunds.
- A rounding of an earlier day whose code has no account stays, because its reversal would stop the daily journal. Map the code, then use Remove rounding.
- A unit that is reinstated gets no rounding back. Post it again.

## On printed documents

A **Rounding** row prints above the total, after the taxes. Gross and the taxes do not change. A folio with no rounding, or a removed one, prints no row.

| Document                                     | Where                                                                                          |
| -------------------------------------------- | ---------------------------------------------------------------------------------------------- |
| Proforma, PDF and Excel                      | The [totals block](../12-reservations/08-booking-summary.md#totals-block)                      |
| Trip proforma                                | The one totals block, as the sum of every lodge's rounding, also a lodge that lists no charges |
| Folio invoice, trip invoice, company invoice | Above the total of the lines; on a trip, in the lodge that has it                              |

`DocumentLines` takes the rounding out of the charge lines and gives it as `DocumentLineGroups::rounding`, so every document prints it the same way.

## On the e-invoice

The rounding goes in LHDN's own field (`PayableRoundingAmount`), never as a line or in the tax. The payable amount is the total with tax plus the rounding. See [LHDN MyInvois](../31-einvoice/01-lhdn-myinvois.md#rounding).

## Build status

Built: the code, the two Actions, `FolioRounding`, `MissingAccount`, the Folio tab, the printed documents and the e-invoice.
