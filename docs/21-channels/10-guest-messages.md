# OTA guest messages

## Purpose

Guests write to the hotel on Booking.com and Expedia. estatell reads those chats from the channel manager and staff answer them from the **OTA messages** tab of the Chat handovers inbox. Built 2026-12-18. Airbnb chats are skipped: Airbnb runs on its own platform (decided 2026-12-18).

## Decisions (2026-12-18)

| Question    | Decision                                                                                                                                                                                             |
| ----------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Where       | An **OTA messages** tab in the [Chat handovers inbox](../35-ai-assistant/03-places-and-routes.md#chat-handovers-inbox), `/p/{code}/ai-chats/ota`. It needs the Channel Manager, not the AI assistant |
| Who replies | Staff only, with the new `channel.reply` permission. The AI assistant never answers OTA guests                                                                                                       |
| Who reads   | Staff with `front-desk.view`                                                                                                                                                                         |
| Text kept   | 90 days after the stay ends, as for AI chats. A chat with no reservation: 90 days after its last message                                                                                             |

## Needs

The channel manager's messages app on each property (Channex "Channex Messages", code `channex_messages`). Without it every call answers 403 and estatell reads nothing, quietly. It has a monthly cost per property at the provider: the estatell team installs it. It was installed on Kopi Lane at staging on 2026-12-18 to build against.

## Data model

| Table                     | Holds                                                                                                                                                                                                                              |
| ------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `channel_message_threads` | One chat: `external_thread_id` (unique), `external_booking_id`, `reservation_id`, `provider` (`BookingCom`, `Expedia`), `guest_name` (encrypted), `is_closed`, `last_sender`, `last_message_at`, `message_count`, `text_purged_at` |
| `channel_messages`        | One message: `external_message_id` (unique), `sender` (`ChannelMessageSender`: guest, property, system), `body` (encrypted), `attachment_count`, `sent_by_user_id` (a reply from estatell), `sent_at`                              |

A chat is linked to the reservation of its booking through `channel_booking_revisions.external_booking_id`.

## Flow

1. **Webhook.** A `message` or `message_thread_booking_assigned` event queues `SyncChannelMessageThreadJob` for its `message_thread_id`. The job reads the chat and all its messages (`SyncChannelMessageThread`).
2. **Poll.** `channels:sync-messages` runs every 5 minutes. It reads the account's 100 most recently changed chats once, and syncs each chat whose `last_message_received_at` is newer than the saved one, for properties with the Channel Manager on. The webhook only makes it faster.
3. **Save.** New messages are added by their provider id, so a second read adds nothing. The thread keeps the last sender and time.
4. **Notify.** New guest messages from the last 24 hours send one in-app **OTA guest message** notification to staff with `channel.reply`. Older ones, such as the first read after the app is installed, send nothing.
5. **Reply.** `SendChannelMessage` sends the text to the chat (`POST /message_threads/{id}/messages`), then saves it as the hotel's message with the staff member and logs `channel.message_sent`. A refusal saves nothing and shows "The OTA did not take the message. Reply on the OTA extranet instead."
6. **Purge.** `PurgeChannelMessageText` runs daily at 03:40 and clears `body` and `guest_name` (see Decisions). The rows stay.

## Page

| Part    | What it is                                                                                                                                                                                                                 |
| ------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Tabs    | **OTA messages** next to Handed over, All and Contacts. With the AI assistant off it is the only tab, and the nav item and navbar button open it                                                                           |
| Views   | **Waiting for a reply** (the default: open chats where the guest wrote last) and **All**                                                                                                                                   |
| Columns | Last message, Guest, OTA, Message, Reservation, Status (Waiting, Answered, Closed)                                                                                                                                         |
| Chat    | A Sheet (`?thread={id}`): every message, the guest's on the left and the hotel's on the right with the staff name, attachments as "Open it on the OTA extranet", the reservation link, and a reply box for `channel.reply` |
| Navbar  | The Chat handovers button counts handovers plus OTA guests waiting (`ai-chats.count` returns `handedOverCount` and `otaWaitingCount`)                                                                                      |

## Ops

The Channex webhook of each environment must include `message`, `message_thread_booking_assigned`, `review` and `updated_review` in its event mask. On 2026-12-18 the staging webhook was inactive and pointed at another app, so it was left alone: the polls cover it.

## Not built

- Attachments: they are counted, not shown or sent.
- Booking.com "No reply needed" and closing a chat.
- Airbnb chats and inquiries.
