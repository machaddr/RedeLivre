# Contributing to Rede Livre

A useful bug report tells us which account was looking at which page. “A Space moderator can see the reply, but its author gets a 404” is enough to start a test. Use fictional names and content. For a security issue, [contact a maintainer privately](SECURITY.md).

## Find your way around

| Change | Start in |
| --- | --- |
| URL, form or API endpoint | `routes/web.php` and `routes/api.php` |
| Request handling and permissions | `src/Controllers/`, `src/Security/` and `src/Core/` |
| Queries and schema | `src/Models/`, `database/schema.sql` and `database/migrations/` |
| Page or shared component | `src/Views/`, `public/assets/css/` and `public/assets/js/` |
| Language or wording | [Translation guide](doc/translations.md) |
| Document previews or uploads | `src/Documents/` and [attachment formats](doc/attachments.md) |

Keep visibility checks consistent across pages, API results, search, counts and downloads. A private topic that disappears from a list can still leak through a notification or a preview. Cover the account that should have access and one that should be refused.

For a schema change, update the empty database schema and add a numbered migration. Explain how to rehearse it and what an operator can safely roll back. Never put a database export in a patch.

## Run the checks

Use a separate checkout with PHP and the extensions from [installation](doc/setup.md), Composer 2, Python 3.10+ and Node.js 22.12+ for the syntax test. No JavaScript dependency install is needed.

```sh
composer validate --strict
composer install --no-dev --prefer-dist --optimize-autoloader
composer audit --locked
php scripts/instance.php hosting
python tests/translations.py --check-coverage
node tests/syntax.mjs
python scripts/package.py
python tests/distribution.py
```

### Test a fresh installation

On Linux, install the MariaDB server and client tools. Run as a regular user. The tests initialise a temporary data directory, use a private socket for administration and start a loopback server on a free port. For tools outside `/usr/bin`, pass `--mariadb-bin /path/to/bin`.

```sh
python tests/release.py
python tests/federation.py
```

On Windows, start the [local preview](doc/setup.md#windows-preview) first or pass `--mariadb-bin` with a portable MariaDB installation. The Windows preview has a separate `php tests/preview.php` check.

The release test installs the web ZIP, checks permissions and upgrades, and tries accounts, reports, attachments and newsletters. Some checks deliberately supply an incomplete schema or repeat setup. A successful test rejects those operations. Use the process exit code to determine whether the run passed.

### Check the interface

Install Playwright in a Python virtual environment. The first command below tests the packaged site with its disposable database. The layout check uses the running preview at `http://localhost:8000`.

```sh
python -m pip install playwright
python -m playwright install chromium
python tests/release.py --browser chromium
python tests/responsive.py --engines chromium --languages en pt ar --report layouts.jsonl
```

For chat delivery, use `python tests/live_delivery.py test_sender test_recipient` with two dedicated preview accounts. This creates a temporary conversation. Keep member data out of screenshots.

## Prepare a patch

Describe the problem, the change and how you tested it. For visible changes, a narrow screenshot often explains more than a paragraph. Include keyboard behaviour and the empty state. Mention any new setting, permission or migration in the relevant [guide](doc/README.md).

## Cut a release

Build from a clean checkout. The package script creates `dist/RedeLivre-source.zip`, `dist/RedeLivre-web.zip` and `dist/SHA256SUMS`. The source archive includes tests and development tools. The web archive includes locked PHP packages. Run the distribution and installation tests against the archives you intend to publish.

```sh
cd dist
sha256sum -c SHA256SUMS
```

Publish those three files together. Keep the release tree, credentials, local backups and deployment-specific tooling separate.
