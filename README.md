# Rede Livre

Rede Livre is a self-hosted social network built around forums and newsletters. Each installation is an **instance** with its own address, accounts, moderators and database.

A **Space** is a forum. Start a topic, reply to a particular comment, or sort the board by the last reply to pick up a conversation from last week. A **newsletter** gives longer pieces a home of their own. Readers can catch up from the first unread issue or subscribe to the public RSS feed.

An instance works on its own. If two communities want to share public discussions, their administrators can [connect their servers](doc/federation.md). Rede Livre uses its own federation protocol.

## Run your own instance

You need a domain with HTTPS, PHP 8.2 or newer, and an empty MySQL 8 or MariaDB database. The [hosting checklist](doc/hosting.md) covers extensions, storage and shared hosting.

From a source checkout, run these commands in the directory containing `composer.json`.

```sh
composer install --no-dev --prefer-dist --optimize-autoloader
php scripts/instance.php hosting
bash scripts/setup.sh
```

If you downloaded `RedeLivre-web.zip`, the PHP dependencies are included. Skip the Composer command.

The installer asks for your site address, database credentials and first administrator. It writes `config/app.php` and creates the tables. **Keep the project outside the web root and serve only `public/`.** Once the site opens, sign in and check **Administration → Health**.

[Installation walkthrough](doc/setup.md) · [First hour as an administrator](doc/first-hour.md) · [Updating an existing site](doc/maintenance.md)

## What runs where

PHP serves the website, API and RSS feeds. The browser loads styles, fonts, icons, code highlighting and document previews from your server. A standard installation uses HTTP for chat and notifications. You can [run the WebSocket relay](doc/live.md) if your host allows a long-running process.

| I want to… | Start here |
| --- | --- |
| Change site defaults or appoint a moderator | [Administration](doc/administration.md) |
| Write an issue or manage subscriptions | [Newsletters](doc/newsletters.md) |
| Understand where files are stored | [Attachments](doc/attachments.md) |
| Back up a community and test a restore | [Operations](doc/operations.md) |
| Fix a translation | [Languages](doc/translations.md) |
| Report a security issue privately | [Security](SECURITY.md) |

See the [documentation index](doc/README.md) for the full list. The source checkout includes `CONTRIBUTING.md` with the code map and test commands.

## License

Rede Livre is distributed under [GPL-3.0-or-later](LICENSE). Fonts, icons and bundled libraries have [their own notices](doc/assets.md).
