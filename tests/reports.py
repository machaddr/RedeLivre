"""End-to-end reports against the disposable instance from release.py."""


def verify_reports(request, issue, elevated, proof, member_secret, original_id, owner, reporting, author):
    endpoint = "/api/v1/reports"
    queue = "/api/v1/admin/reports"
    request(queue, 403, token=elevated)
    request(queue, 403, token=author, proof=proof)
    request(endpoint, 401)

    def report(kind, key, expected=201, via=reporting, reason="spam", details="See the final line."):
        return request(endpoint + "/" + kind, expected, {"key": key, "reason": reason, "details": details}, via)

    def review(case, action, expected=200, **extra):
        return request(queue + "/" + str(case["id"]), expected, dict(extra, action=action), elevated, proof)

    def cases(query=""):
        return request(queue + query, 200, token=elevated, proof=proof)

    def undo_ban(target):
        active = request("/api/v1/admin/overview", 200, token=elevated, proof=proof)["bans"]
        assert len(active) == 1 and active[0]["target_type"] == target
        assert active[0]["expires_at"] and active[0]["reason"] == "Reviewed by the team"
        path = "/api/v1/admin/bans/" + str(active[0]["id"])
        assert not request(path, 200, token=elevated, proof=proof, method="DELETE")["bans"]

    space = request("/api/v1/spaces", 201, {"name": "City walks"}, author)["space"]["slug"]
    letters = "/api/v1/newsletters"
    slug = request(letters, 201, {"title": "Caminhos"}, author)["newsletter"]["slug"]
    private = request(letters, 201, {"title": "Private notes", "visibility": "private"}, author)["newsletter"]["slug"]
    issues = letters + "/" + slug + "/issues"
    payload = {"title": "On foot", "body": "Bring a map."}
    draft = request(issues, 201, dict(payload, status="draft"), author)["issue"]["public_id"]
    published = request(issues, 201, payload, author)["issue"]["public_id"]
    post = request("/api/v1/posts", 201, payload, author)["post"]["public_id"]
    report("post", post, 422, reason="unknown")
    report("post", post, 422, reason="other", details="  ")
    report("post", post, 422, details="a" * 1001)
    report("post", "does-not-exist", 404)
    report("issue", draft, 404)
    report("newsletter", private, 404)
    report("invalid", slug, 404)
    initial = cases()["open"]
    suspect = report("post", post, details="<em>example</em>")
    report("post", post, 409)
    board = report("space", space, reason="abuse")
    letter = report("newsletter", slug, reason="privacy")
    edition = report("issue", published, reason="safety")
    protected = report("post", original_id, via=author)
    assert cases()["open"] == 5 + initial
    assert cases("?kind=space&reason=abuse")["entries"][0]["ban_target"] == space
    assert cases("?kind=issue")["entries"][0]["url"] == "/newsletters/" + slug + "/issues/" + published
    request(queue + "/" + str(suspect["id"]), 403, {"action": "resolve"}, author, proof)
    review(protected, "ban", 422, confirm="qaowner", days=1, note="Protected")
    review(protected, "dismiss", note="Internal note")
    def update(case, action="context", code=200, via=reporting, **extra):
        return request(endpoint + "/" + str(case["id"]) + "/updates", code, dict(extra, action=action), via)

    post_only = issue(["posts:read", "posts:write"])
    restricted = request(endpoint, 200, token=post_only)
    assert restricted["meta"]["counts"]["all"] == len(restricted["data"])
    assert {row["kind"] for row in restricted["data"]} == {"post"}
    report("space", space, 403, via=post_only)
    update(board, code=404, via=post_only, message="Wrong scope")
    update(letter, code=404, via=post_only, message="Wrong scope")
    readonly = request(endpoint, 200, token=issue(["posts:read", "newsletters:read"]))
    assert {"issue", "newsletter"}.issubset({row["kind"] for row in readonly["data"]})
    assert all(not row["can_add"] and not row["can_withdraw"] for row in readonly["data"])
    update(suspect, code=404, via=author, message="Cannot write to another member's report")
    update(suspect, code=422, message="   ")
    update(suspect, message="An extra detail", reviewer_id=89)
    update(suspect, code=409, message="An extra detail")
    assert cases("?reason=spam")["entries"][0]["comments"][0]["message"] == "An extra detail"
    review(suspect, "claim")
    update(suspect, "withdraw", 409, confirm="withdraw")
    personal = request(endpoint + "?status=reviewing&q=extra", 200, token=reporting)
    assert personal["meta"]["total"] == 1 and not personal["data"][0]["can_withdraw"]
    assert [e["event_type"] for e in personal["data"][0]["events"]] == ["context", "reviewing"]
    assert not request(endpoint + "?q=%25", 200, token=reporting)["data"]
    review(suspect, "claim", 409)
    assert cases("?status=mine")["entries"][0]["mine"]
    review(suspect, "release")
    review(edition, "resolve", note="Internal note")
    review(edition, "dismiss", 409)
    review(letter, "dismiss")
    receipts = request(endpoint, 200, token=reporting)["data"]
    assert {row["status"] for row in receipts} == {"open", "closed"}
    assert all(not {"reviewer", "decision_note", "reporter", "ban_target", "owner"}.intersection(row) for row in receipts)
    assert "Internal note" not in str(receipts)
    update(edition, code=409, message="Already closed")
    again = report("issue", published, reason="hate")
    update(again, "withdraw", 422)
    update(again, "withdraw", confirm="withdraw")
    history = request(endpoint + "?status=withdrawn&q=%23" + str(again["id"]), 200, token=reporting)
    assert history["meta"]["total"] == 1 and not history["data"][0]["can_add"]
    assert history["data"][0]["events"][-1]["event_type"] == "withdrawn"
    for case, name, target in [(board, space, "space"), (suspect, "testmember", "user")]:
        review(case, "ban", 422, confirm="wrong", days=7, note="Checked")
        review(case, "ban", 422, confirm=name, days=8, note="Checked")
        review(case, "ban", 422, confirm=name, days=7, note="")
        review(case, "ban", confirm=name, days=7, note="Reviewed by the team")
        review(case, "ban", 409, confirm=name, days=7, note="Already reviewed")
        undo_ban(target)
    assert cases()["open"] == initial
    assert cases("?status=banned")["total"] == 2
    private_scopes = ["chats:read", "chats:write", "posts:read", "posts:write"]
    outsider = request("/api/v1/auth/token", 201, {"identifier": "testmember",
                       "password": member_secret, "scopes": private_scopes})["token"]["access_token"]
    chats = "/api/v1/chats"
    thread = request(chats, 201, {"title": "Private review case"}, owner)["chat"]["public_id"]
    path = chats + "/" + thread + "/messages"
    request(path, 201, {"body": "Unrelated content"}, owner)
    message = request(path, 201, {"body": "Selected text"}, owner)["message"]
    key = thread + ":" + str(message["id"])
    report("message", key, 403)
    report("chat", thread, 404, via=outsider)
    report("message", key, 404, via=outsider)
    report("message", thread + ":0", 404, via=owner)
    case = report("message", key, via=owner)
    chat_case = report("chat", thread, via=owner)
    update(case, code=404, via=reporting, message="Missing chat permission")
    selected = cases("?kind=message")["entries"][0]
    assert selected["excerpt"] == "Selected text" and not selected["key"] and not selected["url"]
    assert "Unrelated content" not in str(cases()) and thread not in str(cases())
    assert cases("?kind=chat")["entries"][0]["excerpt"] is None
    assert not request(endpoint + "?kind=message", 200, token=reporting)["data"]
    assert request(endpoint + "?kind=message", 200, token=owner)["data"][0]["key"] == key
    review(chat_case, "ban", 422, confirm="qaowner", days=1, note="No group bans")
    request(chats + "/" + thread, 200, token=owner, method="DELETE")
    assert cases("?kind=message")["entries"][0]["excerpt"] is None
    review(case, "resolve")
    review(chat_case, "resolve")
    remark = request("/api/v1/posts/" + original_id + "/comments", 201, {"body": "Visible reply"}, author)["comment"]
    comment_case = report("comment", remark["public_id"])
    item = cases("?kind=comment")["entries"][0]
    assert item["url"].endswith("#comment-" + remark["public_id"]) and item["excerpt"] == "Visible reply"
    assert item["ban_target"] == "testmember"
    review(comment_case, "dismiss")
    report("user", "qaowner", 404)
    report("user", "testmember", 403, via=post_only)
    report("user", "missing_profile", 404)
    profile = report("user", "testmember")
    report("user", "TestMember", 409)
    protected_profile = report("user", "qaowner", via=author)
    assert not request(endpoint + "?kind=user", 200, token=post_only)["data"]
    profiles = request(endpoint + "?kind=user", 200, token=reporting)
    assert profiles["meta"]["total"] == 1
    assert profiles["data"][0]["url"] == "/users/testmember"
    assert profiles["data"][0]["title"] == "@testmember"
    assert "email" not in profiles["data"][0]
    profile_cases = cases("?kind=user")["entries"]
    assert [row["ban_target"] for row in profile_cases] == ["testmember", None]
    review(protected_profile, "ban", 422, confirm="qaowner", days=1, note="Protected")
    review(protected_profile, "resolve")
    review(profile, "ban", 422, confirm="another_user", days=1, note="Wrong account")
    review(profile, "ban", confirm="testmember", days=1, note="Reviewed by the team")
    undo_ban("user")
    print("Profile reporting, scope filters, self-report prevention, protected accounts and ban reversal passed.")
    print("Comment permalinks, private chat membership, isolated message evidence and deletion passed.")
    print("Reporting passed for posts, Spaces, newsletters and issues. Private items, receipts, assignments, bans and reversals checked.")


