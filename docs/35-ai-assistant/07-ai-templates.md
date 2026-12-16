# AI templates

> **Built** on 2026-12-15 and 2026-12-16. Default v2 is a draft until an admin publishes it. The build items are in [checklist.md](../checklist.md#35-ai-assistant). The [prototype](https://claude.ai/artifact/JgLfwVg9eP5iHEXNS2iSmL) is a sketch: this file wins where they differ.

## Purpose

The assistant's rules were fixed text in code, so every change needed a developer. AI templates hold them in the database, where an Estatell admin edits them as a flow chart. Each property gets its own copy. Hotel staff see nothing new.

This file covers the rules, the data and how the text is built. The screens, messages and test cases are in [AI templates admin](08-ai-templates-admin.md).

## What the flow can and cannot do

**The assistant reads the flow; it does not run it.** Each rule becomes one line of the prompt. The model usually follows it, but nothing forces it to. So the flow holds wording and order, never protection.

| Part                                                                                     | Where        |
| ---------------------------------------------------------------------------------------- | ------------ |
| What to say, when to ask, when to hand over                                              | The template |
| The opening line, the place, the facts, the language, the handover message, today        | Stay in code |
| Prices, free rooms, the tools a place gets, permissions, the reply check, what is a fact | Stay in code |
| What a tool needs and does (its `description()`, `schema()` and `guestNeeds()`)          | Stay in code |

## Decisions

Approved by the user on 2026-12-15.

| #   | Decision                                                                                                                                                                                                                      |
| --- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | Estatell admins only. Hotels cannot see or edit their rules; they ask Estatell.                                                                                                                                               |
| 2   | The editor is a canvas built with `@xyflow/react` (MIT), on admin pages only.                                                                                                                                                 |
| 3   | A property copies the template's editable rules. Locked rules stay **From template**: the property uses them as they are.                                                                                                     |
| 4   | The lock is on a **whole rule**, not on one block, so a property's block can never hang from a template block that is gone.                                                                                                   |
| 5   | **Default v1** is today's text word for word. The flow blocks come in **Default v2**, which is published only after the live eval passes.                                                                                     |
| 6   | No Chat channel block (changed 2026-12-16). The rules differ by place, never by channel. See [Places and channels](#places-and-channels).                                                                                     |
| 7   | What a tool needs from the guest is in code (`AiTool::guestNeeds()`) and read only. An admin can only ask for more. See [Need block](#need-block).                                                                            |
| 8   | A rule that uses a tool the chat does not have is left out of that chat.                                                                                                                                                      |
| 9   | Failing test cases warn on publish. They never block it. A broken flow does block it.                                                                                                                                         |
| 10  | Versions are table rows, not jsonb.                                                                                                                                                                                           |
| 11  | Test runs and the test chat use Estatell's `AI_EVAL_OPENAI_KEY` from the server's environment (changed 2026-12-16, was a key in Platform settings). Guest chats still use only the hotel's own [key](01-overview.md#api-key). |
| 12  | ALWAYS and WHEN are the canvas's two **triggers**, one of each, always there. Each arrow from a trigger is one rule. See [Triggers](#triggers).                                                                               |

## Terms

| Term          | Means                                                                                                                   |
| ------------- | ----------------------------------------------------------------------------------------------------------------------- |
| Template      | A named set of rules, such as Default or Resort                                                                         |
| Rule          | One arrow from a trigger and the blocks after it. One line in the prompt                                                |
| Trigger       | ALWAYS or WHEN. Fixed on the canvas; it starts rules and is not a block                                                 |
| Question      | What the guest wants, of a WHEN rule, such as "asks about a wedding"                                                    |
| Block         | One box after a trigger                                                                                                 |
| From template | A rule the property uses as it is from its template. Only the template can change it. Renamed from Linked on 2026-12-16 |
| Property copy | The property's copy of a template rule. The property may change it. Renamed from Copied on 2026-12-16                   |
| Property only | A rule added for one property. No template has it. Renamed from Own on 2026-12-16                                       |
| Draft         | Edits not published yet. Guests never get them                                                                          |

## Triggers

Approved by the user on 2026-12-15. They replace the ALWAYS and WHEN blocks.

```
┌──────────┐        ╭──▶ [Step 🔒] Answer only about…
│  ALWAYS  ●────────┼──▶ [Step] For a broad question…
└──────────┘        ╰──▶ …
┌──────────┐        ╭─▶ [asks about a wedding] ─▶ [IF] within 30 days ─Yes─▶ [Step] Hand over
│   WHEN   ●────────┤                                  └─Else─▶ [Step] Share the events page
└──────────┘        ╰─▶ [asks about parking] ───▶ [TOOL] …
```

| Trigger | Arrows                     | Adds to the line                       |
| ------- | -------------------------- | -------------------------------------- |
| ALWAYS  | One per rule               | Nothing. The line is the rule's blocks |
| WHEN    | One per rule, its question | "When the guest {question}: …"         |

- Every template and property canvas has one ALWAYS and one WHEN. They cannot be added, moved or deleted, so there is nothing to check.
- A trigger is not stored as a block. It is drawn from the rules: each rule stores its `trigger` and, for WHEN, its `question`.
- A trigger has one exit, shared by all its rules. Each WHEN rule shows its question in a block of its own, before its first block (changed 2026-12-16, was on the arrow). It is drawn from the rule, never stored. An ALWAYS rule has none, because its first block shows the name. A locked rule shows a lock on its blocks.
- **Rule order** is the order in the trigger's panel: the ALWAYS rules first, then the WHEN rules. The prompt follows it. A new rule goes last under its trigger. An admin cannot change the order, because each rule stands on its own.
- A rule is still the unit of the lock, of Compare and of a property's copy, as in decision 4.

## Blocks

| Block | Exits               | Job                                                        | Adds to the line                                                                           |
| ----- | ------------------- | ---------------------------------------------------------- | ------------------------------------------------------------------------------------------ |
| NEED  | All known           | Details the assistant must have before it goes on          | "first make sure you know …, and ask for the missing ones" (see [Need block](#need-block)) |
| IF    | Yes, Else           | A choice. Else may stay empty                              | "if {wording}, …; otherwise, …"                                                            |
| TOOL  | Found, None, or one | Calls a tool. `HandOver` and `SendQuoteLink` have one exit | "call {tool}; when it finds something, …" (see [Tool block](#tool-block))                  |
| Step  | One, may stay empty | What the assistant should do. It was THEN                  | Its wording                                                                                |
| Merge | One                 | Joins several arrows into one                              | Nothing                                                                                    |

- A block takes one arrow in. A second arrow adds a Merge in front of it, or joins the one there.
- Arrows stay inside one rule. An arrow to a block of another rule, or to a trigger, is refused.
- A rule's first block takes the arrow from its trigger. Any block can be first, a TOOL too.
- **NEED** directly before a TOOL shows the details that tool needs from the guest. The admin cannot remove them. See [Need block](#need-block).
- The wording is plain text, at most 1,000 characters (today's longest rule is about 400).

## Places and channels

Approved by the user on 2026-12-16. It replaces the Chat channel block.

The AI's text differs only by **place** (`AiPlace`: the "Where you are" part and the tools). It never differs by **chat channel** (web chat, WhatsApp, Instagram and the other `AiChannel` cases): a channel is only labels in the inbox and contact data. So the flow has no Chat channel block, and every rule gives one line for every chat.

| A difference by place | Goes to                                                                               |
| --------------------- | ------------------------------------------------------------------------------------- |
| Formatting            | Code, as today                                                                        |
| A tool it lacks       | Left out of that chat on its own ([decision 8](#decisions))                           |
| Different wording     | An IF in the rule, such as "if the guest is on the stay page"                         |
| Many such IFs         | A Place block with 3 exits. Not needed: Default v2 has no IF for a place (2026-12-16) |

## Tool block

Approved by the user on 2026-12-15.

| Part           | Rule                                                                                                                                                                                                        |
| -------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Exits          | `AiTool::exits()`. `HandOver` and `SendQuoteLink` have one exit, `next`, because they never find nothing. The other tools have `found` and `none`. Either may stay empty.                                   |
| Which tools    | Only guest tools: the tools of every place except Staff, read from `AiPlace::tools()`. `DailyNumbers` and `HowTo` are not offered, because templates are for guest chats.                                   |
| Names          | The canvas and the panel show `label()`, with the code name in small text. The line uses the **code name**, such as `CheckRoomsAndPrices`, because that is the name the model sees.                         |
| Help text      | `AiTool::summary()`: one plain line on what the tool does, for admins. The tool's `description()` is written for the model, so it is not shown. The places that have the tool come from `AiPlace::tools()`. |
| Changing tools | Arrows that fit the new tool's exits stay. `found` becomes `next`, and `next` becomes `found`. Any other arrow is removed, and a toast says so. Nothing is removed without a message.                       |
| Left out       | A rule is left out of a chat when any tool it calls is not in that chat ([decision 8](#decisions)). The chat's tools come from `AiChatTools`, the same list the agent gets, so the two cannot disagree.     |

The line, like an IF:

| Exits filled | Adds to the line                                                                            |
| ------------ | ------------------------------------------------------------------------------------------- |
| Found, None  | "call CheckRoomsAndPrices; when it finds something, {found}; when it finds nothing, {none}" |
| Found only   | "call CheckRoomsAndPrices; when it finds something, {found}"                                |
| None only    | "call CheckRoomsAndPrices; when it finds nothing, {none}"                                   |
| One exit     | "call HandOver, then {next}"                                                                |
| None filled  | "call HandOver"                                                                             |

Steps after a Merge that both Found and None reach come after the whole block, joined with "; then ", as after an IF.

## Need block

Approved by the user on 2026-12-15. It replaces "read from its `schema()`": most required schema fields are not for the guest, such as `rate_plan_id` or the `reason` of a handover.

| Part           | Rule                                                                                                                                                                                                                                                                |
| -------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Tool details   | `AiTool::guestNeeds()`: plain labels of what the guest must give. A test checks that each one matches a required field of the tool's `schema()`, so the two cannot drift.                                                                                           |
| Which tools    | `CheckRoomsAndPrices` and `SendQuoteLink`: "the arrival date", "the departure date" and "the number of adults". The other tools need nothing from the guest. Child ages are optional and stay in the `CheckRoomsAndPrices` description, so the two cannot disagree. |
| Which TOOL     | Only a TOOL directly after the NEED. A Merge, IF or Step in between, or no block after it, means no tool details: the NEED holds only the admin's own.                                                                                                              |
| Stored         | The tool details are never stored. They are read when the line is built, so a tool change or a `guestNeeds()` change reaches every template without a data migration. The admin's own details are rows in `ai_rule_block_needs`.                                    |
| Order          | The tool details first, then the admin's own in the order they were added. They cannot be reordered, like rules.                                                                                                                                                    |
| Repeats        | An admin may add a detail the tool already needs. Nothing checks it; the AI asks once.                                                                                                                                                                              |
| Length         | Each detail uses the 1,000-character wording rule. There is no limit on how many.                                                                                                                                                                                   |
| Nothing to ask | A NEED with no details, neither its own nor the tool's, fails a [publish check](08-ai-templates-admin.md#publish-checks). A draft can still be saved.                                                                                                               |

The line:

| Details | Adds to the line                                                                       |
| ------- | -------------------------------------------------------------------------------------- |
| One     | "first make sure you know {a}, and ask for it if it is missing; then {next}"           |
| Several | "first make sure you know {a}, {b} and {c}, and ask for the missing ones; then {next}" |
| No next | The same without "; then {next}"                                                       |

Example: "When the guest asks about a room for a family: first make sure you know the arrival date, the departure date, the number of adults and whether they bring a pet, and ask for the missing ones; then call CheckRoomsAndPrices; when it finds something, …"

Default v1 has no NEED, so its prompt stays identical and the live eval does not run for this block.

## Data model

```
ai_templates          id, key (unique), name, status (AiTemplateStatus), timestamps

ai_rule_versions      id, ai_template_id (nullable), property_id (nullable),
                      number (null on a draft), based_on_version_id (nullable),
                      published_at (nullable), published_by_user_id (nullable), timestamps
                      CHECK: exactly one of ai_template_id and property_id
                      unique (ai_template_id, number), unique (property_id, number)
                      one draft per template and per property (partial unique indexes)

ai_rules              id, ai_rule_version_id, key (UUID), trigger (AiRuleTrigger),
                      question (text, nullable), position, is_locked (bool)
                      unique (ai_rule_version_id, key)

ai_rule_blocks        id, ai_rule_id, kind (AiRuleBlockKind), name, wording (text, nullable),
                      tool (AiTool, nullable), x, y

ai_rule_block_needs   id, ai_rule_block_id, position, wording

ai_rule_connections   id, ai_rule_id, from_block_id (nullable), exit, to_block_id
                      unique (from_block_id, exit)
                      one start arrow per rule (partial unique index on ai_rule_id
                      where from_block_id is null)

ai_rule_lines         id, property_id, position, text
ai_rule_line_tools    id, ai_rule_line_id, tool (AiTool)
```

- `AiRuleTrigger`: Always, When, with `label()`. `question` is filled only on a When rule; the publish checks refuse an empty one.
- `AiRuleBlockKind`: Step, Need, If, Tool, Merge. ALWAYS, WHEN and THEN are gone.
- A connection with no `from_block_id` is the arrow from the rule's trigger to its first block. Its `exit` is `start`.
- `AiTemplateStatus`: Draft, Available, Retired, with `label()`, `tone()` and `canTransitionTo()`. Only an Available template can be picked. A Retired one keeps working for the properties on it.
- The newest version with a `number` is live. A published version is never edited; the next edit starts a draft as a copy of it.
- `ai_rules.key` stays the same from version to version and from template to property. Compare uses it to match rules.
- `based_on_version_id` is set on a property's version: the template version it last took. It also says which template the property is on.
- A property's version holds only its Property copy and Property only rules, never the From template ones.
- `ai_rule_lines` is the finished text. It is the only table of these that a guest chat reads.
- `ai_rule_connections.exit` is a plain string: start, next, yes, else, found or none. `AiRuleBlockKind::exits()`, and `AiTool::exits()` for a TOOL, say which exits a block has.

## Building the lines

```
Publish ──▶ check the flow ──▶ build each rule ──▶ replace ai_rule_lines ──▶ guest chats
              │ broken                                 │ error
              └─ not published, says what to fix       └─ old lines stay live, property is flagged
```

1. `AiRuleLineBuilder` (a Service) takes the property's live version plus the From template rules of its template: the Always rules, then the When rules, each in `position` order (a tie goes to the template's rule).
    - The From template rules are the locked rules of the template's live version, plus a rule that was locked in any template version since the one the property is based on, is unlocked now, and has no copy on the property. So an unlocked rule is never lost before Compare.
    - A property's rule with the same `key` as a From template rule is skipped, so a rule that becomes locked never shows twice.
2. Each rule is built once, into one row, for every place and channel.
3. The tools the rule calls are saved in `ai_rule_line_tools`.
4. `BuildPropertyAiRules` (an Action) replaces a property's rows in one transaction. It locks the property before it reads the rules, so two builds at once run one after the other. On an error it keeps the old rows.
5. Per turn, `AssistantInstructions` reads the property's lines and drops a line whose tools are not all in this chat (the place or the [scope](01-overview.md#scopes) leaves one out). The chat's tools come from `AiChatTools` (a Service), which `PropertyAssistant::tools()` uses too. The Rules part stays first in the prompt, so the prompt cache still works.

`AiRuleLineBuilder::forVersion()` builds the lines of one version alone, such as a template version. The Default v1 test and the prompt preview use it.

Steps in a row are joined with ", then ", and with "; then " after an IF. A path runs through every Merge on it until it ends, and Merges that follow each other directly count as one. Each line gets a capital first letter, and a full stop unless it already ends with ".", "!" or "?". Example: "When the guest asks about a wedding: if the date is within 30 days, hand over; otherwise, share the events page; then thank them."

A property with no lines gets the Default template's live rules, so a chat is never without rules.

## Template to property

```
TEMPLATE  Resort v4                        PROPERTY  Sand Bay
 🔒 Never promise a refund   ── From template ──▶  always the template's live text
    Price list wording       ── Property copy ──▶  may be edited
                                                   + Property only rules
```

- Turning on the AI assistant for a property puts it on Default (`StartPropertyAiRules`, called by `SetPropertyFeature`): a published v1 with copies of Default's editable rules. Properties that already have it move to Default v1 by a data migration. Turning it off keeps the rules.
- **A template publish reaches From template rules at once.** One queued job per property on that template rebuilds its lines, sent after the publish is saved, so one failing property does not stop the others. The confirm says how many.
- **Property copy rules change only when an admin takes the update** on that property: Compare, tick the rules, Apply, then Publish.

| In Compare                                   | Ticked by default                  |
| -------------------------------------------- | ---------------------------------- |
| New in the template                          | Yes                                |
| Changed in the template, not edited here     | Yes                                |
| Changed in the template, and edited here too | No. The property's wording is kept |
| Removed from the template                    | Yes, unless it was edited here     |

- **A rule that becomes locked** replaces the property's copy with the same `key`. Compare shows it as **Now locked**, with no tick box; Apply removes the copy.
- **A rule that is unlocked** stays From template until the property takes the update. It then becomes a Property copy. It is never lost in between. Compare shows it as **Now unlocked**, always taken.

Approved by the user on 2026-12-16. How Compare works (`AiTemplateUpdateComparison`, `ApplyAiTemplateUpdate`):

- Compare matches rules by `key` across three versions: the template version the property is based on, the template's live version, and the property's rules (its draft, else its live version).
- "Changed" and "edited here" compare the line the AI reads, so moving a block on the canvas is not a change.
- An unticked change keeps the property's rule. An unticked removal keeps the rule as Property only, because its `key` is no longer in the template. An unticked new rule is not added.
- Apply works on the draft, or starts one from the live rules. A changed rule keeps the property's position; a new rule takes its template position. Then the draft is based on the template's live version, so the notice goes away.
- The server works out the rows again on Apply, so only the ticks come from the browser.
- Picking another template replaces the Property copy rules, keeps the Property only rules, and changes only the draft until Publish. A Property only rule whose `key` is in the new template counts as a copy of that rule, so it is replaced too. Only an Available template with a live version can be picked. A Property only rule keeps its position; see [Property page](08-ai-templates-admin.md#property-page).
- Default cannot be retired or deleted. A template in use cannot be deleted.

## Moving the old rules

| Version    | Holds                                                                                                                                                                                                         | Goes live when                                                                            |
| ---------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------- |
| Default v1 | One Always rule per line of the old fixed text, each with one Step: same words, same order. Made by a data migration, because a seeder does not run in production                                             | Done on 2026-12-15, after a test showed the prompt was identical, character for character |
| Default v2 | The editable rules as When rules with NEED, IF, TOOL and Step blocks. Locked rules stay exactly as in v1, because they would reach every property at once and could clash with v1 wording it still has copied | The [live eval](05-eval.md) passes on the draft. Properties then take it through Compare  |

Locked in Default: answer only about this property, use only the facts and tools, never invent, never promise, never share the Wi-Fi password, write only the guest's message. The rest is editable.

The rules of v2 are in [Default v2](09-default-v2.md).

The fixed text in `AssistantInstructions` was removed on 2026-12-16, in the same PR. It was used only when Default had no published version, and the v1 migration publishes one.

## Nothing breaks

| Must hold                                      | How                                                                               |
| ---------------------------------------------- | --------------------------------------------------------------------------------- |
| A draft never reaches a guest                  | Chats read only `ai_rule_lines`, which only a publish writes                      |
| A broken flow is never published               | The [publish checks](08-ai-templates-admin.md#publish-checks) run on the server   |
| A failed build does not stop a chat            | The old lines stay, and the property shows "Rules not updated" with **Try again** |
| One property's edit never changes another      | Property copy and Property only rules belong to the property's version            |
| A bad publish can be undone                    | **Restore** copies an old version into the draft; publish it again                |
| Two admins do not overwrite each other         | Saving an out-of-date draft is refused with a message                             |
| Bad wording cannot leak data or change a price | Tools, scopes, prices and permissions stay in code                                |
| Every publish can be traced                    | Who and when are on the version, and it is written to the activity log            |

When a build fails, `BuildPropertyAiRules` reports the error, keeps the old lines and sets `build_failed_at` on the property's live version. The property's AI rules tab then shows "Rules not updated" with **Try again**. A build that works clears it. The same happens whether the build came from a property publish, a template's rebuild job or Try again.

After a deploy, restart Horizon, or the rebuild job runs old code.

## To verify

1. ~~**Test runs that leave nothing behind.**~~ Settled on 2026-12-16: each case runs in a database transaction that is rolled back after the live OpenAI call. One lobby turn held the transaction open for 4.5 seconds, left no thread or turn behind, and updated only the `agent_conversations` row it made itself, so it locks no row another hotel uses. The opt-in `TestHotelEvalTest` checks this.
2. ~~**Locked rules across templates.**~~ Settled on 2026-12-16: a new template starts as a copy of another, so a fix to a locked rule in Default does not reach Resort. It is fixed in each template by hand. Revisit when there are several templates.
3. ~~**A rule for one place.**~~ Settled on 2026-12-16: no Place block. [Default v2](09-default-v2.md#decisions) needs no wording by place.
4. ~~**The order of rules.**~~ Settled on 2026-12-15: a new rule goes last, and an admin cannot change the order. See [Triggers](#triggers).
5. ~~**Cases at the same time.**~~ Settled on 2026-12-16: 4 workers on their own queue, with almost no lock waits. See [Running](08-ai-templates-admin.md#running).
6. ~~**Hiding the test hotel.**~~ Settled on 2026-12-16: a global scope hides it from every property query. See [Test hotel](08-ai-templates-admin.md#test-hotel).

## Not in this plan

- Rules a hotel can see or edit.
- Fixed reply formats filled in by code on WhatsApp.
- New tools, or tool settings, from the canvas.
- Templates for the staff helper. Its place is still [experimental](01-overview.md#experimental-places).
