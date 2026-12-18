# In-app notifications

**Planned on 2026-12-03. Built:** all 8 commits are done, not pushed yet. One branch, `feat/in-app-notifications`, 8 commits in one PR (see the [build order](#build-order)).

## Purpose

Staff see what needs them without opening email. `notifications` rows are already saved, but no page shows them.

## Bell

- In the top bar (`AppNavbar`), between the theme switch and the profile menu. Staff pages only. POS terminals, admins, partners, company users and unit owners come later.
- Shows the unread count, up to "99+". It counts only the features the user shows, plus required types (see [Feature filter](#feature-filter)).

## Sheet

```text
┌ Notifications ──────────────────── ⚙  ✕ ┐
│ All   Unread 4   Archived   Mark all read│
│ [ Features: 3 of 12 ▾ ]            Reset │
├──────────────────────────────────────────┤
│ ● BookingCom booking GEH-26100001      ⋯ │
│   Arrival 5 Nov 2026                     │
│   Channel manager · Harimau · 5 min ago  │
├──────────────────────────────────────────┤
│ 6 unread in hidden features     Show all │
└──────────────────────────────────────────┘
```

| Part           | Behavior                                                                                                                                                   |
| -------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Size           | Right Sheet, `md` (480 px). Full screen on a phone                                                                                                         |
| Rows           | No cards. A `border-b` that touches both edges of the sheet                                                                                                |
| Row content    | Type icon, title, body, then feature, property and time. Unread: a dot and a bold title                                                                    |
| Gear           | Opens `account.notifications.edit` in a new tab                                                                                                            |
| Row menu (⋯)   | View details, Mark as read or unread, Archive or Restore                                                                                                   |
| Row click      | Marks it as read and opens the details Dialog                                                                                                              |
| Details Dialog | Opens over the sheet. Closing it returns to the same place in the list. Clicking another row while it is open closes it, then opens it again with that row |
| Open record    | Button in the Dialog. Opens the record in a new tab. Hidden when the notification has no URL                                                               |
| Mark all read  | Marks only what the list shows                                                                                                                             |
| Long lists     | 20 rows, then more on scroll                                                                                                                               |
| Properties     | Rows of every property the user can open                                                                                                                   |

The details Dialog is an exception to the [one overlay level](../design-system/05-form-containers.md#hard-rules) rule, recorded there.

- Built in `components/pms/notifications/`: `NotificationBell`, `NotificationSheet`, `NotificationRow`, `NotificationDetailsDialog`. Icons come from `components/pms/notification-icon.tsx`, shared with the settings matrix.
- The bell shows for staff (not admins, verified, with a property) on property and group pages. Account pages have no bell.
- The bell checks `account.inbox.count` on load, every 60 seconds and when the tab becomes visible. When the count changes, an open sheet reloads its list.
- Writes update the row at once, then take the bell count from the answer. A failed write shows a toast and reloads the list.
- Opening a row in the Unread tab keeps it in the list until the list reloads, so closing the Dialog returns to the same place.
- During support "view as", the row menu shows only View details, Mark all read is hidden and the feature filter is read-only.
- The icon tone comes from `NotificationType::tone()` (danger, warning or neutral); the POS types are warning.

## Feature filter

A multiselect that says which features the list shows. It is a view choice: it never stops a notification. [Personal preferences](02-notification-preferences.md) do that.

- Saved on the account, so it follows the user to another device and covers all their properties. Not in the browser: the server needs it for the bell count, and front desk staff share computers.
- Saved as the features the user **hides**, so a new feature shows by itself. Reset shows everything.
- At least one feature stays ticked.
- Applies to All, Unread and Archived.
- The list has only the features turned on at one of the user's properties that their role can receive.
- **Show all** shows hidden features until the sheet closes.
- Required types (`canOptOut(Database)` is false) always show.

How it is built:

- `NotificationFeatureOptions` decides the features offered. A feature needs notification types today (features without types are left out until their commit adds them). It must be on at one of the user's properties (`NotificationFeature::switches()`, the Pennant features; empty means always on) and the user's role there must hold one of `recipientPermissions()`. A feature of types sent to one person (the owner, the staff member who acted) shows once the user has received one.
- The first page of the list carries `filter`: the offered features with `hidden`, and `hiddenUnreadCount` for the "N unread in hidden features" line.
- The filter row shows only with two or more features. During support "view as" it shows the user's choice read-only: the ticks are disabled and Reset is hidden. Show all still works there, because it only reads. The Show all line shows at the end of the list.
- "At least one stays ticked" counts the offered features. Saving every offered feature as hidden returns 422.

## Icons and colour

The filter shows the feature icon. A row shows the type icon (`NotificationType::icon()`). The Dialog shows both.

| Feature           | Icon             |
| ----------------- | ---------------- |
| Night audit       | `moon`           |
| Channel manager   | `waypoints`      |
| Booking website   | `globe`          |
| Company portal    | `building`       |
| Guest requests    | `concierge-bell` |
| Self check-in     | `tablet`         |
| Housekeeping      | `spray-can`      |
| AI assistant      | `bot`            |
| POS               | `utensils`       |
| Finance           | `wallet`         |
| Door locks        | `lock`           |
| Account and setup | `settings`       |

Icons are grey. Red means something failed. Amber means something needs a check. The title always says it too.

## Notification list

**Ready**: already sent and saved. **New**: to build. **Later**: not in this PR.

| Feature           | Notification                                | Recipients                    | Status            |
| ----------------- | ------------------------------------------- | ----------------------------- | ----------------- |
| Night audit       | Completed                                   | `night-audit.receive-report`  | Ready             |
|                   | Exceptions                                  | `night-audit.receive-report`  | Ready             |
|                   | Failed                                      | `night-audit.run`             | Ready             |
| Channel manager   | OTA booking received                        | `reservations.manage`         | Ready             |
|                   | OTA booking cancelled                       | `reservations.manage`         | Ready             |
|                   | Archive blocked by an OTA                   | The person who archived       | Ready             |
|                   | OTA booking not saved                       | `reservations.manage`         | Ready             |
|                   | OTA guest message                           | `channel.reply`               | Ready             |
| Booking website   | Online booking received                     | `reservations.manage`         | Ready             |
|                   | Online booking cancelled                    | `reservations.manage`         | Ready             |
|                   | Refund problem, or late payment refunded    | `payment.refund`              | Ready             |
|                   | Nearby place removed                        | Owner                         | Ready             |
| Company portal    | Company booked                              | `reservations.manage`         | Ready             |
|                   | Company cancelled                           | `reservations.manage`         | Ready             |
|                   | Company asks to cancel                      | `reservations.manage`         | Ready             |
|                   | Payment slip received                       | `city-ledger.payment`         | Ready             |
| Guest requests    | New request from a guest                    | `guest-requests.view`         | Ready             |
|                   | Request assigned to you                     | That person                   | Ready             |
|                   | Guest asks to check out                     | `front-desk.check-out`        | Ready             |
|                   | Guest asks for a refund                     | `payment.refund`              | Ready             |
| Self check-in     | Guest checked in (kiosk or concierge)       | `front-desk.view`             | Ready             |
|                   | Guest booked a walk-in (kiosk or concierge) | `reservations.manage`         | Ready             |
| Housekeeping      | Room assigned to you                        | That person                   | Ready             |
|                   | Room needs maintenance                      | `rooms.block`                 | Ready             |
| AI assistant      | Chat handed to staff                        | `front-desk.view`             | Ready             |
|                   | 80% of the monthly cap used                 | `settings.manage`             | Ready             |
|                   | AI key stopped working                      | `settings.manage`             | Ready             |
| POS               | Low stock                                   | `pos.inventory`, `pos.manage` | Ready, no opt-out |
|                   | Payment not matched to a bill               | `pos.refund`                  | Ready, no opt-out |
|                   | Refund needs an e-invoice note              | `einvoice.manage`             | Ready, no opt-out |
|                   | New QR order                                | `pos.sell` at that outlet     | Later             |
| Finance           | e-Invoice rejected by LHDN                  | `einvoice.manage`             | Ready             |
|                   | Daily accounting sync failed                | `settings.manage`             | Ready             |
| Door locks        | Door PIN or card failed                     | `front-desk.check-in`         | Ready             |
|                   | Low battery or gateway offline              | `settings.manage`             | Later             |
| Account and setup | Onboarding reminder                         | Owner                         | Ready             |
|                   | Go-live approved                            | Owner                         | Ready             |
|                   | Go-live sent back                           | Owner                         | Ready             |
|                   | Support corrected money                     | Owner                         | Ready             |

- New types are in-app only by default, so nobody gets more email.
- Guest requests and self check-in (commit 6) are in-app only: they have no email. `GuestRequestNotification` covers new, assigned, check-out and refund requests, sent by `NotifyGuestRequest`. New and assigned requests open the Requests list; check-out and refund requests open the reservation. `SelfServiceStayNotification` covers check-in and walk-in, sent by `NotifySelfServiceStay`, and opens the reservation.
- Senders: `SubmitConciergeRequest` (also the AI assistant's request tool), `RequestConciergeCheckOut`, `RequestConciergeRefund`, `AssignGuestRequest` (not when someone takes the request themselves), the kiosk `CheckInStay` and `CheckInConciergeStay` (once, not on a retry), and `AnnounceWalkInBooking` (once, when the walk-in hold is kept). Requests staff record send nothing.
- Housekeeping (commit 7) is in-app only. `HousekeepingNotification`, sent by `NotifyHousekeepingStaff`, opens the housekeeping board. One message covers all the rooms of one action, so a bulk assign or bulk flag sends one. `AssignHousekeeper` tells the new assignee, unless they assigned themselves; Start cleaning sends nothing. `SetNeedsMaintenance` tells staff with `rooms.block` when the flag is raised, except the person who raised it.
- OTA guest messages are in-app only. `ChannelGuestMessageReceived`, sent by `SyncChannelMessageThread` for new Booking.com or Expedia guest messages of the last 24 hours, opens the chat in the OTA messages tab. See [OTA guest messages](../21-channels/10-guest-messages.md).
- Failed connections (commit 8) are in-app only. `ConnectionProblemNotification`, sent by `NotifyConnectionProblem`, takes its title, body and link from the sender, once per failure:
    - OTA booking not saved: `RecordChannelAlert`, for a new `booking_unmapped_room` or `booking_unmapped_rate` alert, or a `non_acked_booking` alert for a revision estatell did not save. Opens Reservations.
    - AI key stopped working: `MarkAiKeyFailing`, when a chat finds the key refused. Testing a key on the settings page sends nothing. Opens Settings › AI assistant.
    - e-Invoice rejected by LHDN: `NotifyEInvoiceRejected`, when a submission's status changes to Invalid (also "did not reach LHDN"). Opens the submission.
    - Daily accounting sync failed: `PushDailyJournal`, on the first failure of a date only. Opens the accounting history.
    - Door PIN or card failed: `NotifyDoorKeyFailed`, from `SyncStayPasscodesJob` once no retry is left, for a checked-in stay with a Failed PIN or card, at most once in 12 hours per stay. Opens the reservation.
- **Decided on 2026-12-03:** low battery and gateway offline are not built. Nothing checks lock health on its own (staff press **Check health**), so they need a scheduled health check first.
- **No opt-out** types skip the preference matrix. They show in the bell, but staff cannot turn them off.
- **Decided on 2026-12-03:** POS is skipped in this PR. The POS types stay out of the matrix, and the New QR order type is not built. Both come later.
- Saved, but outside this bell: `GoLiveRequested`, `OnlinePaymentNeedsAttention`, `CompanyLinkInvitation`, `UnitOwnerLinkInvitation`, and `WebhookEndpointDisabled` (sent to platform admins). Their readers are not staff. A bell for admins and the other portals comes later.
- Removed: `DormStrategyChanged`. Nothing sends it, and admins change the dorm strategy in platform settings. Deleting the enum case comes later, with the POS settings.
- Not planned: check-ins, check-outs and payments done by staff. Too much noise.
- Not planned: activity, facility, boat and transfer changes. Only staff can make them today. Add them when guests can book activities themselves.

## Data model

- `notifications.archived_at`, nullable.
- A sparse table of hidden features: `user_id`, `feature`, unique together.
- Links: stored URLs hold the host (old rows say `localhost:8000`). Rebuild the link with the current host.
- Access: hide rows of a property the user can no longer open (`StaffProperties::activePropertyIds()`). The night audit types, `GoLiveRejected`, `SupportAccessUsed` and `NearbyPlaceRemoved` did not save `property_code`. Commit 1 adds it to all four, and fills it on old night audit rows from `night_audits.property_id`. Old rows of the other three, and any row without a property, stay hidden.
- Features: `NotificationFeature` holds the 12 features. `NotificationType::feature()` maps each type, and the three POS types map by their stored `type`. Rows of a type outside the staff features never show.
- Reads: `NotificationInbox` builds the visible rows, the unread count and the rebuilt links. The unread count skips read and archived rows.
- Cleanup, daily at 04:00 (`prune-notifications`, `PruneNotifications`): archived rows 90 days after they were archived, all others 1 year after they were saved, read or not. It covers every row of the `notifications` table, also those outside the bell.
- Support "view as" can read the list. It cannot mark, archive or change the filter.
- **Start at 0 (decided on 2026-12-03):** a migration marks every notification saved before the deploy as read (`2026_12_03_170000_mark_old_notifications_read`), so staff do not open the bell to months of unread rows. The old rows stay in All. Rows already read keep their time. It cannot be undone.

## Routes

JSON routes under `/account/inbox` (`account.inbox.*`), in `NotificationInboxController`. Verified staff only: admins and users without a property get 404. Every write answers with the new `unreadCount`.

| Route                                    | Does                                                                                                                                  |
| ---------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------- |
| `GET /`                                  | One tab (`tab`: all, unread, archived), 20 rows by cursor (`cursor`), with `show_hidden` for Show all. Returns `NotificationListData` |
| `GET count`                              | The bell count, for the 60-second check                                                                                               |
| `POST read-all`                          | Marks read only the rows of that tab and `show_hidden`                                                                                |
| `PUT features`                           | Saves `hidden` features. Hiding every feature returns 422                                                                             |
| `POST` / `DELETE {notification}/read`    | Mark as read or unread                                                                                                                |
| `POST` / `DELETE {notification}/archive` | Archive or restore                                                                                                                    |

- A row of another user, or one the user may no longer see, returns 404.
- All and Unread leave out archived rows. Archiving does not mark a row read.
- During support "view as" the two `GET` routes stay open and the others return 403 (`BLOCKED_NON_GET_ROUTES`).

## Live updates

- The bell checks for new rows every 60 seconds. There is no push.
- **Decided on 2026-12-03:** no Reverb for now. A wait of up to 60 seconds is fine for staff notifications, and Reverb adds a server to run in production. To make the bell faster, shorten the check first.
- Add Reverb later only when a feature needs instant updates (for example a live grid). The bell can then use it too.

## Build order

| #   | Phase | Commit                                                              |
| --- | ----- | ------------------------------------------------------------------- |
| 1   | 1     | `feat(notifications): add archive, features and the list service` ✓ |
| 2   | 1     | `feat(notifications): add list, read, archive and filter routes` ✓  |
| 3   | 1     | `feat(notifications): show the bell and sheet` ✓                    |
| 4   | 1     | `feat(notifications): add the saved feature filter` ✓               |
| 5   | 1     | `feat(notifications): delete old notifications` ✓                   |
| 6   | 2     | `feat(notifications): notify guest requests and concierge` ✓        |
| 7   | 3     | `feat(notifications): notify housekeeping` ✓                        |
| 8   | 3     | `feat(notifications): notify failed connections` ✓                  |

One PR with all 8 commits. Dropped on 2026-12-03: live updates with Reverb (see [Live updates](#live-updates)), and the POS settings and QR order types (see [Notification list](#notification-list)).
