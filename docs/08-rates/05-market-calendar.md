# Market calendar

## Purpose

Holidays and local events that move demand, on the rate calendar of every hotel they count for, with a reminder to check rates before a local event. Admins and hotels both see it as **Holidays and events**. Admins keep the shared calendars. A hotel chooses which of them are on its rate calendar. It can add its own dates to **Local events** and add its own calendars, which only that hotel sees.

It is not an [event](../33-facilities/03-events-and-event-folios.md), which is a bill for people who are not staying.

## Feature flag

- The `MarketCalendar` feature (`market-calendar`) turns Holidays and events on per property. It is off for every property, old and new. A platform admin turns it on in Admin › Property › Features. See [Feature flags](../01-platform/03-feature-flags.md).
- A migration on 2026-12-23 turned it off for every existing property too, so each hotel is turned on by choice.
- While it is off, the **Holidays and events** tab is hidden (shared prop `marketCalendarOn`), the hotel routes answer 404 (`market-calendar` middleware), the rate calendar shows no dates and the property gets no reminders.
- Turning it off deletes nothing. The property's own calendars, dates and choices are back when it is on again.
- The admin page and the daily sync do not depend on it.

## Data model

```
market_calendars        id, property_id (nullable), name, source (nullable, unique), reminds_hotels, shown_at_first,
                        takes_property_dates, synced_at
                        unique (property_id, name), unique (name) where property_id is null
                        CHECK source is null or property_id is null
market_dates            id, market_calendar_id, property_id (nullable), name, starts_on, ends_on, city, may_change, source_year
                        CHECK ends_on >= starts_on
market_calendar_choices id, property_id, market_calendar_id, shown
                        unique (property_id, market_calendar_id)
market_date_states      id, market_date_id, state
                        unique (market_date_id, state)
market_date_reminders   id, market_date_id, property_id, days_before, created_at
                        unique (market_date_id, property_id, days_before)
```

A calendar without a `property_id` is shared: platform admins keep it for every property. One with a `property_id` belongs to that property. A date with a `property_id` was added by that property, to its own calendar or to a shared one with `takes_property_dates`, and only that property sees it. The migration adds five shared calendars.

| Calendar                 | Filled by | Reminders | Shown at first | Hotels add dates |
| ------------------------ | --------- | --------- | -------------- | ---------------- |
| Malaysia public holidays | The feed  | Off       | Yes            | No               |
| Malaysia school holidays | The feed  | Off       | Yes            | No               |
| China holidays           | By hand   | Off       | No             | No               |
| UK holidays              | By hand   | Off       | No             | No               |
| Local events             | By hand   | On        | Yes            | Yes              |

## Which hotels see a date

- A date a property added counts for that property only. It has no states. The rules below are for shared dates.
- A property can hide a shared calendar (`market_calendar_choices`). Without a choice, `shown_at_first` counts. A hidden calendar is not on its rate calendar and sends it no reminders, also for the dates the property added to it (`MarketDate::scopeShownTo`).
- A date with states counts for properties with that state in `properties.state_code`. A date without states counts for every property.
- A property without a state sees only dates without states. Its page says so, with a link to choose the state on **Settings › Profile** for staff with `settings.manage`. A Malaysian property picks the state from the list there and at Basics, because the match is on the exact name. An older state that is not on the list counts as no state.
- The Malaysian feeds leave out a property in another country.
- `city` is shown only. It does not limit who sees the date, because a property's city is free text.

## Sync

