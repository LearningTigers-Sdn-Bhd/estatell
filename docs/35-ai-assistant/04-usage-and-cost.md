# Usage and cost

## Purpose

Know what the assistant does and what it costs, per property. Each hotel pays OpenAI on its own [API key](01-overview.md#api-key), so the same rows show the hotel what it spends, and feed the monthly cap and the analysis of how guests use it.

## Data model

Plain columns, no jsonb.

```
ai_threads       id (UUID), property_id, place (AiPlace), status (AiThreadStatus),
                 agent_conversation_id (unique, the SDK conversation),
                 reservation_unit_id (nullable), user_id (nullable, staff),
                 ai_connection_id (nullable), external_ref_hash (nullable),
                 channel (AiChannel, nullable), guest_name (nullable),
                 guest_phone (encrypted, nullable), ai_contact_id (nullable),
                 language (nullable), escalated_at (nullable),
                 handover_summary (text, nullable), resolved_at (nullable),
                 resolved_by_user_id (nullable),
                 last_message_at, timestamps

ai_turns         id, property_id, ai_thread_id, place (AiPlace), language (nullable),
                 model, input_tokens, output_tokens, cached_input_tokens,
                 cost_micros, outcome (AiOutcome), duration_ms,
                 reservation_id (nullable), created_at

ai_turn_tools    id, ai_turn_id, tool (AiTool), succeeded (bool)

ai_contacts      id, property_id, channel (AiChannel), external_ref_hash,
                 name (nullable), phone (encrypted, nullable),
                 guest_id (nullable), first_seen_at, last_seen_at, timestamps
                 unique (property_id, external_ref_hash)
```

- `AiThreadStatus`: Open, Escalated, Closed, with `label()`, `tone()` and `canTransitionTo()`. Open goes to Escalated or Closed. Escalated goes to Closed, or back to Open when staff resolve it in the [Chat handovers inbox](03-places-and-routes.md#chat-handovers-inbox). Closed stays closed. An Open thread with no message for 7 days is Closed by a daily job (`CloseQuietAiThreads`, 03:25). A chat API thread closes after 24 hours with no guest message, both when the next message arrives and in the same job (see [Chat API threads](03-places-and-routes.md#threads)). A handed-over thread waits for staff: it closes 7 quiet days after they resolve it (24 hours for the chat API).
- `handover_summary`, `resolved_at` and `resolved_by_user_id` come with the Chat handovers inbox. A new handover replaces the summary and clears `resolved_at` and `resolved_by_user_id`.
- `AiOutcome`: Answered, QuoteSent, Booked, Escalated, Refused, Failed, CapReached, with `label()` and `tone()`.
- `language` is the browser's language (ISO 639-1, for example `ms`, `en`, `zh`): the chat sends it with each message, and `OpenAiThread` keeps the first one it gets. Decided 2026-11-24: the browser language, not a model report, because it costs nothing and adds no tool call. It is the device's language, which is usually but not always the language the guest writes in. Each turn copies it from the thread.
- `ai_connection_id`, `external_ref_hash`, `channel` and `guest_name` come with the chat API for n8n, with an index on `(property_id, external_ref_hash)`. `external_ref_hash` is an HMAC, never the chat id. The guest questions item creates the other columns.
- `cost_micros` is the provider's price in millionths of a US dollar, from the tokens and the model's price in `config/ai-pricing.php`. OpenAI bills in dollars, so the log does too. It is an estimate of the hotel's OpenAI bill; the bill itself is the exact amount.
- `reservation_id` is filled when a [quote](03-places-and-routes.md#quote-links) from that turn becomes a booking. The outcome then moves to Booked.
- The turn row is written by `RecordAiTurn` (an Action), called from the stream's `then()` in `ReplyInAiThread` once the reply ends. The outcome is Failed when a tool failed, Escalated when `HandOver` ran, QuoteSent when `SendQuoteLink` ran, otherwise Answered. A stream that fails (the provider is down, or the account has no credit) is logged from the stream's `catch()` as Failed with no tokens, and the error is reported to the Laravel log. The guest sees "We could not send that." When OpenAI refused the hotel's key, the key status also becomes Failing (see [API key](01-overview.md#api-key)).
- `guest_phone` (encrypted) came on 2026-12-03: see [Threads](03-places-and-routes.md#threads). `ai_contact_id` and `ai_contacts` came the same day: see [Chat contacts](06-contacts.md).
- Message text lives in the SDK's conversation tables and is deleted after 90 days. The same purge sets `ai_threads.handover_summary`, `guest_name` and `guest_phone` to null, and `ai_contacts.name` and `phone` for a contact with no message in 90 days. `ai_turns` and `ai_turn_tools` keep no text, so they stay.

## Monthly cap

- The hotel sets `property_settings.ai_monthly_cap_micros` on Settings › AI assistant › General (see [API key](01-overview.md#api-key)), as it pays the bill. Staff type US dollars (`20.00`), and `AiMonthlyCap` converts to micros. Empty means no cap. Decided 2026-11-24: the cap moves from the admin property page to the hotel.
- Before each turn, `AiMonthlyUsage` sums `cost_micros` for the property's calendar month (property time zone). At or over the cap, the turn makes no model call: the guest gets the handover message, and the turn is logged as CapReached with zero tokens.
- At 80% of the cap, staff with `settings.manage` get one `AiCapNearlyReached` notification for that month (mail and in-app; each can be turned off). `RecordAiTurn` calls `WarnAiCapNearlyReached` after a turn that cost something. It claims the month by setting `property_settings.ai_cap_warned_at` in one update, so two turns ending together send it once. The notice opens the Usage tab.

## Add-on bill

The AI assistant is billed as a flat add-on, not by usage, because the hotel pays OpenAI itself. How much to charge is a sales decision and not in this plan.

## Usage tab

Settings › AI assistant › Usage (`settings/ai-assistant/usage?month=Y-m`) is the hotel's spend page, for one calendar month in the property's time zone (a month picker, this month by default). Read by `AiUsageReport` (a Service) and sent as `AiUsageData`. The heading says: "Estimate from tokens. Your OpenAI bill shows the exact amount." The page says "replies" for turns and "chats" for threads.

| Section     | Shows                                                                                                       |
| ----------- | ----------------------------------------------------------------------------------------------------------- |
| Totals      | Spent (estimate, USD), cap used, replies, chats                                                             |
| By place    | Replies and spend per place                                                                                 |
| By language | Chats per language (the browser shows the language name)                                                    |
| Outcomes    | Replies per outcome, every outcome listed                                                                   |
| Tools       | How often each tool ran, and how often it failed                                                            |
| Bookings    | Bookings from a quote sent that month: link, status, booked date and room total (`StayTotal`), with a total |

The tab shows counts only, never message text.

## Purge

`PurgeAiMessageText` runs daily at 03:35. It deletes SDK messages (`agent_conversation_messages`) older than 90 days, and sets `ai_threads.handover_summary` to null where the handover was more than 90 days ago, and `guest_name` and `guest_phone` where the last message was. The usage log stays.

## Questions it answers

| Question                            | From                                         |
| ----------------------------------- | -------------------------------------------- |
| Which place do people use most?     | `ai_turns.place`                             |
| Which languages do guests write in? | `ai_threads.language`                        |
| What does each hotel spend?         | `ai_turns.cost_micros`                       |
| How often must staff step in?       | Outcome Escalated, `ai_threads.escalated_at` |
| How many chats become bookings?     | Outcome Booked, `reservation_id`             |
| Which tools fail?                   | `ai_turn_tools.succeeded`                    |
