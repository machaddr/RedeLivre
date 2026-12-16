"""Browser assertions for the disposable chat created by release.py."""
from playwright.sync_api import sync_playwright


def check_account(page):
    summary = page.locator(".account summary")
    icon = summary.locator(".icon")
    panel = page.locator(".account-menu")

    def check(opened):
        assert panel.is_visible() == opened
        assert icon.evaluate("el => new DOMMatrix(getComputedStyle(el).transform === 'none' ? undefined : getComputedStyle(el).transform).d") == (1 if opened else -1)
        assert summary.evaluate("el => getComputedStyle(el).borderTopWidth") == "0px"

    check(False)
    summary.hover()
    check(False)
    summary.click()
    check(True)
    page.keyboard.press("Escape")
    check(False)
    assert summary.evaluate("el => el === document.activeElement")
    page.keyboard.press("Enter")
    check(True)
    page.keyboard.press("Space")
    check(False)
    page.set_viewport_size({"width": 360, "height": 820})
    summary.tap()
    check(True)
    page.locator("main").tap(position={"x": 2, "y": 2})
    check(False)


def check_editor(page):
    page.goto("/posts/create")
    page.set_viewport_size({"width": 375, "height": 812})
    tools = page.locator(".editor-tools")
    assert tools.locator("[data-format]").count() == 11
    body = page.locator('textarea[name="body"]')
    body.fill("**Read this**\n\n")
    tools.locator('[data-format="block"]').click()
    page.locator("#code-language").select_option("c")
    snippet = page.locator("#snippet")
    snippet.focus()
    before = page.evaluate("window.scrollY")
    start = snippet.bounding_box()["y"]
    snippet.press_sequentially("#include <stdio.h>\nint main(void) { return 0; }")
    page.locator("#code-sample code span").first.wait_for()
    assert abs(page.evaluate("window.scrollY") - before) <= 1
    assert abs(snippet.bounding_box()["y"] - start) <= 1
    page.locator("#code-block [data-apply]").click()
    original = body.input_value()
    assert "```c" in original and "int main" in original
    page.locator("#toggle-preview").click()
    page.locator("#body-preview pre code span").first.wait_for()
    assert page.locator("#body-preview .post-body strong").inner_text() == "Read this"
    assert not page.evaluate("document.documentElement.scrollWidth > innerWidth")
    page.locator("#toggle-write").click()
    assert body.input_value() == original


def check_feed(page):
    page.set_viewport_size({"width": 360, "height": 720})
    page.goto("/?tab=recent")
    post = page.locator(".post-card").filter(has_text="Field notes")
    more = post.locator("[data-expand]")
    more.click()
    assert post.locator(".post-body-preview strong").inner_text() == "At the end"
    assert more.get_attribute("aria-expanded") == "true"
    buttons = post.locator(".reaction-button")
    assert buttons.count() == 6
    for width in (320, 360, 768):
        page.set_viewport_size({"width": width, "height": 720})
        assert buttons.evaluate_all("els => new Set(els.map(b => b.offsetTop)).size === 1")
    page.set_viewport_size({"width": 360, "height": 720})
    buttons.first.evaluate("el => el.scrollIntoView({block:'center'})")
    before = page.evaluate("[performance.timeOrigin, scrollY]")
    assert before[1] > 0
    buttons.first.click()
    post.locator('.reaction-button[aria-pressed="true"]').wait_for()
    after = page.evaluate("[performance.timeOrigin, scrollY]")
    assert before[0] == after[0] and abs(before[1] - after[1]) <= 2
    more.click()
    assert more.get_attribute("aria-expanded") == "false"
    print("Expanded Markdown and one-line reactions without a page jump passed.")


