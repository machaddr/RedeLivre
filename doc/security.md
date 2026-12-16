# Access controls and deployment checks

## Web and API

Serve only `public/` over HTTPS. Keep debug mode off. Deny execution of uploaded files and directory browsing. Keep configuration, session files, private attachments, backups and signing credentials outside the web root. Give the web process write access only where [setup](setup.md) requires it.

Protect cookie-authenticated changes with the session CSRF field. Use the bearer token for API calls, limit scopes to the client's needs and configure allowed browser origins for your deployment. Review token lifetimes, failed login limits and API rate counters in [configuration](configuration.md). Treat logs, access tokens and confirmation headers as confidential.

## Administrators

For privileged API requests the server checks the account’s role, the `admin:access` scope and a short-lived confirmation bound to that access token. Confirm the administrator’s password at `POST /api/v1/admin/session` and send the returned value in `X-Admin-Session`. Confirmation lasts ten minutes.

Test with a regular account, an administrator without the scope, an unconfirmed administrator and two separate administrator tokens. Confirm that a proof issued to one token cannot be reused with another. Keep the instance's site administrator role separate from Space ownership and newsletter management.

## Files and previews

Serve private originals through the application with the appropriate chat membership or post visibility checks. Never expose `storage/documents` as a static directory. Conventional files served directly from `public/uploads` can be read by anyone who knows their URLs. Avoid putting confidential files there.

PDF rendering runs in the browser. The Office reader extracts supported content and embedded images with resource limits. Formatting, fonts, charts and embedded objects can differ. Keep the viewer, PHP libraries and operating system updated. A successful preview provides no assurance that a download is harmless.

## Before opening registration

Use fresh, independent instance secrets and restrictive filesystem permissions. Test restoration, role changes, block and unblock, private Space access, token revocation and attachment access using disposable accounts. Review the [live relay](live.md) and its reverse proxy. Arrange a separate security review for production and repeat the checks after upgrades.
