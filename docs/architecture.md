# Imprimatur: architecture

Imprimatur is a small CMS for sites whose content is mostly written by AI agents and approved by
people. Agents write pages, menus and media as drafts; a person reviews them in a WYSIWYG editor,
previews the whole site with them applied, and publishes. Nothing an agent does goes live without
a person pressing **Publish**.

This document explains the concepts and how the parts fit. The agent API itself is in
[agent-api.md](agent-api.md); installing and configuring is in the [README](../README.md).

## In short

| Topic | Choice |
|---|---|
| Sites | One site per instance. Another site means another deployment of the same image. |
| Stack | CakePHP 5.4 on PHP 8.5, **SQLite** (WAL mode) through the CakePHP ORM, so the database can change later without rewriting queries. Media files on disk. |
| Deployment | One Docker image, used the same way in development, CI and production. |
| Content | Markdown (CommonMark + GFM) with a small set of components written as directives. Raw HTML is off. |
| Editing | **Changesets**: every change is a draft inside a changeset, previewed as a whole site and published in one step. |
| Look | **Content and look are kept apart.** Pages hold only Markdown and semantic components. A theme is one folder that can be swapped without touching a page. |
| People | Several users with roles (Editor, Publisher, Admin). Accounts, login and TOTP come from CakeDC/Users. |
| Agents | One API token per bot. The agent API has no publish operation. |
| Admin access | A separate port, meant to be reachable only from your own networks. |
| Payments | Payment buttons (donations, tips…) through Stripe Checkout, from prices an Admin allows. |

## Changesets

The changeset is the core of the design. It plays the role a pull request plays in Git.

- An agent or a person opens a changeset and adds changes to it: new or edited pages and
  subpages, moved or renamed pages, menu changes, new media versions, removed pages.
- **The live site doesn't change** while a changeset is open.
- A reviewer opens the changeset, browses the whole site in its future state, reads the list of
  changes and a diff per page, edits in the WYSIWYG editor (the edits land in the same changeset),
  then clicks **Publish**.
- Publishing applies everything at once in one database transaction, then rebuilds the page cache.
  A rename, a menu change and a new screenshot never go live half-done.
- **Rollback:** each publish records the state before it. "Revert" creates a new changeset that
  restores that state, which is then published like any other.

