# Blog

## Purpose

Platform admins write posts for the public blog at `/blog`. Posts help hotel owners and bring the site search traffic. Built on 2026-12-14. Branch `feat/blog`. Items: [checklist](../checklist.md#blog).

## Decisions

| Item          | Choice                                                                                           |
| ------------- | ------------------------------------------------------------------------------------------------ |
| Name and URLs | Blog: `/blog`, `/blog/{slug}`; admin at `/admin/blog`                                            |
| Author shown  | "Estatell Team". No author field.                                                                |
| Images        | One cover image and images inside the post (medialibrary)                                        |
| Source format | Markdown only. The HTML is rendered from it on every save.                                       |
| Editor        | Tiptap 3 with `@tiptap/markdown`: a Rich text tab and a Markdown tab that edit the same Markdown |
| `.md` files   | Import (front matter fills the fields) and export                                                |
| Who edits     | Platform admins only                                                                             |
| Delete        | A real delete, like contact enquiries. Nothing points at a post, so no soft delete.              |
| Scheduling    | A post can be scheduled. Times are picked and shown in Malaysia time (`BlogPost::TIME_ZONE`).    |
| Categories    | One category per post, or none. No tags. See [Categories](#categories).                          |
| Later         | Category covers, translations                                                                    |

## Data

`blog_posts`. Platform content: no `property_id`.

| Column             | Type                | Rule                                                                                                                        |
| ------------------ | ------------------- | --------------------------------------------------------------------------------------------------------------------------- |
| `title`            | string(150)         | Required.                                                                                                                   |
| `slug`             | string(160)         | Unique. Lower case, words joined by dashes. Never `category` (`BlogPostSlug::RESERVED`), because `/blog/category` is taken. |
| `excerpt`          | string(300)         | Required. Shown on the list and as the default meta description.                                                            |
| `blog_category_id` | foreignId, nullable | The post's category. Restrict on delete.                                                                                    |
| `body_markdown`    | text                | The source.                                                                                                                 |
| `body_html`        | text                | Rendered from `body_markdown` on every save. Never edited by hand.                                                          |
| `seo_title`        | string(70)          | Optional. The page title falls back to `title`.                                                                             |
| `seo_description`  | string(160)         | Optional. The meta description falls back to `excerpt`.                                                                     |
| `status`           | string(20)          | `BlogPostStatus`: `draft`, `published`. Default `draft`.                                                                    |
| `published_at`     | timestamp           | Set on the first publish, or the scheduled time. A CHECK refuses `published` without it.                                    |

`blog_post_keywords`: a post's search keywords, in order. See [Keywords](#keywords).

| Column         | Type                 | Rule                                                                    |
| -------------- | -------------------- | ----------------------------------------------------------------------- |
| `blog_post_id` | foreignId            | Cascade on delete.                                                      |
| `keyword`      | string(60)           | Trimmed. Unique per post with case ignored (index on `lower(keyword)`). |
| `position`     | unsignedSmallInteger | 1, 2, 3… in the admin's order.                                          |

Media collections on `BlogPost`: `cover` (one file, `thumb` 400 px and `web` 1600 px) and `images` (inline, `inline` 1600 px, made at upload so the URL works at once). JPEG, PNG or WebP, up to 5 MB, on the public media disk.

`BlogPost::published()` is what the public sees: status `published` and `published_at` in the past. A **scheduled** post is `published` with a future `published_at`, so it goes live at that time with no job: the list, the post page, the sitemap and llms.txt all use the scope. The admin pages derive the Scheduled badge; it is not a status value.

## Rendering

`App\Services\Landing\BlogMarkdown` uses `league/commonmark` (already installed with Laravel):

- GitHub-flavoured Markdown: tables, task lists, strikethrough, autolinks.
- Raw HTML is stripped (`html_input: strip`) and `javascript:`, `vbscript:`, `file:` and `data:` links are dropped (`allow_unsafe_links: false`). A pasted post can never run a script.
- `h2` and `h3` get an id from their text with a `section-` prefix (`section-why-it-matters`) for the table of contents. The prefix keeps them apart from the page's own ids, such as `top`.
- Links to other sites open in a new tab with `rel="noopener noreferrer"`. Links to the `APP_URL` host stay as they are.

## Actions

All in `app/Actions/Platform/`. Each writes an activity log entry with the admin as causer.

| Action                  | What it does                                                                                                                                                                                                                                                                                                                                                                    | Event                                                            |
| ----------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------- |
| `CreateBlogPost`        | Saves a draft from a title and excerpt. The body may come later. With no slug, `BlogPostSlug` makes one from the title and adds `-2`, `-3` when it is taken.                                                                                                                                                                                                                    | `blog-post.created`                                              |
| `UpdateBlogPost`        | Saves the Details tab: title, excerpt, category, URL and search fields. A typed `category_name` uses the category with that name (case ignored) or adds one with `CreateBlogCategory`. The slug changes only while the post was never published.                                                                                                                                | `blog-post.updated`                                              |
| `UpdateBlogPostContent` | Saves the Content tab: the Markdown, and renders the HTML again.                                                                                                                                                                                                                                                                                                                | `blog-post.content-updated`                                      |
| `PublishBlogPost`       | Publishes now, or schedules when given a time. Publishing now sets `published_at` to now; a scheduled post published now loses its time; a post that was live keeps its first date. Returns a `BlogPostPublishRefusal` instead: `already_published` (live now), `no_text` (empty body), `too_soon` (less than 5 minutes ahead) or `was_live` (scheduling a post that was live). | `blog-post.published`, `blog-post.scheduled` (with `publish_at`) |
| `UnpublishBlogPost`     | Published to draft. A post that was live keeps `published_at` and the slug. A scheduled post was never live, so its `published_at` is cleared and the URL unlocks. Already a draft: false.                                                                                                                                                                                      | `blog-post.unpublished`, `blog-post.unscheduled`                 |
| `DeleteBlogPost`        | Deletes the post and its images. The log keeps the slug.                                                                                                                                                                                                                                                                                                                        | `blog-post.deleted`                                              |
| `UploadBlogPostCover`   | Stores the cover, replacing the one before it.                                                                                                                                                                                                                                                                                                                                  | `blog-post.cover-uploaded`                                       |
| `RemoveBlogPostCover`   | Removes the cover. No cover: false.                                                                                                                                                                                                                                                                                                                                             | `blog-post.cover-removed`                                        |
| `UploadBlogPostImage`   | Stores an image for the body and returns its `inline` URL.                                                                                                                                                                                                                                                                                                                      | `blog-post.image-uploaded`                                       |
| `ImportBlogPost`        | Saves both tabs from a `.md` file. See [Import and export](#import-and-export).                                                                                                                                                                                                                                                                                                 | `blog-post.imported`                                             |

Why the slug locks: once a post was public, search engines and readers have its link. Changing it would break the link.

## Admin pages

Platform admins only (`can:admin`). Every write route carries `support.2fa`. The sidebar item is **Blog**, in the Content group.

| Route                                   | Name                            | What it does                                                                          |
| --------------------------------------- | ------------------------------- | ------------------------------------------------------------------------------------- |
| `GET /admin/blog`                       | `admin.blog.index`              | The list                                                                              |
| `POST /admin/blog`                      | `admin.blog.store`              | New draft from the New post dialog, then opens the editor                             |
| `GET /admin/blog/{id}`                  | `admin.blog.edit`               | The editor, Details tab                                                               |
| `GET /admin/blog/{id}/content`          | `admin.blog.content`            | The editor, Content tab                                                               |
| `PUT /admin/blog/{id}`                  | `admin.blog.update`             | Save the Details tab                                                                  |
| `PUT /admin/blog/{id}/content`          | `admin.blog.content.update`     | Save the Content tab                                                                  |
| `POST /admin/blog/{id}/preview`         | `admin.blog.preview`            | Render unsaved Markdown for the Preview rail. Answers JSON `{ html }`; saves nothing. |
| `DELETE /admin/blog/{id}`               | `admin.blog.destroy`            | Delete for good                                                                       |
| `POST /admin/blog/{id}/publish`         | `admin.blog.publish`            | Publish, or a toast with the refusal                                                  |
| `POST /admin/blog/{id}/unpublish`       | `admin.blog.unpublish`          | Back to draft                                                                         |
| `POST`, `DELETE /admin/blog/{id}/cover` | `admin.blog.cover.*`            | Upload or remove the cover                                                            |
| `POST /admin/blog/{id}/images`          | `admin.blog.images.store`       | Upload an inline image. Answers JSON `{ url }`, not a page visit.                     |
| `POST /admin/blog/{id}/import`          | `admin.blog.import`             | Import a `.md` file, then back to the open tab with a toast                           |
| `GET /admin/blog/{id}/export`           | `admin.blog.export`             | Download the saved post as `{slug}.md`                                                |
| `GET /admin/blog/categories`            | `admin.blog.categories.index`   | The Categories tab                                                                    |
| `POST /admin/blog/categories`           | `admin.blog.categories.store`   | Add a category                                                                        |
| `PUT /admin/blog/categories/{id}`       | `admin.blog.categories.update`  | Save a category                                                                       |
| `DELETE /admin/blog/categories/{id}`    | `admin.blog.categories.destroy` | Delete an unused category, or a toast with the refusal                                |

**Tabs.** Admin › Blog has two `TabLinks` tabs with their own URLs: **Posts** (`/admin/blog`) and **Categories** (`/admin/blog/categories`). See [Categories](#categories).

**List** (`admin/blog/index`): every post loads once, newest change first; search by title or URL filters in the browser. Above the search bar, four stat tiles in the dashboard tile style, with plain titles (no links), count from the loaded rows: All posts, Published (live now, with the scheduled count under it), Drafts and Last published (date and title). Columns: Published (a switch that is on while the post is live; turning it on opens the **Publish** Dialog, turning it off moves the post back to draft at once; it follows the server, so a refused publish stays off and the toast says why), post (title and `/blog/{slug}`), category (or a dash), published on (the date, or a Scheduled badge with the time), last changed. The title opens the editor. The ⋯ menu has Edit, **Cancel schedule** on a scheduled post (back to draft), and Delete (AlertDialog that names the post). With no posts, the table keeps its header and shows the empty state as its only row.

**New post** is a Dialog with Title and Excerpt. It creates a draft and opens the editor.

**Publish** is a Dialog (`PublishBlogPostDialog`), opened by the list switch and the editor's Publish button. It has two choice cards, **Publish now** and **Schedule**, and a `datetime-local` field in Malaysia time while Schedule is picked (default tomorrow 09:00). A time less than 5 minutes ahead shows under the field. On a post that was live, Schedule is off and says why. On a scheduled post, the Dialog opens with Publish now picked and the time filled in, so the admin can publish early or move the time. Toasts: "Post scheduled for 20 Dec 2026, 09:00." and "Published now instead of …".

**Editor** (`admin/blog/edit`), a fixed-height `Workspace` (admin layout `variant: 'fixed'`, so each panel scrolls on its own) under two `TabLinks` tabs, **Details** and **Content**. Each tab has its own URL and saves only its own fields, like Settings › E-invoicing:

- Header, on both tabs: title, status badge (Draft, Scheduled or Published), the first publish date or the scheduled time, back to Blog, **Publish** (opens the Publish Dialog, also on a scheduled post) or **Move to draft** on a live post (both off while the open tab has unsaved changes), and ⋯ › Cancel schedule (scheduled posts only) and Delete post.
- **Details** tab, in this order: **Cover image**, built like the property logo: a dashed 16:9 tile (up to 24rem wide) picks a JPEG, PNG or WebP (up to 10 MB), the shared `ImageCropDialog` crops it to 16:9 at 1600 px wide and uploads it at once; a saved cover shows View, Edit (re-crops the original, `coverOriginalUrl`) and Delete (AlertDialog) on hover. Then **Post** (Title, Excerpt and Category: the shared `TransportPicker` combobox, as on boat trips. Type to find a category, or type a new name: the last row offers **+ Add "…"**, and the save adds it. While the pick is a new name, an optional **Description of {name}** field shows under the picker and is saved with the new category (`category_description`, ignored when the name matches one). The save sends `category_name`, matched to an existing name with case ignored, else `CreateBlogCategory`). Clearing it leaves the post with no category), then **Address and search**: URL (a `/blog/` addon on the left; locked once published), Search title (a character count addon on the right, 70 characters, empty uses the title), Search description (an addon below a divider holds the hint on the left and the character count on the right, 160 characters, empty uses the excerpt) and Keywords (see [Keywords](#keywords)).
- **Content** tab: the Text label and its two modes share one row (label left, modes right): **Rich text** (Tiptap with a toolbar: a text style menu with Paragraph, Heading and Subheading; bold, italic, strikethrough, inline code, link; bulleted, numbered and task lists, quote, code block, divider, image, table; clear formatting; undo, redo) and **Markdown** (a plain textarea). Both edit the same Markdown. Opening a post never marks it as changed. The text box fills the panel height (at least 20rem; 36rem below `lg`) and scrolls inside, with a word count in its footer. A **Fullscreen** button after the modes covers the window with the editor (a z-40 layer in the page, so the toolbar menus and the Save bar still show), with the text centred at 80ch; the button or Esc leaves it.
- Only what Markdown can keep is offered. Underline (on in StarterKit by default) is switched off. The Table menu adds a 3 by 3 table with a header row and adds or deletes rows and columns; no merged cells and no column widths, because a GFM table cannot hold them.
- Rail, on both tabs: **Preview** (28rem), a lite copy of the public post page: the cover, "Estatell Team" and the date, title, excerpt and the text in `typeset typeset-blog`. Below it, **In search results**: the address, the search title and the search description, with the same fallbacks as the public page. Every part has a fixed size (16:9 cover frame, two lines for the title and the excerpt, a 20rem text box that scrolls inside), so typing or a new cover never moves the rail. It shows the open tab's unsaved changes and the other tab's saved values. On the Content tab the text is rendered by the server (`admin.blog.preview`, the same `BlogMarkdown` as a save) 400 ms after typing stops, as on Settings › Emails, so the preview matches the public page. A toggle at the right end of the tab row (`SummaryToggle`, as on the reservation page) hides or shows the rail; one choice serves both tabs and stays in the browser (`blog.preview-hidden`).
- The floating Save bar and the unsaved changes guard on each tab, as on Settings › Emails. Leaving a tab with unsaved changes asks first.
- An inline image gets the file name as its alt text. Clicking an image selects it (a focus ring) and shows a small menu over its top right corner (Tiptap `BubbleMenu` from `@tiptap/react/menus`, inside the editor's scroll box so it scrolls with the text and hides when the image is out of view): an **Alt text** field with a save button, and **Delete image**. Markdown keeps the alt text in `![...]`, so square brackets and line breaks are left out (up to 200 characters). Delete takes the image out of the text; the file goes on a later save.
- The text is limited to 100,000 characters of Markdown.

Text styles come from shadcn Typeset: `resources/css/typeset.css` (copied unchanged from shadcn, so an update is a plain copy) and the `.typeset-blog` preset in `resources/css/app.css` (from the shadcn Typeset builder: Geist headings, Instrument Sans text, JetBrains Mono code, 16 px, leading 1.75, 2em between blocks; plus emerald links, tight headings and task lists without bullets). The editor and the public post both use `typeset typeset-blog`, so they look the same. Change the look in the preset, not in `typeset.css`.

A Content save or an import deletes the inline images that neither the text before it nor the text after it uses (`RemoveUnusedBlogPostImages`, matched by the stored UUID file name), after the save commits, so a failed save never loses a file. The cover and image actions write their log first and touch files last, inside one transaction. An image the old text still used stays one more save, so undo in the editor can bring it back without a broken link. Deleting the post deletes the rest. The editor page loads Tiptap in its own chunk (about 172 kB gzipped), and only on the Content tab; no other page loads it.

## Keywords

A post can have up to 10 search keywords (`BlogPost::KEYWORDS_MAX`), each up to 60 characters. The post page writes them as a `keywords` meta tag through `PageMeta`, like the home and service pages. Google ignores this tag and Bing gives it little weight. It is there because SEO tools such as Nytro report it. Rankings come from the title, the description and the text.

- **Editor.** The Keywords field on the Details tab, under Search description, reuses the guest `TagInput` chips combobox. Pick a suggestion or type a new keyword and choose **Create**. Suggestions (`BlogKeywordSuggestions`) are the keywords already used on any post plus the service page keywords in `services.json`, each once with case ignored, so posts reuse the same terms.
- **Save.** The Details save sends the whole list. `SaveBlogPostKeywords` replaces the post's rows in the same transaction: trimmed, blanks and repeats dropped (case ignored, first spelling wins). A changed list touches the post, so the sitemap `lastmod` moves. The same list writes nothing.
- **Rules.** More than 10, longer than 60 characters, or the same keyword twice (case ignored) is refused under the field.
- **No keywords, no tag.** Nothing is made up from the title or the category. Category pages have no keywords.

## Categories

A post has one category or none. Tags are left out on purpose: they make many thin pages. Planned on 2026-12-14.

**Data.** `blog_categories`, platform content with no `property_id`:

| Column        | Type        | Rule                                                                                                                                                  |
| ------------- | ----------- | ----------------------------------------------------------------------------------------------------------------------------------------------------- |
| `name`        | string(60)  | Required. Unique ignoring case (`lower(name)` index).                                                                                                 |
| `slug`        | string(80)  | Unique. Lower case, words joined by dashes. Made from the name when left empty (`BlogCategorySlug`). Locked while a published post uses the category. |
| `description` | string(160) | Optional. The text under the heading on the category page and its meta description.                                                                   |

**Actions** (`app/Actions/Platform`):

| Action               | What it does                                                                               | Log                     |
| -------------------- | ------------------------------------------------------------------------------------------ | ----------------------- |
| `CreateBlogCategory` | Adds a category. An empty slug is made from the name, with `-2`, `-3` when taken.          | `blog-category.created` |
| `UpdateBlogCategory` | Saves name, slug and description. The slug stays while a published post uses the category. | `blog-category.updated` |
| `DeleteBlogCategory` | Deletes a category no post uses (drafts count). Otherwise false and a toast.               | `blog-category.deleted` |

**Categories tab** (`admin/blog/categories`): every category by name, with Category (name and description), URL (`/blog/category/{slug}`), Posts (count) and a ⋯ menu with Edit and Delete. Delete is off while posts use the category and says "move its posts first"; otherwise an AlertDialog names it. **New category** and Edit open a Dialog (`BlogCategoryDialog`) with Name, URL (a `/blog/category/` addon; empty makes it from the name; locked while a published post uses it) and Description.

**Public pages**: see [Public pages](#public-pages). A category has a page and a pill only while it has a published post (`BlogCategory::withPublishedPosts()`); otherwise its page is a 404 and it is left out of the sitemap and llms.txt.

## Import and export

Both live in the editor header's ⋯ menu, above Delete post: **Import .md file** and **Export .md file**. Both are off while the open tab has unsaved changes, like Publish.

**File format.** One `.md` file: YAML front matter, then the text. Front matter keys: `title`, `slug`, `excerpt`, `category`, `seo_title`, `seo_description`, `keywords`. `keywords` is a YAML list, checked with the Details rules; a number is read as text, a single string is refused, and an empty list clears them. `category` is the category's URL slug: an unknown slug is refused on `file`, an empty value clears the category, and a file without the key keeps it. Unknown keys are ignored. Read with `league/commonmark`'s front matter support (`symfony/yaml` is already installed).

**Import** saves on the server. `BlogPostFile` reads the file; `ImportBlogPostRequest` checks it with the Details tab rules (`UpdateBlogPostRequest::fieldRules`). It does not fill the form, because one file covers both tabs and each tab saves only its own fields.

- Import opens an AlertDialog (`ImportBlogPostDialog`) that says the file replaces the title, excerpt, search fields and text of this post, and on a published post that the changes go live at once. The admin picks the file in the dialog and presses Import. A refusal shows under the file field.
- `ImportBlogPost` reads the file, checks the front matter with the same rules as the Details tab, and saves both tabs in one transaction. It renders the HTML again, like a Content save.
- A key missing from the file keeps the current value. The text after the front matter always replaces the body.
- The slug follows the URL lock: on a post that was ever published, the file's `slug` is ignored and the toast says so.
- Refused with a message, and nothing changes: a file that is not `.md`, over 1 MB, bad YAML, a field that breaks a rule, or text over 100,000 characters.
- Images in an imported file must already be online (an `https` URL). Uploading the files a `.md` links to is not planned.

**Export** downloads the saved post as `{slug}.md` (`text/markdown`): the front matter with the same keys, written with `symfony/yaml`, then `body_markdown`. Empty search fields and an empty keyword list are left out. Inline image URLs are absolute, so a file exported and imported again keeps its images.

## Public pages

| URL                     | Route           | Page                      |
| ----------------------- | --------------- | ------------------------- |
| `/blog`                 | `blog.index`    | `pages/blog/index.tsx`    |
| `/blog/category/{slug}` | `blog.category` | `pages/blog/category.tsx` |
| `/blog/{slug}`          | `blog.show`     | `pages/blog/show.tsx`     |

- `Landing\BlogController` loads only `BlogPost::published()` posts. A draft, a post with a later `published_at` or an unknown slug is a 404. The blog pages are SSR Inertia pages (`blog.index`, `blog.category` and `blog.show` in `configureInertiaSsr`) with no app layout (`app.tsx`), like the service pages, and `app.blade.php` leaves out `noindex` for them. `category` loads the category with `withPublishedPosts()` and its published posts, so an unknown category or one with only drafts or scheduled posts is a 404. `app.blade.php` leaves out `noindex` for `blog/category` too.
- **List** (`BlogPostCardData`): every published post, newest first. The header has a photo behind it (`public/images/landing/blog-header.webp`: "Hotel reception desk with modern wooden furniture and seating" by Neon Wang, [Unsplash](https://unsplash.com/photos/kfnWOD1Tbp8), Unsplash License; cropped to 2000 × 917) with the landing hero's dark overlays (`HeaderPhoto` in `components/landing/ui.tsx`); the bottom overlay fades to the full page colour, so the photo has no hard edge above the pills. Below it, the posts sit in a three-column grid of cards: cover (16:9), then a meta row with the category (small caps, `primary` green, `chart-1` mint in dark mode) on the left and the date ("30 Nov 2026") on the right, title, excerpt. No dot separators. The post page shows "Estatell Team" and the date under the excerpt, with a gap instead of a dot. A post with no cover gets a brand tile in the same frame: the title on `bg-brand-forest` over `BrandGrid` (a faint grid that fades out from a soft `chart-1` glow in the top right), with a small Estatell wordmark. It is hidden from screen readers, because the card heading says the same. On hover the cover or the tile background zooms a little and the card title gets an underline; no text changes colour. No pagination yet; add it when the list grows.
- **Category pills** (`BlogCategoryLinkData`, both list pages): a `nav` under the header with **All** and each category with a published post, by name. They are links to their own pages, so search engines reach every category; the active one is tinted and has `aria-current`. The active pill is green, like the navbar tiles: `primary` border and text on `primary/10`, and mint (`chart-1` on `chart-1/10`) in dark mode. On a phone they scroll sideways in one row. With no such category, there is no toolbar.
- **Category page** (`BlogCategoryPageData`, `BlogListPage` with `category`): the same lobby photo header; the label reads "Estatell Blog › {name}" with Estatell Blog linking to `/blog`; the `<h1>` is the name and the text under it the description, or "Posts about {name} from the Estatell Team.". Title "{name} · Blog", that description as the meta description, its own canonical URL, and `CollectionPage` and `BreadcrumbList` data.
- **Cards** show the category name before the byline ("PRICING · Estatell Team · date"); a post without a category shows the byline only.
- **Post** (`BlogPostPageData`): a dark header with All posts, the title, the excerpt and "Estatell Team" with the date. With a cover, the cover fills the header behind `HeaderPhoto`'s overlays and is not shown again below; the wide header crops the 16:9 cover at the top and bottom, so keep the subject near the middle. Without a cover, the header is `bg-brand-forest` with `BrandGrid` at 3rem squares. Below the header, `body_html` in `typeset typeset-blog`, at a measure of 80ch. The table of contents ("On this page") sits in a sticky left column on `lg` and in a fold-out above the text on smaller screens, like the legal pages. It is left out when the post has no `h2` or `h3`. A post with a category shows it as a link after All posts and sends it as `articleSection` in the BlogPosting data.
- The table of contents comes from `BlogTableOfContents` (`app/Services/Landing`), which reads the `h2` and `h3` with an id from `body_html` on the server. So the SSR page holds it, and the page does no HTML parsing.
- The cover is the 1600 px `web` copy, or the uploaded file while the queued copy is not made yet.
- Meta, through `PageMeta`: the title is `seo_title` or `title`, the description is `seo_description` or `excerpt`, the keywords are the post's [keywords](#keywords) (no tag without any), `og:type` is `article`, and the share image is the cover (without `og:image:width` and `og:image:height`, because its size is not known), or the home share image when there is no cover. JSON-LD: a `Blog` node on the list, and `BlogPosting` (author and publisher: the Estatell Organization) with a `BreadcrumbList` on a post.
- `SearchEngineController`: `Allow: /blog` in robots.txt (production only); `/blog` and every published post with `<lastmod>` in the sitemap; a `## Blog` section in llms.txt with each post and its excerpt, left out when there are no posts. Each category with a published post is in the sitemap, with `<lastmod>` from its newest post, and in a `## Blog categories` section of llms.txt with its description.
- Links: Blog in the landing navbar (desktop and mobile) and in the landing footer.
- Covers and inline images are on the public media disk under `blog/` (`BlogMediaPathGenerator`, set in `media-library.custom_path_generators`). Production uses the `public` disk, so they are served from `/storage/blog/`. robots.txt allows only that folder, so Google can show blog images, while booking site photos stay out of image search.

## Keep reading

Under the text, a post shows up to three other published posts (`RelatedBlogPosts`, the `related` prop), above the closing banner:

1. Posts that share a keyword with this one, the most shared keywords first (case ignored).
2. Then posts in the same category.
3. Then the newest.

To make two posts recommend each other, give them the same [keyword](#keywords). With no other published post, the section is hidden. The cards are the blog list's (`BlogPostCard`, `compact`: smaller title, no excerpt).

## Starter posts

`BlogPostSeeder` seeds the blog's first posts. Run it by hand (`php artisan db:seed --class=BlogPostSeeder`); `DatabaseSeeder` does not call it.

- Three categories: `operations`, `direct-bookings` and `guest-experience`. Every post is seeded as published.
- Each post is a `.md` file in `database/seeders/blog/{category}/{slug}.md`, in the [import format](#import-and-export). Edit the file, or import it in the admin.
- Posts take turns by category, four days apart, published at 09:00 Malaysia time.
- Safe to run again: an existing category or post slug is left as it is.
- Each post teaches first. At most one sentence at the end names Estatell and links to one service page. No prices, fees, statistics or claims about automatic rates.
- `tests/Feature/Seeders/BlogPostSeederTest.php` checks every file against the Details tab rules and allows only `/services/{slug}` links.

## Writing guide

A post must be easy to read and worth reading. The reader is one person: the owner or manager of a small property in Malaysia, with little time. Aim for 700 to 900 words.

**Shape**

1. Open with a real scene or problem, not a definition.
2. Answer the main question in the first few sentences, so a reader, Google or an AI tool can quote it.
3. Show how to do it by hand before software is mentioned.
4. End with a short takeaway: one thing to do today.

**Voice**

- Talk to the reader as "you". Use plain words, and explain a new term once.
- Mix short and longer sentences. Many short ones in a row sound like a manual.
- Use local details: a late ferry to Langkawi, a MyKad photo, RM, WhatsApp.
- Have an opinion. "Skip the app. Use a PIN" beats "both have benefits".
- Write headings that make people curious: "What breaks at 2 am", not "Common challenges".
- Use lists and tables for steps, checklists and comparisons. Write the rest as text.

| Flat                                                           | Better                                                                                                  |
| -------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------- |
| Self check-in allows guests to enter the property at any time. | It's 1:10 am. Your guest's flight was late, their phone is at 6%, and your front desk closed at eleven. |

**Search**

- One main keyword per post. Use it in the title, the opening and one heading, only where it reads naturally.
- Each post answers its own question. Check the existing posts first, so two posts do not compete.

**Honesty**

- Scenes are examples. Never present one as a real customer or a real hotel.
- Do not make up numbers. Example amounts in RM are fine when they are clearly examples.
- For law or tax, link to the official source, say when it was checked, and send the reader to the authority or their adviser for their own case.
- Estatell comes last: the one-sentence rule in [Starter posts](#starter-posts) applies.

**Last check:** read the post out loud. Rewrite what sounds like a brochure or a manual, and cut any sentence that could be on any hotel software blog.

## Build plan

| #   | Commit                                                             | Status           |
| --- | ------------------------------------------------------------------ | ---------------- |
| 1   | `chore(deps): add tiptap editor packages`                          | Done, `b1c7f595` |
| 2   | `feat(blog): store blog posts as markdown`                         | Done, `43cade04` |
| 3   | `feat(admin): write blog posts in a rich text editor`              | Done, `1c629629` |
| 4   | `chore(blog): seed five dummy blog posts`                          | Done, `4987ad7f` |
| 5   | `feat(admin): refine the blog list and editor layout`              | Done, `52a24c28` |
| 6   | `feat(blog): crop the cover image like the property logo`          | Done, `2bd9e071` |
| 7   | `feat(blog): style post text with shadcn typeset`                  | Done, `a1000696` |
| 8   | `feat(admin): split the blog editor into Details and Content tabs` | Done, `af948345` |
| 9   | `feat(admin): add tables and a text style menu to the blog editor` | Done, `21fec448` |
| 10  | `feat(admin): refine the blog editor details tab and preview rail` | Done, `8a438f62` |
| 11  | `feat(admin): import and export blog posts as md files`            | Done, `866e0ca8` |
| 12  | `style(admin): widen the blog editor more menu`                    | Done, `d4359282` |
| 13  | `feat(blog): public blog pages for search engines`                 | Done, `7f5d1bf5` |
| 14  | `style(blog): brand headers and a tile for posts without a cover`  | Done, `737d5512` |
| 15  | `fix(blog): let crawlers reach blog images only`                   | Done, `06ea7ccd` |
| 16  | `feat(admin): edit image alt text and delete unused blog images`   | Done, `a8a6fb7a` |
| 17  | `fix(navigation): listen for popstate only in the browser`         | Done, `179f1f9b` |
| 18  | `feat(admin): edit blog image alt text in a menu on the image`     | Done, `db789ba4` |
| 19  | `feat(admin): schedule blog posts`                                 | Done, `82b81eab` |
| 20  | `feat(admin): add blog categories`                                 | Done, `e26bbfb6` |
| 21  | `feat(admin): pick or add a blog category from the editor`         | Done, `b14a5969` |
| 22  | `feat(blog): show blog categories on the public blog`              | Done             |
| 23  | `fix(blog): render the blog pages on the server`                   | Done             |
| 24  | `chore(blog): seed starter posts in three categories`              | Done             |

Status on 2026-12-14:

- The migration ran on the local dev database.
- Not checked in a browser yet. Restart `npm run dev` first (Tiptap was installed while it ran), then try `/admin/blog`, `/blog` and a post.
