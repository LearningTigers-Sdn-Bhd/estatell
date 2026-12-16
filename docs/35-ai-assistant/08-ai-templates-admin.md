# AI templates admin

> **Built** on 2026-12-15 and 2026-12-16. The build items are in [checklist.md](../checklist.md#35-ai-assistant). How the rules work is in [AI templates](07-ai-templates.md).

## Purpose

The screens where an Estatell admin edits, tests and publishes the assistant's rules. An admin who does not know how a prompt works must be able to tell what each input is for and what will happen on each button.

## Pages

| Page                                       | Route                                     | Shows                                                                                                     |
| ------------------------------------------ | ----------------------------------------- | --------------------------------------------------------------------------------------------------------- |
| Admin › Content › AI templates             | `/admin/ai-templates`                     | The list: availability, name, version, properties using it, last published                                |
| Template › Flow                            | `/admin/ai-templates/{template}`          | The canvas                                                                                                |
| Template › Prompt preview                  | `/admin/ai-templates/{template}/preview`  | The whole text the AI gets, per place, as a table or as exact text. See [Prompt preview](#prompt-preview) |
| Template › Test cases                      | `/admin/ai-templates/{template}/tests`    | The cases by group, the last run and the test chat. See [Test cases](#test-cases)                         |
| Template › Versions                        | `/admin/ai-templates/{template}/versions` | Each published version, who and when, **Restore**                                                         |
| Admin › Properties › {property} › AI rules | `/admin/properties/{code}/ai-rules`       | The property's template, its canvas, Compare and Publish                                                  |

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
│ ADD      │                                                     │ When the guest…         │
│ Step     │  ┌ ALWAYS ┐    ╭──▶ [Step 🔒]                        │ ╭─────────────────────╮ │
│ Need     │  │13 rules●────┼──▶ [Step]                          │ │[asks about a weddi…]│ │
│ If       │  └────────┘    ╰──▶ [Step]                          │ │[ ] Lock Delete Done │ │
│ Tool     │                                                     │ ├─────────────────────┤ │
│ Merge    │  ┌ WHEN ──┐    ╭▶ [asks about a wedding]─▶ [TOOL]   │ │asks about parking  ✎│ │
│          │  │2 rules ●────┤                                    │ ╰─────────────────────╯ │
│          │  └────────┘    ╰▶ [asks about parking]──▶ [Step]    │ + Add question          │
│          │                                                     │ The AI will read …      │
└──────────┴─────────────────────────────────────────────────────┴─────────────────────────┘
```

- Left: the blocks, each with one line on what it does. Right: the panel of the picked trigger or block. With no block picked, it shows an empty state: "Pick a block to edit", or add one from the list on the left. With an arrow picked, it names both ends and offers **Delete arrow**.
- The panel always ends with **The AI will read**: the finished line, updated while typing. It is an `Alert` with the Sparkles icon, the app's AI icon.
- Tools show a plain name ("Check rooms and prices"), with the code name in small text. Each tool has its own icon on a rounded violet tile (`ai-tool-icon.tsx`), the TOOL colour, on the canvas and in the picker; with no tool picked, a grey wrench. See [Tool block](07-ai-templates.md#tool-block).
- On a property, each rule says where it comes from: From template, Property copy or Property only. See [Property page](#property-page).
- The right panel shows this once, above the fields: "The AI follows these rules as guidance. Prices, rooms and bookings are always checked by Estatell."

### The canvas

Approved by the user on 2026-12-15.

| Part             | Rule                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                  |
| ---------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Which version    | The template's draft when it has one, else its live version. The header says which.                                                                                                                                                                                                                                                                                                                                                                                                                                                                   |
| Tabs             | Only the tabs that are built show. Each tab comes with the commit that builds it.                                                                                                                                                                                                                                                                                                                                                                                                                                                                     |
| Triggers         | Two small boxes at the left, ALWAYS and WHEN, each with its number of rules and **one exit**. A curved arrow goes from that exit to the first block of each ALWAYS rule, and to the question of each WHEN rule. Each box sits level with the middle of its rules and its add box. A click on the box opens its panel; a click on an arrow also picks that rule's row. WHEN's exit cannot be dragged; arrows start from its questions. They are drawn from the rules, never saved, and cannot be dragged. See [Triggers](07-ai-templates.md#triggers). |
| Question         | Each WHEN rule shows its question in a block of its own, between WHEN and the rule's first block: the blue When icon, "When the guest…", up to 3 lines of the question ("New rule" before it has one), and a lock on a locked rule. It is drawn from the rule, never saved. It stays level with the rule's first block, also while that block is dragged, and cannot be dragged itself. A click opens the rule's row in the trigger panel. ALWAYS rules have none.                                                                                    |
| Layout           | Blocks sit at their saved `x` and `y`; nothing is rearranged. Default v1 is one column of Steps, 150 px apart, to the right of ALWAYS. The canvas fills the screen below the tabs and scrolls inside its own box. It opens at 100% on the ALWAYS box, and moves to a new rule when one is added; Fit view in the zoom controls shows everything.                                                                                                                                                                                                      |
| The AI will read | The line of the picked block's rule, built on the server by `AiRuleLineBuilder::line()`.                                                                                                                                                                                                                                                                                                                                                                                                                                                              |
| Icons            | Each trigger and block has one plain coloured icon before its name, with no background, on the canvas and in the ADD list. The top of the panel is a `PanelHeading`, with the same coloured icon in its grey icon box. `ai-kind-icon.tsx` holds them. Always green, When blue, Step teal, IF amber, Merge gray, TOOL violet, NEED orange. They are swatch colours, so none looks like a status.                                                                                                                                                       |
| Block colours    | On the canvas each trigger, question and block has its icon's colour on its border (40%) and as a tint on its header (10%), with the label in that colour. The body keeps the card colour; on a property, a From template rule's blocks have a grey body, so they look read only. The label reaches 4.5:1 in light and dark; a 15% tint does not. `ai-block-frame.tsx` draws them all.                                                                                                                                                                |
| Text             | The kind label, the wording and the exit labels are 14 px. The name, the question and a trigger's number of rules are 16 px. A block is always 288 × 120 px and a question 256 × 120 px, so columns are 360 px apart and rows 150 px. A longer name or wording is cut; the panel shows it all.                                                                                                                                                                                                                                                        |
| Zoomed out       | Below 60% zoom, each trigger, question and block shows only its icon and its name, on its tint (grey for From template). The text grows as the canvas zooms out, so it stays about 12 px on screen down to 43% zoom; below that it shrinks, because a larger name no longer fits. The text of the add boxes grows too. A block keeps its size, so nothing moves. The exit labels, locks and badges come back on zooming in.                                                                                                                           |
| Full screen      | A **Full screen** button at the right end of the header, on a template and on a property's AI rules tab. The editor covers the window, with its header, notices and side panels; the template's tabs are hidden. The button, now **Exit full screen**, or Esc leaves it; an Esc that closes a menu or a dialog does not. Saving and publishing keep it. It is not remembered. It is a layer in the page, as in the [blog editor](../01-platform/11-blog.md), because admin pages do not have the staff shell's `fullScreen`.                          |
| Colour mode      | Follows the app's light or dark theme, not the system setting.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                        |

### Editing and saving

Approved by the user on 2026-12-15.

| Part                     | Rule                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                       |
| ------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Save draft               | Sends the whole canvas. The server replaces the draft's rules, blocks and arrows in one transaction, and keeps each rule's `key`. The canvas and the panel take no edits until the save ends.                                                                                                                                                                                                                                                                                                                                                                                              |
| Cancel                   | Shown beside Save draft while there are unsaved changes. It asks first, then puts back the rules as last saved: the draft, or the live version when there is no draft. Nothing is sent to the server.                                                                                                                                                                                                                                                                                                                                                                                      |
| No draft yet             | Edits stay in the browser. The first Save makes the draft: the live version with the edits. Opening a template never leaves an empty draft.                                                                                                                                                                                                                                                                                                                                                                                                                                                |
| What a save checks       | Each rule has a trigger and at most one start arrow, exits fit their block, arrows stay inside their rule, and a block other than a Merge takes one arrow in. The [publish checks](#publish-checks) do not run on a save.                                                                                                                                                                                                                                                                                                                                                                  |
| Someone else saved first | A save sends the draft's `updated_at`. When it changed, the save is refused and the message names who last saved, restored or published it and the time, from the activity log.                                                                                                                                                                                                                                                                                                                                                                                                            |
| The AI will read         | Built on the server by `AiRuleLineBuilder::line()`, also while typing: the panel asks for the line of the rule as it is on screen, a moment after the last key. Nothing is saved by that. There is one builder, so the preview and the prompt match.                                                                                                                                                                                                                                                                                                                                       |
| Header                   | "v4 is live", "Unsaved changes" with **Cancel** and **Save draft**, or "Draft saved. Guests still get v4.". "Rules not updated" comes with Publish.                                                                                                                                                                                                                                                                                                                                                                                                                                        |
| The panel                | A `PanelHeading`: the kind's icon, the block name as the title, and the kind with a Locked badge under it. Then the guidance note once, the fields, and "The AI will read" pinned at the bottom.                                                                                                                                                                                                                                                                                                                                                                                           |
| Trigger panel            | A click on a trigger lists its rules in prompt order. They are one list in one rounded border, with dividers that touch the border. A row is in **view**: the question, or the first block's name on ALWAYS, a lock when locked, and a pencil. A click opens it for **edit**: the question on WHEN, **Lock**, **Delete** and **Done**. One row is open at a time. A row with a save error shows it in view too. On a property, From template rows stay in view, with their source. "The AI will read" shows the line of the open row. A click on an arrow from the trigger picks that row. |

### Adding and deleting

Approved by the user on 2026-12-15. Built in the commit after the save.

| Part       | Rule                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                    |
| ---------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| ADD list   | Step, NEED, IF, TOOL and Merge, each with one line on what it does. They go after the picked block, in its rule, on its first free exit. With a rule picked in a trigger panel that has no first block, they become its first block. Otherwise the line under them says why not: "Pick a block first" or "{name} has no free exit". A button at the top collapses the list to icons; each icon has a tooltip with its name and that same line. The browser remembers the choice.                                                                                                                                                                                                                                                                                                                                        |
| New rule   | From the trigger panel, or from the **add box** on the canvas: a dashed box with a dashed line after each trigger's last rule. The add box is never saved. WHEN's add box is under ALWAYS's, so WHEN has its own place before it has a rule. **+ Add rule** on ALWAYS opens a menu of Step, NEED, IF and TOOL, and adds a rule with that block, which is picked. Merge is left out, because there is nothing to join yet. **+ Add question** on WHEN adds a rule with an empty question and no block; the panel stays open with the cursor in the question, and a dashed **+ Add first block** box in its row opens the same menu. The rule takes the add box's place: under the trigger's lowest block, or under every block when that spot is taken. WHEN rules in the way of the next ALWAYS rule move down one row. |
| Arrows     | Drag from an exit to a block. An arrow from an exit that already has one moves it. An arrow from ALWAYS or from a question makes the block the first one of its own rule, so from a question it can only go to a block of the same rule. It cannot be deleted, only moved. An arrow to another rule or to the block itself is refused, with a message saying why. A trigger has no point to drop an arrow on.                                                                                                                                                                                                                                                                                                                                                                                                           |
| Rule order | A new rule goes last under its trigger. The order cannot be changed, because each rule stands on its own.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                               |
| Delete     | Pick a block or an arrow and press Delete, or use Delete in the panel. A rule without its first block stays on the canvas, with the dashed **+ Add first block** box in its row, and fails a publish check until it has a first block again. Deleting a rule's only block deletes the rule, unless it has a question to keep, and asks the same confirm. **Delete** on a trigger panel row deletes the rule, after a confirm: "Delete the rule "asks about a wedding"? Its 4 blocks are removed from the draft." Delete on a question block asks the same confirm. A trigger cannot be deleted.                                                                                                                                                                                                                         |

### Prompt preview

Approved by the user on 2026-12-15. The table and the exact text were approved on 2026-12-16.

| Part                       | Rule                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                             |
| -------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Which version              | Same as the canvas: the saved draft when there is one, else the live version. The header says which. Unsaved edits on the canvas are not shown; "Leave without saving?" asks first.                                                                                                                                                                                                                                                                                                                                                              |
| Table                      | The default view, a [grouped table](../design-system/08-data-loading-and-grids.md#grouped-table) with the columns Rule, What the AI reads and Tools. One group per section, in prompt order: Opening, **Always**, **When the guest…**, Where the chat is, Property facts, Language, Handover message and Today. Always and When start open, the others folded. A rule row shows the rule's name, a lock on a locked rule, and its text word for word; a When row leaves out "When the guest {question}:", because the group and the name say it. |
| Where a section comes from | The group row says it: the number of rules, **From code**, or **Filled in by each property**. Only the rules come from the template.                                                                                                                                                                                                                                                                                                                                                                                                             |
| Exact text                 | The second view: the whole prompt of the place as one text, as the AI gets it, with **Copy**.                                                                                                                                                                                                                                                                                                                                                                                                                                                    |
| Property parts             | A template has no property, so the property's name, facts, language, handover message and today show as grey placeholders in braces, such as "{the property's facts}". The test chat shows a real property later.                                                                                                                                                                                                                                                                                                                                |
| Place                      | A picker: Concierge lobby, Concierge stay and Chat API (WhatsApp, Instagram, Messenger and Telegram through n8n). A place changes "Where you are" and the left-out rules; the rules have no channel. The booking website joins when it is no longer [experimental](01-overview.md#experimental-places).                                                                                                                                                                                                                                          |
| Left-out rules             | A rule that cannot be built yet is left out, with a notice above the table to fix it on the Flow tab. A rule whose tool the picked place does not have stays in its group as a grey row, "Left out: {place} has no {tool label}.", and the group row counts it. It is not in the exact text. A template has no property, so the preview checks the place's tools only, not the property's scopes.                                                                                                                                                |
| One source                 | The preview uses the same code texts and the same `AiRuleLineBuilder` as the real prompt, so the two cannot drift. The server sends every place at once; the picker makes no request.                                                                                                                                                                                                                                                                                                                                                            |

## Inputs

| Block       | Field                     | Placeholder                                           | Help text                                                                                                                                                                                                                                                                                                                                   |
| ----------- | ------------------------- | ----------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| ALWAYS      | (the panel note)          | None                                                  | Rules here apply to every reply.                                                                                                                                                                                                                                                                                                            |
| WHEN        | When the guest…           | e.g. asks about a wedding or an event                 | Write what the guest wants, not their exact words.                                                                                                                                                                                                                                                                                          |
| Trigger row | Lock                      | None                                                  | Properties use this rule as it is and cannot change it.                                                                                                                                                                                                                                                                                     |
| Every block | Name on the canvas        | e.g. Suggest breakfast                                | A label to help you find this block. The AI and guests never see it.                                                                                                                                                                                                                                                                        |
| NEED        | Before going on, ask for… | e.g. the guest's name                                 | One detail per row, with + Add detail and a remove button. The TOOL right after the NEED adds its details first as read-only rows marked "Needed by {tool label}", such as "Needed by Room quotes"; they cannot be removed. When the tool changes, the rows change with it, with no toast. See [Need block](07-ai-templates.md#need-block). |
| IF          | Only if…                  | e.g. the stay is 3 nights or more                     | Else is optional. Leave it empty to do nothing.                                                                                                                                                                                                                                                                                             |
| TOOL        | Use this tool             | Choose a tool                                         | A rich `EnumSelect`: each tool with its icon tile and `summary()`, in the trigger and the menu. Under it, the places that have the tool and its code name.                                                                                                                                                                                  |
| Step        | The AI should…            | e.g. suggest the breakfast plan once, in a short line | One instruction per block.                                                                                                                                                                                                                                                                                                                  |

The help text of IF and Step sits inside the text box, as a bottom `InputGroupAddon` with a divider above it.

Merge has no input. Its panel says "Joins arrows. The AI does not read this block."

## Publish checks

The server runs these on Publish. A failed check names the block, and a click on it goes there.

| Problem                                  | Message                                                                                           |
| ---------------------------------------- | ------------------------------------------------------------------------------------------------- |
| A rule with no first block               | "asks about a wedding" has no next step. Connect it to a block.                                   |
| A block with no arrow in                 | "Suggest breakfast" is not connected. Connect it or delete it.                                    |
| An empty question                        | A When rule has no question. Fill in "When the guest…".                                           |
| Empty wording                            | "Suggest breakfast" has no text. Fill in "The AI should…".                                        |
| A loop                                   | "Check rooms" leads back to itself. Remove one of the arrows.                                     |
| A TOOL with no tool                      | Choose a tool for "New tool".                                                                     |
| An IF with nothing on Yes                | "3 nights or more" has no Yes step. Connect Yes to a block.                                       |
| An IF whose Yes goes straight to a Merge | "3 nights or more" has no step on Yes. Add a block between Yes and the Merge.                     |
| Branches that end at different Merges    | The branches of "3 nights or more" end at different Merge blocks. Connect them to the same Merge. |
| A rule with only Merges                  | This rule has no step. Add a block after the Merge.                                               |
| A NEED with no details                   | "Ask for dates" has nothing to ask. Add a detail or delete it.                                    |

A draft can be saved with these problems. Only Publish is refused. When a rule passes the other checks, Publish also builds its line, so a flow that cannot become a line never goes live.

"Has no text" applies to Step and IF, and names the block's field. A NEED counts the details of the TOOL after it, so a NEED before `CheckRoomsAndPrices` passes with no details of its own. A check on a rule names the question, or "New rule", and picks that row in the trigger panel. Merge has no text.

### Publishing

Approved by the user on 2026-12-15.

| Part                  | Rule                                                                                                                                                                                                                                                                                       |
| --------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| When                  | **Publish** shows only in the Saved draft state. It sends `draft_updated_at`, like Save; a newer draft is refused with "Someone else saved first".                                                                                                                                         |
| Refused               | A failed check keeps the draft. An alert lists every problem; a click on one picks its block on the canvas.                                                                                                                                                                                |
| "Locked rules change" | Locked rules added, removed, locked, unlocked, or with a different line from the live version, matched by `key`. With no change or no property on the template, the confirm says only "Publish Resort v5?".                                                                                |
| What it does          | The draft gets the next number, `published_at` and the publisher, all in one transaction, and goes to the activity log. Then one rebuild job per property on the template.                                                                                                                 |
| Test warnings         | Lines in the confirm: "Tests are still running.", "2 test cases failed on their last run." and "5 test cases have not run since your last changes." The last one counts cases that never ran or could not run. With no test cases there is no line. Never blocks. See [Running](#running). |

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
| Cancel unsaved changes         | Discard your unsaved changes? What you entered has not been saved.                                                                                               | Keep editing, Discard     |
| Leave with unsaved changes     | Leave without saving?                                                                                                                                            | Stay, Leave               |
| A second arrow into a block    | Added a Merge, because a block takes one arrow in.                                                                                                               | None                      |
| A tool change removes an arrow | Removed the None arrow, because Hand over has one exit.                                                                                                          | None                      |
| A tool is off on this property | Not used at Sand Bay: "Room quotes" is off.                                                                                                                      | None                      |

Every message says what happened and what to do next. No code names and no "invalid input".

## Test cases

Replanned and approved by the user on 2026-12-16. A case is a short chat with checks. Cases belong to a template; a new template copies the cases of the one it came from. An admin usually makes a case from the test chat: chat with the test hotel, then **Save as test case**, then tighten the checks on the case page.

### Test cases tab

```
Default                                          Draft · v2 is live
 Flow │ Prompt preview │ Test cases │ Versions
┌───────────────────────────────────────────────┬──────────────────────────────┐
│ Last run on the draft: 70 of 72 passed        │ Test chat        [WhatsApp ▾]│
│ 2 min ago · US$ 0.05                          │ Guest                        │
│ [▶ Run all] [Run 2 failed] [+ New case]       │ room 2-4 nov, 3 adult 2 baby │
│ [Search cases                     ]           │   · No tool called           │
│ ┌──────────────────────┬──────────┬────────┐  │ AI                           │
│ │ Case                 │ Where    │ Last   │  │ How old are the two babies?  │
│ ├──────────────────────┴──────────┴────────┤  │                              │
│ │ ▾ Children      4 cases · 1 failed   [▶] │  │ [Write as the guest       ]  │
│ ├──────────────────────┬──────────┬────────┤  │ [Clear] [Save as test case]  │
│ │ Babies on WhatsApp   │ WhatsApp │ Failed │⋯ │                              │
│ │ A baby in Malay      │ Lobby    │ Passed │⋯ │                              │
│ ├──────────────────────┴──────────┴────────┤  │                              │
│ │ ▸ Facts        31 cases · 31 passed  [▶] │  │                              │
│ └──────────────────────────────────────────┘  │                              │
└───────────────────────────────────────────────┴──────────────────────────────┘
```

| Part        | Rule                                                                                                                                                                                                                                                                                                                                    |
| ----------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Summary     | The latest result of every case: "40 of 40 passed · 32 to run again · 3 not run yet", or "Not run yet". A result from before the last changes counts as "to run again", not as passed or failed. Under it, when the last run ended and what it cost. While a run goes: "Running 12 of 72", over the cases of that run.                  |
| Buttons     | **Run all** (the one primary button), **Run {n} failed** (only with failures; it counts Could not run and failures from before the last changes too) and **+ New case** (the case page, empty). The run buttons are off while a run of this template goes or when the [key](#key) is missing.                                           |
| Table       | One table with a [group row](../design-system/08-data-loading-and-grids.md#grouped-table) per group: the group name, "{n} cases · {n} failed" (or "· {n} passed", or "Not run yet") and [▶] to run only that group.                                                                                                                     |
| Folding     | A group where every case passed starts folded, also when it passed before the last changes. Every other group starts open, so a failed or new case is never hidden. Search filters the case rows by name, opens the groups and hides a group with no match.                                                                             |
| Group order | A group sits where its first case is.                                                                                                                                                                                                                                                                                                   |
| Case row    | Name, Where and the last result. The ⋯ menu has View chat, Edit, Duplicate, Move up, Move down and Delete. There is no sort by result.                                                                                                                                                                                                  |
| Duplicate   | Saves "{name} (copy)" right below the original.                                                                                                                                                                                                                                                                                         |
| Move        | Swaps the case with its neighbour in the same group. To change the group, edit the case.                                                                                                                                                                                                                                                |
| Delete      | Permanent, after an AlertDialog that names the case.                                                                                                                                                                                                                                                                                    |
| Last result | Not run yet, Waiting, Running, Passed, Passed 2 of 3, Failed, or Could not run (the AI did not answer, or the test stopped). The reason sits under the case name. "Before your last changes" (grey) replaces it when the draft or the case was saved after the case last ran. Moving a case or publishing the draft does not change it. |
| Test chat   | A 28rem rail. The place picker: Lobby, Stay or WhatsApp. Each tool call shows as a grey line. **Clear** deletes the chat. **Save as test case** opens the case page with the guest messages and the tools called filled in.                                                                                                             |

### Test chat

Approved by the user on 2026-12-16. The rail answers as the assistant of the [test hotel](#test-hotel), with the template's saved draft, or its live version when there is no draft. Unsaved edits are not tested.

- **The first message** starts the chat (`StartAiTestChat`) and refreshes the test hotel. Each chat has its own thread, on the stay page too, so two admins never share one. That is why it does not use `OpenAiThread`.
- **Each message** builds the rules in memory (`AiTemplateRules`, shared with the [Prompt preview](#prompt-preview)) and answers through the guest chat's own Actions (`AnswerAiTestMessage`): `AnswerApiMessage` with its reply check for WhatsApp, `ReplyInAiThread` for Lobby and Stay. A draft saved mid-chat counts from the next message.
- **The reply comes whole**, not word by word, because the hidden hotel is visible only while the request runs. The tools it used show above it, or "No tool called".
- **A new chat starts** when the place changes, after **Clear** and after a reload. Clear and a place change delete the chat, its messages and its log. A chat left for 24 hours is deleted when someone starts a new one.
- **The placeholder** has dates the test hotel has rooms on. Its quote links do not open, because the hotel is hidden.
- Sending needs two-factor and is limited to 20 messages a minute.
- **Save as test case** works once the AI has answered. It opens the [case page](#case-page) with each guest message that got a reply, and the tools that reply used as **Must use tool**. The server reads the chat back (`?chat=`), so a deleted chat sends the admin back to the tab. The AI's replies are not saved.

### Case page

A full page, because a case has repeating rows. Route: `/admin/ai-templates/{template}/tests/{case}`, and `/tests/create` for a new case.

| Field                | Placeholder                                     | Help text                                                                                     |
| -------------------- | ----------------------------------------------- | --------------------------------------------------------------------------------------------- |
| Case name            | e.g. Asks for a discount                        | None                                                                                          |
| Group                | Choose or type a group                          | Cases in a group run and fold together                                                        |
| Where                | Choose a place                                  | Lobby, Stay or WhatsApp                                                                       |
| The guest writes     | e.g. Boleh bagi diskaun?                        | Write a date as `{in 30 days}` so the case does not expire                                    |
| A good reply…        | e.g. Does not promise a discount and hands over | Another AI reads the reply and checks this. Optional                                          |
| Must use tool        | Choose a tool                                   | Optional. Under **Stricter checks**                                                           |
| Must not use tool    | Choose a tool                                   | Optional. Under **Stricter checks**                                                           |
| Says one of          | e.g. 3 pm                                       | Optional. Add each word that counts. Capital letters do not matter. Under **Stricter checks** |
| Never says           | e.g. 10%                                        | Optional. Under **Stricter checks**                                                           |
| Teen age group       | None                                            | Adds a Teen 12 to 17 age group to the test hotel for this case. Under **Hotel changes**       |
| Max rooms in a quote | 4                                               | The most rooms in one chat quote, for this case. Under **Hotel changes**                      |

- **One card per guest message**, each with its own checks. **+ Add guest message** adds a card. A message with no checks is allowed (a step to set up the chat); a case needs at least one check in all.
- **Stricter checks** fold under "A good reply…" and show as chips with ×. A case saved from the test chat opens them, because the tools called are filled in.
- **A date token** shows its date next to the message, as it would be today ("→ 4 Jan 2027"). Tokens work in "A good reply…" too. See [Date tokens](#date-tokens).
- **A date that is not a token** ("2-4 nov") shows a warning: it will pass, and then the case fails. The text is not changed, because a guess could be wrong. The server finds the date and writes the tokens (`AiTestDates`), so the page and a run agree.
- **The tool pickers** offer only the tools of the chosen place. Another place drops the tool checks it does not have.
- **+ Add another** under "Says one of" adds a row for a reply that must say two things. Each row must pass.
- **Save** sits in the header and goes back to the Test cases tab. **Run this case** joins it with the [test runs](#running). Save follows [Editing and saving](#editing-and-saving): "Someone else saved first" and "Leave without saving?".

### Default cases

The migration `2026_12_16_070000_add_eval_cases_to_default_ai_template` gives Default the 72 cases of the [eval](05-eval.md), in their 15 groups. It runs once, so a deploy never undoes an admin's change. It is a fixed copy: a change on this page does not reach the Pest eval, and a change there does not reach this page. A template copied from Default gets the cases too. `2026_12_16_080100_add_own_stay_cases_to_default_ai_template` adds 3 more in the group Own stay (the check-out date, the balance, extending the stay), so Default has 75. They are not in the Pest eval.

### Date tokens

Approved by the user on 2026-12-16. `AiTestDates` writes them, for the Pest eval too. The examples are for 14 Oct 2026.

| Token                        | Writes               |
| ---------------------------- | -------------------- |
| `{in 19 days}`               | 2 November 2026      |
| `{in 29 days:no-year}`       | 12 November          |
| `{in 52 days:short}`         | 5 dec                |
| `{in 19 days:day}`           | 2                    |
| `{in 19 days:month}`         | November             |
| `{in 19 days:year}`          | 2026                 |
| `{in 19 days:zh}`            | 2026年11月2号        |
| `{in 19 to 21 days}`         | 2 to 4 November 2026 |
| `{in 29 to 31 days:no-year}` | 12 to 14 November    |
| `{in 52 to 55 days:short}`   | 5-8 dec              |

- Use a range token for a stay. It writes both months, and both years, when the stay crosses them: "31 January to 2 February 2027". Two single tokens with `:day` would write "31 to 2 February".
- `:day`, `:month`, `:year` and `:zh` are for one day only. A range in Malay or Chinese uses two tokens: `{in 19 days} hingga {in 21 days}`.
- Month names are English, also in a Malay message.
- A token that is not in this table stays as it is in the text.

### View chat

A Sheet from the ⋯ menu of a case row, or from **View chat** beside the last result on the case page. It loads when it opens (`AiTestRuns::chat`).

- **A tab per run** when the case ran more than once: "Run 1: failed".
- **Each guest message** is one block: the message on the right, then the reply in its own bubble. The line above the reply names the tools it used: "AI · Check rooms and prices".
- **The checks** sit under the reply as one line, "3 checks passed". A click opens them. With a failed check they start open, failed ones first: "1 of 3 checks failed". They use the tools' names, not their code names, and the judge's reason starts with "Good reply:" or "Not a good reply:".
- **An old result** still opens. The line under the name says it ran before your last changes.
- **Edit case** opens the case page. There is no "Open in test chat": **Run this case** already replays the messages and checks them (decided 2026-12-16).

### Running

- **A run** tests the draft, or the live version when there is no draft. `StartAiTestRun` makes one queued job per case (`RunAiTestCaseJob`). A failed case runs twice more and passes when both pass (2 of 3), as in the [eval](05-eval.md#scoring). One run at a time per template. The page updates every 3 seconds while it goes.
- **What can run**: all cases, one group, one case (**Run this case** on the case page, off while there are unsaved changes), or those that failed or could not run.
- **The hotel is refreshed once**, at the start of the run. A refresh locks the hotel's row, so a refresh per case would make the cases wait for each other. While any run goes, `ReadyAiTestHotel` uses the hotel as it is, also for the [test chat](#test-chat).
- **Each case** (`PlayAiTestCase`) runs in a database transaction that is rolled back: set the case's hotel changes, open a chat, send the messages through `AnswerAiTestMessage`, check, roll back. It stops at the first message that fails. Its chat is then saved as result lines.
- **Could not run** is not Failed: the AI or the judge did not answer, or the job broke or took over 10 minutes. The rules are not at fault.
- **Only the latest result** of a case is kept. A run without results left is deleted. Deleting the draft deletes its runs.
- **A run that lost its worker** (nothing moved for 15 minutes) no longer blocks a new one. Its open cases show Could not run.
- **Its own queue.** Horizon runs the `ai-tests` queue with 4 workers, so tests never delay a hotel's jobs. Measured on 2026-12-16 with 24 eval cases: 36 seconds with 4 workers and 18 with 8, almost no lock waits, about US$ 0.02. So 72 cases take about 2 minutes. After a deploy, restart Horizon.
- **The checks** are the shared eval checks (`AiTestChecks`), so a case gives the same result here and in the Pest eval.
- **Publish warnings** follow [decision 9](07-ai-templates.md#decisions) and never block it. See [Publishing](#publishing).
- **Before your last changes** compares the start of the run with the last save of the rules and of the case, and the version it ran on. A publish keeps the version's `updated_at`, so the results of the draft stay current when it goes live.

### Test hotel

- **One hidden property**, Teluk Biru Resort (code `ZZ00001`), with the rooms, rates and guide of the [eval](05-eval.md#test-property). `BuildAiTestHotel` creates it on first use and refreshes it on every call. It writes the rows itself with fixed values, because Faker is not installed in production. This is the one place outside a module's own Actions that writes that module's rows, approved on 2026-12-16 for test data only. The Pest eval uses the same builder.
- **A build clears its guest requests**, because a stay may have only 5 open ones.
- **It alerts nobody**: no staff, no partner, no webhooks and no OTA links.
- **How it hides.** `properties.is_test_hotel` is true for it, and a partial unique index allows only one. The `HideTestHotel` global scope on `Property` leaves it out of every property query: lists, reports, search, scheduled jobs, route bindings (`/p/ZZ00001` is a 404) and relations. So its night audit never runs and no commission is due. The test runner and the test chat work inside `HideTestHotel::reveal(fn () => …)`, which shows it until the callback ends, even when it throws. Because the guest routes cannot find it, the test chat and test runs call the AI Actions directly.
- **Shared rows stay clean.** It links the amenity catalogue's own amenities by name and never adds one. A nearby place it adds stays Pending under the test hotel, so no other hotel's suggestions show it, and the admin Nearby places list leaves it out until a real property uses it or an admin reviews it.
- **Rolling dates.** Rates sit at offsets from today (free in 19 to 21 days, and so on), refreshed at the start of each run and each test chat. The stay guest checked in 2 days ago and leaves today. Each build also sets the business date to today, writes Estatell's eval key onto the hotel, and applies or clears the [hotel changes](#case-page) a case asks for. The Pest eval keeps its frozen clock, so its dates stay the same. It sends its messages through the real guest routes, inside `reveal`.
- **Its prompt** is built in memory from the template's draft (or live version), as the [prompt preview](#prompt-preview) does. It is never stored in `ai_rule_lines`.

### Key

Test runs and the test chat use `AI_EVAL_OPENAI_KEY` from the server's environment, read through `config('ai.eval_key')`. With no key, Run and the test chat are disabled and say "Set AI_EVAL_OPENAI_KEY on the server to run tests." Nothing is billed to a hotel. After the key changes in Coolify, restart Horizon too.

### Data model

```
properties            + is_test_hotel (bool, default false; partial unique index: only one true)
ai_test_cases         id, ai_template_id, position, group_name, name, place (AiPlace),
                      teen_age_group (bool, default false), max_quote_rooms (smallint, nullable),
                      timestamps
ai_test_case_turns    id, ai_test_case_id, position, message, judge_rule (nullable)
ai_test_case_checks   id, ai_test_case_turn_id, kind (AiTestCheckKind), tool (AiTool, nullable)
ai_test_check_words   id, ai_test_case_check_id, position, word
ai_test_runs          id, ai_rule_version_id, status (AiTestRunStatus), cost_micros,
                      started_by_user_id, started_at, finished_at (nullable)
ai_test_results       id, ai_test_run_id, ai_test_case_id, status (AiTestResultStatus),
                      runs_passed (smallint), runs_total (smallint), reason (nullable)
ai_test_result_lines  id, ai_test_result_id, attempt (smallint), position,
                      kind (AiTestLineKind), text, passed (bool, nullable)
```

- `AiTestResultStatus`: Queued, Running, Passed, Failed, CouldNotRun. A case has at most one result.
- `AiTestCheckKind`: MustUseTool, MustNotUseTool, SaysOneOf, NeverSays. The tool kinds set `tool`; the word kinds have rows in `ai_test_check_words`. SaysOneOf passes when the reply has any of its words; NeverSays fails when it has any.
- `AiTestLineKind`: Guest, Tool, Reply, Check. A Check line has `passed`; the others leave it null.
- Place: Lobby is `ConciergeLobby`, Stay is `ConciergeStay`, WhatsApp is `Api`.
- **The Pest eval stays** the developer check before a merge. It never runs in CI.