States: `open` → `in_review` (the author says it's ready; Publishers are notified) → `published`
or `abandoned`. A published changeset is never edited again.

**Conflicts:** each change records the revision it started from. If another changeset published a
newer revision of the same page in the meantime, Publish is blocked for that page. The reviewer
picks a version, or asks the agent to redo the change on top of the new one.

**Checks before publishing**, shown in the review screen. Errors block Publish, warnings don't:

| Check | Level |
|---|---|
| Conflict with a newer published revision | error |
| Unknown component, invalid component attributes, or a class, id or style attribute | error |
| Internal link to a page that won't exist after publishing | error |
| Image without alt text | error |
| `[TO CONFIRM: ...]` left in the text | error |
| Page with no title or no meta description | warning |
| A translation whose original has changed since, or an image with no alt text in the page's language | warning |
| Slug change (a 301 redirect will be created) | warning |

## Data model

Migrations are CakePHP's. Revisions and media versions are never updated, only added, so the full
history is always there.

| Table | Purpose |
|---|---|
| `nodes` | A page or post: `type`, `parent_id`, `position`, `published_revision_id` (null if never published), `deleted_at`, `language` (null for the site's main one) and `translation_of` (the page it translates). The page tree comes from `parent_id` and `position`. |
| `revisions` | Immutable content of a node: title, slug, Markdown body, excerpt, meta description, Open Graph image, `layout` (an abstract name such as `default`, `landing` or `wide`, which the theme interprets), post date, tags, author (user or bot), and for a translation the original's revision it was made from. |
| `media_assets` | An image or file with a stable name (`app-home-screen`) and its published version. |
| `media_versions` | Immutable file version: SHA-256, original name, type, size, dimensions, alt text and caption (and their translations), focal point (so any theme can crop around the subject), uploader. |
| `menus` / `menu_revisions` | Named menus (`main`, `footer`). A menu revision is a JSON list of entries (page reference or URL, label, children). |
| `changesets` | Title, description, state, author, when submitted and published, by whom. |
| `changeset_items` | One change: its kind (`revision`, `move`, `delete`, `menu`, `media`, `redirect`), the target, the new value, and the base it started from (for conflict detection). |
| `publishes` | One row per publish: changeset, who, when, and the state before it, for rollback. |
| `redirects` | Old path → page or URL, created automatically when a slug or parent changes. |
| `users` | People, in CakeDC/Users' schema: email, name, password hash, TOTP secret, role, active. |
| `bots` | Agents: name, token hash, last use, revoked. |
| `audit_log` | Every write by a user or bot: who, what, when, from which address. |
| `settings` | Site name, languages and the site's texts in each, contact form recipient and retention, payments on or off, the Stripe webhook's last delivery. |
| `payment_prices` | The allowlist of Stripe prices: the key content uses (`tip`), the Stripe price ID, and what Stripe says about it. |
| `payments` | What Stripe's webhook reported: session or renewal, price key, what it was for, page, amount, currency, status, refunds, test or live. Nothing about the person. |
| `contact_messages` | Contact form messages: name (optional), email, subject, message, page, handled. No IP address. Deleted after the retention period. |
| `contact_attempts` / `contact_spent_challenges` | The contact form's spam guard: a keyed hash of each sender's address per attempt (kept one hour), and the proof-of-work challenges already used. |

## Content: Markdown and components

**Why Markdown is the stored format:**

| Format | Security | Agents writing it | Review diffs | Keeps look out of content | WYSIWYG |
|---|---|---|---|---|---|
| **Markdown + components** (chosen) | Safe by construction: raw HTML off, so only what the parser knows can exist | What language models write best, compact | Readable line diffs | Yes, there's nowhere to put a class or style | Needs a clean Markdown round trip in the editor (tested on every build) |
| HTML | Depends on a sanitizer whose allowlist has to be right forever | Fine, but verbose | Noisy | No: classes, styles and wrapper `div`s creep in | Native |
| Editor JSON (ProseMirror document) | Safe by construction | Verbose and error-prone for agents | Hard to read | Yes | Native |

- Parser: `league/commonmark` with GFM (tables, task lists, strikethrough, autolinks), heading
  anchors, and **raw HTML disabled**. Unsafe link schemes such as `javascript:` are refused.
- Internal links point to pages, not paths: `[Pricing](page:12)`. The renderer turns them into the
  current path, so moving a page never breaks a link. `##` and `###` headings get an id from their
  text (`## Plans and prices` → `plans-and-prices`; a repeat gets `-2`), so `[Plans](page:12#plans-and-prices)`
  links to a section, and themes can list a page's sections.
- Images point to media assets: `![Home screen](media:app-home-screen)`. The renderer uses the
  published version on the live site and the changeset's version in preview, so **uploading a new
  version of an image updates every page that uses it** once the changeset is published.
- Components use the generic directive syntax (the one `remark-directive` understands in the
  editor), so the PHP renderer and the editor read the same text:

  ```markdown
  :::hero{image="media:app-hero"}
  # Example App
  Everything a club needs, from registration to payments.
  :::

  :::gallery
  ![Calendar](media:app-calendar)
  ![Payments](media:app-payments)
  :::
  ```

Components describe **what** something is, not how it looks: attributes are semantic
(`variant="warning"`, `columns="3"`), never class names or styles. Generic attributes such as
`{.class}`, `{#id}` or `style` are refused by the checks. The list is in
`src/Markdown/ComponentRegistry.php`; each component is a renderer extension and an editor block
in the core, plus a template in each theme:

| Component | Use |
|---|---|
| `hero` | Page header with an image and a call to action, optionally an app icon above the title |
| `gallery` | Screenshots and photos in a grid, or as thumbnails (`size=small`); each opens full size in a lightbox, as do big images in the text |
| `cards` / `card` | Feature lists |
| `split` | Text beside an image, the image left or right (`side`) |
| `callout` | Note, tip, warning |
| `button` | A link styled as a button, or with `disabled` a greyed-out "Coming soon" button; `image` shows an image from the media library instead (a store's official badge) |
| `tabs`, `accordion` | Tabbed and collapsible sections |
| `video` | Self-hosted video (MP4) from the media library, loaded only when played if it has a poster |
| `download` | A file from the media library (a PDF…) as a card with its type and size |
| `embed` | A YouTube or Vimeo video, loaded only when the visitor clicks (see below) |
| `map` / `pin` | Places (`lat`, `lon`, a label each) on a live map (Leaflet, OpenStreetMap), a still image until it loads |
| `contact-form` | The contact form, at most one per page |
| `payment` | A payment button through Stripe Checkout |

**Page patterns** (`App\Site\PagePatterns`) give a kind of page a structure, as data: its layout,
the short intro allowed after its opening, its standard `##` sections in order (which are required,
what each holds), where other sections may go, and a Markdown skeleton. The first is the app or
product page: a hero with the app icon, an optional intro (up to three paragraphs or callouts),
then What it is (optional), Features (cards), Screenshots (a gallery, optional), Requirements (a
list) and Privacy (a link to the policy page), with any other section (a quick start, open source,
references) anywhere after Features. Requirements and Privacy are required only of an App Store
app, which the page shows the way a visitor sees it: its hero button mentions the App Store (label
or `apps.apple.com` address). Self-hosted software, whose button leads to its source or service,
may leave them out; a second pattern for it would have repeated the first except for that, and
would have needed the same button test to tell them apart. Agents start from the skeleton
(`patterns` in `GET /api/site`); in Admin, a new page can "start from" it. Pages don't record a
pattern: one recognises its pages by how they open (a hero with an icon), and the checks before
publishing warn where such a page drifts from it (a missing section, a long intro, a section before
Features, standard sections out of order, a section without what it should hold, another layout).

## Media

- Uploaded by an agent (API) or a person (admin). Each upload is a new **version** of an asset,
  inside a changeset. The live site keeps serving the published version until the changeset is
  published.
- Storage is content-addressed: `media/<sha256-prefix>/<sha256>.<ext>`. An identical file is never
  stored twice.
- On upload: the real file type is checked (not the extension); only images (JPEG, PNG, WebP,
  AVIF, GIF, and SVG run through a sanitizer), PDF and MP4 are allowed; **EXIF is stripped**
  (including GPS). Responsive variants are generated at the widths the themes ask for.
- Public URLs contain the hash, `/m/<hash>/<name>-960.webp`, so they can be cached forever.
- **Draft versions are never at a public URL.** They're served only on the admin port, for
  preview.
- The admin shows each asset's history, where it's used, and unused assets. Admins can delete old
  versions, and media that nothing uses (one at a time or by selection). That isn't a changeset,
  since the live site doesn't change; media on a live page or needed by an open changeset can't be
  deleted. Agents can't delete media.

## Doors, roles and sign-in

The app listens on two ports. The public one has few writes: the contact form, which can only add
a message to the admin's inbox, and payment buttons, which can only send a visitor to Stripe and
record what Stripe reports.

| Door | Port | Who | Can do |
|---|---|---|---|
| Public site | 8080 | Everyone | Read the published site, send the contact form, start a payment (`POST /_pay`), deliver a Stripe event (`POST /_stripe/webhook`). Nothing else. |
| Agent API | 8081 | Bots with a token | Read the published site and its structure. Create, edit and submit **its own** changesets, upload media versions. No publish, no user or settings access, no access to other authors' changesets. |
| Admin | 8081 | People with an account | Depends on the role, below. |

Routes under the `Admin` and `Api` prefixes don't exist on 8080. On 8081 the app also checks the
client address itself against `ADMIN_ALLOWED_NETWORKS` (believing `X-Forwarded-For` only from
`TRUSTED_PROXIES`), so a reverse proxy mistake doesn't expose the admin.

**Why a separate admin port as well as accounts:** CakeDC/Users decides *who* someone is. The
admin port decides who can even *reach* the login page. From the internet, the login, the agent
API and every admin route don't exist, so a weak password, a phishing attempt or a future
vulnerability in the login code can't be used from outside.

| Role | Can do |
|---|---|
| Editor | Create and edit changesets, edit drafts in the editor, upload media. Can't publish. |
| Publisher | Everything an Editor can, plus publish and revert. |
| Admin | Everything, plus users, bots, settings, payments, and deleting old media versions and unused media. |

A setting (off by default) can require that a person's own changeset be published by **someone
else**. Bot changesets can always be published by any Publisher.

Accounts and sign-in use **CakeDC/Users** rather than code written here:

- Email and password, with **TOTP required** for every account.
- Password reset by email when SMTP is configured (the link works once, and TOTP is still asked),
  lockout after failed sign-ins, no "remember me".
- **No self-registration and no social login.** An Admin creates accounts.
- Roles through RBAC rules in `config/permissions.php`, tested like any other code.

Sessions use secure, HTTP-only, SameSite=Strict cookies, and every admin form has CSRF protection.
The public door sets no cookie at all.

Bots aren't user accounts: they authenticate with a bearer token against the `bots` table. One
token per bot, shown once, stored as a hash, revocable in the admin, with its last use shown.
Every call is in the audit log.

## Agent API

JSON over HTTPS on the admin port, `Authorization: Bearer <token>`. An agent reads the site
(`GET /api/site` returns the page tree, menus, media, components, prices and the writing rules),
opens a changeset, fills it with pages, moves, deletions, menus and media, and submits it for
review. A person then reviews and publishes it in the admin. The full reference is
[agent-api.md](agent-api.md).

Notifications: when a changeset is submitted or published, and when the contact form receives a
message or a payment arrives. Settings chooses, for each of these, email (to the address set there,
when `SMTP_URL` is set), Telegram (a bot posting to one chat: `TELEGRAM_BOT_TOKEN`,
`TELEGRAM_CHAT_ID`), both or neither. Telegram gets a link and nothing personal; by default
everything goes to Telegram and contact messages by email too.

## Admin

- **Changesets:** open, in review and recent publishes, with author, checks and number of changes.
- **Review:** the list of changes, a diff per page (rendered and Markdown), old and new images side
  by side. Preview, Edit, Publish, Abandon.
- **Preview:** the real site rendered with the changeset applied, on the admin port, with a banner.
- **Editor:** a WYSIWYG Markdown editor (**Milkdown**, on ProseMirror and remark) with a toggle to
  the Markdown source. Components show up as blocks with a settings form built from the component
  registry; media are picked from the library. Opening a page and saving it without editing keeps
  the Markdown byte for byte; an edited page is saved in a canonical form.
- **Structure:** a drag-and-drop page tree and menu editor, whose changes go into a changeset.
- **Media library**, contact form **messages**, **users and bots**, **audit log**, **settings**,
  **payments**, **import** (WordPress) and **system** information (versions, migrations, disk space,
  backups, packages; no secrets).
- The admin has its own look, AdminLTE 4 on Bootstrap 5.3 with Bootstrap Icons and the Source
  Sans 3 font, all served from `webroot/` (no CDN), independent of the public theme, so changing the
  site's theme never breaks the admin. A sidebar groups the pages by subject (content, visitors,
  site, access, system) and flags what needs attention with badges: changesets ready for review,
  pages changed in one's changeset, messages to handle, and payments received lately (the period
  is a setting). `/admin` is an overview; the changesets are listed at `/admin/changesets`. The editor is the only part that needs a JavaScript build,
  done in the image's `assets` stage, so neither Node nor npm ships in the image.

## Themes: content and look kept apart

**A page never knows what the site looks like.** Changing the look means changing or switching the
theme; no page is rewritten or re-published.

Content may contain Markdown, the components with their semantic attributes, `page:` and `media:`
references, and an abstract layout name per page. Raw HTML is off, so nothing else can get in, and
agents can't put presentation into a page even by mistake.

A theme is one folder, `themes/<name>/`:

| Part | Holds |
|---|---|
| `theme.json` | Name, version, the layouts it offers (at least `default`, `landing`, `wide`), each with what it is for (shown in the page editor and to agents) and the view template that arranges it, the image widths its templates use, menu locations, and the colours an Admin may change (`colors`) |
| `templates/layout/` | The page shells: header, navigation, footer, and where the content goes; `error.php` for error pages |
| `templates/element/components/` | One template per component. A template receives data (resolved image URLs and sizes, alt text, page links, attributes), never pre-built markup, so it decides all of the HTML. |
| `templates/element/` | Shared parts: the document shell, header, footer, images, the preview banner |
| `templates/Site/` | The view templates the layouts wrap: one per kind of page (`page`, `landing`…, named in `theme.json`), and the 404 |
| `templates/Error/` | `error400.php` and `error500.php`: the public site's error pages, found before the app's by CakePHP's theme lookup |
| `resources/locales/` | Its fixed texts in other languages, one folder per language (`fr/bootstrap_theme.po`). Templates write them in English, with `__d('<folder>_theme', …)` |
| `webroot/` | CSS (starting from design tokens as CSS custom properties), icons, the small JS a theme needs |

A theme follows CakePHP's conventions: it is a theme plugin, so its templates override the app's;
a page is a view template (`templates/Site/`) inside a layout (`templates/layout/`), assembled from
elements; and templates use CakePHP helpers: the app's `ImageHelper` for responsive images, and
CakePHP's `BreadcrumbsHelper` and `HtmlHelper`.

The core renders Markdown to plain semantic HTML and calls the theme's template for each component
and layout. Besides the content, a page's view template gets `toc` (its `##` and `###` headings
outside components, with their ids) and `guide`: when the page sits in a line of pages with its
layout, the top one's pages in reading order and the pages before and after this one. The bundled
theme's `manual` layout shows both. Plain elements are styled through element selectors under one wrapper class
(`.content`), so no class ever appears in the content.

