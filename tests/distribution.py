"""Verify the files users receive in a source checkout and an installable web ZIP."""

import hashlib
from pathlib import Path, PurePosixPath
import posixpath
import re
import subprocess
from urllib.parse import unquote, urlsplit
import zipfile

ROOT = Path(__file__).resolve().parents[1]
DIST = ROOT / "dist"
CONFIG = {"config/app.example.php", "config/languages.php", "config/credits.json"}
MARKERS = {"storage/cache/.gitkeep", "storage/logs/.gitkeep"}
COMMON = {"README.md", "LICENSE", "SECURITY.md", "database/schema.sql", "composer.lock",
          "public/.htaccess", "public/.user.ini", "public/index.php", "scripts/setup.sh",
          "scripts/instance.php"} | CONFIG | MARKERS


def check_links(bundle, names):
    for name in sorted(names):
        if not name.endswith(".md") or ("/" in name and not name.startswith("doc/")):
            continue
        markdown = bundle.read(name).decode("utf-8")
        for link in re.findall(r"\[[^\]]+\]\(([^)]+)\)", markdown):
            uri = urlsplit(link)
            if uri.scheme or not uri.path or uri.path.startswith("/"):
                continue
            target = posixpath.normpath(posixpath.join(posixpath.dirname(name), unquote(uri.path)))
            assert target in names, f"{name} links to missing {target}"


def check_archive(filename, expected):
    path = DIST / filename
    assert hashlib.sha256(path.read_bytes()).hexdigest() == expected, filename
    with zipfile.ZipFile(path) as bundle:
        names = set(bundle.namelist())
        assert bundle.testzip() is None and len(names) == len(bundle.namelist())
        assert COMMON <= names, COMMON - names
        assert {n for n in names if n.startswith("config/")} == CONFIG
        assert {n for n in names if n.startswith("storage/")} == MARKERS
        for name in names:
            parts = PurePosixPath(name).parts
            assert not name.startswith("/") and "\\" not in name and ".." not in parts, name
            assert not name.startswith(("public/uploads/", "dist/", "backups/")), name
            assert not any(part.startswith(".env") or part == ".git" for part in parts), name
            assert not name.endswith((".log", ".bak", ".key", ".pem", ".zip", ".dump", ".jks")), name
            if name.endswith(".sh"):
                assert bundle.getinfo(name).external_attr >> 16 & 0o111 and b"\r" not in bundle.read(name), name
        check_links(bundle, names)
        return names


def check():
    hashes = {}
    for entry in (DIST / "SHA256SUMS").read_text(encoding="ascii").splitlines():
        digest, filename = entry.split("  ")
        hashes[filename] = digest
    assert set(hashes) == {"RedeLivre-source.zip", "RedeLivre-web.zip"}
    source = check_archive("RedeLivre-source.zip", hashes["RedeLivre-source.zip"])
    web = check_archive("RedeLivre-web.zip", hashes["RedeLivre-web.zip"])
    assert "vendor/autoload.php" in web
    assert all(n.startswith("vendor/") for n in web - source)
    assert not any(n.startswith(("tests/", "scripts/preview/", ".github/")) for n in web)
    assert not any(n.startswith("vendor/") for n in source)
    assert {"CONTRIBUTING.md", "tests/distribution.py", "scripts/package.py"} <= source
    if (ROOT / ".git").exists():
        tracked = subprocess.check_output(["git", "ls-files", "-z"], cwd=ROOT).decode().split("\0")
        difference = source.symmetric_difference(filter(None, tracked))
        assert not difference, f"Review Git and source package differences: {sorted(difference)[:10]}"
    print(f"Verified both checksums, documentation links and file lists ({len(source)} source, {len(web)} web).")


if __name__ == "__main__":
    check()