`market-calendar:sync` (`SyncHolidayCalendars`) runs daily at 05:00 Malaysian time for this year and the next. `HolidayFeed` reads the [Malaysia Holiday API](https://malaysia-holiday.dydxsoft.my/api/docs), which needs no key. `MALAYSIA_HOLIDAY_BASE_URL` changes the address.

- Pages read only our tables, never the API.
- An admin can run it at once with **Sync holidays** on the admin page, for example after the first deploy. A message says whether all, some or none of the holidays were updated.
- A failed or empty answer keeps the saved dates. So does one with less than half of the dates saved for that year. One bad row refuses the whole answer. A failure is reported.
- A date with the same name, days and states keeps its row. A moved holiday is a new row, and the old one is deleted. A percent a hotel set on it in [Dynamic rates](06-dynamic-rates.md#holidays-and-events) goes to the new row.
- `source_year` is the year the feed listed the date under, so each year replaces only its own dates.
- Dates of a calendar with a feed cannot be changed by hand.

## Reminders

`market-calendar:send-reminders` (`SendMarketDateReminders`) runs daily at 09:00 Malaysian time. For the shared calendars with reminders on, it sends `LocalEventComing` 60 and 14 days before the first day, in the app only, to staff of live properties with `rates.manage`. It opens the rate calendar on the event's dates.

- Each reminder goes out once per property. An event added late gets only the one it is due.
- Changing an event's first day clears its sent reminders, so hotels hear about the new dates.
- Only admins turn reminders on or off, for every hotel at once. The hotel page does not show them.
- An own calendar of a property sends none. A date the property added to a shared calendar does, to that property only.

## Access

| Who                             | Can do                                                                                                 |
| ------------------------------- | ------------------------------------------------------------------------------------------------------ |
| Platform admin                  | Change the shared calendars. The admin page does not show a property's own                             |
| Hotel staff with `rates.manage` | Add, change and delete their property's own calendars and dates, and show or hide the shared calendars |
| Hotel staff with `rates.view`   | See the page and the rate calendar                                                                     |

The hotel routes bind a calendar or date through the property (`Property::marketCalendars`, `marketDates`), so a shared one or one of another property is a 404. The admin routes answer 404 for a property's own. **Local events** cannot be deleted, because the dates hotels added to it would be lost.

## History

**Admin › Content › Holidays and events › History** (`admin.market-calendar.history`) lists who added, changed or deleted a calendar or date, or showed or hid a shared calendar, for the shared calendars and those of every hotel, newest first (`MarketCalendarHistory`). It reads the activity log.

- An entry has the time, the person and their email, the hotel, and the values. A change shows each old and new value, from `old` in the entry's properties. A change saved before `old` was recorded lists its values only.
- It names support staff, also when they worked while viewing a hotel as its staff. A hotel sees its own entries in Property Changelogs, where support staff are not named.
- What the feeds change is not listed.

## Pages

- **Admin › Content › Holidays and events** (`admin.market-calendar.index`): a card for each calendar, then the dates of one year (`?year=`) under month headings, 25 a page. The cards hold settings only. A **Calendar** filter shows the dates of one calendar. Search looks in the name, city and state. The other filters are state (dates without a state count too) and All dates, Upcoming or May change. Search, filters, order and page are in the URL (`MarketDateDirectory`).
- **Rate calendar › Holidays and events** (`rates.market-calendar.index`): the same page (`MarketCalendarView`) for a hotel. Its own calendars come first. A shared calendar has a **Show on rate calendar** switch and cannot be changed. The page lists only the dates that count for the property, so it has no state filter, and the form has no States field. A note says the holidays are detected from the state in the property's address, with a link to change it for staff with `settings.manage`, and **Where** shows that state first, then the other states. The dates of a hidden calendar are listed only when it is picked in the **Calendar** filter. **Add date** adds to Local events or a calendar of the property. When it has none of its own, Local events is chosen.
- **How to add a date**: the "?" beside the title opens an example (`MarketDateDemo`, played by the shared `DemoDialog`): a cursor fills in a drawing of the form, with the steps beside it. It can be paused, a step can be picked, and **Try it yourself** opens the real form. It saves nothing. For a hotel it starts with two more steps: the calendars of Estatell can only be shown or hidden, and a hotel can create its own calendar. With reduced motion it does not play by itself. When the form's fields change, change the drawing too.
- **Rate calendar** shows one thin row under the dates when the range has any holiday or event: red for public holidays, blue for school holidays and orange for other calendars. A day shows its shortest date, and a public holiday before another of the same length. So a public holiday interrupts the school break it falls in, and the break goes on after it. The end date shows from three visible days up. **+1** counts a date that has no place of its own in the range. Press a day to see all of its dates: each has a tile with its first day, then its days, calendar and city, and **May change** when the date is not final.

## Not built

- Prices do not change by themselves, unless the hotel sets a percent for a calendar or date in [Dynamic rates](06-dynamic-rates.md#holidays-and-events).
- Matching by distance from the event.
