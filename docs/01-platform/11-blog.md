# Blog

## Purpose

Platform admins write posts for the public blog at `/blog`. Posts help hotel owners and bring the site search traffic. Planned on 2026-12-14. Branch `feat/blog`. Items: [checklist](../checklist.md#blog).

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
| Later         | Tables in the editor, tags or categories, scheduled publishing, translations                     |

## Data

`blog_posts`. Platform content: no `property_id`.

| Column            | Type        | Rule                                                               |
| ----------------- | ----------- | ------------------------------------------------------------------ |
| `title`           | string(150) | Required.                                                          |
| `slug`            | string(160) | Unique. Lower case, words joined by dashes.                        |
| `excerpt`         | string(300) | Required. Shown on the list and as the default meta description.   |
| `body_markdown`   | text        | The source.                                                        |
| `body_html`       | text        | Rendered from `body_markdown` on every save. Never edited by hand. |
| `seo_title`       | string(70)  | Optional. The page title falls back to `title`.                    |
| `seo_description` | string(160) | Optional. The meta description falls back to `excerpt`.            |
| `status`          | string(20)  | `BlogPostStatus`: `draft`, `published`. Default `draft`.           |
| `published_at`    | timestamp   | Set on the first publish. A CHECK refuses `published` without it.  |

Media collections on `BlogPost`: `cover` (one file, `thumb` 400 px and `web` 1600 px) and `images` (inline, `web` 1600 px). JPEG, PNG or WebP, up to 5 MB, on the public media disk.

`BlogPost::published()` is what the public sees: status `published` and `published_at` in the past.

## Rendering

`App\Services\Landing\BlogMarkdown` uses `league/commonmark` (already installed with Laravel):

- GitHub-flavoured Markdown: tables, task lists, strikethrough, autolinks.
- Raw HTML is stripped (`html_input: strip`) and `javascript:`, `vbscript:`, `file:` and `data:` links are dropped (`allow_unsafe_links: false`). A pasted post can never run a script.
- `h2` and `h3` get an id from their text (`why-it-matters`) for the table of contents.
- Links to other sites open in a new tab with `rel="noopener noreferrer"`. Links to the `APP_URL` host stay as they are.

## Actions

All in `app/Actions/Platform/`. Each writes an activity log entry with the admin as causer.

| Action              | What it does                                                                                                   | Event                   |
| ------------------- | -------------------------------------------------------------------------------------------------------------- | ----------------------- |
| `CreateBlogPost`    | Saves a draft. With no slug, `BlogPostSlug` makes one from the title and adds `-2`, `-3` when it is taken.     | `blog-post.created`     |
| `UpdateBlogPost`    | Saves changes and renders the HTML again. The slug changes only while the post was never published.            | `blog-post.updated`     |
| `PublishBlogPost`   | Draft to published. The first publish sets `published_at`; a later publish keeps it. Already published: false. | `blog-post.published`   |
| `UnpublishBlogPost` | Published to draft. Keeps `published_at` and the slug. Already a draft: false.                                 | `blog-post.unpublished` |
| `DeleteBlogPost`    | Deletes the post and its images. The log keeps the slug.                                                       | `blog-post.deleted`     |

Why the slug locks: once a post was public, search engines and readers have its link. Changing it would break the link.
