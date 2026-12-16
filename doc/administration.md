# Running an instance

Open **Administration** from the account menu. If someone just granted you access, sign in again. The server checks your role on every request.

## Appoint another administrator

1. Have the person register an account on this instance. Verify their username with them.
2. Open **Directory → Members** and search for the username. Check the handle and the instance name.
3. Choose **Grant administrator access**. Type the exact username without the leading @. Enter your own administrator password, then submit.
4. Ask the new administrator to sign in again. Open the activity log to confirm the change.

Administrators can appoint others, change instance defaults, manage federation peers and moderate members and content. For someone who only needs to run a Space, use that Space’s management page.

To withdraw access, choose **Remove administrator access** on the same entry. Both actions revoke the affected member’s existing web sessions and API tokens. Role changes leave their posts and membership intact. The activity log records the actor and target. A role change requires a second active administrator for the target to be removed. You cannot remove yourself. Remote profiles, inactive members and members serving a ban cannot acquire the role. Remove the role before banning an administrator.

## Read the overview

Choose 7, 30 or 90 days. The large figures count the records currently included. Select a figure to compare additions with the preceding period. The current period includes today in UTC, so the final day may be incomplete. Removing a record can change those historical counts. The website offers the chart and daily values as downloads.

## Check the instance

On the website, open **Administration → Health**. Refresh to take a new snapshot. Filter for checks that need attention and expand a row for a suggested next step. The checks cover database access and schema, storage, PHP limits, session settings and optional services. The live connection label describes the current browser. A working HTTP fallback can keep chat and notifications running when the WebSocket relay is unavailable.

Administrators can download a JSON report. It contains operating details, including software versions and storage capacity. Review it before sharing it with support. The report excludes credentials, connection strings and absolute paths.

This page depends on a working web application, administrator session and database. During an outage, use `php scripts/instance.php check` from the installation directory and consult the host's PHP and web server logs. See [Operations](operations.md) for backup and recovery.

## API clients

Use HTTPS and the same confirmed token described in [Access controls](security.md). Search with `GET /api/v1/admin/directory?group=members&q=alice`. Use the numeric member ID returned in the directory. Only offer role actions when `can_manage_role` is true.

Send `POST /api/v1/admin/members/{id}/role` as JSON with `action` set to `grant` or `revoke`, `confirm` set to the exact username and `password` set to the administrator’s current password. Keep credentials, bearer tokens and confirmation headers out of logs. On a conflict, refresh the directory and ask the operator to review the current role. Never retry a role change automatically.

## Reports

On another member’s profile, a post, comment, Space, newsletter, published issue, chat or individual message, choose **Report** and select a reason. Add enough context to identify the problem. **Other** needs a description. Instance administrators can see the reporter’s username. In the account menu, open **My reports** to find cases by number or by text you submitted. Filter by status, type or reason and switch between newest and oldest first. Each page contains up to ten cases. Expand the history to see the submission and subsequent updates. You can add up to five follow-ups per open case and withdraw an unassigned case. Withdrawing retains the record and ends review. The member timeline excludes reviewer names, internal notes and details of enforcement.

**Private chats** have two distinct report actions. The chat action shares its title and your explanation. The flag beside a message shares the selected message text, author, timestamp and your explanation. Other messages and attachment downloads stay restricted to participants. Reviewers see the current content while it exists. Deleted messages are unavailable. A chat-level report does not authorize an account ban against its owner. Reviewers can consider a ban on the sender of a specific reported message.

In **Administration → Reports**, start with open cases. Filter by content, reason or status. **Assign to me** tells other moderators that you’re reviewing the case. **Unassign** returns it to the shared queue. Review the original content and related cases. Use **Resolve** when the problem has been handled or **Dismiss** when no action is needed. A decision closes only that report.

A Space report can lead to a Space ban. Profiles, posts, comments, individual messages, newsletters and issues can lead to an account ban for the current author or owner. Check the target carefully. Choose 24 hours, 7 days, 30 days or an indefinite ban, enter a reason and type the exact name. An administrator can lift the restriction in **Moderation**. A ban does not erase the underlying content. Deleted or reassigned items cannot be used to ban a new owner. Administrator accounts are protected. Assignments, decisions and removals are recorded in the activity log.

On the website, admins can also use **Instance access** beneath a member’s profile highlights. Check the username carefully before confirming a block. This ends the member’s web sessions and revokes their API tokens. Removing the block lets the member sign in again if no other restriction applies. It leaves separate bans in place. Use **Settings** for personal blocks.

### API

- Use `POST /api/v1/reports/{kind}` with a bearer token. Use `posts:write` for `post`, `comment` or `space` (Spaces also need `spaces:read`), `newsletters:write` for `newsletter` or `issue` and `chats:write` for `chat` or `message`. Use `profile:write` for `user` and supply the username without the @ sign. The server stores the account ID and rejects self-reports. A message key is the public chat ID, a colon and the numeric message ID. A comment key is its public ID. The JSON fields are `key` (public ID or slug), `reason` and `details` (up to 1,000 characters). Reasons are `spam`, `abuse`, `hate`, `safety`, `privacy` and `other`. Each member can have one open report per item and submit up to 12 in an hour.
- Use `GET /api/v1/reports` with `posts:read` for personal receipts. Profile receipts also need `profile:read`, Space receipts need `spaces:read`, newsletter and issue receipts need `newsletters:read`, and chat receipts need `chats:read`. Only visible cases contribute to the counts. The query accepts `q`, `kind`, `reason`, `order` (newest or oldest), `status` (all, open, reviewing, closed or withdrawn) and `page`. Metadata includes counts by status.
- Send `POST /api/v1/reports/{id}/updates` with `posts:write` and the same additional scopes used to submit that kind of report. To append a note use `action` of `context` and a `message` up to 1,000 characters. To withdraw, set both `action` and `confirm` to `withdraw`. Follow the current `can_add` and `can_withdraw` response flags.
- With `admin:access` and `X-Admin-Session`, use `GET /api/v1/admin/reports`. Optional filters are `kind`, `reason`, `page` and `status` (open, mine, resolved, dismissed, banned or all). Pages contain up to 15 cases.
- Use `POST /api/v1/admin/reports/{id}` with `action` (claim, release, resolve, dismiss or ban) and an optional internal `note` of up to 500 characters. For a ban, provide a mandatory reason in `note` of up to 255 characters, the exact `ban_target` in `confirm` and `days` of 1, 7, 30 or 0 for indefinite. Refresh after a conflict. Never replay a decision automatically.

Reports are local to the instance. Include them in backups, limit staff access and set a retention policy for the sensitive information members may provide.
