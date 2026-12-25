# Agent API

How AI agents (a content agent, a triage bot…) work on the site. They create changesets and fill them; a person reviews and publishes in the admin. **There is no publish endpoint.**

- Base URL: `ADMIN_URL/api` (for example `https://admin.example.com/api`), admin port only, so only from the networks in `ADMIN_ALLOWED_NETWORKS`.
- Auth: `Authorization: Bearer imp_…`, one token per bot, created in Admin → Bots (shown once). Revoking it there takes effect on the next call.
- JSON in and out (`Content-Type: application/json`), except media uploads (multipart).
- A bot sees and changes only the changesets it created. Every write is in the audit log.
- 600 requests per bot per ten minutes.

## Calls

| Call | Body | Returns |
|---|---|---|
| `GET /site` | | Live pages (id, parent, path, title, slug, layout, type, `post_date`, and `scheduled`: a published post visitors see only from its date), menus, media, the theme's layouts (with what each is for, `layout_descriptions`) and menus, the components, the prices payment buttons may use (`prices`, `payments_ready`), the page patterns to start from (`patterns`: layout, sections, Markdown) and the content rules |
| `GET /nodes/{id}` | | One live page with its Markdown |
| `GET /changesets` | | This bot's changesets |
| `POST /changesets` | `title`, `description` | `id`, `preview_url`, `review_url` |
| `GET /changesets/{id}` | | Items, checks (errors block publishing), links |
| `GET /changesets/{id}/nodes/{node}` | | A page as it is in the changeset |
| `PUT /changesets/{id}/nodes/{node}` | any of `title`, `slug`, `body`, `excerpt`, `meta_description`, `layout`, `tags`, `post_date` | `node_id`, `revision_id`, `path`, `preview_url` |
| `POST /changesets/{id}/nodes` | the same plus `parent_id`, `position`, `type` (`post` for a post: news, an article), and for a site in several languages `language` and `translation_of` | as above, for a new page |
| `POST /changesets/{id}/moves` | `node_id`, `parent_id` (null for top level), `position` | |
| `POST /changesets/{id}/deletes` | `node_id` | |
| `PUT /changesets/{id}/menus/{name}` | `entries`: `[{label, node_id or url, children}]` | |
| `POST /changesets/{id}/media` | multipart: `file` (JPEG, PNG, WebP, AVIF, GIF, SVG, PDF or MP4), `name`, `alt`, `caption`, `focal_x`, `focal_y`, `translations` (JSON) | `asset_id`, `version_id`, `name`; an existing name adds a new version. SVG is sanitized (no scripts or outside links). |
| `PATCH /changesets/{id}/media/{name}` | `alt`, `caption`, `focal_x`, `focal_y`, and `translations` for other languages: `{"fr": {"alt": "…", "caption": "…"}}`. What is left out is kept; an empty text removes it. | `version_id` |
| `GET /changesets/{id}/media/{name}/file` | | The file as the changeset uses it, so an agent can look at an image (to write its alt text, for example) |
| `POST /changesets/{id}/redirects` | `from_path`, `node_id` or `url` | |
| `DELETE /changesets/{id}/items/{item}` | | drops one change |
| `POST /changesets/{id}/submit` | | `state: in_review`, error and warning counts, links. Tells the reviewers on Telegram. |
| `POST /imports/wordpress` | multipart: `file` (WXR or JSON), `media_base` | A new changeset owned by the bot with the imported site: `changeset_id`, `pages`, `media`, `notes`, links |

Errors an agent can fix come back as **422** with `error` and either `fields` (validation) or `checks`. Unknown URLs are a JSON 404.

## Content rules

`GET /site` returns them; in short:

