"""Read-only browser checks for the local preview. Requires Playwright Chromium."""
import argparse
from collections import Counter
import getpass
import json
import os
from pathlib import Path
import time

from playwright.sync_api import sync_playwright


ORIGIN = "http://localhost:8000"


def run(username, password, duration, report):
    counters = Counter()
    start = time.monotonic()
    stop = start + duration

    def snapshot():
        result = dict(counters, elapsed=int(time.monotonic() - start))
        if report:
            temp = report.with_suffix(".tmp")
            temp.write_text(json.dumps(result), encoding="utf-8")
            temp.replace(report)
        return result

    def observe_socket(socket):
        counters["connections"] += 1
        kinds = {"ready", "chat", "notifications", "heartbeat"}
        socket.on("framereceived", lambda msg: counters.update([msg if msg in kinds else "unexpected"]))
        socket.on("socketerror", lambda _: counters.update(["socket_errors"]))

    def observe_response(response):
        if "/notifications/counts" in response.url:
            counters["counts" if response.ok else "http_errors"] += 1
        elif "/chats?fragment" in response.url:
            counters["chat_refreshes" if response.ok else "http_errors"] += 1

    with sync_playwright() as pw:
        browser = pw.chromium.launch()
        page = browser.new_page(base_url=ORIGIN, viewport={"width": 375, "height": 812})
        page.set_default_timeout(12000)
        page.goto("/login")
        page.locator('[name="identifier"]').fill(username)
        page.locator('[name="password"]').fill(password)
        page.locator('form[action="/login"] button[type=submit]').click()
        page.locator(".nav-alerts").wait_for()
        page.on("websocket", observe_socket)
        page.on("pageerror", lambda _: counters.update(["page_errors"]))
        page.on("response", observe_response)
        page.goto("/chats")
        page.locator(".chat-index").wait_for()
        widths = (320, 375, 414, 768, 1024, 1440)
        check_at = start
        previous = (0, 0)
        while time.monotonic() < stop:
            page.wait_for_timeout(min(15000, max(0, int((stop - time.monotonic()) * 1000))))
            if time.monotonic() >= check_at:
                if check_at > start:
                    current = (counters["counts"], counters["chat_refreshes"])
                    if any(a == b for a, b in zip(previous, current)):
                        counters["stalls"] += 1
                previous = (counters["counts"], counters["chat_refreshes"])
                check_at = time.monotonic() + 150
                width = widths[counters["width_checks"] % len(widths)]
                page.set_viewport_size({"width": width, "height": 812})
                counters["width_checks"] += 1
                if page.evaluate("document.documentElement.scrollWidth > innerWidth"):
                    counters["overflow"] += 1
            if page.locator(".chat-index").count() != 1:
                counters["missing_panel"] += 1
            snapshot()
        browser.close()
    print(json.dumps(snapshot()))
    problems = ("http_errors", "socket_errors", "page_errors", "missing_panel", "overflow", "stalls", "unexpected")
    if any(counters[name] for name in problems) or not counters["chat_refreshes"] or not counters["counts"]:
        raise SystemExit(1)


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("username", help="Local preview account")
    parser.add_argument("--seconds", type=int, default=630)
    parser.add_argument("--report", type=Path, help="Optional JSON summary, updated every 15 seconds")
    args = parser.parse_args()
    secret = os.environ.pop("REDE_PREVIEW_PASSWORD", None) or getpass.getpass("Preview password: ")
    run(args.username, secret, args.seconds, args.report)
