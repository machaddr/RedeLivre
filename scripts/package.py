"""Build reproducible source and web installation archives using an explicit file list."""
from __future__ import annotations

import hashlib
import json
from pathlib import Path
import re
import zipfile

ROOT = Path(__file__).resolve().parents[1]
OUT = ROOT / "dist"
SERVER = (
    "LICENSE", "SECURITY.md", "composer.json", "composer.lock", "README.md",
    "config/app.example.php", "config/languages.php", "config/credits.json",
    "database/schema.sql", "database/migrations/[0-9][0-9][0-9]_*.sql", "src/**/*.php", "lang/*/messages.php",
    "scripts/instance.php", "scripts/live.php", "scripts/federation.php", "scripts/setup.sh", "scripts/install.sh", "routes/*.php",
    "api/.htaccess", "api/index.php", "public/.htaccess", "public/.user.ini", "public/index.php",
    "public/assets/**/*", "storage/cache/.gitkeep", "storage/logs/.gitkeep", "doc/*.md",
)
SOURCES = (
    ".editorconfig", ".gitattributes", ".gitignore", ".github/workflows/checks.yml",
    "CONTRIBUTING.md", "scripts/package.py", "scripts/highlight.py", "scripts/syntax-catalog.mjs",
    "scripts/pdfjs.py", "scripts/preview/*.ps1", "scripts/preview/*.php",
    "tests/preview.php", "tests/syntax.mjs", "tests/chat_ui.py", "tests/distribution.py",
    "tests/federation.py", "tests/live_delivery.py", "tests/live_preview.py", "tests/newsletter_inbox.py",
    "tests/office.py", "tests/release.py", "tests/reports.py", "tests/response_times.py",
    "tests/responsive.py", "tests/translations.py",
)
DENY = re.compile(
    r"(^|/)(config/app\.php|key\.properties|local\.properties|\.env[^/]*|\.git|\.gradle|"
    r"\.cxx|__pycache__|build|uploads|releases|sessions|\.idea|google-services\.json)(/|$)"
    r"|\.(jks|keystore|pem|key|pfx|p12|log|apk|aab|zip|pyc|bak)$", re.I
)


def collect(patterns: tuple[str, ...]) -> set[str]:
    files = set()
    for pattern in patterns:
        paths = [p for p in ROOT.glob(pattern) if p.is_file()]
        if not paths:
            raise SystemExit(f"Required input missing: {pattern}")
        for path in paths:
            name = path.relative_to(ROOT).as_posix()
            if DENY.search(name) or path.resolve() != path or path.is_symlink():
                raise SystemExit(f"Review excluded or linked path: {name}")
            files.add(name)
    return files


def dependencies() -> set[str]:
    lock = json.loads((ROOT / "composer.lock").read_text(encoding="utf-8"))
    installed = json.loads((ROOT / "vendor/composer/installed.json").read_text(encoding="utf-8"))
    expected = {p["name"]: p["version"] for p in lock["packages"]}
    actual = {p["name"]: p["version"] for p in installed["packages"]}
    if expected != actual or installed["dev"]:
        raise SystemExit("Run composer install --no-dev --prefer-dist --optimize-autoloader first.")
    return collect(("vendor/autoload.php", "vendor/composer/*", *(f"vendor/{p}/**/*" for p in expected)))


def archive(label: str, names: set[str]) -> str:
    path = OUT / f"RedeLivre-{label}.zip"
    with zipfile.ZipFile(path, "w") as package:
        for name in sorted(names):
            data = (ROOT / name).read_bytes()
            if not name.startswith("vendor/") and b"\x00" not in data:
                if re.search(rb"-----BEGIN (?:RSA |EC |OPENSSH )?PRIVATE KEY-----|[A-Z]:[\\/]Users[\\/]", data, re.I):
                    raise SystemExit(f"Local path or private key detected in {name}")
            if name.endswith(".sh"):
                data = data.replace(b"\r\n", b"\n")
            info = zipfile.ZipInfo(name, date_time=(2026, 1, 1, 0, 0, 0))
            info.create_system = 3
            executable = name.endswith(".sh")
            info.external_attr = (0o100755 if executable else 0o100644) << 16
            package.writestr(info, data, compress_type=zipfile.ZIP_DEFLATED, compresslevel=6)
    with zipfile.ZipFile(path) as check:
        if check.testzip() is not None or set(check.namelist()) != names:
            raise SystemExit(f"Archive verification failed: {path.name}")
    print(f"{path.name}  {len(names)} files  {path.stat().st_size:,} bytes")
    return f"{hashlib.sha256(path.read_bytes()).hexdigest()}  {path.name}\n"


def build() -> None:
    OUT.mkdir(exist_ok=True)
    server = collect(SERVER)
    hashes = archive("source", server | collect(SOURCES)) + archive("web", server | dependencies())
    (OUT / "SHA256SUMS").write_text(hashes, encoding="ascii", newline="\n")


if __name__ == "__main__":
    build()
