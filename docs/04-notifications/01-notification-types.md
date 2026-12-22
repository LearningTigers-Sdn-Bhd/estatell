# Notification types

## Purpose

Define every notification once, with its channels, defaults and recipients.

## Enums

`NotificationType`, with methods:

- `channels()`: supported channels.
- `defaultEnabled(NotificationChannel $channel)`.
- `canOptOut(NotificationChannel $channel)`.
- `recipientPermission()`.
- `group()`, `description()` and `icon()`: the heading, the one-line "when and to whom" text and the Lucide icon name on the notification settings pages. Cases are declared in group order, so `cases()` and `options()` list them grouped.

`NotificationChannel`: Mail, Database.

| Type                          | Mail | In-app        | Opt-out    | Recipients                               |
| ----------------------------- | ---- | ------------- | ---------- | ---------------------------------------- |
| NightAuditCompleted           | On   | On            | Both       | `night-audit.receive-report`             |
| NightAuditExceptions          | On   | On            | Both       | `night-audit.receive-report`             |
| NightAuditFailed              | On   | On, mandatory | Mail only  | `night-audit.run`                        |
| RegistrationCardLink          | On   | No            | No (guest) | The guest                                |
| OnboardingReminder            | On   | On            | Both       | Owner                                    |
| DormStrategyChanged           | On   | On            | Both       | Owner                                    |
| SupportAccessUsed             | No   | On, mandatory | No         | Owner                                    |
| PortalBookingCreated          | On   | On            | Both       | Reservation staff (module 12 permission) |
| PortalBookingCancelled        | On   | On            | Both       | Reservation staff (module 12 permission) |
| PortalCancellationRequested   | On   | On, mandatory | Mail only  | Reservation staff (module 12 permission) |
| PaymentSlipReceived           | On   | On            | Both       | Staff with `city-ledger.payment`         |
| CompanyLinkInvitation         | On   | On, mandatory | Mail only  | The invited company user                 |
| GoLiveRequested               | On   | On            | Both       | Platform admins, and the partner         |
| OnlinePaymentNeedsAttention   | On   | On            | Both       | Platform admins                          |
| GoLiveApproved                | On   | On, mandatory | Mail only  | Owner                                    |
| GoLiveRejected                | On   | On, mandatory | Mail only  | Owner                                    |
| ChannelBookingReceived        | On   | On            | Both       | Reservation staff (module 12 permission) |
| ChannelBookingCancelled       | On   | On            | Both       | Reservation staff (module 12 permission) |
| ChannelRemovalBlocked         | On   | On, mandatory | Mail only  | The staff member who archived            |
| ChannelHelpRequested          | On   | On, mandatory | Mail only  | Owner                                    |
| NearbyPlaceRemoved            | No   | On, mandatory | No         | Owner                                    |
| OnlineBookingReceived         | On   | On            | Both       | Reservation staff (module 12 permission) |
| OnlineRefundNeedsAttention    | On   | On            | Both       | Staff with `payment.refund`              |
| OnlineBookingCancelled        | On   | On            | Both       | Reservation staff (module 12 permission) |
| AiThreadEscalated             | On   | On            | Both       | Staff with `front-desk.view`             |
| AiCapNearlyReached            | On   | On            | Both       | Staff with `settings.manage`             |
| EmailHealthWarning            | On   | On            | Both       | Staff with `settings.manage`             |
| GuestRequestReceived          | No   | On            | In-app     | Staff with `guest-requests.view`         |
| GuestRequestAssigned          | No   | On            | In-app     | The person it is assigned to             |
| CheckOutRequested             | No   | On            | In-app     | Staff with `front-desk.check-out`        |
| RefundRequested               | No   | On            | In-app     | Staff with `payment.refund`              |
| SelfCheckedIn                 | No   | On            | In-app     | Staff with `front-desk.view`             |
| WalkInBooked                  | No   | On            | In-app     | Reservation staff (module 12 permission) |
| RoomAssigned                  | No   | On            | In-app     | The housekeeper it is assigned to        |
| RoomNeedsMaintenance          | No   | On            | In-app     | Staff with `rooms.block`                 |
| ChannelBookingNotMatched      | No   | On            | In-app     | Reservation staff (module 12 permission) |
| ChannelCancellationNotApplied | No   | On            | In-app     | Reservation staff (module 12 permission) |
| AiKeyFailing                  | No   | On            | In-app     | Staff with `settings.manage`             |
| EInvoiceRejected              | No   | On            | In-app     | Staff with `einvoice.manage`             |
| AccountingSyncFailed          | No   | On            | In-app     | Staff with `settings.manage`             |
| DoorKeyFailed                 | No   | On            | In-app     | Staff with `front-desk.check-in`         |
| LocalEventComing              | No   | On            | In-app     | Staff with `rates.manage`                |

