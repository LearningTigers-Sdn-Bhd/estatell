# Places and routes

## Purpose

Where the chat appears, the routes behind it, how a quote becomes a booking, the chat API for n8n, the handover and the Chat handovers inbox.

## Chat UI

The guest and staff chats use **shadcn AI Elements** (Conversation, Message) with `useChat` from `@ai-sdk/react`. The server streams the reply with the SDK's Vercel data protocol. The components are in `components/ui/` (`conversation.tsx`, `message.tsx`), changed from `asChild` to `render` for Base UI. The message box is our own `InputGroup` with a textarea, not AI Elements' Prompt input: that one uses `asChild` and adds attachments, which the chat does not take. One shared `components/pms/ai-chat/ai-chat-sheet.tsx` wraps them for the web places.

The browser sends each message as `{ id, text }`: text only, so no file reaches the model. The server builds the SDK message from it.

Every chat shows "You are chatting with an AI assistant" and a link to contact the front desk.

## Routes

| Route                                                                                | Place                | Auth                                                |
| ------------------------------------------------------------------------------------ | -------------------- | --------------------------------------------------- |
| `GET`, `POST /stay/{code}/ai/messages`                                               | Concierge lobby      | None; throttled by address and property             |
| `GET`, `POST /c/{token}/ai/messages`                                                 | Concierge stay       | The stay token                                      |
| `POST /api/booking/v1/properties/{code}/ai/messages`                                 | Booking engine       | Booking client token (`booking:*`) and `X-Guest-IP` |
| `POST /p/{property:code}/ai/messages`                                                | Staff                | Staff session                                       |
| `POST /api/ai/v1/messages`                                                           | API                  | AI connection token (`ai:chat`)                     |
| `GET /p/{property:code}/ai-chats` (`?thread={id}` opens one)                         | Chat handovers inbox | `front-desk.view`                                   |
| `GET /p/{property:code}/ai-chats/contacts`                                           | Chat handovers inbox | `front-desk.view`                                   |
| `GET /p/{property:code}/ai-chats/contacts/{contact}`, `/details`                     | Contact page         | `front-desk.view`                                   |
| `POST`, `DELETE /p/{property:code}/ai-chats/contacts/{contact}/link`                 | Contact page         | `front-desk.view` and `guests.manage`               |
| `POST /p/{property:code}/ai-chats/{thread}/resolve`                                  | Chat handovers inbox | `front-desk.view`                                   |
| `GET /p/{property:code}/settings/ai-assistant` (General), `/places`, `/capabilities` | Settings             | `settings.manage`                                   |
| `PUT /p/{property:code}/settings/ai-assistant/scopes`, `/handover-message`           | Settings             | `settings.manage`                                   |
| `PUT`, `DELETE /p/{property:code}/settings/ai-assistant/key`                         | Settings             | `settings.manage`                                   |
| `POST /p/{property:code}/settings/ai-assistant/key/test`, `PUT .../monthly-cap`      | Settings             | `settings.manage`                                   |
| `GET /p/{property:code}/settings/ai-assistant/usage`                                 | Settings             | `settings.manage`                                   |
| `GET /admin/properties/{property:code}/chat-api`                                     | Admin                | Platform admin                                      |
| `POST /admin/properties/{property:code}/chat-api/connections`                        | Admin                | Platform admin, `support.2fa`                       |
| `DELETE /admin/properties/{property:code}/chat-api/connections/{aiConnection}`       | Admin                | Platform admin, `support.2fa`                       |

