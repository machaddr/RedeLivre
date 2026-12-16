# Updating a running instance

Treat the code, database and attachments as one release. Keep the old code and [a tested backup](operations.md) until you have checked the new site with real requests.

## Rehearse on a copy

1. Extract the new release into a separate directory. For a Git checkout, install the locked packages with `composer install --no-dev --prefer-dist --optimize-autoloader`.
2. Copy your configuration to staging. Give it a staging address, a restored database and its own file storage. Keep outgoing delivery and scheduled jobs off. Review changes in [the example configuration](../config/app.example.php). A generated config reads defaults from the release it runs with.
3. Run `php scripts/instance.php check`. The check looks for expected tables, columns and report targets. Check indexes and constraints separately.
4. Review the migrations below against the staging database. Apply only those it needs, in order. Check again and try sign-in, a reply, an older upload, a chat and a report.

## Database changes

Fresh installations already include these changes. Never import `database/schema.sql` over a running instance.

| File | When it applies |
| --- | --- |
| [001](../database/migrations/001_chat_cursor.sql) | Optional on older sites. Check `SHOW INDEX FROM chat_messages` for an index beginning with `chat_id, id` before adding one. Building an index can lock a large table. |
| [002](../database/migrations/002_content_reports.sql) | Create the moderation queue if `content_reports` is missing. |
| [003](../database/migrations/003_report_timeline.sql) | Add member follow-ups and progress history in `content_report_events`. |
| [004](../database/migrations/004_profile_reports.sql) | Extend the supported report targets to include profiles. |

For example, on a staging database that already has the two report tables but lacks the profile target, run the following from the new release.

```sh
mysql -u community_app -p -h 127.0.0.1 community_staging < database/migrations/004_profile_reports.sql
php scripts/instance.php check
```

## Switch the site

Pause writes, scheduled jobs and the relay. Let active requests finish. Take a final backup, apply the migrations you rehearsed, and connect the new release to production configuration and persistent storage. Preserve the hostname, instance identity, signing keys and session settings. Check the permissions on `storage/documents` and `public/uploads`.

Run the check again. Point the domain at the new `public/` directory, reload PHP workers and test the site before allowing writes. Resume scheduled jobs and the relay. Check **Administration → Health** and the error logs.

## Roll back

Pause writes before switching the web root and config back. Restart workers with the old release. Preserve new uploads and both report tables. Older versions can ignore the tables, but dropping them loses reports and decisions. Restore an older database only after accounting for later writes. An isolated restore lets you compare the two copies first.
