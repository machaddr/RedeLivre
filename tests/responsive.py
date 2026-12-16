"""Layout checks for the loopback site. Requires Python Playwright and its browsers."""
import argparse
from datetime import datetime, timezone
import getpass
import json
import os
from pathlib import Path
import time
from urllib.parse import quote

from playwright.sync_api import Error, sync_playwright


ORIGIN = "http://localhost:8000"
PAGES = ("/", "/spaces", "/discussions", "/newsletters", "/login", "/register", "/about", "/credits")
MEMBER_PAGES = ("/", "/?tab=recent", "/?tab=spaces", "/?tab=newsletters", "/posts/create",
                "/spaces", "/spaces/create", "/newsletters", "/newsletters/create", "/chats",
                "/chats/create", "/notifications", "/stats", "/settings/profile", "/search", "/reports")
WIDTHS = (320, 360, 390, 600, 768, 1024, 1440)
ENGINES = ("chromium", "firefox", "webkit")

MEASURE = """() => {
    const overflow = document.documentElement.scrollWidth - innerWidth;
    const clipped = Array.from(document.querySelectorAll('.brand, .nav-tools, .primary-links a, .board-bar, .button'))
        .filter(el => el.clientWidth && el.scrollWidth > el.clientWidth + 2)
        .map(el => el.className || el.tagName).slice(0, 3);
    // The closed image viewer has an empty image slot until a preview is opened.
    const broken = Array.from(document.images).filter(img => img.currentSrc && img.loading !== 'lazy' &&
        img.complete && !img.naturalWidth).length;
    return {overflow, clipped, broken};
}"""


def visit(page, locale, path):
    response = page.goto(path, wait_until="load")
    if not response or response.status != 200:
        return {"error": "http", "status": response.status if response else None}
    if page.locator("html").get_attribute("lang") != locale:
        return {"error": "locale"}
    if not page.title().startswith("Rede Livre | ") or not page.locator("main").count():
        return {"error": "page"}
    page.evaluate("document.fonts.ready")
    failures = {}
    for width in WIDTHS:
        page.set_viewport_size({"width": width, "height": 840})
        result = page.evaluate(MEASURE)
        if result["overflow"] > 1 or result["clipped"] or result["broken"]:
            failures[width] = result
    return failures


def scan_member(pw, engine, username, password, pause, report):
    from live_delivery import sign_in
    browser = getattr(pw, engine).launch()
    page = sign_in(browser, username, password, 1024)
    locale = page.locator("html").get_attribute("lang")
    profile = "/users/" + quote(username, safe="")
    pages = MEMBER_PAGES + tuple(profile + path for path in ("", "/followers", "/following", "/spaces"))
    errors = []
    page.on("pageerror", lambda error: errors.append(type(error).__name__))
    failures = 0
    for path in pages:
        errors.clear()
        try:
            result = visit(page, locale, path)
            if not page.locator(".nav-alerts").count():
                result["session"] = "missing"
            if errors:
                result["script"] = errors.copy()
        except Error as error:
            result = {"error": type(error).__name__}
        if result:
            failures += 1
        record(report, engine, locale, path.replace(profile, "/users/me"), result)
        time.sleep(pause)
    browser.close()
    return failures


def scan(pw, engine, codes, pause, report):
    browser = getattr(pw, engine).launch()
    page = browser.new_page(base_url=ORIGIN)
    page.set_default_timeout(12000)
    page.goto("/")
    available = page.locator("#guest-locale option").evaluate_all("options => options.map(o => o.value)")
    if not available or set(codes).difference(available):
        raise SystemExit("Check your locale list and the preview server.")
    errors = []
    page.on("pageerror", lambda e: errors.append(type(e).__name__))
    failures = 0
    for code in codes or available:
        try:
            page.locator("#guest-locale").select_option(code)
            with page.expect_navigation(wait_until="load"):
                page.locator(".locale-picker button").click()
        except Error:
            page.goto("/")
            failures += 1
            record(report, engine, code, "/language", {"error": "picker"})
            continue
        for path in PAGES:
            started = time.monotonic()
            errors.clear()
            try:
                result = visit(page, code, path)
                if errors:
                    result["script"] = errors.copy()
            except Error as error:
                result = {"error": type(error).__name__}
            if result:
                failures += 1
            record(report, engine, code, path, result)
            time.sleep(max(0, pause - (time.monotonic() - started)))
    browser.close()
    return failures


def record(report, engine, locale, path, result):
    event = {"time": datetime.now(timezone.utc).isoformat(timespec="seconds"),
             "engine": engine, "locale": locale, "path": path, "issues": result}
    print(json.dumps(event), file=report, flush=True)


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--engines", nargs="+", choices=ENGINES, default=["chromium"])
    mode = parser.add_mutually_exclusive_group()
    mode.add_argument("--languages", nargs="+", default=[])
    mode.add_argument("--member", help="Check signed-in pages in the test account's language")
    parser.add_argument("--interval", type=float, default=0, help="Minimum seconds per page to limit load")
    parser.add_argument("--report", type=Path, required=True, help="Destination JSON Lines file")
    args = parser.parse_args()
    if args.member:
        password = os.environ.pop("REDE_PREVIEW_PASSWORD", None) or getpass.getpass("Preview password: ")
    with sync_playwright() as pw, args.report.open("w", encoding="utf-8") as report:
        if args.member:
            failed = sum(scan_member(pw, engine, args.member, password, args.interval, report)
                         for engine in args.engines)
        else:
            failed = sum(scan(pw, engine, args.languages, args.interval, report) for engine in args.engines)
    print(f"{failed} page checks with issues")
    raise SystemExit(int(failed > 0))