- **A theme contract test** renders a fixture site that uses every component and layout with each
  theme, and fails if a template is missing. A theme is complete or it doesn't build.
- **Design tokens first.** Most look changes (colors, fonts, spacing, radius, light and dark mode)
  are edits to CSS custom properties. A deeper redesign changes templates. Neither touches content.
- **A few colours an Admin may change** (Settings → Colours): a theme declares them in
  `theme.json` (`colors`: label, default, the colour it must read against, and the CSS variables
  each one drives in light and dark mode, through steps such as `darker 20`, `mix accent 70` or
  `readable #061526`). `App\Theme\ThemeColors` computes the variables, the `ThemeHelper` writes
  them in a `<style>` after the theme's stylesheet, and a colour that reads below 4.5:1 is
  refused. Only changed colours are written, so an untouched theme renders as before. The
  bundled theme offers the accent (links, buttons, pins), the header and footer, and the headings.
- **Images adapt to the theme.** Content says which image; the theme says at which widths and how
  to crop it, from the stored focal point. Variants are generated for every theme's widths, so
  switching or previewing a theme never meets a missing image.
- **Switching themes** is a setting. The whole site can be previewed in another theme on the admin
  port first; switching rebuilds the page cache.
- **Themes are code, not content.** They change through pull requests. The agent API can't change
  themes or settings. Themes can't add routes or run outside code.