`PortalBookingCreated`, `PortalBookingCancelled` and `PortalCancellationRequested` are built (`PortalReservationNotification`, sent by `NotifyReservationStaff` after the save). The recipients are the active staff of the property with `reservations.manage`; each message names the company and the reference and links to the reservation. The matrix check constraints list the three types.

`OnlinePaymentNeedsAttention` goes to platform admins, who have no property, so it skips the preference matrix and is always sent by mail and in-app. It holds no guest details. See [Payment](../29-booking-engine/04-payment.md#failures).

`GoLiveRequested` goes to platform admins and the partner, who have no property, so it skips the preference matrix and is always sent by mail and in-app. `CompanyLinkInvitation` does the same for company users, who also have no property: it is a plain notification class, not a `NotificationType` case, and always goes by mail and in-app. `GoLiveApproved` and `GoLiveRejected` are `NotificationType` cases for the owner.

`ChannelBookingReceived` and `ChannelBookingCancelled` are built (`ChannelReservationNotification`, sent by `NotifyChannelReservationStaff` after the channel booking is saved). The recipients are the active staff of the property with `reservations.manage`; each message names the channel and the reference and links to the reservation. The matrix check constraints list the two types. `ChannelRemovalBlocked` is sent to the staff member who archived a room type or rate plan (or unlinked room types) when an OTA still used it at the channel manager, so it was not done; the estatell team has the same news as an alert. The matrix check constraints list it. `ChannelHelpRequested` is planned with the [Channels](../21-channels/) module and is sent when an admin asks the owner for help with a channel.

`NearbyPlaceRemoved` is planned with the [Booking engine](../29-booking-engine/06-content-registries.md#nearby-places). It is in-app only. It is sent to the property's first active Owner when an admin rejects a nearby place, and it reads "Pangkor Jetty was removed from your nearby places." It stays in the notification list until the owner reads it. The matrix check constraints must list it.

`OnlineBookingReceived` is built (`NotifyOnlineBooking`, run by `ConfirmBookingHold` after its transaction commits, once per order). The recipients are the active staff of the property with `reservations.manage`; the message names the guest and the reference and links to the reservation. The matrix check constraints list it. The guest's confirmation email, `OnlineBookingConfirmed`, is a plain notification class, not a `NotificationType` case: a guest is not a user, so it skips the preference matrix and always goes by mail to the address on the hold. It shows the reference, dates, rooms and amount paid, with a **Manage booking** button. See [Confirmation](../29-booking-engine/04-payment.md#confirmation).

`OnlineBookingCancelled` is built (`OnlineBookingCancelledByGuest`, sent by `NotifyOnlineCancellation` after `CancelBookingOnline` commits). The recipients are the active staff of the property with `reservations.manage`. The guest's email (`OnlineBookingCancelled`) skips the preference matrix. See [Cancel and refund](../29-booking-engine/05-cancel-and-refund.md#flow).

`AiThreadEscalated` (label "Chat handed over") is built (`EscalateAiThread`, run by the AI assistant's `HandOver` tool). The recipients are the active staff of the property with `front-desk.view`. The message names the place, the guest of the stay when there is one, and the model's short summary, never the chat. It opens the chat in the Chat handovers inbox. The matrix check constraints list it. See [Handover](../35-ai-assistant/03-places-and-routes.md#handover).

`AiCapNearlyReached` (label "AI assistant near its monthly cap") is built (`WarnAiCapNearlyReached`, called by `RecordAiTurn`). The recipients are the active staff of the property with `settings.manage`, once a month when the AI assistant's estimated spend reaches 80% of the cap. It opens Settings › AI assistant › Usage. The matrix check constraints list it. See [Monthly cap](../35-ai-assistant/04-usage-and-cost.md#monthly-cap).

`EmailHealthWarning` (label "Guest emails need a look") is built (`CheckGuestEmailHealth`, run hourly by `guest-emails:check-health`). The recipients are the active staff of the property with `settings.manage`, at most once a week when the property's guest emails are past a warning line. It opens Settings › Emails › General. The matrix check constraints list it. See [Owner warning](../38-guest-emails/08-deliverability.md#owner-warning).

`LocalEventComing` (label "Upcoming local event") is built (`SendMarketDateReminders`, run daily by `market-calendar:send-reminders`). It is sent 60 and 14 days before a local event in the property's state. The matrix check constraints list it. See [Reminders](../08-rates/05-market-calendar.md#reminders).

`PaymentSlipReceived` is in the matrix check constraints since 2026-11-24; before that, saving a preference for it failed. A test saves a preference for every type, so a type missing from the constraints fails the suite.

`OnlineRefundNeedsAttention` is built (`AlertOnlineRefundProblem`). It is sent when an online refund fails and when a late payment is refunded automatically. See [Cancel and refund](../29-booking-engine/05-cancel-and-refund.md#refund-status).

`SupportAccessUsed` (label "Money correction by support") is in-app only. It is sent once for each money correction (refund, void, credit note, allocation reversal) that a partner user makes while viewing a property as its staff (a platform admin's corrections send nothing), right when the activity log entry is created (`NotifySupportMoneyCorrection`). The recipient is the property's first active Owner. It names the support user, the partner, the action, the amount and the reference. Starting and ending a session send nothing. The enum value stays `support_access_used`, so the check constraints are unchanged.

`GuestRequestReceived`, `GuestRequestAssigned`, `CheckOutRequested`, `RefundRequested`, `SelfCheckedIn`, `WalkInBooked`, `RoomAssigned`, `RoomNeedsMaintenance`, `ChannelBookingNotMatched`, `AiKeyFailing`, `EInvoiceRejected`, `AccountingSyncFailed` and `DoorKeyFailed` are built and in-app only. Staff can turn each off. See [In-app notifications](05-in-app-notifications.md#notification-list). The matrix check constraints list them.

`EInvoiceForGuest` is a plain notification class, like `OnlineBookingConfirmed`: staff send it to a guest from an e-invoice, with the property's own wording. See [Guest emails](04-guest-emails.md).

## Base class

`PropertyNotification` extends Laravel `Notification`:

- `via()` returns `NotificationPreferences::channelsFor($notifiable, $type)`.
- `shouldSend()` checks again when the queued job runs.
- The constructor calls `afterCommit()`.

Messages to people outside the property's staff do not use it: `CompanyLinkInvitation` (a company user) and `AgentPaymentReminder` (a travel agent's payment schedule, reminders and overdue notices, sent on demand by mail to the company's email and portal logins; see [Agent payment schedule](../15-city-ledger/06-agent-payment-schedule.md#reminders)).

## Storage

In-app notifications use the framework `notifications` table. Its `data` column is json and is allowed. The bell and the list that show them are planned: see [In-app notifications](05-in-app-notifications.md).

## Email layout

All existing emails use the shared stationery layout in `resources/views/vendor/notifications/email.blade.php` and the published `laravel-mail` components.

- The header uses a text-only **Estatell** wordmark matching the supplied reference: heavy sans-serif lettering, a capital E and dark forest green. Email-safe fonts approximate the reference until the exact font or logo asset is supplied.
- The layout uses an olive canvas, a white body, an emerald top rule and full-width action buttons.
- Email CSS uses inline, email-safe colour fallbacks and system fonts. It does not depend on Tailwind, web fonts or CSS variables.
- Dark mode: the layout declares `color-scheme: light dark`. Its `<style>` block holds a `@media (prefers-color-scheme: dark)` block with `!important` overrides (dark olive page and card, light text, light emerald button with dark text, darker warning and error panels), plus `[data-ogsc]` and `[data-ogsb]` rules for Outlook.com. The theme CSS keeps the light colours. Dark rules live in `resources/views/vendor/mail/html/layout.blade.php` because the theme CSS is inlined and media queries there are lost. Gmail apps may still recolour a message on their own.
- Property emails name the property in both the HTML and plain-text footer. Partner and platform account emails use estatell alone.
- Invitations show the role or partner name. Owner setup shows the password and verification steps.
- Night audit emails show the existing figures, revenue, payments and meals in tables. Exceptions appear first, followed by the action button. Failed audits separate the error from the recovery instructions.
- Support access emails show session details, optional notes and money corrections. They have no action button.
- Password reset and verification emails use the same layout. Their subjects, expiry rules and links stay unchanged.

Email copy uses short sentences and sentence-case button labels. Invitations use “Hello,” and “Accept invitation”. Owner setup uses a named greeting and “Set up your account”.

Night audit subjects name the business date and result. Their button says “View night audit”. The night audit exception subject also serves as its in-app title. Support email subjects name the property and state that the session ended.

Preview all nine existing email types in the mailbox before signing off the visual review. Rendering tests cover HTML, plain text, footer scope, escaping and authentication links.

## Sending mail in production

Production sends through MillionSend, a Resend-compatible email API. Set `MAIL_MAILER=millionsend`.

| Variable                     | Meaning                                                                                     |
| ---------------------------- | ------------------------------------------------------------------------------------------- |
| `MAIL_MAILER`                | `millionsend` in production. `mailbox` in development. `array` in tests.                    |
| `MILLIONSEND_BASE_URL`       | Origin of the MillionSend API. No default, so a missing value fails loudly.                 |
| `MILLIONSEND_API_KEY`        | Bearer key for the API.                                                                     |
| `MILLIONSEND_WEBHOOK_SECRET` | Signing secret for delivery webhooks. See the [Mail log](03-mail-log.md#delivery-webhooks). |
| `MAIL_FROM_ADDRESS`          | An address on a domain verified in MillionSend.                                             |

Guest mail goes through a second mailer, `millionsend_guests`, on its own MillionSend team and `guests.estatell.com`. Its variables are in [Deliverability](../38-guest-emails/08-deliverability.md#guest-mailer).

`App\Services\Notifications\MillionSendTransport` is a mail transport that `AppServiceProvider` registers with `Mail::extend('millionsend')`. It posts each message to `{base_url}/emails` with the key as a bearer token. The body carries `from`, `to`, `cc`, `bcc`, `reply_to`, `subject`, `html`, `text` and base64 `attachments`.

- All recipients suppressed (HTTP 422, `all_recipients_suppressed`): the address bounced or complained before. The transport logs the recipient count and skips the send. It does not fail the queued notification.
- HTTP 403 (sending paused, team suspended or a restricted key): the transport marks the send `failed` with the provider message and returns. A retry cannot succeed, so the queued notification does not fail.
- Any other API error throws a `TransportException`. The queued job fails and Horizon retries it.
- The app log never holds addresses or subjects. Each attempt is recorded in the [Mail log](03-mail-log.md).

## Viewing mail in development

`.env.example` sets `MAIL_MAILER=mailbox`. The dev-only package `redberry/mailbox-for-laravel` stores every outgoing message in `storage/app/mailbox/mailbox.sqlite` (not in Postgres). Read them at `/mailbox`.

- The package is off when `APP_ENV=production`, and the default gate allows viewing outside production only.
- Before using it on staging, define a `viewMailbox` gate that uses the `admin` gate. Captured mail can hold reset tokens.
- Tests are not affected: Laravel's test environment uses the `array` mailer.

`ConciergeStayLink` is a plain notification class like `OnlineBookingConfirmed`, not a `NotificationType` case. `SendConciergeStayLink` sends it by mail to the guest's address once the stay's door PIN is ready after check-in (or after 2 minutes without it), when the property has the Concierge feature on. It shows the dates, the room, the door PIN and an **Open my stay** button. See [Welcome email and webhook](../30-concierge/01-overview.md#welcome-email-and-webhook).

`PosPinInvitation` is a plain notification class too. `InvitePosStaffToSetPin` sends it by mail when a POS manager invites a staff member who has no POS PIN. It carries the link to the **POS PIN** page, never a PIN, skips the preference matrix, and is limited to one invitation per person every 30 minutes. See [Native POS overview](../34-native-pos/01-overview.md).

`ConciergeWalkInConfirmed` is another plain notification class. `AnnounceWalkInBooking` sends it by mail to the address typed on the Concierge ID step, once the walk-in's hold is kept (the first payment or the check-in), and only once. It shows the reference, the booking code, the room, the date (for a day use stay, the date and start time) and a **Check in** button with the stay link.

`StayCheckedOutThanks` is another plain notification class: the thank-you of a stay that has just been checked out. `CheckOutUnit` queues `SendStayCheckOutEmailJob` after its transaction commits, so a check-out at the front desk (the unit form, early, overdue, day use or group) and one on the Concierge page send the same email, one per unit. `SendStayCheckOutEmail` sends it by mail to the email of the stay's guest (`KioskStays::guest`), with the reference, the check-in date, the check-out date and a line of thanks. While the property has the Concierge feature on it also has a link to the stay page, where the final invoice and the receipts are (a new link, valid until 8 days after departure). Nothing is sent when the guest has no email, when the stay is not checked out any more (an undo ran first), for a stay entered after it ended (`CreatePastStay`, a migrated or old stay: `$asOf` or `$skipBalanceCheck`), or inside `TriggerWebhook::muted()` (imports and the wastays replay), the same cases that send no `stay.checked_out` webhook. It skips the preference matrix, like the other guest emails. It does not mention an e-invoice.
