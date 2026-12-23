# Contact Us enquiries

## Purpose

A property that is not a customer yet can write to us from the Estatell site or from noddinggate.com. Each enquiry carries a source label that says which site it came from. The enquiry is saved, the sales inbox gets an email, and platform admins work the list in the admin area.

## Public page

`/contact` (`contact`), no sign-in. The form has three short steps in one card, so it fits a laptop screen: Needs (interests, go live, current system), Property, and Contact (with the message). Continue checks the open step. All steps stay in the page and are sent together at the end. A server error opens the first step that has one. The fields:

| Field                   | Column                           | Rule                                                                |
| ----------------------- | -------------------------------- | ------------------------------------------------------------------- |
| Your name               | `name`                           | Required, up to 120 characters.                                     |
| Email address           | `email`                          | Required, a valid email address.                                    |
| Mobile number           | `phone`                          | Required, digits with an optional `+`, spaces, dashes and brackets. |
| Department              | `department`                     | Required, a `ContactEnquiryDepartment`.                             |
| Job title               | `job_title`                      | Required, up to 120 characters.                                     |
| Interested in           | `contact_enquiry_interests` rows | Required, one or more `ContactEnquiryInterest` values, no repeats.  |
| Property type           | `property_type`                  | Required, a `ContactEnquiryPropertyType`.                           |
| Property name           | `hotel_name`                     | Required, up to 150 characters.                                     |
| Number of rooms / units | `room_count`                     | Required, a whole number from 1 to 9999.                            |
| Number of locations     | `location_count`                 | Required, a whole number from 1 to 9999.                            |
| Country                 | `country_code`                   | Required, a code from `CountryOptions`. Starts as Malaysia.         |
| State / city            | `location`                       | Optional, up to 255 characters.                                     |
| When to go live         | `timeline`                       | Optional, a `ContactEnquiryTimeline`.                               |
| Current system          | `current_system`                 | Optional, up to 150 characters.                                     |
| Remarks and message     | `message`                        | Optional, up to 2000 characters.                                    |

Enquiries sent before 2026-12-23 have no value for the newer columns. The admin pages leave out empty rows.

- `POST /contact` (`contact.store`) is throttled to 5 a minute per IP.
- A hidden `website` field is a honeypot. A request that fills it is refused with a validation error and saves nothing.
- After a successful send the page redirects back and shows a thank-you message once (session key `contact_sent`).
- The navbar, the closing "Contact Us" link beside "Chat on WhatsApp", and both footers link to the page. It is in `sitemap.xml`, allowed in `robots.txt`, server-rendered and indexable.

## NoddingGate form

The form on `noddinggate.com/demo` posts to `POST /api/noddinggate/enquiries` (`api.noddinggate.enquiries.store`). It uses the same `ContactEnquiryRequest` rules, honeypot and limit of 5 a minute per IP, and has no token, because its callers are visitors. It answers 201, or 422 with `errors` by field.

`ContactEnquirySource` is `estatell` or `noddinggate`. The route decides it. A `source` in the request is ignored.

The NoddingGate site is a separate static site (`roommah-landing-page`, `src/data/enquiry.ts`) and keeps its own copy of the option values with its own wording. When you rename or remove a value of `ContactEnquiryDepartment`, `ContactEnquiryInterest`, `ContactEnquiryPropertyType` or `ContactEnquiryTimeline`, or add a required field, change that site too. Deploy Estatell first.

## How an enquiry is saved

`SubmitContactEnquiry` creates a `contact_enquiries` row with its source and status `new`, and its interests, in one transaction, then sends the `ContactEnquiryReceived` notification (queued, mail) to `config('estatell.contact_notify_email')`. Set `CONTACT_NOTIFY_EMAIL` in the environment. The default is `hello@estatell.com`. The row is saved first, so a failed email loses nothing. The email sets Reply-To to the hotel's address and links to the enquiry in the admin.

The table has no `property_id`. An enquiry comes from a hotel that has no property in Estatell yet.

## Status

`ContactEnquiryStatus`: `new`, `contacted`, `closed`. Any status can move to either of the others, so a closed enquiry can be reopened. `UpdateContactEnquiryStatus` locks the row, refuses a move to the same status (returns false), and writes an activity log entry `contact-enquiry.status-changed` with `from` and `to`.

## Admin page

`/admin/enquiries` (`admin.enquiries.index`), platform admins only (`can:admin`). The sidebar item is "Enquiries" and shows the number of `new` enquiries as a badge.

- Header counts, status and source filters, search (part of property name, name, email or location), sorting by received time and pagination, all in the URL.
- Columns: received (UTC), property and place, contact name and email, rooms / units, source, status, actions.
- Click a row to open its detail page. The Actions menu also has a keyboard-accessible View enquiry link and can mark the enquiry New, Contacted or Closed without leaving the list. It omits the current status and keeps the filters and pagination.
- `/admin/enquiries/{id}` (`admin.enquiries.show`) shows the source label, the interests and the message in its own panel, property and contact cards, and status actions.
- Delete is available from the list Actions menu and the detail page. Both ask for confirmation and name the hotel. `DELETE /admin/enquiries/{id}` (`admin.enquiries.destroy`) requires `can:admin` and `support.2fa`, permanently deletes the enquiry, and returns to the list. A `contact-enquiry.deleted` audit entry records the admin and enquiry ID without copying the message or contact details.
- `PUT /admin/enquiries/{id}/status` carries `support.2fa`, like every admin write route.

## Privacy (PDPA)

An enquiry holds a name, an email address and a mobile number, kept in plain columns and visible only to platform admins. There is no automatic deletion yet. Decide a retention period and add a prune job like `PruneSignInEvents` once the privacy policy states one.