The bundled theme, `bootstrap`, uses Bootstrap 5.3's precompiled CSS and JS (no Sass or Node build,
no jQuery), light and dark mode following the system, the system font stack and Bootstrap Icons.
Its JS is loaded only on pages with a component that needs it.

## Public site

- **Fast:** each publish renders every page to HTML files. nginx serves those files directly and
  falls back to PHP only for what isn't cached, so for the visitor it's a static site.
- **Mobile first**, responsive images (`<picture>`, `srcset`, width and height set, lazy loading
  below the fold).
- **Accessible:** semantic HTML and landmarks, a skip link, visible focus, contrast checked in the
  tokens, `prefers-reduced-motion` respected, alt text required, keyboard-usable widgets.
- **Basics:** clean URLs from the page tree (`/apps/example-app/`), `sitemap.xml`, canonical URLs,
  Open Graph and meta description per page, a 404 page, and 301 redirects from old paths.
- **Posts** (news, articles, stories) are nodes of type `post` under the page that lists them,
  written and published through changesets like a page, with a date (UTC; the moment it was
  written when none is given) and tags. They aren't subpages: the parent's subpage list, the
  manual's chapters and the breadcrumbs' siblings leave them out. The `posts` component lists
  them newest first, by default those of the page it is on (`from` another page, at most `limit`,
  one `tag`), with date, excerpt, tags and the Open Graph image as a thumbnail. The bundled
  theme's `article` layout shows a post's date and tags and links to the newer and older one.
  A page with posts gets an Atom feed at `<page path>feed.xml` (the newest 20, with excerpts),
  written at publish beside its `index.html` and linked from the page and its posts; it needs
  `SITE_URL`.
