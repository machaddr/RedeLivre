"""Refresh the vendored, lazy-loaded syntax highlighter. Needs Python 3 and Node.js."""
import base64
import hashlib
import io
from pathlib import Path
import re
import subprocess
import sys
import tarfile
import urllib.request

VERSION = "11.13.0"
INTEGRITY = "MLjGCvvXhQmBPuCFA0UWl7FGwL8mAsHASG6XJ2PdEq2ZGy/bVwEZRejnUIWzvfbtxUFR0ULNYU0jaw6pHjYJPg=="
URL = f"https://registry.npmjs.org/@highlightjs/cdn-assets/-/cdn-assets-{VERSION}.tgz"
DEST = Path(__file__).resolve().parents[1] / "public/assets/highlight" / VERSION


def main():
    with urllib.request.urlopen(URL, timeout=30) as response:
        data = response.read()
    if hashlib.sha512(data).digest() != base64.b64decode(INTEGRITY):
        raise SystemExit("Highlight.js integrity check failed")
    DEST.mkdir(parents=True, exist_ok=True)
    with tarfile.open(fileobj=io.BytesIO(data)) as archive:
        for name in archive.getnames():
            if name == "package/LICENSE":
                target = DEST / "LICENSE"
            elif re.fullmatch(r"package/es/(core|languages/[a-z0-9_-]+)\.min\.js", name):
                target = DEST / name.removeprefix("package/es/")
            else:
                continue
            target.parent.mkdir(exist_ok=True)
            target.write_bytes(archive.extractfile(name).read())
    (DEST / "package.json").write_text('{"type":"module","private":true}\n')
    subprocess.run([sys.argv[1] if len(sys.argv) > 1 else "node",
                    Path(__file__).with_name("syntax-catalog.mjs")], cwd=DEST, check=True)


if __name__ == "__main__":
    main()
