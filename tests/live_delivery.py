"""Two-member delivery and recovery test on the local preview. Uses dedicated test accounts."""
import argparse
import getpass
import os
import secrets
from time import monotonic
from urllib.parse import urlparse
import re

from playwright.sync_api import sync_playwright


ORIGIN = "http://localhost:8000"


def sign_in(browser, username, password, width):
    page = browser.new_page(base_url=ORIGIN, viewport={"width": width, "height": 810})
    page.set_default_timeout(12000)
    page.goto("/login")
    page.locator("[name=identifier]").fill(username)
    page.locator("[name=password]").fill(password)
    page.locator('form[action="/login"] button[type=submit]').click()
    page.locator(".nav-alerts").wait_for()
    return page


def send(page, text):
    page.locator("#chat-body").fill(text)
    page.locator(".chat-message-form button[type=submit]").click()
    page.locator("#messages article.chat-message").last.wait_for()
    page.wait_for_function("() => !document.querySelector('#chat-body').value")


def verify(sender, recipient, username):
    title = "Delivery test " + secrets.token_hex(7)
    sender.goto("/chats/create")
    sender.locator("#chat-title").fill(title)
    sender.locator("#chat-participants").fill(username)
    sender.locator(".chat-form button[type=submit]").click()
    sender.locator("#chat-body").wait_for()
    path = urlparse(sender.url).path
    assert re.fullmatch(r"/chats/[a-zA-Z0-9_-]+", path)
    try:
        recipient.goto("/chats")
        row = recipient.locator(".chat-list-item").filter(has_text=title)
        row.wait_for()
        before = int(recipient.locator(".nav-alerts").get_attribute("data-count"))
        key = recipient.evaluate("performance.timeOrigin")
        start = monotonic()
        send(sender, "**Arrival**\n\n```c\n#include <stdio.h>\n```")
        row.locator("pre code span").first.wait_for()
        assert row.locator(".conversation-text strong").inner_text() == "Arrival"
        recipient.wait_for_function("n => Number(document.querySelector('.nav-alerts').dataset.count) > n", arg=before)
        assert recipient.evaluate("performance.timeOrigin") == key
        print(f"Dashboard, highlighting and notification badge updated in {monotonic() - start:.2f}s.")
        row.locator(".chat-card").click()
        recipient.locator("#chat-body").wait_for()
        recipient.locator("#messages .chat-message").wait_for()
        assert urlparse(recipient.url).path == path
        recipient.wait_for_function("n => Number(document.querySelector('.nav-alerts').dataset.count) <= n", arg=before)
        send(recipient, "Received")
        sender.locator(".chat-message").filter(has_text="Received").wait_for()
        print("Read count cleared and reply arrived.")
        recipient.context.set_offline(True)
        send(sender, "While offline")
        recipient.context.set_offline(False)
        recipient.locator(".chat-message").filter(has_text="While offline").wait_for()
        send(sender, "After reconnect")
        recipient.locator(".chat-message").filter(has_text="After reconnect").wait_for()
        assert recipient.locator(".chat-message").count() == 4
        for viewer in (recipient, sender):
            viewer.locator('.chat-message a.report-link[href*="kind=message"]').nth(3).wait_for()
            assert viewer.locator('.chat-message a.report-link[href*="kind=message"]').count() == 4
            assert viewer.locator('.chat-detail-actions a.report-link[href*="kind=chat"]').count() == 1
        for page in [recipient, sender]:
            assert not page.evaluate("document.documentElement.scrollWidth > innerWidth")
        print("Reconnect delivered four messages exactly once.")
    finally:
        recipient.context.set_offline(False)
        for page in [recipient, sender]:
            page.goto(path)
            if page.locator(".chat-title").count() and title in page.locator(".chat-title").inner_text():
                page.once("dialog", lambda dialog: dialog.accept())
                page.locator(".chat-detail-actions form button").click()
                page.locator(".chat-index").wait_for()


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("sender")
    parser.add_argument("recipient")
    parser.add_argument("--browser", choices=("chromium", "firefox", "webkit"), default="chromium")
    args = parser.parse_args()
    if args.sender.casefold() == args.recipient.casefold():
        raise SystemExit("Use two distinct local test accounts.")
    first = os.environ.pop("REDE_SENDER_PASSWORD", None) or getpass.getpass("Sender password: ")
    second = os.environ.pop("REDE_RECIPIENT_PASSWORD", None) or getpass.getpass("Recipient password: ")
    with sync_playwright() as pw:
        browser = getattr(pw, args.browser).launch()
        sender = sign_in(browser, args.sender, first, 768)
        recipient = sign_in(browser, args.recipient, second, 360)
        verify(sender, recipient, args.recipient)
        browser.close()


if __name__ == "__main__":
    main()