def check_administration(page, password):
    for section in ("overview", "directory", "reports", "moderation", "newsletters", "federation", "activity", "health", "defaults"):
        response = page.goto(f"/admin/settings?section={section}")
        assert response.status == 200 and "no-store" in response.headers["cache-control"]
        current = page.locator(".admin-navigation [aria-current=page]")
        assert current.get_attribute("href") == f"/admin/settings?section={section}"
        assert current.evaluate("el => getComputedStyle(el).backgroundColor") == "rgba(0, 0, 0, 0)"
        if section in ("directory", "newsletters", "activity"):
            field = page.locator(".directory-search input[type=search]")
            assert field.bounding_box()["height"] >= 44
        if section == "overview":
            assert page.locator(".admin-totals a").count() == 6
            page.locator(".metrics-period a").first.click()
            page.locator(".admin-totals a[href*='metric=users']").click()
            assert page.locator(".metrics-table tbody tr").count() == 7
            assert page.locator(".metrics-plot svg").is_visible()
            chart = page.request.get(page.locator(".metrics-download a").first.get_attribute("href"))
            assert chart.ok and chart.body().startswith(b"<svg")
            data = page.request.get(page.locator(".metrics-download a").last.get_attribute("href"))
            assert data.ok and len(data.text().splitlines()) == 15
            assert data.text().splitlines()[0] == "date_utc,users,spaces,posts,comments,issues,peers"
        if section == "directory":
            page.locator('.directory-search input[name=q]').fill('qaowner')
            page.locator('.directory-search button').click()
            page.wait_for_url("**q=qaowner**")
            assert '@qaowner' in page.locator('.directory-list').inner_text()
            assert not page.locator('.role-change').count()
            page.locator('.directory-search input[name=q]').fill('testmember')
            page.locator('.directory-search button').click()
            page.wait_for_url("**q=testmember**")
            for action in ('grant', 'revoke'):
                control = page.locator('.role-change')
                control.locator('summary').click()
                assert control.locator('input[name=action]').input_value() == action
                control.locator('input[name=confirm]').fill('testmember')
                control.locator('input[name=password]').fill(password)
                assert page.evaluate("document.documentElement.scrollWidth <= innerWidth + 1")
                control.locator('button').click()
                next_action = "revoke" if action == "grant" else "grant"
                control.locator(f'input[name=action][value="{next_action}"]').wait_for(state="attached")
                page.locator('.alert-success').wait_for(timeout=5000)
                assert '@testmember' in page.locator('.alert-success').inner_text()
        if section == "moderation":
            page.locator(".admin-ban-column summary").first.click()
        if section == "federation":
            assert page.locator("#shared_secret").get_attribute("type") == "password"
        if section == "defaults":
            assert page.locator("#instance_locale option").count() >= 74
        if section == "health":
            assert page.locator(".health-group").count() == 5
            checks = page.locator(".health-group details")
            assert checks.count() >= 25
            checks.first.locator("summary").click()
            assert checks.first.locator("p").is_visible()
            export = page.request.get("/admin/settings?section=health&format=json")
            assert export.ok and "no-store" in export.headers["cache-control"]
            report = export.json()
            assert sum(report["counts"].values()) == checks.count()
            assert report["groups"]["database"]["schema"]["status"] == "ready"
            assert report["groups"]["database"]["schema"]["value"] == "44"
            assert report["groups"]["services"]["updates"]["value"] == "HTTP"
            assert all(value not in export.text() for value in (password, "rede_test_", "qaowner", "127.0.0.1", "config/app.php"))
            page.locator(".health-filter a").last.click()
            page.locator('.health-filter a[aria-current="page"][href*="show=attention"]').wait_for()
            assert page.locator(".health-group details").count() == report["counts"]["issue"] + report["counts"]["review"]
            page.locator(".health-filter a").first.click()
            page.locator('.health-filter a[aria-current="page"]:not([href*="show=attention"])').wait_for()
        # A link or role change can replace the document just before a resize.
        # Wait for the new layout before changing the browser viewport.
        page.wait_for_load_state("load")
        page.evaluate("document.fonts.ready.then(() => new Promise(resolve => requestAnimationFrame(() => resolve(true))))")
        print(f"Checking administration layout for {section}", flush=True)
        for width in (320, 768, 1280):
            page.set_viewport_size({"width": width, "height": 840})
            assert page.evaluate("document.documentElement.scrollWidth <= innerWidth + 1"), (section, width)
    page.set_viewport_size({"width": 360, "height": 820})
    print("All nine instance admin sections passed on phone, tablet and desktop.")


