# Production environment

The live app at `app.estatell.com`. The marketing site is a separate site on another domain. For the demo copy, see [Demo environment](demo_environment.md).

## Stack

Deployed with Coolify (Docker Compose build pack): `compose.yaml` builds the `Dockerfile` (`serversideup/php` FrankenPHP). PostgreSQL and Redis are external. Set env vars in the Coolify UI; give the domain to `web` on port 8080. Do not publish ports.

The shared PHP base stage installs `exif` for Spatie Media Library and `intl` for country names (`ResourceBundle` and `Locale`). Both the build and runtime stages inherit these extensions.

| Service     | Command                     | Notes                                                                          |
| ----------- | --------------------------- | ------------------------------------------------------------------------------ |
| `web`       | FrankenPHP on `:8080`       | Runs migrations on start (`AUTORUN_ENABLED=true`).                             |
| `horizon`   | `artisan horizon`           | Queue workers. Dashboard at `/horizon`.                                        |
| `scheduler` | `artisan schedule:work`     | Runs the scheduled tasks below.                                                |
| `ssr`       | `node bootstrap/ssr/app.js` | Renders the public pages to HTML. See [Search visibility](#search-visibility). |

`APP_ENV=production` turns on `DB::prohibitDestructiveCommands` (`AppServiceProvider::configureDefaults`), so `migrate:fresh`, `db:wipe` and similar commands refuse to run.

## Amenity list

Deploy first, so the amenity migrations run. Then run this command once in the production `web` container:

```sh
php artisan db:seed --class=AmenitySeeder --force --no-interaction
```

- Data: the shared list from `database/seeders/data/amenities.json`. See [Amenities](../29-booking-engine/06-content-registries.md#amenities).
- It is safe to run again. Existing amenities keep the changes admins made, and no row is removed.
- An amenity an admin renamed comes back under its old name if the command runs again. Retire the extra row if this happens.
- Do not run plain `db:seed` in production. `DatabaseSeeder` also creates a `test@example.com` user.

## Booking website templates

Deploy Estatell and the microsite first. Then run this command in the production `web` container:

```sh
php artisan db:seed --class=SiteTemplateSeeder --force --no-interaction
```

- It makes all six standard templates Available, except a Retired one, and makes the image slots of the standard templates match their code. See [Template registry](../29-booking-engine/08-microsite.md#template-registry).
- Do not run it before the microsite deploy. Hotels can pick the templates at once, and a template with no code there shows the plain default. A removed slot, such as About image, stops showing at once, and the old pages still use it.
- Then check the list in Admin › Booking website templates.
- Running it again makes a template that an admin put back to Draft Available again. Retire a template to keep hotels from picking it.

## Search visibility

The public pages (home, `/services/*`, terms, privacy) must reach crawlers and AI answer engines as finished HTML. Most of them do not run JavaScript, so a browser-only render shows them an empty page.

| Part                        | What it does                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                       |
| --------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `ssr` service               | Runs the Inertia server-render bundle (`bootstrap/ssr`, built by `npm run build:ssr`). The bundle holds its own dependencies, so the image only adds the Node binary. It needs no secrets, database or volume.                                                                                                                                                                                                                                                                                                                                     |
| `INERTIA_SSR_URL`           | Set on `web`. Default `http://ssr:13714`. Leave it as is.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                          |
| `INERTIA_SSR_ENABLED`       | Default `true`. The demo sets `false` because it has no `ssr` service.                                                                                                                                                                                                                                                                                                                                                                                                                                                                             |
| Which pages                 | Only the public pages are server-rendered (`AppServiceProvider::configureInertiaSsr`): home, service pages, terms, privacy, contact, and the blog list, category and post pages. The staff app is behind a login and is not.                                                                                                                                                                                                                                                                                                                       |
| If `ssr` is down            | Pages still work. Laravel falls back to the browser render, and crawlers lose the benefit until `ssr` is back. Watch the service health in Coolify.                                                                                                                                                                                                                                                                                                                                                                                                |
| `/robots.txt`               | Built per request. Production allows the public pages, the assets and icons they need (`/build/`, `/images/`), blog images (`/storage/blog/`), and names the sitemap. Every other `APP_ENV` (demo, staging) blocks all crawlers.                                                                                                                                                                                                                                                                                                                   |
| `/sitemap.xml`, `/llms.txt` | Built from `resources/js/components/landing/services.json` and `APP_URL`. Adding a service there adds it to both.                                                                                                                                                                                                                                                                                                                                                                                                                                  |
| `GTM_CONTAINER_ID`          | Google Tag Manager container. Set only in production (the ID is in the GTM admin). Empty elsewhere, so demo and local visits are not counted. `app.blade.php` loads it only on the public pages (the same list that leaves out `noindex`). Going from a public page to any other page reloads in full, so GTM never runs on a staff page. In GTM and GA4, count page views with the Page View trigger and turn off "page changes based on browser history events", or one staff URL can reach Google before the reload. The privacy page names it. |

`APP_URL` must be the domain that serves the public pages, with `https`. Canonical links, Open Graph URLs, the sitemap and `llms.txt` all come from it, never from the request host.

The home page and each service page also send a `keywords` meta tag (the `keywords` prop of `PageMeta`; for service pages, `keywords` in `services.json`). Google ignores this tag and Bing gives it little weight. It is there because SEO tools such as Nytro report it. Rankings come from the title, the description and the page text.

To check after a deploy, read the raw HTML without JavaScript and look for the page heading and the `application/ld+json` block:

```sh
curl -s https://<domain>/services/hotel-pms | grep -c '<h1'
```

## Boreno Hotel for internal use

Boreno can also exist in production as a normal property with the full sample data. It has no internal flag or schema changes. The public demo remains separate.

Set `BORENO_SEED_PASSWORD` as a runtime variable in Coolify, then redeploy. Use a strong password, different from `DEMO_PASSWORD`. All four Boreno staff accounts use this password initially.

Run this command once in the production `web` container:

```sh
php artisan db:seed --class=BorenoProductionSeeder --force --no-interaction
```

- Owner: `owner@boreno.com`.
- Other staff: `manager@boreno.com`, `frontdesk@boreno.com`, `housekeeping@boreno.com`.
- Data: 30 rooms, rates, taxes, guests, 18 reservations, payments and city ledger invoices.
- The seeder uses one transaction. A failed step leaves no partial property.
- If a property named Boreno Hotel already exists, the seeder skips it without changing data or passwords.
- The seeder does not reset production. Never use `migrate:fresh` for this property.

This property has normal production behavior. Demo account restrictions and the demo reset do not apply. No mail, jobs or reports exclude it automatically.

## Varsity Loft for sales pitches

Varsity Loft is a student hostel next to Universiti Malaysia Sabah in Kota Kinabalu. It exists only in production, for pitches to student hostels. It is never part of the public demo. Like Boreno, it is a normal property with no flag and no nightly reset.

It uses the Boreno staff password, `BORENO_SEED_PASSWORD`, so it needs no variable of its own. Never use `DEMO_PASSWORD`: partners see it on the Demo access card. All four staff accounts use this password initially.

Run this command once in the production `web` container:

```sh
php artisan db:seed --class=VarsityLoftSeeder --force --no-interaction
```

- Owner: `owner@varsityloft.com`.
- Other staff: `manager@`, `frontdesk@`, `housekeeping@varsityloft.com`.
- Data:

| Area         | Seeded                                                                                                                                                                                                 |
| ------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Rooms        | 20 rooms and 40 beds: 4-bed male rooms (101–104), 4-bed female rooms (201–204), twin sharing (301–304), single study rooms, two studios                                                                |
| Rates        | Shared Bed (per bed) and Room Only, the same price every night, with long-stay discounts: 15% from 28 nights, 25% from 90 nights                                                                       |
| Reservations | 16: semester stays, move-ins today, a UMS intake group on all of rooms 103 and 104, short stays (parents, an interview, exam week), a no-show, a cancellation                                          |
| Front desk   | 3 students in house with security deposits and advances; one bed in room 101 blocked for repair                                                                                                        |
| City ledger  | Universiti Malaysia Sabah and Yayasan Sabah. One sponsored stay settled to the city ledger, part paid                                                                                                  |
| Booking site | Booking engine on, Microsite mode, not published. Slug `varsity-loft`, About text, a Google Maps location near UMS, both plans bookable online, 31 property amenities and amenities on every room type |

- It needs the platform amenity list (`AmenitySeeder`, part of `DatabaseSeeder`). Without it the seeder stops with "Run AmenitySeeder first".
- To publish the site, add a template, its images, property photos and room type photos first. Publishing makes the hostel bookable by the public, so keep it unpublished unless the pitch needs a live booking.
- The seeder uses one transaction. A failed step leaves no partial property.
- If a property named Varsity Loft already exists, the seeder skips it without changing data or passwords.
- Dates are relative to the day it runs and never reset, so "arrivals today" become past bookings after a while. Room charges post at the first night audit.
- Tourism Tax is on for room revenue, as at Kopi Lane. Whether SST and Tourism Tax apply to student long stays is still to check.

## Rimba Kinabatangan Lodge for sales pitches

Rimba Kinabatangan Lodge is a rainforest lodge on the Kinabatangan River in Sabah, for pitches to resorts and nature lodges. Like Varsity Loft, it exists only in production, uses `BORENO_SEED_PASSWORD`, needs the platform amenity list, and is never part of the public demo.

Run this command once in the production `web` container:

```sh
php artisan db:seed --class=RimbaLodgeSeeder --force --no-interaction
```

- Owner: `owner@rimbalodge.com`. Other staff: `manager@`, `frontdesk@`, `housekeeping@rimbalodge.com`.

| Area         | Seeded                                                                                                                                                                           |
| ------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Rooms        | 15 rooms: 6 river view chalets, 6 jungle chalets, 2 family longhouse rooms, and a 6-bed researcher dorm sold per bed                                                             |
| Rates        | Room Only (Friday and Saturday cost more), Researcher Bed (per bed, 20% off from 14 nights), and two packages priced per guest                                                   |
| Packages     | 2D1N Rainforest Package (dinner, breakfast, 2 river cruises, a night walk) and 3D2N Wildlife Package (every meal, 4 river cruises, a night walk, the oxbow lake trek)            |
| Reservations | 16: package couples and a family, a tour group of 3 chalets from the travel agent, 3 researchers billed to the NGO, arrivals today, a no-show, a cancellation                    |
| Front desk   | 3 stays in house with charges (binoculars, jetty transfer, packed lunch, river cruise, night walk) and advances by card, bank transfer and cash                                  |
| City ledger  | Borneo Nature Tours (travel agent, RM 15,000 limit) and Kinabatangan Wildlife Trust. One agent stay settled to the city ledger, part paid                                        |
| Taxes        | SST and Tourism Tax on room revenue                                                                                                                                              |
| Booking site | Booking engine on, Microsite mode, not published. About text, a location on the river, the nightly plans bookable online, 36 property amenities and amenities on every room type |

- The same rules as Varsity Loft apply: one transaction, skipped if the property exists, dates that never reset, and no publishing until photos are added.

## Scheduled tasks

From `routes/console.php`.

| Task                             | When           | Does                                                                                    |
| -------------------------------- | -------------- | --------------------------------------------------------------------------------------- |
| `horizon:snapshot`               | Every 5 min    | Horizon metrics                                                                         |
| `purge-expired-identity-scans`   | Daily at 03:30 | Deletes ID scans past their retention                                                   |
| `night-audit:dispatch-scheduled` | Every 5 min    | Starts automatic night audits that are due                                              |
| `onboarding:send-reminders`      | Hourly         | Reminds stalled owners                                                                  |
| `close-quiet-ai-threads`         | Daily at 03:25 | Closes AI chats quiet for 7 days (chat API: 24 hours). Handed-over chats wait for staff |
| `purge-ai-message-text`          | Daily at 03:35 | Deletes AI chat text and handover summaries after 90 days                               |

## Environment variables that need care

| Variable                                                               | Note                                                                                                                                                                                                                                                                                                                         |
| ---------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `CIPHERSWEET_KEY`                                                      | Encrypts ID numbers. Generate once with `php artisan ciphersweet:generate-key --show`. Never change or lose it.                                                                                                                                                                                                              |
| `R2_ACCESS_KEY_ID`, `R2_SECRET_ACCESS_KEY`, `R2_BUCKET`, `R2_ENDPOINT` | Optional. Without all four, media can only be stored on the server.                                                                                                                                                                                                                                                          |
| `MEDIA_PUBLIC_DISK`, `R2_PUBLIC_BUCKET`, `R2_PUBLIC_URL`               | Images that guests see. Production uses the `public` disk today, served from `/storage/`. robots.txt allows only blog images (`/storage/blog/`). To move them to R2, set `MEDIA_PUBLIC_DISK=r2-public`, a public bucket and its custom domain. See [Room photos](../29-booking-engine/06-content-registries.md#room-photos). |
| `SUPPORT_REQUIRE_2FA`                                                  | Keep `true` in production. See [Platform admins](../01-platform/01-platform-admins.md).                                                                                                                                                                                                                                      |
| `DEMO_URL`, `DEMO_PASSWORD`                                            | Shown on the partner **Demo access** card. Must match the demo environment.                                                                                                                                                                                                                                                  |
| `CURLEC_KEY_ID`, `CURLEC_KEY_SECRET`, `CURLEC_WEBHOOK_SECRET`          | Curlec **live** keys only. Without them, online payment answers `payment_unavailable`. In Curlec's live dashboard, add the webhook `https://app.estatell.com/webhooks/curlec` with the same secret. See [Payment](../29-booking-engine/04-payment.md#environments).                                                          |
| `BOOKING_SITE_URL`, `BOOKING_API_DOCS_URL`                             | Optional. Default to `https://booking.estatell.com` and the developer guide on `docs.estatell.com`.                                                                                                                                                                                                                          |
| `GEOAPIFY_API_KEY`                                                     | Optional. Road distances to nearby places. Without it, pages show the direct distance. See [Road distance](../29-booking-engine/06-content-registries.md#road-distance).                                                                                                                                                     |
| `POS_PIN_PEPPER`                                                       | Needed before any hotel turns on POS. Hashes staff POS PINs and room QR PINs. Generate once with `openssl rand -hex 32`. Never change it: every PIN already set stops working. Without it, POS PIN and room QR actions fail. Hotels with POS off do not use it.                                                              |
| `DOCS_AUTH_SECRET`                                                     | Required. Signs staff in to the docs site. Generate once with `openssl rand -hex 32`, and set the same value as a Worker secret in `estatell-docs` (`bunx wrangler secret put DOCS_AUTH_SECRET`). Without it, the **Help & docs** link fails here and the docs site answers 503.                                             |

The AI assistant needs no env vars. Each hotel saves its own OpenAI key in Settings › AI assistant, and `config/ai.php` defaults to `OPENAI_STORE=false` and `OPENAI_TEXT_MODEL=gpt-6-luna`. Leave `OPENAI_API_KEY` and `AI_EVAL_OPENAI_KEY` empty. To change the model, first add its prices to `config/ai-pricing.php`, or the spend shows zero. See [AI assistant](../35-ai-assistant/01-overview.md#api-key).

The `media` volume holds `storage/app/private` (media stored on "This server"). It is shared by all three services. Back it up.

## Booking microsite token

The microsite app reaches the API with one token. Run this once in the `web` container, and put the printed token in the microsite app's environment in Coolify. It is shown once.

```sh
php artisan booking-engine:create-microsite-client
```

If the token is lost or leaked, replace it. The old token stops at once, so the microsite fails until its environment has the new token and it restarts. Holds and bookings stay reachable, because the client stays the same.

```sh
php artisan booking-engine:create-microsite-client --replace
```

## Postgres

- The `btree_gist` extension must be available. The day use migration enables it (`Schema::ensureExtensionExists`). Check once: `select * from pg_available_extensions where name = 'btree_gist';`. No row means the Postgres install lacks the contrib package, and the `web` container fails on start.
- The demo database `estatell_demo` lives on the same server, with its own user. See [Demo environment](demo_environment.md#database).

## Traffic

Cloudflare → Coolify proxy (Traefik) → `web`. `TRUSTED_PROXIES` (see `config/trustedproxy.php`) sets which hops Laravel trusts for the client IP. Production uses `PRIVATE_SUBNETS,CLOUDFLARE`, the default in `compose.yaml`: Traefik and Cloudflare are trusted, so the app sees the guest IP and a guest cannot fake it. Do not set `*`. Since Laravel 13.45 it trusts only the calling server (Traefik), so every guest gets a Cloudflare IP.

Coolify's Traefik does not trust forwarded headers by default, so it replaces `X-Forwarded-For` with the Cloudflare edge IP. In Coolify → Servers → Proxy → Configuration, add to the Traefik `command` list (comma-separated Cloudflare ranges from `config/trustedproxy.php`):

```yaml
- '--entrypoints.http.forwardedHeaders.trustedIPs=173.245.48.0/20,...'
- '--entrypoints.https.forwardedHeaders.trustedIPs=173.245.48.0/20,...'
```

Coolify keeps these custom commands when it regenerates the proxy config.

## Open

- `compose.yaml` passes `MAIL_MAILER`, `MAIL_FROM_*`, `MILLIONSEND_BASE_URL`, `MILLIONSEND_API_KEY` and `MILLIONSEND_WEBHOOK_SECRET`. Set them in Coolify. Without `MAIL_MAILER=millionsend` mail falls back to `log` (`config/mail.php`). See [Sending mail in production](../04-notifications/01-notification-types.md#sending-mail-in-production).
- `compose.yaml` also passes the guest mail settings. Set `MILLIONSEND_GUESTS_API_KEY` (a full access key) and `MILLIONSEND_GUESTS_WEBHOOK_SECRET` in Coolify. `GUEST_MAIL_MAILER` defaults to `millionsend_guests` and `GUEST_MAIL_FROM_ADDRESS` to `bookings@guests.estatell.com`. Without the key, guest mail fails; it never falls back to the app team. See [Guest mailer](../38-guest-emails/08-deliverability.md#guest-mailer).