- **Scheduled posts:** a post dated in the future can be published now and appears on its date.
  Until then the live site leaves it out entirely: no page (404), no entry in lists, the feed or
  the sitemap, no newer/older link, and a menu entry or `page:` link to it is hidden or leads
  nowhere. The live site is the published state "as of now" (`SiteStateFactory::live()`); the
  admin, the agent API (`scheduled: true` in `GET /site`) and changeset previews see every post,
  and a preview of a scheduled post says when it goes live. The page cache records the date of
  the next scheduled post outside the served directory, and the scheduler rebuilds the cache once
  it has come (checked every minute), so a post appears within a minute of its date. The checks
  warn about a scheduled post, about links to one and menu entries pointing at one, and about a
  live post whose new date takes it off the site until then.
- **Several languages:** Admin → Settings lists the site's languages (`App\Site\Languages`), the
  main one first. A translation is a page of its own (`nodes.language`, `nodes.translation_of`), so
  it has its own address, revisions, review and revert; both are set when it is created and never
  change. CakePHP's Translate behaviour wasn't used for content: it keeps translations beside the
  record they belong to, outside the revisions a changeset publishes. The main language's
  addresses have no prefix and the others' do (`/fr/`), so adding a language moves nothing. Settings
  refuses a change that would (another main language, or removing one, while pages depend on it).
  A page has only the languages it was translated into: the header links to those versions, and
  `hreflang` tells search engines. `page:<id>` leads to the reader's language when that page has
  it, else to the page itself. The site's name, tagline and footer have a text per language, and
  each menu a version (`main-fr`); until it has entries, the main language's menu is shown,
  leading to the translated pages. Visitors aren't sent to a language by their browser's
  settings: pages are cached files, the same for everyone.