- Markdown (CommonMark + GFM). Raw HTML is escaped, not rendered.
- Link pages by id: `[Pricing](page:12)`. Never by path; paths change. A section: `[Plans](page:12#plans-and-prices)`, the heading's text in lower case with dashes (`## Plans and prices`).
- Images come from the media library: `![alt](media:app-home-screen)`. Every image needs alt text (in the Markdown or on the media).
- A page of a kind with a pattern (an app or product page: `patterns.product`) starts from the pattern's Markdown, with every placeholder replaced, and keeps its standard sections in order; the checks warn when it drifts. For the product page: a short `intro` may follow the hero, `other_sections` may come after Features, and Requirements and Privacy are required only for an App Store app (`app_store_app_when`: its hero button mentions the App Store); self-hosted software may leave them out.
- Components: `:::name[label]{attr="value"}` … `:::`, or one line `::name[label]{…}`. An outer component nesting others uses more colons (`::::cards` around `:::card`). `GET /site` lists each component's attributes.
- No classes, ids or styles. The theme decides the look.
- A contact form: `::contact-form[Send]{privacy="page:ID" subject=privacy}` (the label is the button's text; `privacy` is the privacy policy page and is required; `subject` is `general` or `privacy`, the one selected at first). At most one per page. It needs no other setup: messages go to Admin → Messages, the recipient's address is set by a person in Settings and never appears on the page. Don't write an email address next to it.
- An app icon goes in the hero, `:::hero{icon="media:bikemeter-icon"}`: the theme shows it small (96 px), with rounded corners, above the title, with the media's alt text. Never put an app icon in the text as a plain image (it shows full size).
- A button for something not available yet: `::button[Download on the App Store]{disabled}`. It shows greyed out with a "Coming soon" badge, is not a link and needs no `href`. When the app is out, remove `disabled` and add `href="https://apps.apple.com/…"`. (An `href` or `image` written next to `disabled` is kept but not used.)
- A store button with the store's official badge: `::button[Download BikeMeter on the App Store]{href="https://apps.apple.com/…" image="media:app-store-badge"}`. The badge is an image in the site's media library (Imprimatur ships none: the artwork belongs to the store); the button's text becomes its accessible name, and `variant` is ignored. Upload only the store's own artwork, unmodified, in the page's language, and follow its rules ([Apple's guidelines](https://developer.apple.com/app-store/marketing/guidelines/): one badge per page, only for an app that is out). Without a badge in the library, leave `image` out: a text button.
- Your own video: `::video[The finished film, with sound]{src="media:film" poster="media:film-poster"}`. `src` is an MP4 from the media library (H.264 and AAC, its index at the front so it starts at once; 25 MB at most). Always give a `poster`, a still from the video in the same shape, with alt text: nothing of the video loads until it is played, and the poster keeps its place on the page. Always give the caption too: it also names the player for screen readers. For a YouTube or Vimeo video, use `::embed`.
- A payment button: `::payment[Leave a tip]{price="bikemeter-tip" for="tip"}`. The label is the button's text; `price` is a key from `prices` in `GET /site`; `for` says what the payment is for, in a word or two (`donation`, `tip`, `support`): the thank-you reads "Thank you for your tip!", and `donation` makes Stripe's button say "Donate". The theme shows the amount next to the button (from Stripe), so don't write it in the text. Prices are added by an Admin in Admin → Payments; an agent can't add or change one, and never writes a payment link or an amount of its own. When `payments_ready` is false (payments turned off in Settings, or Stripe not set up) or the key you need isn't there, leave the button out and say so in the changeset description.
- App pages follow the [standard product page](#standard-product-page) below.
- Anything unverified: `[TO CONFIRM: what]`. It blocks publishing until a person resolves it.
- A post dated in the future is **scheduled**: publish it now, and visitors see it from its `post_date` (UTC). Until then it is left out of the live site, its lists and its feed, so don't link to it from a page that is already live.
- A top-level page with the slug `home` is the home page.
- **Translations**, when `languages` in `GET /site` lists more than one (the main language first): create the page with `translation_of` (the page's id) and `language` (`fr`). It is a page of its own, with its own title, slug and body; its layout, sharing image, post date and place come from the original unless you give them. Translate a parent before its subpages, and the home page first. Keep links as they are: `page:12` leads to page 12 in the reader's language when it has a translation, so only the text around it changes (a `#section` must be the translated heading's, so link to the translation's own id there). A page can only be under a page in its own language. Another language's menus are `main-fr` and `footer-fr`; while they are empty, the main language's are used, leading to the translated pages. Languages are added by an Admin in Settings. The site's fixed texts (the contact form, "Coming soon", dates) are translated already; what a component's attributes say isn't: a payment button's label and its `for` are in the page's language (`for="don"`: "Merci pour votre don !").
- **Keeping translations up to date:** in `GET /site`, `outdated: true` marks a translation whose original's text has changed since it was made. `GET` the page: `original_changes` has the changed texts (`title`, `body`, `excerpt`, `meta_description`), each `old` (what was translated) and `new`. Bring the changes over, then save with `matches_original: true`; an edit without it leaves the page marked. When you change a page that has translations, update them in the same changeset: the checks warn about the ones left behind. An image's alt text and caption in other languages go on the media (`translations`); alt text written on a page is in that page's language.

## Standard product page

Every app page has the same structure, so the site reads the same from one app to the next. Use the `landing` layout and keep the sections in this order:

```markdown
:::hero{icon="media:bikemeter-icon" image="media:bikemeter-ride"}
# BikeMeter
Your rides, measured on your iPhone, kept on your iPhone.
::button[Download on the App Store]{disabled}
:::

## Features

::::cards{columns=3}
:::card[Live speed and distance]
One or two sentences.
:::
:::card[Ride history]
One or two sentences.
:::
:::card[No account]
One or two sentences.
:::
::::

## Screenshots

:::gallery{columns=3}
![The ride screen: speed, distance and time](media:bikemeter-ride)
![The history of past rides](media:bikemeter-history)
:::

## Requirements

- iPhone with iOS 18 or later
- Apple Watch (optional)

## Privacy

BikeMeter collects no data: everything stays on your device. See the [privacy policy](page:12).
```

1. **Hero**: the app icon (`icon`, the icon file from the media library), the app's name as the only `#` heading, one sentence of tagline, and the App Store button, `disabled` until the app is out. `image` (one screenshot beside the text) is optional; don't use `layout=cover` or `variant` on app pages.
2. **Features**: cards, three to six, each a short name and one or two sentences. No images in them.
3. **Screenshots**: one gallery, every image with alt text that says what the screen shows.
4. **Requirements**: a short list (device, OS version, accounts or hardware needed).
5. **Privacy**: one or two sentences on what the app collects, and a link to its privacy policy page.

Nothing comes after Privacy: the user manual and guides are **child pages** of the app page, and the theme lists them as cards at the end. Give each one an excerpt (it's the card's text), and don't also link them by hand. Leave out a section only when there's nothing to put in it yet (no screenshots, for example), never reorder them, and don't add another big image or a second button.

## Migrating from WordPress

1. Export from WordPress (Tools → Export → All content) and send the file to `POST /imports/wordpress`, or a person uses Admin → Import.
2. The changeset holds every published page (tree and addresses kept), the images, the main menu and any redirects. Nothing is live.
3. Fix what the checks report: download each image without alt text (`…/media/{name}/file`), describe it, `PATCH` its alt text; resolve each `[TO CONFIRM]` (embeds, forms, images that couldn't be downloaded); add meta descriptions where missing.
4. Submit for review. A person previews the whole site and publishes it, then points the site's address at Imprimatur in the reverse proxy.

## Typical session

1. `GET /site` to see the tree, media and components.
2. `POST /changesets` with a title that says what changes.
3. Upload or replace media, then create or edit pages (`GET /changesets/{id}/nodes/{node}` shows the current draft).
4. `GET /changesets/{id}` until the checks have no errors.
5. `POST /changesets/{id}/submit`, and report the `review_url` and `preview_url` to the person.

An agent that writes pages works best from a bundle kept in its own repository (the page's
Markdown, its metadata and its images), sent as one changeset, so the next refresh starts from the
same source.
