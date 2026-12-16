# Default v2

> **Draft**, approved by the user on 2026-12-16. Guests get v1 until an admin [publishes v2](#going-live). The build items are in [checklist.md](../checklist.md#35-ai-assistant). How rules, blocks and lines work is in [AI templates](07-ai-templates.md).

## Purpose

Default v1 is the old fixed text, one ALWAYS rule per line. Default v2 turns what the guest asks for into WHEN flows, so an admin can see and edit them. It has 17 rules: 10 ALWAYS and 7 WHEN.

## ALWAYS rules

These keep their `key`, words and order from v1.

| Rules                                                                                                              | Locked |
| ------------------------------------------------------------------------------------------------------------------ | ------ |
| Only this property, Facts and tools only, Never invent, Never promise, No Wi-Fi password, Only the guest's message | Yes    |
| Short and friendly, Numbered room list, Room sets, Why the stay is worth it                                        | No     |

The room list rules stay ALWAYS, because flows 1 and 3 both list rooms. Inside a flow they would be written twice.

## WHEN flows

| #   | When the guest…                                                | From v1                                         |
| --- | -------------------------------------------------------------- | ----------------------------------------------- |
| 1   | asks for a room to stay in, its price or free dates            | New. Replaces the Children rule                 |
| 2   | chooses a room and plan that has no link yet                   | New                                             |
| 3   | changes the dates, the party or the room of a link you sent    | "A quote link is not a booking", same `key`     |
| 4   | asks to cancel, change or refund a stay that is already booked | New                                             |
| 5   | asks about their own booking or bill                           | New. Stay page only                             |
| 6   | asks for cleaning, towels or a repair, or makes a complaint    | New. Stay page only                             |
| 7   | asks a broad question, such as what to know before booking     | "Broad questions", same `key` and the same step |

```
1  NEED the tool's details + the age of each child, if children are coming
   └▶ TOOL CheckRoomsAndPrices
      ├ Found ▶ Offer what it returns and ask which one they want
      └ None  ▶ Follow its note: suggest other dates, or hand over

2  NEED the tool's details + the room and plan
   └▶ TOOL SendQuoteLink ▶ Say the link is ready, with its room, plan and dates,
                            and that nothing is booked until they book on it

3  Treat it as a new search, because a quote link is not a booking
   └▶ TOOL CheckRoomsAndPrices
      ├ Found ▶ Ask them to confirm before you send a new link
      └ None  ▶ Say so and suggest other dates

4  TOOL HandOver ▶ Send only the handover message, worded as a local front desk would say it

5  TOOL ReadMyStay
   ├ Found ▶ Answer only from what it returns
   └ None  ▶ TOOL HandOver

6  Repeat the request in one short sentence and ask for a yes
   └▶ IF they say yes
      └ Yes ▶ TOOL MakeGuestRequest
         ├ Found ▶ Say it was sent
         └ None  ▶ Tell them what its note says

7  Sum up the key facts (times, deposit, house rules) instead of handing over
```

`2026_12_16_080000_draft_default_ai_template_v2` holds the exact wording, and `DefaultAiTemplateTest` the line each flow gives. An admin may change the draft before publishing it.

Live runs on 2026-12-16: all 75 cases passed on the draft (US$ 0.06). The link reply once left out the room, so flow 2 now names the room, plan and dates. The cases were played again with that wording, and the doubtful ones 8 times each on v1 and v2: v2 did as well as v1. "A family of five" and "WhatsApp chat replayed" fail now and then on both.

## Decisions

| Decision                                                         | Why                                                                                                                                           |
| ---------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------- |
| The Children rule goes                                           | Flow 1 asks the ages, and the `CheckRoomsAndPrices` description says so too. If a Children case fails, the rule comes back as ALWAYS          |
| Flow 4 repeats the locked "Never promise" rule                   | It names the `HandOver` call and holds the Malay wording hint. If other handovers read badly, the hint moves to the Handover part in code     |
| No Place block, and no IF for a place                            | No flow needs its own wording by place. Flows 5 and 6 are left out where the chat lacks the tool ([decision 8](07-ai-templates.md#decisions)) |
| An admin publishes v2, not a migration                           | All the test cases must be run on the draft first                                                                                             |
| The fixed text is removed in the same PR (done 2026-12-16)       | It was used only when Default had no published version, and the v1 migration publishes one                                                    |
| A fix to a locked rule is made in each template by hand, for now | Revisit when there are several templates                                                                                                      |

## Text changes in code

They come before the draft, so the test cases run on the final text. They also reach properties still on v1.

| Where                                       | Today                                                      | Becomes                                                                              |
| ------------------------------------------- | ---------------------------------------------------------- | ------------------------------------------------------------------------------------ |
| `HandOver`, a chat already handed over      | The front desk "has this question too and will reply soon" | The front desk "has this question too", and never how soon they will reply           |
| `AssistantInstructions::place()`, stay page | "You cannot see or change their booking yet; …"            | "Use your tools for questions about their booking. If no tool covers it, hand over." |

## Going live

1. A data migration saves v2 as a draft of Default. It does nothing when Default already has a draft or a version after v1.
2. An admin runs all the [test cases](08-ai-templates-admin.md#test-cases) on the draft and fixes what fails.
3. The admin publishes v2. The locked rules do not change, so no property changes yet.
4. Each property takes v2 through Compare, then publishes: 5 new rules, 2 changed and 1 removed.
