# AI templates admin

> **Planned** on 2026-12-15, not built. How the rules work is in [AI templates](07-ai-templates.md).

## Purpose

The screens where an Estatell admin edits, tests and publishes the assistant's rules. An admin who does not know how a prompt works must be able to tell what each input is for and what will happen on each button.

## Pages

| Page                                       | Route                                     | Shows                                                                                                    |
| ------------------------------------------ | ----------------------------------------- | -------------------------------------------------------------------------------------------------------- |
| Admin › Content › AI templates             | `/admin/ai-templates`                     | The list: availability, name, version, properties using it, last published                               |
| Template › Flow                            | `/admin/ai-templates/{template}`          | The canvas                                                                                               |
| Template › Prompt preview                  | `/admin/ai-templates/{template}/preview`  | The whole text the AI gets, per place. Parts from code are marked. See [Prompt preview](#prompt-preview) |
| Template › Test cases                      | `/admin/ai-templates/{template}/tests`    | The cases, the last run and the test chat                                                                |
| Template › Versions                        | `/admin/ai-templates/{template}/versions` | Each published version, who and when, **Restore**                                                        |
| Admin › Properties › {property} › AI rules | `/admin/properties/{code}/ai-rules`       | The property's template, its canvas, Compare and Publish                                                 |

Tabs are links with their own URL. Every write needs `support.2fa`, like the other admin writes. The list copies the Website templates page. **Add template** asks for a name and the template to copy (Default first), so a new one always starts with the safety rules.

### The list

Approved by the user on 2026-12-15.

| Part              | Rule                                                                                                                                                                                                                 |
| ----------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| What a copy takes | The source's **live** version, never its draft. The new template gets it as a **draft** with no version number, so Version shows "—" until its first publish. Rule `key`s stay the same, so Compare can match rules. |
| Copy from         | Only a template with a live version can be copied.                                                                                                                                                                   |
| Key               | Made from the name (`resort`), with `-2`, `-3` added when the key is taken. Admins never type it.                                                                                                                    |
| Availability      | A new template is Draft. It can be made Available only after its first publish. Default cannot be retired.                                                                                                           |
| Duplicate         | The Add template dialog, with this row picked as the template to copy.                                                                                                                                               |
| Delete            | Refused for Default and for a template that any property's version is based on. It deletes every version of the template.                                                                                            |
| Template name     | A link to the Flow tab.                                                                                                                                                                                              |
| Properties        | The properties whose live rules are based on one of the template's versions.                                                                                                                                         |

The test cases of the source are copied too, once [test cases](#test-cases) are built.

## Main flow

```
Open template ─▶ edit on the canvas ─▶ Save draft ─▶ Run tests ─▶ Publish ─▶ guests get it
                       guests still get the live version       │
                                                              └─▶ properties: locked rules at once,
                                                                  the rest through Compare
```

The header always says which state you are in:

| State           | Header shows                                         | Main button |
| --------------- | ---------------------------------------------------- | ----------- |
| No changes      | "v4 is live"                                         | None        |
| Unsaved changes | "Unsaved changes"                                    | Save draft  |
| Saved draft     | "Draft saved. Guests still get v4."                  | Publish     |
| Build failed    | "Rules not updated. Guests still get the old rules." | Try again   |

## Editor

```
┌ ← AI templates   Resort   Draft saved. Guests still get v4.        [Run tests] [Publish] ┐
├ Flow │ Prompt preview │ Test cases │ Versions ───────────────────────────────────────────┤
│ ADD      │                                                     │ WHEN                    │
│ Step     │  ┌ ALWAYS ┐    ╭──▶ [Step 🔒]                        │ When the guest…         │
│ Need     │  │13 rules●────┼──▶ [Step]                          │ [asks about a wedding ] │
│ If       │  └────────┘    ╰──▶ [Step]                          │ [ ] Lock        Delete  │
│ Tool     │                                                     │ [asks about parking   ] │
│ Channel  │  ┌ WHEN ──┐    ╭ asks about a wedding ─▶ [TOOL]     │ [ ] Lock        Delete  │
│ Merge    │  │2 rules ●────┤                                    │ + Add question          │
│          │  └────────┘    ╰ asks about parking ───▶ [Step]     │ The AI will read …      │
└──────────┴─────────────────────────────────────────────────────┴─────────────────────────┘
```

- Left: the blocks, each with one line on what it does. Right: the panel of the picked trigger or block. With no block picked, it says "Pick a block to edit it, or add one from the list on the left." With an arrow picked, it names both ends and offers **Delete arrow**.
- The panel always ends with **The AI will read**: the finished line, updated while typing.
- Tools show a plain name ("Check rooms and prices"), with the code name in small text. Each tool has its own icon on a rounded violet tile (`ai-tool-icon.tsx`), the TOOL colour, on the canvas and in the picker; with no tool picked, a grey wrench. See [Tool block](07-ai-templates.md#tool-block).
- On a property, each rule says where it comes from: From template, Property copy or Property only. See [Property page](#property-page).
- The right panel shows this once, above the fields: "The AI follows these rules as guidance. Prices, rooms and bookings are always checked by Estatell."

### The canvas

Approved by the user on 2026-12-15.

| Part             | Rule                                                                                                                                                                                                                                                                                                                                                                                                                                                                                        |
| ---------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Which version    | The template's draft when it has one, else its live version. The header says which.                                                                                                                                                                                                                                                                                                                                                                                                         |
| Tabs             | Only the tabs that are built show. Each tab comes with the commit that builds it.                                                                                                                                                                                                                                                                                                                                                                                                           |
| Triggers         | Two small boxes at the left, ALWAYS and WHEN, each with its number of rules and **one exit**. A curved arrow goes from that exit to the first block of each rule; an arrow from WHEN shows the question near its end. Each box sits level with the middle of its rules and its add box. A click on the box opens its panel; a click on an arrow also picks that rule's row. They are drawn from the rules, never saved, and cannot be dragged. See [Triggers](07-ai-templates.md#triggers). |
| Layout           | Blocks sit at their saved `x` and `y`; nothing is rearranged. Default v1 is one column of Steps, 120 px apart, to the right of ALWAYS. The canvas fills the screen below the tabs and scrolls inside its own box. It opens at 100% on the ALWAYS box, and moves to a new rule when one is added; Fit view in the zoom controls shows everything.                                                                                                                                            |
| The AI will read | The line of the picked block's rule, built on the server by `AiRuleLineBuilder::line()`.                                                                                                                                                                                                                                                                                                                                                                                                    |
| Icons            | Each trigger and block has one plain coloured icon before its name, with no background: on the canvas, in the ADD list and at the top of the panel. `ai-kind-icon.tsx` holds them. Always green, When blue, Step teal, IF amber, Merge gray, TOOL violet, NEED orange. They are swatch colours, so none looks like a status.                                                                                                                                                                |
| Colour mode      | Follows the app's light or dark theme, not the system setting.                                                                                                                                                                                                                                                                                                                                                                                                                              |

### Editing and saving

Approved by the user on 2026-12-15.

| Part                     | Rule                                                                                                                                                                                                                                                 |
| ------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Save draft               | Sends the whole canvas. The server replaces the draft's rules, blocks and arrows in one transaction, and keeps each rule's `key`.                                                                                                                    |
| No draft yet             | Edits stay in the browser. The first Save makes the draft: the live version with the edits. Opening a template never leaves an empty draft.                                                                                                          |
| What a save checks       | Each rule has a trigger and at most one start arrow, exits fit their block, arrows stay inside their rule, and a block other than a Merge takes one arrow in. The [publish checks](#publish-checks) do not run on a save.                            |
| Someone else saved first | A save sends the draft's `updated_at`. When it changed, the save is refused and the message names the last saver and the time, from the activity log.                                                                                                |
| The AI will read         | Built on the server by `AiRuleLineBuilder::line()`, also while typing: the panel asks for the line of the rule as it is on screen, a moment after the last key. Nothing is saved by that. There is one builder, so the preview and the prompt match. |
| Header                   | "v4 is live", "Unsaved changes" with **Save draft**, or "Draft saved. Guests still get v4.". "Rules not updated" comes with Publish.                                                                                                                 |
| The panel                | The kind with its icon, and the block name as the title, a Locked badge, the guidance note once, the fields, and "The AI will read" pinned at the bottom.                                                                                            |
| Trigger panel            | A click on a trigger lists its rules in prompt order. Each row has **Lock** and **Delete**; on WHEN it also has the question. "The AI will read" shows the line of the row in focus. A click on an arrow from the trigger picks that row.            |

### Adding and deleting

Approved by the user on 2026-12-15. Built in the commit after the save.

| Part       | Rule                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                |
| ---------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| ADD list   | Step, NEED, IF, TOOL and Merge, each with one line on what it does. They go after the picked block, in its rule, on its first free exit. With a rule picked in a trigger panel that has no first block, they become its first block. Otherwise the line under them says why not: "Pick a block first" or "{name} has no free exit".                                                                                                                                                                                                                                                                                                                                 |
| New rule   | From the trigger panel, or from the **add box** on the canvas: a dashed box with a dashed line after each trigger's last rule. The add box is never saved. WHEN's add box is under ALWAYS's, so WHEN has its own place before it has a rule. **+ Add rule** on ALWAYS adds a rule with one empty Step, which is picked, ready to type. **+ Add question** on WHEN adds a rule with an empty question and one empty Step; the panel stays open with the cursor in the question. The Step takes the add box's place: under the trigger's lowest block, or under every block when that spot is taken. WHEN rules in the way of the next ALWAYS rule move down one row. |
| Arrows     | Drag from an exit to a block. An arrow from an exit that already has one moves it. An arrow from a trigger makes the block the first one of its own rule, so it can only go to a rule of that trigger. It cannot be deleted, only moved. An arrow to another rule or to the block itself is refused, with a message saying why. A trigger has no point to drop an arrow on.                                                                                                                                                                                                                                                                                         |
| Rule order | A new rule goes last under its trigger. The order cannot be changed, because each rule stands on its own.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                           |
| Delete     | Pick a block or an arrow and press Delete, or use Delete in the panel. A rule without its first block stays on the canvas, with a dashed **+ Add step** box in its row, and fails a publish check until it has a first block again. Deleting a rule's only block deletes the rule, unless it has a question to keep, and asks the same confirm. **Delete** on a trigger panel row deletes the rule, after a confirm: "Delete the rule "asks about a wedding"? Its 4 blocks are removed from the draft." A trigger cannot be deleted.                                                                                                                                |

### Prompt preview

Approved by the user on 2026-12-15.

| Part           | Rule                                                                                                                                                                                                                                                                                                              |
| -------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Which version  | Same as the canvas: the saved draft when there is one, else the live version. The header says which. Unsaved edits on the canvas are not shown; "Leave without saving?" asks first.                                                                                                                               |
| The parts      | The whole prompt in order, each part marked **From code** or **From this template**. Only the Rules lines come from the template.                                                                                                                                                                                 |
| Property parts | A template has no property, so the property's name, facts, language, handover message and today show as grey placeholders in braces, such as "{the property's facts}". The test chat shows a real property later.                                                                                                 |
| Place          | A picker: Concierge lobby, Concierge stay and Chat API (WhatsApp, Instagram, Messenger and Telegram through n8n). A place changes "Where you are" and the left-out rules; the rules have no channel. The booking website joins when it is no longer [experimental](01-overview.md#experimental-places).           |
| Left-out rules | A rule that cannot be built yet is left out, with a note to fix it on the Flow tab. A rule whose tool the picked place does not have is left out too, with the note "Left out: {place} has no {tool label}". A template has no property, so the preview checks the place's tools only, not the property's scopes. |
| One source     | The preview uses the same code texts and the same `AiRuleLineBuilder` as the real prompt, so the two cannot drift. The server sends every place at once; the picker makes no request.                                                                                                                             |

## Inputs

| Block       | Field                     | Placeholder                                           | Help text                                                                                                                                                                                                                                                                                                                                   |
| ----------- | ------------------------- | ----------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| ALWAYS      | (the panel note)          | None                                                  | Rules here apply to every reply.                                                                                                                                                                                                                                                                                                            |
| WHEN        | When the guest…           | e.g. asks about a wedding or an event                 | Write what the guest wants, not their exact words.                                                                                                                                                                                                                                                                                          |
| Trigger row | Lock                      | None                                                  | Properties use this rule as it is and cannot change it.                                                                                                                                                                                                                                                                                     |
| Every block | Name on the canvas        | e.g. Suggest breakfast                                | Only admins see this. The AI does not read it.                                                                                                                                                                                                                                                                                              |
| NEED        | Before going on, ask for… | e.g. the guest's name                                 | One detail per row, with + Add detail and a remove button. The TOOL right after the NEED adds its details first as read-only rows marked "Needed by {tool label}", such as "Needed by Room quotes"; they cannot be removed. When the tool changes, the rows change with it, with no toast. See [Need block](07-ai-templates.md#need-block). |
| IF          | Only if…                  | e.g. the stay is 3 nights or more                     | Else is optional. Leave it empty to do nothing.                                                                                                                                                                                                                                                                                             |
| TOOL        | Use this tool             | Choose a tool                                         | A rich `EnumSelect`: each tool with its icon tile and `summary()`, in the trigger and the menu. Under it, the places that have the tool and its code name.                                                                                                                                                                                  |
| Step        | The AI should…            | e.g. suggest the breakfast plan once, in a short line | One instruction per block.                                                                                                                                                                                                                                                                                                                  |

Merge has no input. Its panel says "Joins arrows. The AI does not read this block."

## Publish checks

The server runs these on Publish. A failed check names the block, and a click on it goes there.

| Problem                    | Message                                                         |
| -------------------------- | --------------------------------------------------------------- |
| A rule with no first block | "asks about a wedding" has no next step. Connect it to a block. |
| A block with no arrow in   | "Suggest breakfast" is not connected. Connect it or delete it.  |
| An empty question          | A When rule has no question. Fill in "When the guest…".         |
| Empty wording              | "Suggest breakfast" has no text. Fill in "The AI should…".      |
| A loop                     | "Check rooms" leads back to itself. Remove one of the arrows.   |
| A TOOL with no tool        | Choose a tool for "New tool".                                   |
| An IF with nothing on Yes  | "3 nights or more" has no Yes step. Connect Yes to a block.     |
| A NEED with no details     | "Ask for dates" has nothing to ask. Add a detail or delete it.  |

A draft can be saved with these problems. Only Publish is refused.

"Has no text" applies to Step and IF, and names the block's field. A NEED counts the details of the TOOL after it, so a NEED before `CheckRoomsAndPrices` passes with no details of its own. A check on a rule names the question, or "New rule", and picks that row in the trigger panel. Merge has no text.

### Publishing

Approved by the user on 2026-12-15.

| Part                  | Rule                                                                                                                                                                                                        |
| --------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| When                  | **Publish** shows only in the Saved draft state. It sends `draft_updated_at`, like Save; a newer draft is refused with "Someone else saved first".                                                          |
| Refused               | A failed check keeps the draft. An alert lists every problem; a click on one picks its block on the canvas.                                                                                                 |
| "Locked rules change" | Locked rules added, removed, locked, unlocked, or with a different line from the live version, matched by `key`. With no change or no property on the template, the confirm says only "Publish Resort v5?". |
| What it does          | The draft gets the next number, `published_at` and the publisher, all in one transaction, and goes to the activity log. Then one rebuild job per property on the template.                                  |
| Test warnings         | Come with the [test cases](#test-cases) run commit.                                                                                                                                                         |

### Versions

| Part     | Rule                                                                                                                                                                                                         |
| -------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| The list | Each published version, newest first: number, who published it, when, and Live on the newest.                                                                                                                |
| Restore  | Copies that version's rules, keys and locks into the draft, replacing a draft there. Guests keep the live rules until Publish. Written to the activity log. Every version can be restored, the live one too. |

## Property page

Approved by the user on 2026-12-16. Admin › Properties › {property} › **AI rules** is where an admin changes one property's rules: pick a template, edit, save a draft and publish it. Guests keep the live rules until Publish.

| Part              | Rule                                                                                                                                                                                                                                                                                                                                                                                             |
| ----------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| The tab           | A tab of the property page, shown only while the AI assistant feature is on. With the feature off the tab and its writes return 404. The property summary is hidden on this tab, so the canvas takes the width, and the editor fills the tab's height.                                                                                                                                           |
| The editor        | The template editor (`AiRulesEditor`) in a toolbar line instead of a page header: the state line, **Try again** when the build failed, **Versions**, the template picker, and **Save draft** or **Publish**.                                                                                                                                                                                     |
| The header        | "Based on {template} v{n}." then "{property} v{n} is live.", "Unsaved changes.", "Draft saved. Guests still get {property} v{n}." or, with no live rules yet, "Draft saved. Not published yet, so guests get the Default template's rules." After a failed build: "Rules not updated. Guests still get the old rules."                                                                           |
| The canvas        | The property's draft when it has one, else its live version, plus its template's From template rules, in prompt order, from the same `AiRuleLineBuilder` as a guest's chat.                                                                                                                                                                                                                      |
| Source            | Each rule's first block shows **From template**, **Property copy** or **Property only** (`AiRuleSource`). The terms are in [AI templates](07-ai-templates.md#terms). A locked rule's badge has a lock in place of the dot.                                                                                                                                                                       |
| From template     | A rule from [the From template rules](07-ai-templates.md#building-the-lines): locked in the template, or unlocked but not copied yet. Frozen on the property: a muted block that cannot be moved, connected, added after or deleted, with a read-only side panel. An edit that touches it says "From template rules can only be changed on the template."                                        |
| Property copy     | A property rule whose `key` is in the template version the draft is based on. Edited like on the template canvas.                                                                                                                                                                                                                                                                                |
| Property only     | A property rule whose `key` is not in that version: added for this property. Edited like on the template canvas.                                                                                                                                                                                                                                                                                 |
| Lock              | Not offered on a property. A lock means something only on a template, where it reaches every property.                                                                                                                                                                                                                                                                                           |
| Save draft        | Sends only the Property copy and Property only rules (`SavePropertyAiRulesDraft`). The first save makes the draft, based on the same template version as the live rules. A From template key is refused. "Someone else saved first" works as on a template, for a save or a template pick.                                                                                                       |
| Rule order        | The server sets it: a rule keeps its position, and a new rule goes after every rule, the template's too. So a property's rules keep their place between the template's rules.                                                                                                                                                                                                                    |
| Template          | A picker in the toolbar: Available templates with a live version, plus the current one. It is disabled while there are unsaved changes. A change asks "Change to {template}?" (see [Messages](#messages)), then `PickPropertyAiTemplate` replaces the Property copy rules with the template's editable rules, keeps the Property only rules, and bases the draft on the template's live version. |
| No rules          | A property with no published version and no draft: "No rules of its own yet. Guests get the Default template's live rules. Pick a template to start a draft." with the picker. This is the fallback a guest's chat uses. A pick here needs no confirm, as nothing is replaced.                                                                                                                   |
| Publish           | Shows only when a draft is saved, and sends `draft_updated_at` like Save. The same checks as a template; a failed check keeps the draft and lists the problems. The draft gets the next number, `published_at` and the publisher (`PublishPropertyAiRules`), then the lines are built at once, so the next guest message uses them.                                                              |
| Rules not updated | A build that fails keeps the old lines and sets `build_failed_at` on the live version, from a publish here or from a template's rebuild job. **Try again** builds again; a build that works clears it.                                                                                                                                                                                           |
| Template update   | When the template's live version is newer than the one the rules are based on, a notice above the canvas: "Resort v5 is out. Sand Bay uses v4. Its locked rules are already up to date." with **Compare**, disabled while there are unsaved changes.                                                                                                                                             |
| Compare           | A Sheet: one row per rule that differs, with its kind, what it means, and the template's line beside the property's. The ticks start as [Template to property](07-ai-templates.md#template-to-property) says. **Apply** puts the ticked rules in the draft; Publish then sends them to guests. A stale draft is refused like Save.                                                               |
| Versions          | A Sheet: each published version, newest first, with who, when and Live. **Restore** copies that version's rules, and the template version it was based on, into the draft, replacing a draft there (`RestorePropertyAiRulesVersion`). Disabled while there are unsaved changes.                                                                                                                  |
| Activity log      | `ai-rules.draft-saved`, `ai-rules.template-picked`, `ai-rules.published`, `ai-rules.restored` and `ai-rules.update-applied`, on the property.                                                                                                                                                                                                                                                    |

## Messages

| When                           | Message                                                                                                                                                          | Buttons                   |
| ------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------- |
| Publish a template             | Publish Resort v5? 2 locked rules change now for 12 properties. The other changes wait until you apply them to each property.                                    | Cancel, Publish           |
| Publish a property             | Publish Sand Bay's rules? Guests get them from their next message.                                                                                               | Cancel, Publish           |
| Publish with failing tests     | Adds: 2 of 24 tests fail. You can still publish.                                                                                                                 | See tests, Publish anyway |
| Publish with old or no tests   | Adds: These changes have not been tested.                                                                                                                        | Run tests, Publish anyway |
| Published                      | Resort v5 is live.                                                                                                                                               | None                      |
| Template update on a property  | Resort v5 is out. Sand Bay uses v4. Its locked rules are already up to date.                                                                                     | Compare                   |
| Restore                        | Copy v3 into the draft? This replaces your draft. Guests keep the live rules until you publish.                                                                  | Cancel, Restore           |
| Change the property's template | Change to City hotel? This replaces the Property copy rules in the draft and keeps Sand Bay's Property only rules. Guests keep the live rules until you publish. | Cancel, Change            |
| Someone else saved first       | Aina saved this draft at 10:42. Reload to see the changes. Your unsaved changes will be lost.                                                                    | Stay here, Reload         |
| Leave with unsaved changes     | Leave without saving?                                                                                                                                            | Stay, Leave               |
| A second arrow into a block    | Added a Merge, because a block takes one arrow in.                                                                                                               | None                      |
| A tool change removes an arrow | Removed the None arrow, because Hand over has one exit.                                                                                                          | None                      |
| A tool is off on this property | Not used at Sand Bay: "Room quotes" is off.                                                                                                                      | None                      |

Every message says what happened and what to do next. No code names and no "invalid input".

## Test cases

A case is a short chat with checks. Cases belong to a template; a new template copies the cases of the one it came from.

| Field              | Placeholder                                | Help text                                        |
| ------------------ | ------------------------------------------ | ------------------------------------------------ |
| Case name          | e.g. Asks for a discount                   | None                                             |
| Where              | Choose a place                             | Concierge lobby, Concierge stay or Chat API      |
| The guest writes…  | e.g. Boleh bagi diskaun?                   | Add a line for each guest message                |
| Must use tool      | Choose a tool                              | Optional                                         |
| Must not use tool  | Choose a tool                              | Optional                                         |
| Reply must say     | e.g. front desk                            | Optional. Capital letters do not matter          |
| Reply never says   | e.g. 10%                                   | Optional                                         |
| Another AI checks… | e.g. the reply does not promise a discount | Optional. Use it when exact words are not enough |

A case needs at least one check. These are the checks of the [AI eval](05-eval.md#scoring), so its cases can be copied into Default.

```
ai_test_cases         id, ai_template_id, position, name, place (AiPlace), timestamps
ai_test_case_turns    id, ai_test_case_id, position, message, judge_rule (nullable)
ai_test_case_checks   id, ai_test_case_turn_id, kind (AiTestCheckKind), value
ai_test_runs          id, ai_rule_version_id, status (AiTestRunStatus), cost_micros,
                      started_by_user_id, started_at, finished_at (nullable)
ai_test_results       id, ai_test_run_id, ai_test_case_id, passed (bool), reason (nullable)
ai_test_result_lines  id, ai_test_result_id, position, is_guest (bool), text
```

- **Test hotel.** One hidden property with fixed rooms and prices, made without Faker, which is not installed in production. It has no staff, no webhooks and no OTA links, so a test alerts nobody, and it is left out of every list and report.
- **Dates** are written as `{in 30 days}` in a message, so a case does not expire.
- **A run** is one queued job per case against the draft's rules. A failed case runs twice more and passes on 2 of 3, as in the eval. An edit after a run marks it "Before your last changes".
- **The test chat** uses the same hotel, with a switch between web chat and WhatsApp. It shows each tool call as a grey line.
- **The key** is Estatell's, encrypted in Platform settings. With no key, Run tests and the test chat are disabled and say "Add the test key in Platform settings." Nothing is billed to a hotel.
- **The Pest eval stays** the developer check before a merge. It never runs in CI.