- **Fixed texts follow the page's language** ("Coming soon", the contact form and its messages,
  error pages, dates, amounts, file sizes), through CakePHP's I18n: `App\Site\SiteLocale` sets the
  locale while a page renders and puts the app's back after, so the admin, emails to the owner and
  logs stay in English. French is included; in a language without a translation file, these texts
  are in English, with that language's dates and numbers.
- **Translations that fall behind are shown.** Each revision of a translation records the original's
  revision it was made from (`revisions.translated_revision_id`). When the original's title,
  content, excerpt or meta description has changed since, `App\Service\TranslationStatus` marks it:
  in the page tree, on the page's form with what changed, in the checks and in the agent API.
  Editing it isn't enough to clear that (it may be a typo): someone says that it matches the
  original again.
- **Images have texts per language** (`media_versions.translations`): alt text and caption, each the
  main language's until translated. Alt text written on a page is in that page's language.
- **Error pages look like the site:** on the public door, the `ErrorController` renders CakePHP's
  error templates with the active theme (with debug off), so a 404 or a 500 has the site's header,
  footer and colors. If the site can't be loaded, the app's plain page is used: an error page never
  fails. Each publish also writes the theme's 500 page to `50x.html`, which nginx serves when PHP
  doesn't answer.
- **Other sites, only where a component needs them.** A page loads the site's own files, except:
  - A `map` is live: the visitor's browser loads tiles from `MAP_TILE_URL` (OpenStreetMap's by
    default) when the map comes into view, so a page with a map tells the tile server the
    visitor's address; a privacy policy should say so. Before that, it is a still image made by
    the server when a page is rendered
    (`App\Map\StaticMap`): the zoom that fits the pins (or the one given), the tiles around them
    from `MAP_TILE_URL`, fetched once, the pins drawn on top, numbered when there are several.
    The image is kept in `DATA/cache/maps`, named by a hash of the pins, zoom and tile server, and
    served at `/_map/<hash>.webp`. The places are listed under it, each linked to OpenStreetMap,
    with the map data's credit. The theme's script turns it into the live map once it is in view
    (Leaflet, bundled into the app's `/js/site/map.js` and `map.css`, loaded only on pages with a
    map); without JavaScript the image and the links remain. If a tile can't be had at
    render, there's no half map: the page lists the links alone, and the preview warns.
    `MAP_TILE_URL=none` turns maps off. Each render marks the images it uses; after every page
    cache rebuild, images no page has used for a week are deleted.
  - `video` plays an MP4 of the media library. With a poster nothing of it loads until it is played
    (`preload="none"`), and the poster's size keeps its place on the page; without one the browser
    reads the video's size and first frame. Seeking needs Range requests (206): nginx answers them
    for published files on both doors (`bin/smoke-test.sh` checks), PHP for drafts in a preview.
  - `embed` accepts only a YouTube or Vimeo address (`App\Markdown\VideoUrl`), never embed code.
    Until the visitor clicks, the page shows the title over a poster from the media library (or a
    plain panel); the click replaces it with the player, from youtube-nocookie.com or Vimeo with
    "do not track". Without JavaScript the panel is a link to the video's page.
