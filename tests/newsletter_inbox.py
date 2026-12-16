"""Check both the home panel API and notification counts on the release fixture."""

import time


def verify_newsletter_inbox(request, reader, writer, browser, port, password):
    endpoint = "/api/v1/me/newsletters"
    base = "/api/v1/newsletters"
    notices = "/api/v1/notifications"

    def inbox(query="", who=reader):
        return request(endpoint + query, 200, token=who)

    def publication(title):
        slug = request(base, 201, {"title": title}, writer)["newsletter"]["slug"]
        return base + "/" + slug

    def write(path, title, status="published"):
        payload = {"title": title, "body": "Walk **past** the station.", "status": status}
        return request(path + "/issues", 201, payload, writer)["issue"]["public_id"]

    def unread():
        details = request(notices + "/summary?include=newsletters", 200, token=reader)
        return sum(int(letter["unread_count"]) for letter in details["details"]["newsletters"])

    request(endpoint, 401)
    assert not inbox()["data"]
    letter = publication("Wayside")
    blank = publication("Bookbinding")
    draft = write(letter, "A winter walk", "draft")
    edition = write(letter, "Field notes")
    request(letter + "/read", 404, {"issue": edition}, reader)
    for path in (letter, blank):
        request(path + "/subscribe", 200, token=reader, method="POST")
    request(letter + "/read", 404, {"issue": draft}, reader)
    request(blank + "/read", 404, {"issue": edition}, reader)
    result = inbox()
    assert result["meta"]["counts"] == {"subscriptions": 2, "owned": 0, "unread": 1}
    first, second = result["data"]
    assert first["issues_count"] == first["unread_count"] == unread() == 1
    assert first["latest_issue"]["public_id"] == edition
    assert first["latest_draft"] is None and first["oldest_unread"] is None
    own = inbox("?section=owned&order=draft&q=winter", writer)
    assert own["meta"]["total"] == 1 and own["data"][0]["latest_draft"]["public_id"] == draft
    assert not inbox("?section=owned&q=winter")["data"]
    assert first["latest_issue"]["excerpt"] == "Walk past the station."
    assert first["is_subscribed"] and not first["can_manage"]
    assert not second["issues_count"] and second["latest_issue"] is None
    assert not inbox("?q=winter")["data"] and not inbox("?q=%25")["data"]
    assert inbox("?q=FIELD")["data"] == [first]
    assert len(inbox("?q=%40testmember")["data"]) == 2
    assert inbox("?section=unread&order=unread")["data"] == [first]
    assert inbox("?order=title&limit=1")["data"] == [second]
    last = inbox("?order=title&limit=1&page=80")
    assert last["meta"]["page"] == last["meta"]["pages"] == 2 and last["data"] == [first]
    owned = inbox("?section=owned", writer)["data"]
    assert len(owned) == 2 and all(r["can_manage"] for r in owned)
    assert inbox("?section=unknown&order=invalid&page=-1") == result

    # A new issue arrives after the page was loaded. The old button can only
    # acknowledge the edition the member actually saw.
    newer = write(letter, "Trains")
    assert inbox()["data"][0]["oldest_unread"]["public_id"] == edition
    assert request(letter + "/read", 200, {"issue": edition}, reader)["updated"]
    assert inbox()["data"][0]["unread_count"] == unread() == 1
    request(letter + "/issues/" + newer, 200, token=reader)
    assert not inbox("?section=unread")["data"] and unread() == 0

    # Publishing a draft with a smaller primary key must put it back on top.
    time.sleep(1.05)  # publication timestamps have second precision
    request(letter + "/issues/" + draft, 200, {"status": "published"}, writer, method="PUT")
    current = inbox("?section=unread")["data"][0]
    assert current["latest_issue"]["public_id"] == draft
    assert current["issues_count"] == 3 and current["unread_count"] == unread() == 1
    request(letter + "/read", 200, {"issue": draft}, reader)
    request(letter + "/issues/" + newer, 200, token=reader)
    assert not inbox("?section=unread")["data"] and unread() == 0
    write(blank, "Paper")
    assert request(notices + "/mark-all-read", 200, token=reader, method="POST")["marked"]
    assert not inbox("?section=unread")["data"] and unread() == 0

    if browser:
        write(letter, "Reading lists")
        write(letter, "New timetable")
        check_panel(browser, port, password)
        assert not inbox("?section=unread")["data"]

    request(letter, 200, {"visibility": "private"}, writer, method="PUT")
    assert inbox()["meta"]["counts"]["subscriptions"] == 1
    assert not inbox("?q=Wayside")["data"]
    request(letter + "/read", 404, {"issue": draft}, reader)
    request(blank + "/subscribe", 200, token=reader, method="DELETE")
    assert not inbox()["data"]
    print("Newsletter inbox, ordering, access, read positions and notifications passed.")


def check_panel(browser, port, password):
    from playwright.sync_api import sync_playwright

    with sync_playwright() as pw:
        engine = getattr(pw, browser).launch()
        page = engine.new_page(base_url=f"http://127.0.0.1:{port}")
        page.set_default_timeout(10000)
        page.goto("/login")
        page.locator('[name=identifier]').fill("qaowner")
        page.locator('[name=password]').fill(password)
        page.locator('form[action="/login"] button[type=submit]').click()
        page.locator(".nav-alerts").wait_for()
        page.goto("/?tab=newsletters")
        for width in (320, 375, 768, 1280):
            page.set_viewport_size({"width": width, "height": 835})
            assert page.evaluate("document.documentElement.scrollWidth <= innerWidth")
            assert page.locator(".inbox-publication").count() == 2
        page.locator(".inbox-sections a").nth(1).click()
        page.wait_for_url("**section=unread**")
        page.locator(".inbox-search [type=search]").fill("timetable")
        page.locator(".inbox-search button").click()
        page.wait_for_url("**q=timetable**")
        assert page.locator(".inbox-publication").count() == 1
        assert "Reading lists" in page.locator(".inbox-shortcut").inner_text()
        form = page.locator(".inbox-publication footer form")
        action = form.get_attribute("action")
        issue = form.locator("input[name=issue]").input_value()
        assert page.request.post(action, form={"issue": issue}).status == 403
        with page.expect_navigation(wait_until="load"):
            form.locator("button").click()
        assert "q=timetable" in page.url and "section=unread" in page.url
        assert page.locator(".inbox-empty").count() == 1
        engine.close()
        print(f"{browser} newsletter filters, read action and CSRF protection passed.")
