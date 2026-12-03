# Chat contacts

> **Built** on 2026-12-03. The build items are in [checklist.md](../checklist.md#35-ai-assistant).

## Purpose

A chat API thread ends 24 hours after the guest's last message, so a guest who writes again starts a new thread. Every thread from the same chat has the same `external_ref_hash`. A **contact** groups those threads, so staff see one guest's chats together and can link them to a Guests profile.

This is not a second CRM. The guest profile stays in the [Guests](../11-guests/01-guest-profiles.md) module, and a contact only points to it.

## Scope

- Chat API threads only. A lobby thread has no identity, and a stay thread already belongs to a reservation.
- One contact per property and `external_ref_hash`. The channel is part of the hash, so the same number on WhatsApp and Telegram is two contacts.

## Data

`ai_contacts`: see [Data model](04-usage-and-cost.md#data-model).

| Column                          | Meaning                                                                                       |
| ------------------------------- | --------------------------------------------------------------------------------------------- |
| `external_ref_hash`             | The same hash the threads use. Unique per property                                            |
| `name`                          | The latest `guest_name` n8n sent                                                              |
| `phone`                         | Encrypted. The latest thread's `guest_phone` (see [Threads](03-places-and-routes.md#threads)) |
| `guest_id`                      | Nullable. Set only when staff click **Link**                                                  |
| `first_seen_at`, `last_seen_at` | The first and the latest guest message                                                        |

- `FindOrStartApiThread` finds or creates the contact under the same lock, sets `ai_threads.ai_contact_id`, and updates `name`, `phone` and `last_seen_at`.
- A one-off backfill creates contacts for existing API threads from their hash. Those contacts have no phone.
- The 90-day purge clears `name` and `phone` on a contact with no message in 90 days. The contact row, its counts and its guest link stay.

## Contacts tab

A third tab in the [Chat handovers inbox](03-places-and-routes.md#chat-handovers-inbox), after **All**: `/p/{code}/ai-chats/contacts`.

```
[ Handed over (3) ]  [ All ]  [ Contacts ]
 [All channels ▾]  [Any date ▾]  [ Search name or phone… ]
┌────────────┬────────────────┬──────────┬─────────┬───────────┬──────────────┐
│ Name       │ Phone          │ Channel  │ Threads │ Handovers │ Last message │
├────────────┼────────────────┼──────────┼─────────┼───────────┼──────────────┤
│ Aisha      │ +60 12-345 6789│ WhatsApp │    4    │     1     │ 2 Dec 14:05  │
│ John Tan ✓ │ +60 19-888 1234│ WhatsApp │    2    │     0     │ 30 Nov 09:12 │
└────────────┴────────────────┴──────────┴─────────┴───────────┴──────────────┘
```

- ✓ marks a contact linked to a guest. Its name is the guest's name.
- Filters: channel and a date range on the last message. Search matches the shown name, or the phone by its digits (at least 3, part of the number is enough, and a leading 0 is ignored). The phone is encrypted, so `AiContactList` decrypts the property's contact phones and compares them in PHP.
- Last message first, 25 a page. A row opens the contact page.

## Contact page

`/p/{code}/ai-chats/contacts/{contact}`. A record page with its own shell, like the guest profile: a header with **← Contacts**, then tabs. Breadcrumbs: Chat handovers › Contacts › name.

```
┌────────────────────────────────────────────────────────────────────────────┐
│ ← Contacts                                                                 │
│ Aisha   [Not linked]                                     [Link to guest]   │
│ WhatsApp · +60 12-345 6789 · First chat 12 Nov                             │
├────────────────────────────────────────────────────────────────────────────┤
│ ⚠ 1 guest has this phone: Aisha Rahman (2 stays)            [Link]         │
├────────────────────────────────────────────────────────────────────────────┤
│ [ Threads (3) ]  [ Details ]                                               │
│ ┌──────────┬─────────────┬──────────────────────────────┬───────┬────────┐ │
│ │ Started  │ Status      │ Summary / last msg           │ Turns │ Last   │ │
│ ├──────────┼─────────────┼──────────────────────────────┼───────┼────────┤ │
│ │ 2 Dec    │ Handed over │ Room for 2 on 12 Dec?        │   6   │ 14:05  │ │
│ │ 28 Nov   │ Closed      │ Do you have parking?         │   3   │ 10:20  │ │
│ └──────────┴─────────────┴──────────────────────────────┴───────┴────────┘ │
└────────────────────────────────────────────────────────────────────────────┘
```

| Part    | What it is                                                                                                                                                            |
| ------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Header  | Name, a Linked or Not linked badge, channel, phone and first chat. **Link to guest** when not linked; **Open guest profile** and a ⋯ menu with **Unlink** when linked |
| Match   | When not linked and guests of the property have the same phone, an alert lists them, each with **Link**. Only staff with `guests.manage` see it                       |
| Threads | The contact's threads, newest first. A row opens the same read-only thread Sheet as the inbox (`?thread={id}`), with Resolve and Close chat                           |
| Details | Name, channel, phone, guest, first and last chat, thread and handover counts                                                                                          |

## Linking

- A phone number never proves who the guest is, so nothing links by itself. The match is only a suggestion.
- **Link to guest** opens a guest search, with phone matches first. `LinkAiContactToGuest` sets `guest_id` and logs `ai-assistant.contact-linked`.
- **Unlink** asks first ("The chats stay. Only the link to the guest is removed."). `UnlinkAiContact` clears `guest_id` and logs `ai-assistant.contact-unlinked`.
- The guest to link is read through the Guests module's Services (`GuestDirectory::findActive()` and `GuestMatcher`). A merged or archived guest cannot be linked.
- When two guests are merged, `MergeGuests` calls `RepointGuestAiContacts` inside its transaction, so contacts linked to the merged guest move to the guest that stays.
- An anonymized guest stays linked and shows as Archived.
- Later: a Chats panel on the guest profile that lists the linked contacts' threads.

## Permissions

| Action               | Needs                                          |
| -------------------- | ---------------------------------------------- |
| See the tab and page | `front-desk.view` and the AI assistant feature |
| Link and Unlink      | `front-desk.view` and `guests.manage`          |

Another property's contact returns 404.