- **Budget:** under 100 KB of HTML, CSS and JS per page (compressed, images excluded).

## Contact form

The `contact-form` component puts a form on a page:
`::contact-form[Send]{privacy="page:8" subject=privacy}`. The label is the send button's text,
`privacy` the policy linked from the consent line, `subject` the subject selected at first.

- **Fields:** name (optional), email, subject (general question or privacy request), message, and
  a line saying what happens to the message, with the policy and the retention period. Every field
  is checked on the server.
- **Routes:** `POST /_contact` on both doors. Page slugs can't contain `_`, so no page can take the
  path. `GET /_contact/challenge` gives the spam check's challenge; `GET /_contact/sent/{page}`
  shows the page with its "thank you", after a 303.
- **Spam protection, with no third party and no cookie:**
  - **ALTCHA proof of work:** the browser fetches a signed challenge and spends a second or two
    solving it. Each solution is accepted once and expires after an hour.
  - **Minimum fill time:** a form sent less than 3 seconds after its challenge is refused.
  - **Honeypot:** a hidden field; when it's filled in, the sender sees the usual "thank you" and
    nothing is kept.
  - **Rate limit:** 5 submissions per hour per address (an IPv6 /64 counts as one). Only an HMAC of
    the address is stored, for that hour.
- **CSRF:** the form is on cached pages, which can't carry a session token. The signed, single-use
  challenge plays that part, and a post whose `Origin` or `Referer` names another host is refused.
- **Delivery:** every message is saved, then, as chosen in Settings, announced on Telegram (subject
  and a link) and emailed to the address in Settings, with the sender as Reply-To. That address never
  appears on the site. A failed notification never loses the message.
- **Messages** are deleted after the retention period set in Settings (90 days by default).

## Payments

Payment buttons for donations, tips and the like, through **Stripe Checkout**, so card data never
touches the server.

- **On or off in Settings** ("Accept payments", off by default). Off: buttons are left out of the
  pages (the checks warn without blocking a publish), `POST /_pay` refuses, and the agent API says
  `payments_enabled: false`. Pages keep their buttons, so turning it back on brings them back. The
  webhook keeps recording renewals and refunds.
- **Prices live in Stripe.** In Admin → Payments, an Admin allows a Stripe price under a short key.
  Its product name, amount (or "customer chooses"), currency and interval are read from Stripe,
  never typed. A key can be pointed at another Stripe price, which is how an amount changes and
  how a site goes from test to live without touching a page. Fixed, "customer chooses" and
  recurring (subscription) prices are accepted; tiered and metered prices aren't.
- **The `payment` component** names a key and what the payment is for:
  `::payment[Give monthly]{price="monthly" for="donation"}`. `for` is read from the page, never
  from the form; it appears in the thank-you, the Payments list and notifications, and a donation
  makes Stripe's button say "Donate". The checks refuse a key that isn't allowed or a price no
  longer active. So **an agent can't change what people pay** or where the money goes: it can only
  pick from the list.
- **The button is a plain form** on the cached page that posts the page and the key. `POST /_pay`
  checks that the page is live and has a button for that key, that the post came from this site,
  and a rate limit, then creates a Checkout Session and redirects to Stripe.
- **The webhook**, `POST /_stripe/webhook`, checks Stripe's signature and records completed
  checkouts, renewals and refunds. Imprimatur's sessions carry the site's host in their metadata;
  events about anything else on the Stripe account are acknowledged and ignored, so an account can
  be shared. Each event can arrive twice without effect.
- **Privacy:** only amounts and Stripe's ids are kept, never the person's name, email or card.
- Stripe is called with CakePHP's HTTP client, without the Stripe SDK.

## Code

**CakePHP** because it is MVC with strict conventions and few dependencies, its ORM supports
SQLite, MySQL/MariaDB, PostgreSQL and SQL Server, and its migrations are database-neutral.
Laravel brings many more packages and more magic; Symfony with Doctrine more code and
configuration for the same result; a micro-framework would leave validation, forms, CSRF,
authentication and migrations to assemble and secure by hand.

