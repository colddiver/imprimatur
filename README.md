# Imprimatur

Simple CMS designed to be managed by AIs, approved by humans.

AI agents write pages, posts, menus and media as drafts grouped in **changesets**. A person previews the whole site with a changeset applied, edits it in a WYSIWYG editor, and publishes it in one click. The agents can never publish.

- Project page: [www.colddiver.com/projects/imprimatur](https://www.colddiver.com/projects/imprimatur/)
- Architecture: [docs/architecture.md](docs/architecture.md)
- Agent API: [docs/agent-api.md](docs/agent-api.md)
- Stack: CakePHP 5.4, PHP 8.5, SQLite (through the ORM), Markdown, Bootstrap 5.3 (the admin: AdminLTE 4)
- Runs as one Docker image: public site on port 8080, admin and agent API on port 8081
- Imports an existing WordPress site
- License: [AGPL-3.0-or-later](LICENSE)

**Status:** ready to deploy and start migrating. Admin with TOTP sign-in, lockout and password reset by email, roles, changeset review (rendered and Markdown diffs, conflict resolution) and publishing, drag-and-drop page tree and menus, a media library with usage and clean-up; payments such as donations or tips through Stripe Checkout (Admin → Payments, the `payment` component); notifications by email and Telegram, chosen per event in Settings; the agent API ([docs/agent-api.md](docs/agent-api.md)) with an audit log; WordPress import (Admin → Import, `bin/cake wordpress_import`, or the API); nightly backups. WYSIWYG page editor (Milkdown) with a Markdown view. Posts (news, articles) with dates, tags, a `posts` list and an Atom feed per page; a post dated in the future is scheduled and appears on its date. Sites in several languages: each page's translations have their own address (`/fr/`), text and review, with a language menu; the site's fixed texts come in English and French.

## Development

With PHP 8.5 and Composer (no Docker needed), with SQLite in `./data`:

```bash
composer install
cp config/app_local.example.php config/app_local.php   # debug on
bin/cake migrations migrate
bin/cake migrations migrate -p CakeDC/Users
bin/cake setup_link                                     # first admin account
bin/cake server -p 8080                                 # public door
IMPRIMATUR_DOOR=admin bin/cake server -p 8081           # admin door
```

The WYSIWYG editor is a JavaScript bundle, built by the image. To have it in a local checkout
(Node 24), build it once and after changing `editor/`; without it, pages are edited as Markdown:

```bash
cd editor && npm ci && npm run build    # → webroot/js/admin/editor/ (not committed)
npm test                                # round trips: the editor must never change a page
```

Checks, the same ones CI runs:

```bash
composer check      # code style, PHPStan (level 8), PHPUnit
composer cs-fix     # fix code style
bin/check.sh        # all of them, plus PHPUnit on MariaDB and the editor's tests
```

`git config core.hooksPath .githooks` runs `bin/check.sh` before every push.

With Docker: `docker compose up --build` runs the app image as production does, on localhost. `bin/ci.sh imprimatur:local` runs the whole CI (tests on SQLite and MariaDB, image build, smoke test).

How to work on the code, and the rules it follows: [CONTRIBUTING.md](CONTRIBUTING.md).

## Configuration

| Variable | Default | Purpose |
|---|---|---|
| `SITE_URL` | (required in production) | Public address. The public port refuses other Host headers. |
| `ADMIN_URL` | (required in production) | Admin address. The admin port refuses other Host headers. |
| `ADMIN_ALLOWED_NETWORKS` | private ranges | Client networks allowed on the admin port. Loopback is always allowed. Set it to your LAN and VPN ranges, plus the app network's gateway when the reverse proxy is another container on the same host |
| `TRUSTED_PROXIES` | none | Proxies whose `X-Forwarded-For` is believed. For a reverse proxy in another container on the same host: the app network's gateway, which the production files pin (see Deployment) |
| `THEME` | `bootstrap` | Theme when none is chosen in Settings |
| `DATA_DIR` | `/data` in the image, `./data` otherwise | Database, media, cache, backups, generated secrets |
| `DATABASE_URL` | SQLite in `DATA_DIR/db` | Another database, for example `mysql://user:pass@host/imprimatur` |
| `SECURITY_SALT` | generated in `DATA_DIR/secrets` | Set it only to supply your own |
| `BACKUPS_TO_KEEP` | `10` | Pre-migration database copies kept |
| `SMTP_URL` | none | Outgoing email, e.g. `smtp://user:pass@smtp.example.com:587?tls=true`. Enables password reset and notifications by email |
| `MAIL_FROM` | `imprimatur@localhost` | Sender address of those emails |
| `TELEGRAM_BOT_TOKEN`, `TELEGRAM_CHAT_ID` | none | Telegram notifications (changesets to review and published, contact messages, payments), chosen per event in Settings |
| `STRIPE_SECRET_KEY` | none | Needed for payments, which are then turned on in Settings ("Accept payments"). `sk_live_…`, or a restricted key with Products and Prices read, Checkout Sessions write; `sk_test_…` to try it out |
| `STRIPE_WEBHOOK_SECRET` | none | Signing secret (`whsec_…`) of the Stripe webhook endpoint `<SITE_URL>/_stripe/webhook`. Without it, payments don't show up in Admin → Payments |
| `MAP_TILE_URL` | OpenStreetMap's tiles | Tile server of the `map` component (`https://…/{z}/{x}/{y}.png`). Visitors' browsers load the live map's tiles from it (so a privacy policy should mention it); the server also makes each map's still image, shown until the map loads, from a few tiles, once. `none` turns maps off: they become links to the places. Check the tile server's usage policy |
| `MAP_ATTRIBUTION`, `MAP_ATTRIBUTION_URL` | `© OpenStreetMap contributors`, its copyright page | The map data's credit, shown under every map. Change it with the tile server |
| `NIGHTLY_BACKUP_AT` | `03:30` | Time of the nightly database copy (`HH:MM`, container time zone `TZ`) |
| `NIGHTLY_BACKUPS_TO_KEEP` | `14` | Nightly database copies kept |
| `DEBUG` | `false` | Never on in production |

## Deployment

One Docker image runs everything: Nginx and PHP-FPM behind two ports, the public site on 8080
(read-only, served from a page cache) and the admin and agent API on 8081. All state lives in one
directory mounted at `/data`. Every release is published as a public image,
`ghcr.io/colddiver/imprimatur:<version>`, built on GitHub from that release's files after the full
CI passes (`.github/workflows/image.yml`). Use it, or build your own from the `Dockerfile`, and pin
its version in one of these files, whose comments have the install and upgrade steps:

- [`compose.prod.yaml`](compose.prod.yaml): Docker Compose on any host, with values from `.env`
  (copy [`.env.example`](.env.example)).
- [`deploy/truenas-custom-app.yaml`](deploy/truenas-custom-app.yaml): a TrueNAS SCALE custom app
  (Install via YAML).
- [`compose.yaml`](compose.yaml): a local try-out on localhost.

Put a reverse proxy that terminates TLS in front of both ports, and keep the admin port to your
own networks. Both production files pin the app's Docker network: when the proxy runs in another
container on the same host, its requests arrive from that network's gateway, which
`TRUSTED_PROXIES` and `ADMIN_ALLOWED_NETWORKS` must name. Left to Docker, the subnet (and so the
gateway) can change when the network is recreated, and the admin would answer 403.

Every start backs up the database before migrating, and a failed migration stops the container.
Upgrading or rolling back means changing the image version.

## License

Imprimatur is free software under the GNU Affero General Public License, version 3 or later
([LICENSE](LICENSE)). If you run a modified copy as a service for others, you must offer them its
source code.
