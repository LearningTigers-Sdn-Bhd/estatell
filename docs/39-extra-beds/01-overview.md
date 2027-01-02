# Extra beds

> **Built on 2026-12-31.** Behind a feature flag. The build items are in [checklist.md](../checklist.md#39-extra-beds).

A property lists the extra beds and mattresses it owns, puts them in rooms for some nights of a stay, and charges for them each night. Staff see how many are free on each night, so the same bed is never promised twice.

## Decisions

| Decision                   | Choice                                                                                 |
| -------------------------- | -------------------------------------------------------------------------------------- |
| How beds are tracked       | By count per type ("Mattress: 3"), not as numbered beds                                |
| Price                      | One price per night per type. Staff can change it, or make it free, on each assignment |
| Guests past the room limit | Each extra bed allows one more guest                                                   |
| Out of use dates           | Not in this version. Lower the count while a bed is broken                             |
| Dorm beds and day use      | Not allowed. An extra bed goes in a Room type, overnight                               |
| Online booking and OTAs    | Not offered. Staff assign beds                                                         |

## Feature flag

`ExtraBeds` (`extra-beds`), off by default, set per property by an admin. While it is off, the pages and routes answer 404 (`EnsureExtraBedsAreActive`) and the menu entries are hidden. Beds already assigned stay: they show read only on the reservation, and their nights are still charged.

## Data

| Table             | Holds                                                                                                                                                                                  |
| ----------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `extra_beds`      | A type: `property_id`, `name`, `quantity`, `charge_item_id`, `active`                                                                                                                  |
| `unit_extra_beds` | One row per bed in a room: `reservation_unit_id`, `extra_bed_id`, `unit_guest_id` (nullable), `starts_on`, `ends_on` (the day it is taken out, not a night), `unit_amount` (0 is free) |
| `unit_add_ons`    | The nightly charges, with `unit_extra_bed_id`                                                                                                                                          |

## Setup

Products › Extra beds (`settings.manage`): the types, how many, how many are in rooms tonight, the price per night and the taxes.

- Each type has its own charge item: per night, category Fee, a code from its name. The Charge items page and the add-on pickers hide it.
- The name must be free among the property's charge items, also inactive ones. A property that already sells "Extra bed" as a charge item renames that item first; the form says so.
- An empty price is free.
- A new price is for new assignments only.
- The count cannot go below what is assigned on any night from the business date on. The form names the night.
- A type turned off cannot be assigned. Beds already in rooms stay and are still charged.

## Availability

`ExtraBedAvailability` counts from the assignments and stores nothing. A bed counts on its own nights while its unit holds a room (Confirmed, Checked in, Checked out). A cancelled or no-show unit gives it back. A bed taken out on a date is free again that night.

## Assign

Reservation › Add-ons › Extra beds (`reservations.manage`), `AssignExtraBed`. Staff pick the room, the type, the nights, the price and who sleeps on it: nobody yet, a guest of the room, or one more adult or child. The unit row is locked first, then the type's row, so two staff cannot take the last bed. A full night is named. Guest names need `guests.view`.

## Guests over the room limit

`ExtraBedParty`: each bed in the room on one night allows one adult or child past the room type's limit. The bed's price covers that guest, so the room rate is quoted for the limit. When the room type still takes one more guest, the rate plan may charge for that guest as well; the form warns about it. A package plan still prices every guest for its package nights.

## Charges

`SyncExtraBedCharges` keeps one `unit_add_ons` row per night from the business date on, and none for a free bed. The night audit posts them like any add-on, with the key `addon:{id}`. The rows show on the Add-ons tab but are removed only with their bed.

## Change and remove

- `UpdateUnitExtraBed`: the nights, the price and the guest. A bed already in the room keeps its first night. A night already charged is reversed on the folio first.
- `RemoveUnitExtraBed`: a bed not used yet is deleted. A used bed ends on the business date, or after its last charged night. A bed not used yet is refused while the guests need it to fit.

## Stay changes

`ShiftExtraBedsWithStay` runs with every date change. A stay change is never refused because of an extra bed; the toast names the beds that lost nights.

| Change     | The bed                                                                    |
| ---------- | -------------------------------------------------------------------------- |
| Longer     | Follows the new end when free on the new nights, else keeps its own nights |
| Shorter    | Ends with the stay                                                         |
| Moved      | Moves by the same days                                                     |
| Cancelled  | Free for others                                                            |
| Reinstated | Comes back when it is still free on every night, else it is removed        |

## Tracking page

Front desk › Extra beds (`front-desk.view`), `ExtraBedBoard`: how many of each type are free on 14 nights from `?date`, then the rooms that have one with the guest, the dates and the reservation. [Housekeeping items](../22-reports/03-house-status-and-items.md#housekeeping-items) and House status list extra beds too, free ones included.
