# Operating an instance

Use the [installation guide](setup.md) for a new instance and the [upgrade and rollback guide](maintenance.md) for a running site. Run `php scripts/instance.php check` from the release directory before switching traffic.

## Persistent data

| Location | What to keep |
| --- | --- |
| MySQL | User accounts, posts, membership, permissions, audit events, messages and replies |
| `config/app.php` | Instance identity, database settings, peer credentials and signing secrets |
| `public/uploads` | Existing avatars, banners and public media |
| `storage/documents` | Original documents, conversation attachments and corresponding metadata |
| `storage/sessions` | Private session state for the current deployment |
| `storage/cache` | Rate counters, pending upload parts and relay state |

Pause writes or take a coordinated snapshot of the database and files. Retain dated backups with restricted access. Protect the configuration separately. Test a restore into an isolated copy with outgoing mail and federation disabled. Restore the original public IDs and matching attachment directory together.

Avoid clearing a live cache during an upgrade. It can interrupt uploads and reset rate limits. Check storage use regularly. The application collects private attachment references before deleting a post, Space or final chat and removes the files after the database commit. A rollback keeps the originals. Leaving a chat with other members preserves its history. Files from older releases, manual SQL changes, interrupted cleanup or filesystem errors may remain on disk. Include them in your retention policy and verify references against a backup before removing any. Public media in `public/uploads` has a separate lifecycle.

## After a change

Check public routes, login, a private Space, chat membership, a reply and an attachment download. Use two test accounts for [live updates](live.md). Confirm unread counts catch up after disconnecting and reconnecting a client. Monitor HTTP errors, database latency, failed logins, API limits, free disk space and PHP worker memory. Keep production debug output disabled. Restrict log access and never log authentication headers or message content.

## Updating bundled tools

The web archive includes production Composer dependencies. When building from source, install from `composer.lock` and run `composer validate --strict` and `composer audit --locked`. The client-side syntax highlighter and PDF viewer are served from the instance. Review [assets and credits](assets.md) before updating them. Build from a clean source checkout and check the archive hashes before deploying.
