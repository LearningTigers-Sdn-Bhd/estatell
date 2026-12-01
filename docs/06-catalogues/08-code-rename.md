# Code rename

Planned and built on 2026-12-01. Branch `feat/delete-and-code-rename`. Items: [checklist](../checklist.md#delete-and-code-rename). Delete is planned beside it in [Soft delete](../soft-delete.md).

## Purpose

Staff cannot change some codes: starter items, facilities and fares. After this change, every code that staff see on an edit form can change.

## What changes

| Owner                                                  | Today                                                  | After         |
| ------------------------------------------------------ | ------------------------------------------------------ | ------------- |
| Custom charge items, discounts, taxes, payment methods | Code editable                                          | No change     |
| Starter charge items (FNB, LAUNDRY, MINIBAR, FEE)      | Code read only                                         | Code editable |
| Starter discount (DISCOUNT)                            | Code read only                                         | Code editable |
| Seeded payment methods                                 | Code read only                                         | Code editable |
| Facilities and activities                              | Code made from the name, then fixed (`UpdateFacility`) | Code editable |
| Boat fares                                             | Code fixed (`UpdateTransportFare`)                     | Code editable |
| Room revenue codes (ROOM, NO_SHOW and the others)      | No edit form                                           | No change     |

The category of a starter item stays read only. Only the code opens.

## Why it is safe

- History links by id. `folio_lines`, `daily_revenue`, `folio_routing_rules`, `pos_order_lines`, charge items, taxes, discounts and payment methods all hold `transaction_code_id`, not the code text.
- System codes are found by `system_key`, not by `code` ([Transaction codes](01-transaction-codes.md)).
- The only lookup by code text is the code filter of the folio ledger report (`FolioLedgerReport`). It reads the current code, so it keeps working.

## Rules

- The same code rules as today: upper case, `A–Z`, `0–9` and `_`, at most 20 characters, unique among the property's transaction codes.
- The code field shows a note: "Past reports will show the new code."
- Reports and exports show the current code for every date, open or closed.
- Issued-document snapshots (invoices, e-invoices) are frozen at issue, so a rename does not rewrite them.

## Code history

Decided on 2026-12-01: reports keep showing the current code (option A). The history is a record, so staff can see what a code was and from when.

```
transaction_code_versions   id, property_id, transaction_code_id (restrict), code, name,
                            effective_from (business date), changed_by_id (nullable, users),
                            timestamps
                            unique (transaction_code_id, effective_from)
```

- `RecordTransactionCodeVersion` runs inside `UpdateChargeItem`, `UpdateDiscount`, `UpdatePaymentMethod` and `UpdateTax`, just before the code is saved. So facilities and fares (which save through `UpdateChargeItem`) and the onboarding saves are covered too.
- It writes only when the code or the name changes. The name is kept because reports show it beside the code.
- `effective_from` is the business date, or the property's date before go-live. A second change on the same date replaces that date's row.
- A code that never changed has no rows. Its first change also writes the original code and name, from the date the code was made, with no `changed_by_id`. So no backfill is needed.
- The edit form of a charge item, discount, payment method, facility (Details tab) and fare shows **Code history (n)** under the Code field once there are two or more rows: newest first, "From {date} · CODE · name · by {staff}", or "original" for the first row (`CodeHistory`, `TransactionCodeVersionData`).
- Reports, exports and the folio still read the current code. Accounting maps by `gl_account_code`, not by the code text.

## Tests

- A starter item, a facility and a fare change their code.
- A taken code is refused.
- An old folio line shows the new code.
- The first change records the original and the new code; same-day changes keep one row; a save without a code or name change records nothing; before go-live the property date is used; a tax rename records its posting code; the edit page lists the history newest first.

## Docs updated

| Doc                                                           | Line that changes                   |
| ------------------------------------------------------------- | ----------------------------------- |
| [Charge items](02-charge-items.md)                            | Starter items keep their code       |
| [Discounts](05-discounts.md)                                  | The starter discount keeps its code |
| [Payment methods](04-payment-methods.md)                      | Seeded methods keep their code      |
| [Facility settings](../33-facilities/02-facility-settings.md) | The code does not change            |
| [Fares](../24-transportation/04-fares.md)                     | The code stays as it is             |

The onboarding wizard is unchanged: it still makes codes from names and shows starter codes as fixed. Staff change codes in Settings.
