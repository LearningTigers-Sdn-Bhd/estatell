# Payment methods

## Purpose

How guests and companies pay.

## Built first slice

Every Malaysian property receives six system-backed payment methods through `SeedPaymentMethods`. Properties in other countries receive Cash, Card, Bank transfer and City ledger (off) ([Country profiles](../02-property/03-seed-property-defaults.md#country-profiles)). Cash, Card, Bank transfer, E-wallet and OTA collected start active. City ledger starts inactive. OTA collected starts active so channel bookings can post the money the OTA took (decided 2026-10-28). Repeated seeding restores missing methods and preserves property changes.

Staff with `settings.manage` can rename, activate, configure and reorder every method. The six seeded methods keep their type and `system_key`; their visible code can change ([Code rename](08-code-rename.md)).

## Custom methods

Staff can add methods, for example DuitNow QR or Touch 'n Go, so each one gets its own reports and surcharge.

- The types staff can add are Cash, Card, Bank transfer and E-wallet (`PaymentMethodType::addableCases()`). OTA collected, City ledger and Online stay system-only.
- Every property also gets a system **Online** method for money the [booking engine](../29-booking-engine/04-payment.md#on-the-folio) collects. It is not shown in Settings, onboarding or any payment form, and only `ConfirmBookingHold` posts it.
- Adding a method also creates its own payment transaction code. The code category follows the type (`PaymentMethodType::category()`).
- Codes are upper case with `_` separators and at most 20 characters. They are unique among all transaction codes of the property. Every code can be edited, seeded ones too.
- The type is chosen when the method is added and never changes.
- `requires_reference` starts from the type default (`requiresReferenceByDefault()`), and staff can change it.
- Methods are never deleted. Historical payments keep their payment-method reference.

## Data model

```
payment_methods    id, property_id, transaction_code_id, name, type (PaymentMethodType),
                   surcharge_type (SurchargeType), surcharge_value,
                   surcharge_charge_item_id (nullable), requires_reference,
                   position, active, timestamps
```

## Enums

- `PaymentMethodType`: Cash, Card, BankTransfer, EWallet, OtaCollected, DirectBill, OldSystem. OldSystem is system-only, seeded inactive and offered only inside the migration window ([Migration](../17-onboarding/07-migration.md#old-system-payment-method)).
- `SurchargeType`: None, Fixed, Percent.

## Rules

- Card, Bank transfer and E-wallet require a reference by default. Cash, OTA collected and City ledger do not.
- `None` has no surcharge value or charge item. `Fixed` and `Percent` require a positive value and an active charge item from the same property. Percent is at most 100.
- Deactivating a method removes it from future selection. Historical payments keep their payment-method reference.
- Reactivated methods return at the end of the active order.
- Renaming a method also renames its transaction code. Deactivating or reactivating a method does the same to its code. A seeded code's stable system key does not change.
- Recording a payment with a surcharge also posts the surcharge as a charge line (for example a 2% card fee).
- `requires_reference` forces a reference, for example a card approval code.
- `DirectBill` (label "City ledger") moves the balance to the city ledger through **Settle to City ledger** (see [AR invoices](../15-city-ledger/02-ar-invoices.md)). It stays inactive and is not offered in Record payment: it supplies only the transaction code.
- `OtaCollected` records money the guest paid the OTA. Channel bookings post it automatically (see [OTA collected payments](../21-channels/05-booking-ingestion.md#ota-collected-payments)), and staff can record it in the Record payment Dialog. It never takes a surcharge, even when one is set on the method.

Payment recording and surcharge posting are in [Payments and refunds](../14-payments/01-payments-and-refunds.md). OTA ingestion and city-ledger invoice creation are later modules.
