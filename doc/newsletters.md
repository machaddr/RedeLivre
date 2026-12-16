# Reading and publishing newsletters

Open **Home → Newsletters**. **Subscriptions** lists the newsletters you follow. **Unread** narrows that list to publications with unread issues. The number above each tab counts publications. Each card shows its own number of unread issues. The notification bell counts individual issues and respects notification preferences.

Open the latest issue to catch up through that issue. If there are several, **Start with the oldest unread** lets you read them in order. **Mark as read** applies through the edition on screen. An issue published while that page was open will still be unread after a refresh. The preference to keep notifications prevents automatic marking on open. The explicit mark button works with either preference.

Under **My publications**, choose **New issue** or **Manage**. **Continue draft** takes you to the most recently edited draft. Use **All issues** to find earlier drafts and published editions. A private newsletter stays visible to its owner in this view. The catalog and subscriptions of other members exclude it.

## Client API

Use an authenticated token with `newsletters:read` for `GET /api/v1/me/newsletters`. The website uses the same queries and filters at `/?tab=newsletters`.

| Parameter | Values |
| --- | --- |
| `section` | `subscriptions` (default), `unread`, `owned` |
| `q` | Up to 100 characters. Literal text in newsletter title, description, author name, @username or latest issue title. In the owned view the latest draft title is searchable too. |
| `order` | `recent` (default), `title`, `unread` for reader views, `draft` for the owner view |
| `page` | One-based page, clamped to available results |
| `limit` | API default 25, range 1–50. The website requests ten. |

The response includes `data` and `meta`. Each item carries `issues_count`, `unread_count`, `latest_issue`, `oldest_unread` and `latest_draft`. The last three fields may be null. Reader views never contain a draft link. The preview is plain text. Open the full issue using its public ID. The server orders publications by issue publication time, with the numeric ID breaking ties. Publishing an old draft can therefore place it ahead of an issue created more recently.

`meta.counts` is the overall publication count by section. The search affects `meta.total`, `meta.pages` and the page's `meta.count`. To advance the reading position, use `POST /api/v1/newsletters/{slug}/read` with `newsletters:write` and a JSON object such as `{"issue":"PUBLIC_ISSUE_ID"}`. The user must own the newsletter or currently subscribe to the public newsletter. The server verifies that the issue is published and belongs to the selected newsletter. A successful response contains `{"updated":true}`. Repeating a request or opening an older issue does not move the cursor backward.

The panel uses the existing `newsletter_reads` table. No additional newsletter migration is required.
