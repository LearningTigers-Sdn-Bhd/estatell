# Shared guest profiles

## Purpose

Staff in one property group enter and correct a guest once. Tanini asked for this on trips: a guest who stays at two lodges had to be corrected at each one.

**Status: in progress** (2026-12-30). Built: the group setting, `shared_key`, linking the guests of a trip, syncing edits, the rules for merging, archiving and leaving a group, saving edits without a switch, naming the properties that change, group search, Link and Unlink, and sharing the VIP mark, chosen notes and stays. Left: the check before release below. One branch, one PR. Decided with the owner: sharing covers the whole group, not only trips; it is on by default; ID scans are not shared. Tanini confirmed that its lodges are one company.

## How it works

Each property keeps its own guest record. Records of the same person in one group are **linked**, and a change to one is written to the others.

One guest record for the whole group was not chosen. Reservations, folios, permissions and archiving all work per property, and every existing guest would need merging.

## Data model

```
property_groups  + share_guest_profiles (boolean, default true)
guests           + shared_key (uuid, null)
                 UNIQUE (property_id, shared_key) where shared_key is not null; INDEX (shared_key)
guest_notes      + is_shared (boolean, default false)
```

- Guests with the same `shared_key` are linked. A guest with no key is not linked.
- A property has at most one guest per key.
- The migration turns sharing on for every existing group. It links no guests.

## What is shared

| Shared                                                                        | Stays per property                                        |
| ----------------------------------------------------------------------------- | --------------------------------------------------------- |
| Name, phone, email, nationality, date of birth, gender and language           | Other notes, and tags                                     |
| Address and tax number (`tin`)                                                | Blacklist and its reason (shown to the group, not copied) |
| ID document type, number, issuing country and expiry                          | ID scans                                                  |
| VIP mark                                                                      | Marketing consent                                         |
| Notes that staff choose to share, and stays without spend (shown, not copied) | Reservations, folios and spend                            |

## VIP, notes and stays

### VIP

`SetVip` gives the linked guests the same mark, on or off (`SyncLinkedVip`). The bulk actions on the guest list do the same. Each guest that changes gets its own `guest.vip_set` or `guest.vip_removed` entry with `from_property_id`.

- A new linked copy takes the mark. Linking two guests makes both VIP when one is, and the window says so. A merge gives the kept guest's mark to the linked guests.
- With sharing off, or after an unlink, each property keeps the mark it has.

### Shared notes

**Add note** has a switch, **Share with {others}**, off by default. It shows only for a linked guest while the group shares.

- One switch shares with every linked property, because a note worth sharing matters at all of them. With two or more it reads "Share with 3 other properties", with the names under it, and the table says "Shared with 3 properties".
- `GuestNotes` reads a shared note where it was written. It is never copied. It says "From {property}" at the others, and "Shared with {others}" where it was written.
- It stops showing at the others when the guests are unlinked, sharing is off, or the guest is archived where it was written. Archiving deletes it.
- A property that is linked later sees it too.
- A note cannot be shared after it is saved, because notes cannot be edited. Notes written before this stay private.

### Stays at other properties

The Stays tab shows the stays of the linked guests in a second table: property, dates, room type, status and nights (`GuestStayHistory::atOtherProperties`). It has no booking link and no spend, because bills stay at the property. These stays do not count in the guest's totals or the Returning flag.

## Setting

**Share guest profiles** is a switch per group in Admin › Property groups › ⋯ › **Group settings**, a sheet that saves it with the group's name (`UpdatePropertyGroup`). The table shows On or Off for each group. Platform admins change it, as they do the rest of the group. A change is logged as `property-group.guest-sharing-enabled` or `-disabled`.

- On for a new group. A property in no group shares nothing.
- Off: syncing, group search, linking, shared notes and the stays of other properties stop. Links are kept, so turning it on again starts syncing the next edits. It does not copy edits made while it was off.
- A group must be one company. Check this before a property joins a group with sharing on, because guest data then moves between its properties.