def verify_dashboard(port, password, original, engine, member_secret):
    with sync_playwright() as pw:
        browser = getattr(pw, engine).launch()
        visitor = browser.new_page(base_url=f"http://127.0.0.1:{port}")
        for signed_in in (False, True):
            if signed_in:
                visitor.goto("/login")
                visitor.locator('[name="identifier"]').fill("testmember")
                visitor.locator('[name="password"]').fill(member_secret)
                visitor.locator('form[action="/login"] button[type=submit]').click()
                visitor.locator(".nav-alerts").wait_for(timeout=10000)
            for suffix in ("", "&format=json"):
                check = visitor.request.get("/admin/settings?section=health" + suffix, max_redirects=0)
                assert check.status in (302, 303, 403)
                assert "data-instance-health" not in check.text() and "checked_at" not in check.text()
        visitor.close()
        page = browser.new_page(has_touch=True, base_url=f"http://127.0.0.1:{port}", viewport={"width": 360, "height": 820})
        page.set_default_timeout(10000)
        errors = []
        page.on("pageerror", lambda error: errors.append(type(error).__name__))
        page.goto("/login")
        page.locator('[name="identifier"]').fill("qaowner")
        page.locator('[name="password"]').fill(password)
        page.locator('form[action="/login"] button[type=submit]').click()
        page.locator(".nav-alerts").wait_for()
        check_account(page)
        check_administration(page, password)
        from reports import check_report_screen
        check_report_screen(page)
        page.goto("/search?q=%40testmember")
        assert page.locator(".finder-group").count() == 1
        assert page.locator(".finder-row").get_attribute("href") == "/users/testmember"
        page.locator('.finder-tabs a[href*="type=posts"]').click()
        page.locator(".finder-empty a").click()
        page.locator("#search-q").fill("river")
        page.locator("#search-q").press("Enter")
        page.locator(".finder-row[href^='/posts/']").first.wait_for(timeout=5000)
        assert "A guide to the river" in page.locator(".finder-group").inner_text()
        page.goto("/chats")
        panel = page.locator(".chat-list-preview")
        panel.locator("[data-expand]").click()
        for selector in ("h2", "strong", "em", "blockquote", "ul li", "ol li", "hr", "p code",
                         "table td", 'a[href="https://example.org"]', "pre code.language-c"):
            assert panel.locator(".conversation-text " + selector).first.is_visible(), selector
        code = panel.locator("pre code")
        code.locator("span").first.wait_for()
        assert code.inner_text().strip() == "#include <stdio.h>"
        assert "```" not in panel.inner_text()
        assert not panel.locator(".inline-photo").count()
        panel.locator("[data-read]").click()
        photo = panel.locator(".inline-photo img")
        photo.wait_for()
        assert photo.evaluate("async el => {await el.decode();return el.naturalWidth}") == 1
        for width in (320, 375, 768, 1280):
            page.set_viewport_size({"width": width, "height": 820})
            assert not page.evaluate("document.documentElement.scrollWidth > innerWidth"), width
        toolbar = panel.locator(".photo-tools")
        assert toolbar.locator("output").inner_text() == "100%"
        toolbar.locator('[data-step="1"]').click()
        assert toolbar.locator("output").inner_text() == "140%"
        toolbar.locator('[data-actual]').click()
        toolbar.locator('[data-step="-1"]').click()
        assert toolbar.locator("output").inner_text() == "71%"
        toolbar.locator('[data-fit]').click()
        assert toolbar.locator("output").inner_text() == "100%"
        photo.click()
        assert not page.locator("dialog[open]").count()
        assert toolbar.locator("output").inner_text() == "200%"
        panel.locator(".photo-stage").press("0")
        assert toolbar.locator("output").inner_text() == "100%"
        with page.expect_download() as downloading:
            panel.locator("[download]").click()
        assert downloading.value.path().read_bytes() == original
        panel.locator("[data-read]").click()
        assert not photo.is_visible()
        check_editor(page)
        check_feed(page)
        assert not errors, errors
        browser.close()
        print(f"{engine} account menu, chat Markdown, editor, code highlighting, media preview and download passed.")