Every chat route sits behind the `ai-assistant` middleware and checks its place [scope](01-overview.md#scopes) through `AiScopes`. A scope that is off returns 404. A cap that is reached, or a key that is Failing, returns the handover message with no model call (see [Monthly cap](04-usage-and-cost.md#monthly-cap) and [API key](01-overview.md#api-key)).

Throttles: lobby 10 messages a minute per address and property; stay and booking engine 20 a minute per thread; API 60 a minute per connection.

The browser keeps its thread id (the chat API finds its thread on the server, see [Threads](#threads)): the lobby and the booking engine in local storage, the stay with the token, staff per user. `GET` returns `{ thread, messages }` so the Sheet shows the history when it opens. A lobby id that belongs to another property, place or a closed thread gets 409, and the browser starts a new id.

## Concierge lobby and stay

- An **Ask us** button on the lobby hub and the stay screen opens the chat in a Sheet. It shows only while the Concierge scope is on (`aiChat` prop).
- Lobby: questions and quotes. No stay is known, so no stay tools.
- Stay: the same, plus `ReadMyStay` and `MakeGuestRequest`. The thread is tied to the stay's reservation unit when it starts. A sent request shows as a Request sent card that links to the stay's requests.

## Quote links

Decided 2026-11-24: the Concierge page sells future dates itself. Details settled on 2026-11-24.

1. `CheckRoomsAndPrices` calls `KioskWalkIn::quotable`: every room type and plan that is free, nightly and bookable online, priced with `BookingQuote`, the same code that books the stay. The price on the card is the price the folio will charge. When no single room fits the party, it returns [room sets](#room-sets) instead.
2. The guest picks one: a room and plan, or a room set and plan. `SendQuoteLink` calls `CreateConciergeQuote`, which checks the arrival is within `BookingWindow::MONTHS_AHEAD`, saves a `concierge_quotes` row and returns its link and id.
3. The guest opens `GET /stay/{property:code}/quote/{quote}`. The parameter is not named `token`, because the `concierge` middleware reads `{token}` as a stay link. The page prices the same room type and plan again with `KioskWalkIn::quotable`. If the price changed, it shows the new price first. The form is the walk-in details form: the returning-guest match, or name, ID and contact.
4. The guest presses Book and continue. `ConfirmConciergeQuote` locks the quote, then books and holds every room of the quote (one reservation, one unit per room, all or none) and saves the details in **one transaction** through `ConfirmConciergeWalkIn` with the quote's rate plan. Nothing is booked before this step.
5. The guest lands on the stay page `/c/{token}` at the Payment step and pays the **whole stay**: the unit's whole bill with its taxes, plus the security deposit. A quote with several rooms lands on the first room's stay page and pays every room there, in one payment (see [Room sets](#room-sets)). A walk-in pays only Collect now. An unpaid hold is released after `BookWalkIn::HOLD_MINUTES` by `ReleaseExpiredKioskHolds`; the rooms of one quote are released together.

The link itself holds nothing. A room is held only from step 4, so the assistant never tells the guest the link keeps a room for them. It says the price and the room are confirmed when they book. Checked on 2026-12-14.

```
concierge_quotes   id, property_id, token (unique), rate_plan_id,
                   arrival_date, departure_date, quoted_total,
                   ai_turn_id (nullable), reservation_id (nullable),
                   expires_at, timestamps
concierge_quote_rooms   id, concierge_quote_id, position (1, 2, ...),
                        room_type_id, adults, line_total
concierge_quote_children   id, concierge_quote_room_id, age (0 to 17)
```

| Rule           | Detail                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                  |
| -------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Life           | A quote lasts 24 hours. An expired link shows a message and a link back to the chat.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                    |
| Price          | `quoted_total` is what the guest was told. The booking always takes the price at step 4.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                |
| Plans          | Bookable-online plans only. A property with none gets no quotes, and the assistant hands over.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                          |
| Party          | Adults and children by age (decided 2026-11-27). The model asks each child's age, and `GuestAges` (a Property Service) counts an age in no age group (12 and up by default) as an adult, as the rate quote does. The ages are saved per room in `concierge_quote_children`, and `ConciergeQuotes::search` passes them to pricing, the quote page and the booking. A party no single room fits gets [room sets](#room-sets) (decided 2026-12-14); before that it was told no room fits and offered other dates or the front desk.                                                                                                                                                                                                                                                                        |
| Walk-in switch | Not needed. The RoomQuotes scope is the hotel's switch for quotes. `BookConciergeWalkIn` skips the walk-in switch for a quote.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                          |
| Hold limit     | Shared with walk-ins: `BookConciergeWalkIn::MAX_OPEN_HOLDS` counts both. A quote with several rooms is one reservation and counts as one hold.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                          |
| Used twice     | Once `reservation_id` is set, the link opens the stay page instead of booking again.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                    |
| Rate plan      | `BookWalkIn::book` and `ConfirmConciergeWalkIn` take an optional rate plan. Without one they keep the cheapest plan, as the kiosk and walk-in do today.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                 |
| Payment        | Whole stay up front (decided 2026-11-24): `SelfCheckInPayment::shortfall` with `wholeStay`, chosen by `ConciergeQuoteStays::isQuoted`. Collect now alone could be 0, and the 10-minute hold would then cancel a booking the guest thinks is made. The quote page and the chat card say the whole stay is paid when booking; the exact amount with taxes and deposit shows on the Payment step.                                                                                                                                                                                                                                                                                                                                                                                                          |
| Wording        | The Payment and Hold expired steps say "confirm your booking" and "Ask us again in the chat" when the stay came from a quote.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                           |
| Changing       | A quote is not a booking, so new dates or a new party get a fresh `CheckRoomsAndPrices`, not a handover. When the chat has an open link, `CheckRoomsAndPrices` (through `ConciergeQuotes::openInChat`) marks its room and plan `current_choice` and lists it first, or names it in `current_choice_unavailable` when it is not free. The assistant shows it as "Your current choice" with a yes to keep it, then the others, and the web chat card shows a **Your choice** badge. `SendQuoteLink` then calls the Concierge Action `ReplaceConciergeQuotes`, which ends the thread's earlier open quotes (not booked, not expired) by setting `expires_at` to now, so the old link shows the expired message. The AI module passes its own turn ids, as a quote knows only its turn. Decided 2026-11-27. |
| Known gap      | A quote booked before its turn is logged (a fraction of a second after the reply) keeps its turn as QuoteSent, not Booked.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                              |

**Link to the AI turn.** A turn is written only after the stream ends, so `CreateConciergeQuote` cannot know it. `SendQuoteLink` returns the quote id. `RecordAiTurn` sets the outcome to QuoteSent and calls the Concierge Action `AttachConciergeQuoteToAiTurn` to fill `ai_turn_id`. On confirm, Concierge fires `ConciergeQuoteBooked`. An AI listener calls `MarkAiTurnBooked`, which sets `ai_turns.reservation_id` and the outcome Booked. Each module writes only its own tables.

**In the chat.** The room options and the quote link are cards drawn from the tool output (`tool-CheckRoomsAndPrices`, `tool-SendQuoteLink` parts), not from the model's text. So the price on screen always comes from the tool. Cards show only once the reply has finished streaming, under its text (decided 2026-12-14). A room set is one card per set: its name, who sleeps where on every card ("Room 1: 2 adults", one line per room), then one row per plan with its total, "in total" under it and a Choose button that sends "{set}, {plan}, please". The quote link card of a set adds the same room lines. The quote page of a set shows the set's name, one line per room and one total; it prices every room again (`ConciergeQuotes::priceNow`) and shows no price when any room is no longer free. New room set lines use commas, not middle dots. A finished reply with no text and no card (rare, but the model can send one) shows "Sorry, I didn't catch that. Could you ask again?"

The Concierge module owns the table, the page and the quote Actions. The AI module only calls `CreateConciergeQuote` and `AttachConciergeQuoteToAiTurn`.

On the **booking engine**, `SendQuoteLink` returns a link to the microsite's checkout with the room, plan and dates filled in. The microsite makes the hold as today, priced with `BookingOffers`.

### Room sets

Planned on 2026-12-14 from management feedback: a WhatsApp chat for 2 adults and a 14-year-old was told "no rooms", because no room took 3 adults. Two rooms would have fit.

| Rule         | Detail                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                            |
| ------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| When         | Only when no single room fits the party. A party one room fits gets the usual list. Concierge and API only; the booking engine chat is still WIP.                                                                                                                                                                                                                                                                                                                                                                                                                                 |
| Guests       | `GuestAges` sorts the party by the property's own age groups. An age in no group counts as an adult. A property with a Teen 12 to 17 group counts a 14-year-old as a child, so one room may fit.                                                                                                                                                                                                                                                                                                                                                                                  |
| Fewest rooms | A greedy fill over the free private room types, biggest first (`max_adults`, then `max_children`), until every guest has a place. Shared dorms take no part. The count it needs, N, is the number of rooms in every set.                                                                                                                                                                                                                                                                                                                                                          |
| Sets         | With N rooms, the cheapest sets that fit: at least 1 adult in each room, children placed with adults, each room within its `max_adults` and `max_children`. One set may use the same room type more than once.                                                                                                                                                                                                                                                                                                                                                                    |
| Plan         | One plan for every room in a set. A set shows only the plans every one of its rooms sells online, and whose Rooms per booking (`min_rooms`, `max_rooms`) allows N.                                                                                                                                                                                                                                                                                                                                                                                                                |
| Free rooms   | Each room type in a set needs as many free units for the whole stay as the set uses (`AvailabilityService::availableForStay`).                                                                                                                                                                                                                                                                                                                                                                                                                                                    |
| Price        | Each room is priced with `BookingQuote::line` for its own guests. The set's total is the sum, worked out on the server. The model never adds prices.                                                                                                                                                                                                                                                                                                                                                                                                                              |
| Limit        | N may not pass the lowest of the hotel's [Max rooms in one chat quote](01-overview.md#settings), the plan's Max rooms and the free rooms. Above it, no sets are returned and the note says to hand over for a group booking. A setting of 1 keeps one room only.                                                                                                                                                                                                                                                                                                                  |
| List size    | At most 3 sets and 6 numbered lines. With more plans, the 2 cheapest plans of each set.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                           |
| Age note     | `age_note` is set only when a child's age made them count as an adult. It names the age from which guests count as adults: one past the oldest age group, and says whose age it is ("Guests aged 12 and above count as adults, so your child counts as an adult", or "your children count as adults" for more than one), never a number in the instructions. A property with no age groups gets "Guests of every age count as adults, so your child counts as an adult." The model repeats the note as written and adds nothing. An age in a gap between two groups gets no note. |
| Payment      | One payment for every room. The first room's stay page asks for the sum of each room's whole bill and deposit. `RecordStayPayment` posts one Advance on each unit folio for that room's part, with the key `online:{order}:{unit}`.                                                                                                                                                                                                                                                                                                                                               |

The tool returns, next to `rooms` (empty):

```
room_sets: [{ name, room_type_ids,
              rooms: [{ room_type_id, room, adults, child_ages }],
              plans: [{ rate_plan_id, plan, total, currency, current_choice }] }]
age_note:  "Guests aged 12 and above count as adults, so your child counts as an adult." | null
```

`age_note` comes with every result, not only room sets. When the chat's open link is a room set, its set and plan is marked `current_choice`.

`SendQuoteLink` takes the set's `room_type_ids`, the same party and one `rate_plan_id`, never who sleeps where. It works the set out again with `ConciergeRoomSets` and books the set with those room types and that plan, so the split of guests and the price always come from the server. `CreateConciergeQuote` checks the rooms again (each room free on the plan, enough free units of each type, the hotel limit and Rooms per booking) and saves one `concierge_quote_rooms` row per room. Its `room` is the set's name, and `rooms` lists who sleeps where.

The reply groups the plans under each set and numbers them through the whole list, so a number picks one line. Set names get no number, so no number repeats (decided 2026-12-14, after an eval reply numbered both). It says the totals are for all the rooms for the whole stay, and shows who sleeps where on the first set only. Example, 3 adults for 3 nights:

```
2× Intermediate Twin Suite
1. Basic Rate: RM 3,300 in total
2. With Breakfast: RM 3,780 in total

Intermediate Twin Suite + Executive Corner Suite
3. Basic Rate: RM 3,450 in total
```

## Booking engine

Work in progress, behind the Booking website chat switch. See [Experimental places](01-overview.md#experimental-places).

A chat bubble on the booking website. The microsite calls the booking API route with its booking client token and passes the stream through (see [To verify](01-overview.md#to-verify)). Tools: facts, prices and quote links only. It never reads a booking.

## Staff

Work in progress, behind the Staff helper switch. See [Experimental places](01-overview.md#experimental-places).

An **Ask Estatell** button in the navbar opens the chat in a Sheet on any staff page. Read only: the answers link to the page where staff act. Tools: `DailyNumbers`, `HowTo` and `HandOver` (which here tells support, not the front desk).

## Chat API for n8n

For WhatsApp or any other channel run by n8n. Estatell sets it up for the hotel, with the hotel's consent, so the hotel has no switch and no connection page. Decided 2026-11-25.

### Admin

| Part           | What                                                                                                                                                                                                                                                                                                                                                                                                                                               |
| -------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Switch         | The **Chat API (n8n)** row under the AI assistant on Admin › Properties › {property} › Features. It is the `Api` scope, an [admin-only scope](01-overview.md#scopes): allowed means on. While on, the row says "{n} active connections · Manage in Chat API".                                                                                                                                                                                      |
| Tab            | **Chat API** on the admin property page (`/admin/properties/{code}/chat-api`), after Commissions. Shown, like Channels, only while the AI assistant feature and the switch are on (`chatApiOn`). Otherwise the URL returns 404.                                                                                                                                                                                                                    |
| Connections    | A table of name, status (Active or Revoked), last used, and **Revoke**. The header always shows; with no connections, the empty state is a full-width row. **Add connection** sits in the panel heading. It asks for a name ("n8n – WhatsApp"). The token is shown once in a Connection created dialog with Copy. Revoke asks first: "n8n can no longer send messages with this token. Past chats stay in Chat handovers."                         |
| Key notice     | An `Alert` "The hotel's OpenAI key" with the key status badge. When there is no key or it is Failing, a warning `Alert` says n8n messages get the handover message until the hotel fixes the key.                                                                                                                                                                                                                                                  |
| How to call it | An example n8n workflow (three cards: WhatsApp trigger, HTTP request to Estatell, WhatsApp send, built from `Card` and `Badge` in a rounded, bordered `bg-muted` panel, joined by arrows that touch each card, stacked on small screens), then the request with Copy, the fields, the reply with Copy, and the errors. The token shows as `<token>`, and the URL comes from the app URL. The idempotency key is left out to keep the setup simple. |

- `ai_connections`: id, property_id, name, last_used_at, revoked_at, timestamps, like `pos_api_clients`. It owns its tokens (ability `ai:chat`, Sanctum, like [API tokens](../28-api-access/01-api-tokens.md)) with `HasApiTokens`.
- `CreateAiConnection` returns the plain token once. `RevokeAiConnection` sets `revoked_at` and deletes its tokens; the row stays. Both are logged (`api-access.token-created`, `api-access.token-revoked`), without the token. `AuthenticateApiToken` sets the `ai_connection` attribute, and `api_idempotency_keys` has an `ai_connection_id` owner.
- Turning the switch off refuses every token at once. Connections are kept, so turning it on again restores them.
- The hotel's OpenAI key is still needed. The hotel's status rail shows a read-only chat API line (see [Settings](01-overview.md#settings)).

### Request

```
POST /api/ai/v1/messages
Authorization: Bearer <token>
Content-Type: application/json
Idempotency-Key: <n8n execution id>   (optional)

{ "channel": "whatsapp", "thread": "60123456789@c.us", "message": "Room for 2 on 12 Dec?", "guest_name": "Aisha" }

200 { "thread_id": "...", "reply": "...", "escalated": false }
```

| Field        | Rule                                                                                      |
| ------------ | ----------------------------------------------------------------------------------------- |
| `channel`    | Required. `AiChannel`: `whatsapp`, `instagram`, `messenger`, `telegram` or `other`        |
| `thread`     | Required. The channel's own chat id, such as the WhatsApp chat id. At most 255 characters |
| `message`    | Required. The guest's text, at most 2,000 characters                                      |
| `guest_name` | Optional. At most 100 characters. Shown to staff in the Chat handovers inbox              |

- Middleware: `api.token:ai:chat`, `throttle:api-token` and the API throttle (60 a minute per connection), then `api.idempotent`.
- The reply is plain JSON, not a stream. n8n sends `reply` back on the channel. `escalated` is true when this turn handed over to staff.
- A phone number never proves who the guest is, so the API place has no stay tools.
- `Idempotency-Key` is optional and documented here only. When sent, it works like the [kiosk writes](../28-api-access/03-kiosk-check-in-endpoints.md#idempotency-for-every-kiosk-write): a retry gets the same reply and makes no second turn. Without it, an n8n retry can make a second turn.

| Status | `error.code`     | When                                                                            |
| ------ | ---------------- | ------------------------------------------------------------------------------- |
| 401    | `unauthorized`   | Token missing, wrong or revoked                                                 |
| 404    | `ai_unavailable` | The AI assistant feature or the Chat API switch is off, or the hotel has no key |
| 422    | `invalid_fields` | A field is missing or too long                                                  |
| 429    | `rate_limited`   | Over the throttle. Wait and retry                                               |

| 503 | `ai_failed` | OpenAI did not answer (an outage). The turn is logged as Failed and reported |

A reached cap or a Failing key answers 200 with the handover message and no model call, like every other place. A key OpenAI refuses becomes Failing and also answers 200 with the handover message.

- The instructions for the API place ask for plain text, with no Markdown, because WhatsApp does not render it. There are no cards, so `SendQuoteLink` tells the model to write the quote link's url in its reply. Decided 2026-11-25.
- Every reply passes the [reply check](#reply-check) before it is sent.

### Reply check

A WhatsApp message cannot be taken back, so `AnswerApiMessage` checks each chat API reply before it returns it. Decided 2026-11-27, after a reply showed the model's own notes ("What year? … Need state dates in reply year …").

1. `AiReplyCheck` (a Service) sends the reply alone to `GuestReplyCheck`, a small agent with structured output (`guest_only`, `reply`), on the hotel's key. It sees no chat and has no tools.
2. Only for the guest: the reply is sent as it is.
3. Notes in it: the agent gives the message to the guest alone. That text must keep every link of the reply and pass a second check. Then it is sent, and `ReplaceAiReplyText` (an Action) writes it over the reply's text in the SDK conversation, so the model and the inbox see what the guest saw. Tool calls stay.
4. Not clean after that, or the check fails to run: the guest gets the handover message, the stored reply becomes that message, and `EscalateAiThread` hands the thread over with a fixed summary. The turn is logged as Escalated.

| Item  | Detail                                                                                                                                 |
| ----- | -------------------------------------------------------------------------------------------------------------------------------------- |
| Cost  | One luna call per reply (two when cleaned), under US$ 0.0001. Its tokens are added to the turn, so they count toward the monthly cap   |
| Time  | About one second more per reply                                                                                                        |
| Scope | Chat API only. The Concierge chat streams word by word, so a check could only run after the guest saw the text; it relies on the rules |

### Threads

n8n stores nothing. It sends the same `thread` each time, and Estatell finds the chat.

- `external_ref_hash` is an HMAC of the property, `channel` and `thread`, like `guest_ip_hash`. The raw `thread` is never stored. The connection is not part of the hash, so a new token keeps the same chat.
- **Phone number.** When `channel` is `whatsapp` and `thread` is a phone number (8 to 15 digits, with an optional `+`, and an optional `@c.us` or `@s.whatsapp.net` suffix), `FindOrStartApiThread` keeps it as `guest_phone`, encrypted, in the form `+60123456789`. n8n already sends the number in `thread` (for example `"60123456789"`), so the API does not change. Any other `thread`, or another channel, stores no phone. A later message keeps the phone. `guest_phone` is deleted 90 days after the last message, with `guest_name`. Threads from before 2026-12-03 have no number. Decided 2026-12-03, replacing "the chat id or phone number is never stored".
- `FindOrStartApiThread` (an Action) holds a short lock on the hash, so two quick messages cannot open two threads. It picks the property's API thread with that hash that is either Handed over, or Open with `last_message_at` within the last 24 hours. Otherwise it closes an older Open thread and starts a new one, with `ai_connection_id`, `channel` and the guest name.
- **24 hours.** A chat API thread ends 24 hours after the guest's last message, as WhatsApp's reply window does. The next message starts a new thread. `CloseQuietAiThreads` also closes Open API threads after 24 quiet hours. Decided 2026-11-25.
- **Handed over.** The thread waits for staff and is not closed after 24 hours. A message within 24 hours continues it. A message after 24 hours starts a new thread, and the old one stays in the staff queue. Once resolved, it is Open and the 24-hour rule applies.
- **Closed by staff.** After **Close chat** in the [Chat handovers inbox](#chat-handovers-inbox), the next message with the same `thread` starts a new thread with no history, at once. Use it when an n8n flow loops a chat.
- The API never answers 409 for a closed thread. It starts a new one.

## Handover

| What happens   | Where                                                                                    |
| -------------- | ---------------------------------------------------------------------------------------- |
| The guest sees | The handover message from Settings, and the front desk contact                           |
| Staff get      | The `AiThreadEscalated` notification, with the place, guest name if known, and a summary |
| Webhook        | `ai.escalated`, with the thread id, place, reservation id if any and the summary         |
| The thread     | Status Escalated. The assistant still answers                                            |

The summary is written by the model in one or two sentences, as the `summary` argument of the `HandOver` call, so it costs no extra model call. When it is empty, the `reason` is used. It is cut at 500 characters. The webhook and the notification never carry the full chat. With the inbox, the summary is also saved as `ai_threads.handover_summary`, so the list can show it (see [Chat handovers inbox](#chat-handovers-inbox)).

The notification goes to the active staff with `front-desk.view`. It opens the chat in the Chat handovers inbox (`?thread={id}`). Only the first handover of a thread sends: a second `HandOver` call, or one on a Closed thread, sends nothing. After staff resolve a handover, a new handover in the same thread sends again.

## Chat handovers inbox

Built on 2026-11-24. Staff read what the assistant and the guest said, contact the guest their own way (phone, WhatsApp, the desk), and mark the handover resolved. Staff do not reply inside the guest's chat.

| Part    | What it is                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                              |
| ------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Nav     | **Chat handovers** in the Front desk nav, in the Guest Services group after Requests. Shown when the AI assistant feature is on and the user has `front-desk.view`. Named "AI chats" until 2026-11-26.                                                                                                                                                                                                                                                                                                                                                                                                  |
| Navbar  | Built 2026-12-03. A bot icon button in the top navbar, before the bell, with the Handed over count as a badge (up to "99+", hidden at 0) and the tooltip "Chat handovers (3 waiting)". It opens the Handed over tab. Shown on property pages by the `showChatHandovers` shared prop: the same rule as the nav item. Like the bell, it checks `ai-chats.count` every 60 seconds while the tab is visible.                                                                                                                                                                                                |
| Tabs    | **Handed over** (the default: status Escalated, oldest handover first), **All** (every thread, last message first) and **Contacts** (see [Chat contacts](06-contacts.md#contacts-tab)). The Handed over tab shows its count.                                                                                                                                                                                                                                                                                                                                                                            |
| Columns | Set in the Layout Sheet (below). Default order: Last message (time ago), Thread ID (first 8 characters, with a copy button for the whole id), Guest (the stay's primary guest, the chat API guest name, "Guest" on the chat API or "Lobby guest"), WhatsApp (`guest_phone`, "–" when none), Place (a chat API thread shows "API · {channel}"), Room (the stay's last room), Summary (the handover summary, else the guest's last message, one line), Status (`AiThreadStatus` tone), Turns (hidden by default), Handed over (time since `escalated_at`). Guest and Room were one cell until 2026-12-03. |
| Layout  | Built 2026-12-03. A **Layout** button in the page header opens `ReportLayoutSheet`, as on the [guest list](../11-guests/01-guest-profiles.md#guest-list-layout): `ReportKey::AiChats` (slug `ai-chats`), one layout per property for both tabs, shared by every user, no exports and no Preview PDF (`printable={false}`). Hide, show, reorder and align. It shows for staff with `settings.manage` and `reports.view`. Guest is locked on. The key's feature is the AI assistant, so its layout routes answer 404 while it is off.                                                                     |
| Filters | Place, and a date range on the last message. 25 rows a page.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                            |
| Chat    | A row opens a Sheet (`?thread={id}` in the URL): the summary, the stay link to the reservation, and the full chat, read only, with AI Elements Conversation and Message. A **Resolve** button shows on a handed-over thread, and **Close chat** on any thread that is not Closed, for staff with `ai-chats.close`.                                                                                                                                                                                                                                                                                      |
| Resolve | `ResolveAiThread` moves Escalated back to Open and sets `resolved_at` and `resolved_by_user_id`. It logs `ai-assistant.thread-resolved` on the property, with the thread id (the activity log has no UUID subjects). A thread that is not Escalated returns false and the page shows an error toast.                                                                                                                                                                                                                                                                                                    |
| Close   | `CloseAiThread` moves Open or Escalated to Closed, after a confirm. Closing a handed-over thread also sets `resolved_at` and `resolved_by_user_id`. It logs `ai-assistant.thread-closed` on the property, with the thread id. Needs `ai-chats.close` (route middleware). A Closed thread returns false and the page shows an error toast. No notification or webhook is sent.                                                                                                                                                                                                                           |
| Purged  | A thread older than 90 days has no text: the Sheet says "The messages were deleted after 90 days." The row stays, with its place, status and turns.                                                                                                                                                                                                                                                                                                                                                                                                                                                     |

Resolve goes back to Open, not to Closed, so the guest keeps the same chat and its history, and a new handover alerts staff again. **Close chat** is for a chat that went wrong, such as an n8n flow that looped: the guest's next message starts a new thread with no history, and the closed thread stays in the All tab. Decided 2026-11-27. The daily job still closes a thread after 7 days with no message (24 hours for the chat API).

The inbox lists guest places only (Concierge lobby and stay, booking website, chat API). A Staff thread is one staff member's own helper chat, so it never shows here. The list is read by `AiThreadList` and the chat by `AiThreads::uiMessages()` (Services), the same read the guest chat uses. The page gets a query-count test with lazy loading prevented. Another property's thread returns 404.