## Linking

| When                                                  | What happens                                                                                              |
| ----------------------------------------------------- | --------------------------------------------------------------------------------------------------------- |
| A trip is booked, or a stay is added to a trip        | Each guest gets a linked copy at the other property, with the ID documents (`BringGuestToProperty`)       |
| The new stay is at a property that has a linked guest | That guest is used, with the details it has there. No second copy is made                                 |
| Staff pick a guest of another property when booking   | A linked copy is made at this property                                                                    |
| Staff press **Link** on a suggested match             | The two guests are linked. Empty fields are filled; where both have a value, staff choose which one stays |

- A trip that returns to a property uses the guest it already has there. This also holds with sharing off or in no group, because nothing is shared.
- With sharing off, or between two groups, a stay at another property gets a plain copy: the profile, no ID document and no link.
- A linked guest that was merged is replaced by the guest that was kept. If two guests of a room were merged into one there, the room gets that one guest.
- An archived guest is not used again. It has no link any more, so a new linked copy is made.
- Guests are never linked by themselves because they look alike. Two people can share a name, and families share a phone or an email.
- Trips booked before this shipped are not linked. Staff link those guests from the suggestions.

### Linking guests who already exist

The top of the guest page's Details tab shows **Same guest at other properties**: the name, the property, the reasons and **Link**. It shows nothing when there is no match. `GuestMatcher::atOtherProperties` finds them, at most 10.

