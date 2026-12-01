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

## Tests

- A starter item, a facility and a fare change their code.
- A taken code is refused.
- An old folio line shows the new code.

## Docs updated

| Doc                                                           | Line that changes                   |
| ------------------------------------------------------------- | ----------------------------------- |
| [Charge items](02-charge-items.md)                            | Starter items keep their code       |
| [Discounts](05-discounts.md)                                  | The starter discount keeps its code |
| [Payment methods](04-payment-methods.md)                      | Seeded methods keep their code      |
| [Facility settings](../33-facilities/02-facility-settings.md) | The code does not change            |
| [Fares](../24-transportation/04-fares.md)                     | The code stays as it is             |

The onboarding wizard is unchanged: it still makes codes from names and shows starter codes as fixed. Staff change codes in Settings.
