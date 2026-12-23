# Data model

All tables are scoped by `property_id`. Money is `decimal(12,2)`. Percents are `decimal(5,2)`. The rules that use these columns are in [Calculation](02-calculation.md).

## Tables

```
property_settings         + owner_revenue_base (string, default 'before_ota')
                            CHECK owner_revenue_base IN ('before_ota', 'after_ota')
                          + owner_default_share_percent (decimal 5,2, default 70)
                            CHECK between 0 and 100

booking_sources           + ota_commission_percent (decimal 5,2, default 0)
                            CHECK ota_commission_percent >= 0 AND <= 100
                            CHECK type = 'ota' OR ota_commission_percent = 0

room_owner_contracts      + owner_share_percent (decimal 5,2, not null)
                            CHECK between 0 and 100
                            Existing rows take the property's owner_default_share_percent (70 if no setting row)

property_costs            id, property_id, name (string 120), category (PropertyCostCategory value, or a custom_cost_categories name),
                          amount (decimal 12,2), recurrence (CostRecurrence), starts_on (date),
                          ends_on (date, nullable), scope (CostScope), allocation (CostAllocation),
                          notes (string 300, nullable), created_by (users, nullable, restrict),
                          archived_at, timestamps
                          CHECK amount > 0
                          CHECK name = btrim(name) AND name <> ''
                          CHECK ends_on IS NULL OR (recurrence = 'monthly' AND ends_on >= starts_on)
                          INDEX (property_id, starts_on)

custom_cost_categories    id, property_id (cascade), name (string 60), timestamps
                          UNIQUE (property_id, lower(name))

hidden_cost_categories    id, property_id (cascade), category (PropertyCostCategory), timestamps
                          UNIQUE (property_id, category). A row means the built-in category is off

property_cost_rooms       property_cost_id (cascade), room_id (restrict), property_id
                          PRIMARY KEY (property_cost_id, room_id)
                          Rows exist only for scope 'chosen_units'. Action checks at least one row,
                          and that every room is a room of the property with a Room room type

owner_statements          id, property_id, unit_owner_id (restrict), month (date, first day),
                          revision (smallint, from 1), status (OwnerStatementStatus),
                          revenue_base (OwnerRevenueBase, as issued),
                          total_revenue, total_costs, total_net, owner_amount, operator_amount (decimal 12,2),
                          currency (char 3), snapshot (jsonb), issued_at, issued_by (users, nullable, restrict),
                          superseded_at (nullable), timestamps
                          CHECK month = date_trunc('month', month)::date
                          CHECK status IN ('issued', 'superseded')
                          CHECK (status = 'superseded') = (superseded_at IS NOT NULL)
                          UNIQUE (property_id, unit_owner_id, month, revision)
                          UNIQUE (property_id, unit_owner_id, month) WHERE status = 'issued'
                          INDEX (property_id, month)
```

Notes:

- `ota_commission_percent` is on the booking source, not the booking. The OTA payload does not carry a reliable commission, and staff already name their sources. Later work can read it per booking.
- A statement row is created only on issue. There is no draft row, so a draft is always today's calculation.
- `operator_amount` is for staff reports. No owner-facing Data class has it, and it is not inside the snapshot.
- `unit_owner_id` is a restrict key. A unit owner is archived, never deleted, so statements outlive an archived owner. The owner loses portal access when archived, so statements stay staff-only until the owner returns.
- `snapshot` is an issued-document snapshot, one of the three jsonb uses the project allows. The shape is fixed below.
- The database cannot check that the rooms of `property_cost_rooms` and the owner of a statement belong to the same property. The Actions check it, and a test proves it.

## Snapshot shape

`owner_statements.snapshot`, version 1. The PDF and owner pages use the snapshot for the statement contents and the immutable `issued_at` value for the issue date.

```json
{
    "version": 1,
    "property": { "name": "The Sigar Hotel", "code": "ES1142" },
    "owner": { "name": "Aisha Rahman", "kind": "individual" },
    "month": "2027-05-01",
    "currency": "MYR",
    "revenue_base": "before_ota",
    "lines": [
        {
            "room_number": "A-1",
            "room_type": "2BR Suite",
            "owned_from": "2027-05-01",
            "owned_to": "2027-05-31",
            "nights": 20,
            "revenue": "4000.00",
            "costs": [
                {
                    "name": "Cleaning supplies",
                    "category": "supplies",
                    "amount": "30.00"
                },
                {
                    "name": "Utilities",
                    "category": "utilities",
                    "amount": "200.00"
                }
            ],
            "costs_total": "230.00",
            "net": "3770.00",
            "share_percent": "70.00",
            "owner_amount": "2639.00"
        }
    ],
    "totals": {
        "revenue": "4000.00",
        "costs": "230.00",
        "net": "3770.00",
        "owner_amount": "2639.00"
    }
}
```

