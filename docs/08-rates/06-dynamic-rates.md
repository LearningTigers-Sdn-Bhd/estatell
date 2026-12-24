# Dynamic rates

## Purpose

Room prices that go up or down with the occupancy of each room type, and on holidays and events. Staff turn it on or off, set the occupancy tiers and the holidays, and choose the rate plans and room types.

## Feature flag

- The `DynamicRates` feature (`dynamic-rates`) turns it on per property. It is off for every property, old and new. A platform admin turns it on in Admin › Property › Features. See [Feature flags](../01-platform/03-feature-flags.md).
- The hotel then has its own switch on the page, which is also off at first. Prices change only while both are on.
- While the feature is off, the **Dynamic rates** tab is hidden (shared prop `dynamicRatesOn`), the routes answer 404 (`dynamic-rates` middleware) and every night sells at its saved rate.
- Turning it off deletes nothing. The hotel's settings, its switch included, are back when it is on again. If that switch is on, the channels get every price again each time an admin changes the feature.

## Data model

```
dynamic_rate_settings    id, property_id (unique), enabled
dynamic_rate_tiers       id, dynamic_rate_setting_id, occupancy_from, percent
                         unique (dynamic_rate_setting_id, occupancy_from)
                         CHECK occupancy_from between 0 and 100, CHECK percent > -100
dynamic_rate_holidays    id, dynamic_rate_setting_id, market_calendar_id (nullable), market_date_id (nullable), percent
                         unique (dynamic_rate_setting_id, market_calendar_id), unique (dynamic_rate_setting_id, market_date_id)
                         CHECK exactly one of calendar and date is set, CHECK percent > -100
dynamic_rate_plans       dynamic_rate_setting_id, rate_plan_id
dynamic_rate_room_types  dynamic_rate_setting_id, room_type_id
```

- A property with no row has dynamic rates off.
- `percent` is signed. -10 is 10% off. 0 keeps the saved rate.

## Rules

- **Occupancy** is counted per night and per room type: its sold units over its sellable units, as a whole percent. A booking in one room type never changes the price of another. The footer of the rate calendar is the whole property, so it can differ.
- **Website holds do not count.** An unpaid checkout cannot move prices.
- **One tier counts:** the highest one the occupancy reaches. Below the lowest tier the saved rate counts.
- **Saved rates never change.** The price is calculated when it is read, so turning it off brings every saved rate back at once.
- **A booking does not count its own rooms.** All rooms of one booking in a room type get the same tier, and changing the dates of a stay does not count that booking.
- **Bookings already made keep their price.** Only a night that is quoted again (dates added, guests changed, a unit reinstated) uses the occupancy of that moment.
- **Plans:** active plans with their own nightly prices can be picked. A plan that follows another takes the changed price of its parent and is never changed twice. Packages, day use and complimentary plans keep their prices.
- The percent changes the room price, the extra guests and the supplement. The derivation comes after it, then long-stay discounts.

| Tiers                                    | Occupancy | Saved | Sold at |
| ---------------------------------------- | --------- | ----- | ------- |
| From 0% -10%, from 30% 0%, from 70% +15% | 20%       | 200   | 180     |
|                                          | 50%       | 200   | 200     |
|                                          | 75%       | 200   | 230     |

## Holidays and events

A hotel can set a percent on a whole calendar of [Holidays and events](05-market-calendar.md), for example all public holidays, or on one date. Both can be its own.

- **The percent is added to the tier.** +20% on a holiday and +15% by occupancy change the saved rate by +35%. Together they stay between -90% and +300%.
- **A date wins over its calendar**, also when its percent is lower.
- **Two dates on one night:** the highest percent counts. They are not added to each other.
- Only the nights from the first to the last day change. The night before a holiday does not.
- Only dates that count for the property change its prices: those of its state, those without a state and its own. A calendar it hides on its rate calendar can be picked too.
- A percent on a calendar also counts for the dates of later years. A percent on a date ends with that date.
- When the sync moves a holiday, the percent of the date moves with it, by its name.
- While the `MarketCalendar` feature is off, the section is hidden, holidays change nothing and the saved percents stay.

| Holiday | Tier | Saved | Sold at |
| ------- | ---- | ----- | ------- |
| +20%    | +15% | 200   | 270     |
| +20%    | -10% | 200   | 220     |
| +20%    | None | 200   | 240     |

## Service and Action

- `DynamicRates` calculates the occupancy and changes the nights. `RateQuoteService`, `RateCalendarService` and `ChannelAriValues` call it, so the front desk, the kiosk, the agent portal, the website and the channels agree.
- `SaveDynamicRates` saves everything together and sends `RatesChanged` for the next 500 days.
- `SendHolidayRates` sends `RatesChanged` when the holidays a hotel uses change: a date or calendar is saved, deleted or synced, the property gets another state, or an admin turns Holidays and events on or off.
- `RecordChannelAriChange` also records new prices when a booking, a block or a room changes the occupancy. It covers the mapped plans of the room type that changed. See [ARI sync](../21-channels/04-ari-sync.md).

## UI

**Dynamic rates** is a tab beside the rate calendar (`rates.dynamic.edit`), for staff with `rates.manage`.

- The switch is in the page header. Below it are **Next 14 nights**, then one card with the tabs **By occupancy** and **Holidays and events** beside **Applies to**. The panels stack on a narrow screen.
- The two tabs are parts of one form, like those of New booking: they make no request, **Save** saves both, and each shows how many rows it has. A save with an error opens the tab that has it. While the `MarketCalendar` feature is off there are no tabs, only the tiers.
- **Next 14 nights** shows what one picked room type and plan sells at, with the occupancy of that room type. The browser works the price out from the form, so an edit shows before it is saved. A night with a holiday that changes its price shows the name. The server sends only the occupancy, the saved prices and the calendars with their dates that are not over. Extra guests and following plans are not in it.
- A scale from 0% to 100% occupancy shows the tiers as steps above or below the saved rate, and follows the rows as staff type. A dashed line marks tonight's occupancy of the room type picked in **Next 14 nights**. With no tiers, **Use the example** fills in four.
- Tiers are rows that read as a sentence: "When occupancy is 70% or more, change the rate 15%". The percentage is signed, with buttons that step it by 5. Each row shows the occupancy it covers. At most 10 tiers, down by at most 90% and up by at most 300%.
- A holiday row has a calendar, **All dates** or one date, and a percentage. Under it is the next date it counts for. At most 50 rows.
- Three notes explain the rules on the page: **How occupancy is counted** under the tiers, **Which percentage counts** under the holidays, and **Plans you cannot pick** under **Applies to**. Change them with the rules above.
- While it is on, it needs at least one tier or holiday, one plan and one room type.
- The rate calendar and the Timeline show the price of now. The calendar marks it with an arrow and has the saved rate in its tooltip. Editing a cell edits the saved rate.
- **How to use dynamic rates**: the "?" beside the title opens an example (`DynamicRatesDemo`, played by the shared `DemoDialog`, like [Holidays and events](05-market-calendar.md)). A cursor fills in a drawing of the page in eight steps, or seven without the holidays. The holiday step opens the second tab. It saves nothing. The prices in the drawing come from the same functions as the page. When the page's fields change, change the drawing too.