| Layer | Holds | Rule |
|---|---|---|
| `src/Model` | Data access, validation, associations | The **only** place that queries the database. |
| `src/Service`, `src/Site`, `src/Payment`, `src/Contact`… | Business logic: changesets, checks, publishing, media, rendering, the page cache, payments | Controllers and commands call these, never several tables directly. Publishing lives in exactly one place. |
| `src/Markdown` | The `league/commonmark` setup and the component extensions | No database access; components get resolved data passed in. |
| `src/Controller`, `src/Controller/Admin`, `src/Controller/Api` | One namespace per door | Thin: read the request, call a service, render. |
| `templates/` | Admin views, and the plain error page used on the admin door and as the fallback. The public site's views, its error pages included, come from the active theme. | No logic beyond display. |
| `src/Command` | CLI: setup link, cache rebuild, backups, scheduler, WordPress import | Same services as the web side. |
| `tests/` | PHPUnit, organised like `src/` | Every bug fix comes with a test. |

### Database portability

Moving from SQLite to MariaDB or PostgreSQL should mean changing `DATABASE_URL`, nothing else.

- All queries go through the ORM. **No raw SQL** in the application; a test fails the build if
  any appears outside migrations.
- The schema exists only as migrations with portable column types. No SQLite-only features.
- JSON columns use CakePHP's `json` type, and the app never queries inside them.
- What differs between databases sits behind one interface each (backups: `VACUUM INTO` for SQLite,
  a dump for the others).
- Timestamps are stored in UTC.
- CI runs the tests on SQLite **and** MariaDB.

## Container

The image is the product: the same image runs the tests in CI, a local copy and production.

- A multi-stage `Dockerfile`: `assets` (Node builds the editor bundle and the site's small
  scripts; only the built files leave the stage), `vendor` (Composer, production dependencies
  only), and `app` (PHP-FPM with nginx and supervisord), last, so a plain `docker build .` produces
  it. A `ci` target adds the test tools.
- nginx has two server blocks: **8080 public**, which serves the page cache and `/m/` media files
  from disk and passes the rest to PHP with only the public routes allowed, and **8081 admin and
  agent API**.
- OPcache with timestamp checks off, since the code never changes inside a running container.

| Requirement | How |
|---|---|
| Non-root | Runs as any unprivileged UID/GID. Ports are above 1024. nginx, PHP-FPM and supervisord write their runtime files under `/tmp`. |
| One volume | All state lives under **`/data`**: `db/`, `media/`, `cache/`, `backups/`, `secrets/`. The rest of the filesystem can be read-only, with `/tmp` as a tmpfs. Snapshots of that one directory back up everything. |
| Configuration | Environment variables only (README § Configuration), with defaults so a first start needs almost nothing. |
| Network | A reverse proxy in another container on the same host reaches the app from the Docker network's gateway, so `TRUSTED_PROXIES` and `ADMIN_ALLOWED_NETWORKS` name that address. The production compose files pin the network's subnet: left to Docker, a recreated network can get another subnet, the gateway moves, and the admin answers 403. To change it without locking yourself out, add the new gateway next to the old one in both variables first, and remove the old one once the admin answers. |
| Secrets | If `SECURITY_SALT` isn't set, the first start generates it into `/data/secrets/` (mode 600) and reuses it afterwards, so a redeploy never logs everyone out. |
| First start | The entrypoint creates the directories, runs the migrations and starts the services. While no account exists, it prints a **one-time setup link** to create the first admin (with TOTP), valid for an hour; `bin/cake setup_link` prints a new one. |
| Upgrades | Before migrating, every start copies the database to `/data/backups/` (the last 10 are kept). A failed migration stops the container instead of starting on a half-migrated database. A nightly copy is written there too. Rollback is the previous image tag plus that copy. |
| Health | `GET /healthz` on both ports (database reachable, `/data` writable, cache present), used by the image's health check. |
| Logs | Everything to stdout and stderr. The audit log stays in the database. |
| Shutdown | supervisord passes `SIGTERM` on and PHP-FPM finishes requests in progress. SQLite in WAL mode is safe if the container is killed. |

Production pins an image version, never a moving tag; upgrading or rolling back means changing that
one line. The deployment files are listed in the README.

## Importing from WordPress

Admin → Import, `bin/cake wordpress_import` or the agent API read a WordPress export (WXR, or
JSON), convert HTML to Markdown, import the images into the media library, and create
one changeset with the whole site, with the old URLs as redirects. It is reviewed and published
like any other changeset.

## Not built yet

- **More for posts:** pagination of a long list, a page per tag. No comments.
- **Selling things** (a `buy` component with delivery of what was bought).