It holds only the owner's own units, their own cost lines, and the share. It never holds the other owners, the cost pool, the operator amount, guests or bookings.

## Enums

| Enum                   | Cases                                                                                                                                                                   | Notes                                                                                                                                                                                                                     |
| ---------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `OwnerRevenueBase`     | `BeforeOta`, `AfterOta`                                                                                                                                                 | Labels "Before OTA commission", "After OTA commission"                                                                                                                                                                    |
| `CostRecurrence`       | `Once`, `Monthly`                                                                                                                                                       |                                                                                                                                                                                                                           |
| `CostScope`            | `AllUnits`, `ChosenUnits`                                                                                                                                               |                                                                                                                                                                                                                           |
| `CostAllocation`       | `Equally`, `ByNights`                                                                                                                                                   | Labels "Equally", "By nights booked"                                                                                                                                                                                      |
| `PropertyCostCategory` | `Cleaning`, `Laundry`, `Electricity`, `Water`, `Internet`, `Service`, `CheckIn`, `CheckOut`, `Utilities`, `Maintenance`, `Supplies`, `Insurance`, `Management`, `Other` | The built-in categories. A property adds its own on Owners › Configuration (`custom_cost_categories`): `category` then holds that name, and a rename updates the costs. A label for reports, it does not change the maths |
| `OwnerStatementStatus` | `Issued`, `Superseded`                                                                                                                                                  | `Issued` to `Superseded` only                                                                                                                                                                                             |

Each enum has `label()` and `options()`, and `tone()` where a badge shows it, as the enum rules ask. `OwnerStatementStatus` has `canTransitionTo()`.

## Models

| Model               | Relations and scopes                                                                                                                                                                               |
| ------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `PropertyCost`      | `property()`, `rooms()` (BelongsToMany `Room` through `property_cost_rooms`), `creator()`, scope `active()` (not archived), scope `appliesToMonth(CarbonImmutable)`. Casts for the enums and dates |
| `OwnerStatement`    | `property()`, `unitOwner()`, `issuer()`, scope `issued()`, scope `forMonth(CarbonImmutable)`. Casts `month` (date), `snapshot` (array), `status`, `revenue_base`                                   |
| `RoomOwnerContract` | `+ owner_share_percent` cast `decimal:2` and `@property`                                                                                                                                           |
| `BookingSource`     | `+ ota_commission_percent` cast `decimal:2` and `@property`, added to `#[Fillable]`                                                                                                                |
| `PropertySetting`   | `+ owner_revenue_base` cast `OwnerRevenueBase`, `+ owner_default_share_percent` cast `decimal:2`, both `@property`                                                                                 |
| `Room`              | `+ propertyCosts()` (BelongsToMany)                                                                                                                                                                |

`appliesToMonth` holds the [Which costs apply](02-calculation.md#which-costs-apply) rule as a query scope. The calculator uses it and nothing else.

Factories: `PropertyCostFactory` (states `monthly()`, `chosenUnits()`, `archived()`), `OwnerStatementFactory` (states `superseded()`), and `RoomOwnerContractFactory` gains an `owner_share_percent` of 70.

## Where the numbers come from

No statement table stores a booking. Everything is read from existing tables through `UnitOwnerScope` and written into the snapshot at issue.

| Shown              | Source                                                                                              |
| ------------------ | --------------------------------------------------------------------------------------------------- |
| Nights and revenue | `unit_nights` of the owner's rooms, in window, in the visible statuses (`UnitOwnerScope::nights()`) |
| OTA commission     | `reservations.booking_source_id`, then `booking_sources.ota_commission_percent`                     |
| Costs              | `property_costs` that apply to the month, through `appliesToMonth`, and `property_cost_rooms`       |
| Share              | `room_owner_contracts.owner_share_percent`                                                          |
| Revenue base       | `property_settings.owner_revenue_base`                                                              |
