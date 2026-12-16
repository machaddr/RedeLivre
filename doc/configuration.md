# Configuring an instance

The installer writes `config/app.php` once. It loads [app.example.php](../config/app.example.php) and replaces selected settings in each section. Edit the values in `config/app.php`. Editing the example can change defaults for future installations and a release update can overwrite it.

Keep a private copy before editing. The file contains database credentials and signing secrets. There is no `.env` loader. Check your syntax, then check the instance from the project directory.

```sh
php -l config/app.php
php scripts/instance.php check
```

Reload PHP workers if your host caches PHP files. Restart the optional relay after changing its settings.

## Site identity

| Setting | What to put there |
| --- | --- |
| `app.name` | The name members see on the site. |
| `app.base_url` | The full HTTPS origin, with no trailing path. |
| `app.default_locale` and `app.default_timezone` | The starting language and time zone. Review instance defaults in Administration as well. |
| `app.supported_locales` | The mapping of language codes to names in [languages.php](../config/languages.php). |
| `app.debug` | Keep this false on a public server. |
| `federation.node_id` and `federation.public_url` | The hostname and canonical origin used for [federation](federation.md). Choose them before accepting members. |
| `mail.sender` | The public contact used by the federation manifest. Setup uses `postmaster@` followed by the site hostname. |

The `database` section uses `host`, `port`, `name`, `user`, `password` and `charset`. Keep `utf8mb4` so posts can contain characters from different scripts. Use a separate database account for each installation.

## API signing key

A fresh installation generates `api.token_secret`. If **Administration → Health** flags the key on an older site, check for a missing value, a placeholder containing `CHANGE_ME` or a value shorter than 32 characters.

Generate a replacement on a private terminal. The command prints a secret. Keep it out of screenshots, shell transcripts, support tickets and Git.

```sh
php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
```

Save the result once in the `api` section as `token_secret`. A call to `random_bytes` inside the configuration would change the key on each request. Preserve the other fields. Run the two checks above and refresh Health. Clients using bearer tokens will need to sign in again. This change leaves browser sessions and member passwords alone.

## Access and sessions

- Keep `security.session_name` distinct for each installation. Store `security.session_path` outside the web root. Changing either can end existing sessions.
- Review `security.max_login_attempts` and `security.login_attempt_window_seconds` before opening registration.
- Use `api.token_ttl_hours` and `api.max_tokens_per_user` to control token lifetime and count. The defaults are 720 hours and five tokens per account.
- The API uses `api.requests_per_minute` and `api.rate_limit_storage` for throttling. Keep this directory private and writable. Restrict `api.allowed_origins` to the browser origins that need access.
- Keep the API, federation and live update secrets independent. Follow [the pairing procedure](federation.md) before enabling a peer.

## Files and live updates

Keep `storage/documents` private. The web server can serve files in `public/uploads` directly. Back up both locations with the database. Review [attachment limits](attachments.md) and check what the web server actually accepts.

The `live` section holds the optional relay URL, port, marker and secret. Leave `enabled` false until you have a [running worker and reverse proxy](live.md).
