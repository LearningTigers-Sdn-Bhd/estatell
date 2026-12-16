---
paths:
  - 'app/Models/**'
---

# Models

## Models hold relations, casts and scopes only
No business logic in models; put it in Actions or Services. Every domain model has `property_id` and is always queried scoped to the current property. Never copy labels or other tables' data into columns (store `room_id`, not `room_number`). Cast statuses to backed enums.

## Use Fillable attribute allowlists
Declare mass-assignable attributes with Laravel's #[Fillable([...])] model attribute. Use allowlists; do not introduce $guarded blocklists.

## Eager-load relationships per query
Eager-load relationships explicitly at each query with with(), withCount(), load(), or loadMissing(). Do not add model-level $with defaults.

## The AI test hotel is hidden by a global scope
`Property` carries `#[ScopedBy(HideTestHotel::class)]`, which leaves out the one property with `is_test_hotel`. It is the only global scope in the app. Do not add `withoutGlobalScope(HideTestHotel::class)` to a list, report or job; only the AI test runner and test chat see the hotel, inside `HideTestHotel::reveal()`. A migration that queries the Property model must run after `2026_09_28_033627_add_is_test_hotel_to_properties`. See docs/35-ai-assistant/08-ai-templates-admin.md#test-hotel.