- Only a strong reason counts: same phone, email or ID number, or the same name and date of birth.
- **Link** opens a window. For each detail that differs, staff choose which property's value stays. This property's value is chosen at first. The address is one choice, so two addresses are never mixed. The replaced value is lost.
- A detail that only one guest has is copied to the other. Each gets the ID documents it does not have, without scans. If one is a VIP, both become VIP. Notes, tags and blacklist stay.
- If either guest is already linked to other properties, everyone ends up in one link. The window names every property that changes.
- `LinkGuests` refuses and writes nothing when a guest is merged or archived, the properties do not share guests, a differing detail has no choice, or the link would hold two guests of one property. Staff merge those two first. Such a guest is not suggested.
- A linked guest shows "Linked with {others}" and **Unlink** in the same place. `UnlinkGuest` takes only this property's guest out. Every property keeps its details, and values that linking replaced do not come back. Unlink also works with sharing off.
- Each guest gets a `guest.linked` activity entry. The unlinked guest gets `guest.unlinked`. Changed details are logged as in [Syncing](#syncing).

## Syncing

- The sync runs in the Actions that write a profile: `UpdateGuest`, `SetGuestDetails`, `SetGuestTaxDetails`, `AddIdentityDocument` and `UpdateIdentityDocument`. Every way of editing goes through them: guest page, reservation, check-in, registration card, kiosk, concierge and e-invoice.
- **An edit in the company portal is not copied** (`syncLinked: false`). A company user may change the guests of their own booking only, and a linked guest may be staying at a property where they have none. Staff correct the other property.
- `SyncLinkedGuests` copies the profile and `SyncLinkedIdentityDocuments` the ID documents. `LinkedGuests` finds and locks the linked guests.
- Only the fields that changed are written, in the same transaction. The latest edit wins. A field that staff clear is cleared on the linked guests too, except the nationality.
- The kiosk and the concierge page fill blanks only when they read an ID. The same holds for the linked guests: a detail they already have is not replaced.
- **A cleared nationality is not copied.** With a tax for foreign guests only, the night audit refuses a room charge while the guest has no nationality, so one property could stop the charges of another.
- **A changed nationality does not touch posted charges.** Charges posted later use the new one. Staff at the other property correct a posted tax with [Recalculate tax](../13-folio/08-manual-folio.md).
- An ID document updates the linked guest's document with the same type and number, before or after the edit. Any other is added beside the ones there, so a wrong number typed at the kiosk or on the concierge page replaces nothing. Staff remove the wrong one. The same holds for a number typed for a picked guest in a new guest row or the event form, which do not show the ID on file. Removing a document removes it at that property only.
- Scans stay as they are. When the number changes, the other property keeps its old scan until staff there replace it.
- Linked guests are locked in id order, so two edits at once cannot block each other.
- A merged or anonymized guest is skipped.
- Each changed guest gets its own `guest.updated` (or `guest.document_added`, `guest.document_updated`) activity entry, with the property the edit came from in `from_property_id`. A profile change also sends that property's webhook. Values are never logged.
- Issued documents do not change, because they are snapshots.

## Permissions

- Editing needs `guests.manage` at the property staff work in. Access to the other property is not needed; the group setting allows the sync.
- Group search needs `guests.manage`, because picking a guest adds it at this property. The default Owner, Manager and Front desk roles have it. Staff without it search their own property only.
- Shared notes and the stays of other properties need `guests.view` at the property staff work in. Sharing a note needs `guests.manage`.
- Suggestions, **Link** and **Unlink** need `guests.manage`. Matching by ID number also needs `guests.view-documents`, as today. Staff with `guests.view` only see "Linked with {others}".
- Opening a guest of another property still returns 404 without access there.

## Pages

- **Forms that edit a guest:** a linked guest shows where the edit also applies. See [Saving edits and the note](#saving-edits-and-the-note).
- **Booking form, trip form, a new guest row on the reservation Guests tab and the event form:** the guest search includes the group. See [Finding a guest of another property](#finding-a-guest-of-another-property).
- **Guest list:** a linked guest has a link icon beside the name. Its hover card, "Also a guest at", lists the other properties. It shows with sharing off too, because the guests are still linked (`LinkedPropertiesCard`).
- **Guest page, Details tab:** suggested matches at the other properties with **Link**, and **Unlink** for a linked guest. See [Linking guests who already exist](#linking-guests-who-already-exist).

## Finding a guest of another property

The match list shows the guests of this property first, then up to 8 guests of the group's other properties under **Other properties**.

| Shown for a guest of another property                     | Not shown             |
| --------------------------------------------------------- | --------------------- |
| Name, phone, email, the VIP mark and the property's name  | Stays, notes and tags |
| "Blacklisted at {property}", with the reason after a pick |                       |

- **The blacklist warning** is in the list, and on the picked guest with the reason: "Blacklisted at {property}: "{reason}". You can still book them." Staff at every property of the group can read a reason, so write it for them too. The booking is still allowed. It also shows for a guest of this property who is linked to a guest that another property blacklisted. Only staff with `guests.manage` get it.
- A person who already has a linked guest here is not listed again. A person at several other properties is listed once.
- Picking fills the form with the profile. The row says "Saving will add {name} to {this property}." After a change it says "Saving will add {name} to {this property} and update the details at {others}." A changed name shows only the rename line. Nothing is written before the save, and a refused save adds no guest.
- **The person may already be here without a link.** After a pick, a warning shows the guests of this property with the same details: "This guest may already be here", or "A guest with the same name is already here" for a name alone. **Use existing** puts that guest in the row. It does not link the two. Staff can ignore it, for example when a couple shares a phone. It does not compare ID numbers.
- On save, `PickGroupGuest` brings the guest here with the rule for trips (`BringGuestToProperty`): the guest already linked here, or a new linked copy with the ID documents and without scans. Changes typed in the form are then saved at every linked property.
- **On the trip form** the booker is picked with `GuestPicker`, which has no profile fields. It shows the same list, blacklist warnings, "may already be here" warning and "Saving will add" line. The other lodges of the trip then get their linked guest as for any trip.
- The server checks the permission, the group and the sharing switch again on save. The event quote takes such a guest too, because a tax can depend on the nationality.
- `guests.search?group=1` asks for the group (`GroupGuests`). Only the forms above send it. The other guest pickers (POS, folios, room swap, facility bookings and Edit event) and the Guests page stay at one property.

## Saving edits and the note

### No profile switch

The booking form, a new guest row on the reservation Guests tab and the event form had the switch **Update guest profile with my changes**, off by default. With it off, changes typed for a picked guest were dropped with no message. It is gone for every property, not only for groups.

| Staff do this with a picked guest | Save does                                     |
| --------------------------------- | --------------------------------------------- |
| Change nothing                    | Links the guest. The profile is not written   |
| Change a detail                   | Updates the profile, and the linked guests    |
| Have no `guests.manage`           | Links the guest. Typed changes are never sent |

- The browser compares the row with the picked guest (`guestEdited`) and sets `update_profile` itself. The server's permission checks stay.
- After a change the row says "Saving will update {name}'s profile."
- **A changed name gets a clearer line:** "Saving will rename {old name} to {new name}. For another person, use Change guest." Typing over the name of a picked guest does not search or unlink, so it would rename the wrong person. This line has a warning icon, and the row stays open while it shows. A MyKad scan into the row counts as a change too.
- A saved row on the reservation Guests tab shows the same lines once it is changed, without "use Change guest", because its guest cannot be swapped there.
- An empty name is refused with "Enter the guest's name."

### Which properties change

| Place                                               | Text for a guest linked to other properties                                                                                                                                          | Shows          |
| --------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | -------------- |
| Guest page, Details tab, above the buttons          | "Saving will update {name} at {this property} and {others}. Tags and blacklist change at {this property} only."                                                                      | Always         |
| Guest page, add or edit an ID document              | "Saving will update {name}'s ID at {this property} and {others}. Scans change at {this property} only."                                                                              | Always         |
| Reservation Guests tab, booking form and event form | "Saving will update {name} at {this property} and {others}." or "Saving will rename {old name} to {new name} at {this property} and {others}. For another person, use Change guest." | After a change |

- It shows only for a linked guest that staff may edit, and only while the group shares guest profiles.
- It names only the properties the sync writes to (`LinkedGuests::alsoUpdates`). The archive dialog also names them with sharing off, so it has its own list.
- `GuestOptionData` and `GuestMatchData` carry the names as `alsoUpdates`, loaded together for a list.
- The texts are in `guest-edit-note.ts`. `GuestSaveNote` shows them in the guest rows. They are small and muted, except the rename line. There is no confirm on save, and no way to change the guest at one property only.

## Merging, archiving and leaving a group

| Event                       | Rule                                                                                                                                                                                                                                                                          |
| --------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Merge, one guest is linked  | The guest that is kept takes the link (`JoinGuestLinks`)                                                                                                                                                                                                                      |
| Merge, both are linked      | The links are joined. Where a property would have two guests in one link, the kept guest's link stays. The other guest there keeps its details, gets no more edits and gets a `guest.unlinked` activity entry. Its next trip uses the kept guest, not a new copy              |
| Archive                     | Only this property's guest is archived, and it is unlinked. The dialog names the properties that still have the guest, so staff can archive it there too, and says that notes shared from here are deleted there. The bulk dialog says that linked guests stay, without names |
| A property leaves the group | Its guests are unlinked and keep their details (`UnlinkPropertyGuests`). Adding the property again does not link them again                                                                                                                                                   |

- After a merge, the linked guests get the kept guest's details only where they have none. The address is one detail: a linked guest with a different address gets no parts of it. The ID documents that moved are added there, without scans. With sharing off, only the links change.
- When staff merge that other guest at its own property too, everything ends up in one link, whichever guest they keep.
- A refused merge, archive or removal leaves the links as they are.

Merging still works inside one property only.

## To check while building

- That each group on live is one company, before release.

## Build order

1. The group setting and `shared_key`.
2. Linking trip guests, with their ID documents.
3. Syncing edits.
4. Merging, archiving and leaving a group.
5. Removing the profile switch.
6. Naming the properties that change.
7. Group guest search when booking.
8. Suggested matches, **Link** and **Unlink**.
9. The VIP mark, shared notes and stays at other properties.
