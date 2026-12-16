# Choosing a host

A shared plan can run a small Rede Livre instance if it meets the requirements below. A VPS gives you more control over concurrent requests, private storage and the optional relay. A static site host cannot run this PHP application.

## Before you buy a plan

| Ask the provider about | What Rede Livre needs |
| --- | --- |
| Domain and HTTPS | A domain or subdomain at its root path with a valid certificate. Set its document root to the release's `public/` directory. |
| PHP | PHP 8.2 or newer for web requests and CLI jobs. Enable PDO MySQL, mbstring, OpenSSL, GD, Intl, Fileinfo, DOM and standard XML support. |
| Database | MySQL 8 or MariaDB 10.11 / 11.4 with InnoDB and utf8mb4. Grant a dedicated user access to one database, including permission to create tables during installation. Both use PHP’s PDO MySQL driver. |
| Routing | Apache rewrite rules and permission to use the included `.htaccess`, or equivalent server configuration. Forward the Authorization header for authenticated API requests. |
| Installation | A terminal, one-time CLI job or help from the provider to run the installer. The web ZIP includes dependencies. Composer and Node.js are unnecessary on the host. |
| Storage | Persistent private directories for documents, cache, sessions and logs, plus public storage for uploads. Disable script execution in uploads. Check file count, disk quota and backups. |
| Limits | Ask about simultaneous PHP workers, database connections, monthly transfer limits and outbound HTTPS for federation. Check mail delivery if you send email. |

If the host fixes the root at `public_html`, ask whether it can point the domain to `/home/account/redelivre/public` or map `public_html` to that directory. Keep the rest of the project outside the site. Uploading the whole ZIP under a public path can expose private files. A subfolder path such as `example.org/forum` is unsupported.

## Check the plan

Extract `RedeLivre-web.zip` privately. From the extracted directory run

```sh
php scripts/instance.php hosting
```

This checks local PHP and dependencies without creating an account, reading the instance configuration or contacting MySQL. Check the web PHP version and extensions separately in the host panel. [PHP per-directory settings](https://www.php.net/manual/en/configuration.file.per-user.php) depend on the server integration. Verify HTTPS, rewrites, database access and permissions on staging.

Use [installation](setup.md) for a new empty database or [upgrade and rollback](maintenance.md) for an existing site. After setup run `php scripts/instance.php check`. Test sign-in, a reply, a private attachment and an API request on staging before switching traffic.

## Shared plan settings

- Leave `live.enabled` false unless the provider supports a persistent PHP CLI worker and WebSocket reverse proxy. The browser periodically fetches updates over HTTP. Check worker usage with several signed-in members before inviting a larger group.
- Images can be up to 2 MB, documents 5 MB, and audio or video 25 MB. The included web PHP settings request 30 MB uploads and 32 MB POST bodies. The host can override them. The web editor with JavaScript can send [smaller parts](attachments.md) for posts, comments and chats. Test the proxy's request limit separately. Direct uploads still need enough room for the entire form.
- Measure latency with your own database and representative traffic. Local preview timings do not predict the capacity of a particular hosting plan. Move to a plan with more resources if requests routinely queue or hit quotas.

## Test the plan

Use a staging instance with its own database. Send a chat attachment between two accounts, open a private Space, and check a report in Administration. Repeat the test while both accounts are signed in. If the second account waits for the first page to finish, check PHP worker limits with the provider.