def check_report_screen(page):
    page.goto("/?tab=recent")
    post = page.locator(".post-card").filter(has_text="Field notes")
    post.locator(".report-link").click()
    form = page.locator('form[action="/reports"]')
    form.locator('input[value="abuse"]').check()
    form.locator("textarea").fill("<b>Context for review</b>")
    form.locator("button").click()
    page.locator(".report-history").wait_for()
    assert page.locator(".report-history li").count() == 1
    page.locator(".receipt-tools details").first.locator("summary").click()
    page.locator(".receipt-tools textarea").fill("Additional facts")
    page.locator('.receipt-tools button[value="context"]').click()
    page.locator(".alert-success").wait_for()
    page.locator(".receipt-search input[type=search]").fill("Additional")
    page.locator(".receipt-search button").click()
    page.locator(".receipt .report-panel > details").first.locator("summary").click()
    assert "Additional facts" in page.locator(".receipt-timeline").inner_text()
    for width in (320, 390, 768, 1280):
        page.set_viewport_size({"width": width, "height": 800})
        assert page.evaluate("document.documentElement.scrollWidth <= innerWidth"), width
    page.goto("/admin/settings?section=reports")
    case = page.locator(".report-item").first
    assert case.locator("blockquote").last.inner_text() == "Additional facts"
    assert case.locator("blockquote").first.inner_text() == "<b>Context for review</b>"
    assert not case.locator("blockquote b").count() and not case.locator(".report-ban").count()
    for width in (320, 390, 768, 1280):
        page.set_viewport_size({"width": width, "height": 800})
        assert page.evaluate("document.documentElement.scrollWidth <= innerWidth"), width
    case.locator('button[value="claim"]').click()
    case.locator("summary").first.click()
    case.locator("textarea").fill("Visible to reviewers only")
    case.locator('button[value="resolve"]').click()
    page.locator(".report-queue p").wait_for()
    page.goto("/reports")
    assert "Visible to reviewers only" not in page.content()
    page.goto("/users/qaowner")
    assert not page.locator(".profile-identity .report-link").count()
    assert not page.locator(".profile-block-form").count()
    page.goto("/users/testmember")
    profile_flag = page.locator(".profile-identity .report-link")
    assert profile_flag.count() == 1
    panel = page.locator(".profile-moderation")
    assert not panel.locator("form").is_visible()
    panel.locator("summary").click()
    for width in (320, 390, 768, 1280):
        page.set_viewport_size({"width": width, "height": 800})
        assert page.evaluate("document.documentElement.scrollWidth <= innerWidth"), width
    for action, confirmation, expected in (("block", "wrong", "block"), ("block", "testmember", "unblock"),
                                            ("unblock", "testmember", "block")):
        panel.locator("input[name=confirm]").fill(confirmation)
        with page.expect_response(lambda response: response.url.endswith("/users/testmember/block")
                                  and response.request.method == "POST") as submitted:
            panel.locator(f'button[value="{action}"]').click()
        assert submitted.value.status in (302, 303)
        panel.locator("form").wait_for(state="hidden")
        panel.locator("summary").click()
        panel.locator(f'button[value="{expected}"]').wait_for()
    profile_flag.click()
    assert page.locator('.report-subject a').get_attribute('href') == '/users/testmember'
    assert page.locator('input[name=kind]').input_value() == 'user'
    page.set_viewport_size({"width": 360, "height": 820})
    print("Member reporting, escaped content, review, protected accounts and private receipts passed.")
