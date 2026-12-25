# Contributing to Imprimatur

The [README](README.md) covers setup, configuration and deployment, and
[docs/architecture.md](docs/architecture.md) how the parts fit. This file is for working on the
code: the rules it follows, the checks, and what is easy to get wrong.

## How contributions work

Imprimatur is developed in another repository and published here at each release, as one commit
per release, so a pull request is not merged on GitHub. When one is accepted, the change is applied
to the main repository with you credited as co-author (`Co-authored-by`), it ships in the next
release, and the pull request is closed with a link to that release. Issues are welcome as usual.

Contributions are accepted under the project's license, AGPL-3.0-or-later ([LICENSE](LICENSE)).
Before you open a pull request, `composer check` must pass, and a change in behaviour comes with
tests.

## Layout

- `src/`: `Controller` (public), `Controller/Admin`, `Controller/Api` (one namespace per door),
  `Model`, `Service`, and folders by subject: `Site` (site state, rendering, page cache),
  `Markdown` (parser, components, directive syntax), `Payment`, `Contact`, `Import`, `Network`,
  `Http` (the doors), `Command`.
- `templates/`: admin and error views. The public site's views are in the theme,
  `themes/<name>/templates/`.
- `themes/bootstrap/`: the bundled theme. `theme.json`, layouts, one template per component.
- `editor/`: the admin's WYSIWYG editor (Milkdown) and the contact form's widget, built by
  esbuild into `webroot/js/` (not committed).
- `config/imprimatur.php`: every setting read from the environment. `config/permissions.php`:
  who may open which admin page.
- `config/Migrations/`: the schema. There is no other definition of it.

## Rules that keep the code clean

- **Thin controllers.** Business logic lives in services (`src/Service`, `src/Site`,
  `src/Payment`…). Only `src/Model` talks to the database.
- **ORM only.** No raw SQL in the application: `tests/TestCase/Architecture/NoRawSqlTest.php`
  fails the build. Engine-specific code (backups) sits behind an interface. CI runs the tests on
  SQLite and MariaDB.
- **Explicit routes.** No fallback routes. Routes under the `Admin` and `Api` prefixes exist only
  on port 8081.
- **Configuration from the environment.** No config files in production. A new setting goes into
  `config/imprimatur.php`, the README's configuration table, `.env.example`, `compose.prod.yaml`
  and `deploy/truenas-custom-app.yaml`.
- **Content never carries presentation.** No class, style or raw HTML in pages; a new component
  goes into `src/Markdown/ComponentRegistry.php`, the renderer, the editor and a template in every
  theme (the theme contract test checks that last part).
- **Visitors read their own language.** A fixed text on the public site is written in English inside
  `__('…')` in `src/`, or `__d('<folder>_theme', '…')` in a theme, and translated in every
  `resources/locales/<language>/` (the app's `default.po`, the theme's own file);
  `tests/TestCase/I18n/TranslationsTest.php` fails otherwise. The admin is in English, without `__()`.
- **Every bug fix comes with a test.**

## Checks

```bash
composer check      # code style (phpcs), PHPStan level 8, PHPUnit: what CI runs
composer cs-fix     # fix code style
cd editor && npm test   # the editor's round trips: opening and saving a page never changes it
```

`bin/check.sh` runs all of them without Docker: `composer check`, PHPUnit again on MariaDB
(`IMPRIMATUR_MARIADB_TEST_URL`; `SKIP_MARIADB=1` where there is none) and the editor's tests.
`git config core.hooksPath .githooks` makes it a pre-push hook, so a push that would fail stops
before it leaves your machine (`--no-verify` skips it once).

`bin/check.sh` runs all of these at once, plus the tests on MariaDB when you give it a test
database (`MARIADB_TEST_URL=mysql://user:pass@host/imprimatur_test`, or once per clone
`git config imprimatur.mariadbTestUrl …`). A pre-push hook runs it before every push; turn it on
once per clone:

```bash
git config core.hooksPath .githooks
```

`bin/ci.sh <image-tag>` runs the whole CI with Docker: the checks on SQLite and MariaDB, the image
build, and a smoke test of the built image. It runs on every pull request
(`.github/workflows/ci.yml`).

## Easy to get wrong

- **Adding a language:** copy `resources/locales/fr/` and the theme's, translate them, and import the
  spam check's texts in `editor/src/contact.js`. CakePHP caches translations
  (`tmp/cache/persistent/`): `bin/cake cache clear_all` after editing a `.po` file.
- **Editing a migration that hasn't shipped:** the test database (`tmp/tests.sqlite`) and the ORM's
  schema cache (`tmp/cache/models/`) keep the old schema. Delete both, then
  `bin/cake cache clear_all`.
- **Changing a component** changes `editor/test/fixtures/components.json`, which the editor tests
  read; regenerate it and update `every-component.md` and its `.expected.md`.
- **The public door is cached.** Pages are rendered to files on publish and when settings change;
  anything per-visitor on a public page (the contact form, payment buttons) must work on a cached
  page, with no session and no cookie.
- **Two doors, one app:** a new public route needs adding to the public allowlist in
  `config/permissions.php`, and a public `POST` needs its own protection (see the contact form and
  payments controllers), since CSRF tokens exist only on the admin door.
- **Test data uses reserved names:** `example.com` / `example.test` and the documentation address
  ranges (`192.0.2.0/24`, `198.51.100.0/24`, `203.0.113.0/24`).
