"""Install the audited PDF.js browser distribution from npm. No server-side Node runtime."""
import base64
import hashlib
import io
from pathlib import Path
import re
import tarfile
import urllib.request

VERSION = "6.5.438"
SHA512 = "vg8Pw1x+AFKy4AMDvhuWl5cOYV8d698UoEANoFFhc79hqXDnZQqnOXoxw3HG907WHOg1JYOvLhP756boddFxpA=="
DEST = Path(__file__).resolve().parents[1] / "public/assets/pdfjs" / VERSION


def install(data):
    if hashlib.sha512(data).digest() != base64.b64decode(SHA512):
        raise SystemExit("PDF.js integrity check failed")
    with tarfile.open(fileobj=io.BytesIO(data)) as archive:
        for entry in archive:
            if not entry.isfile():
                continue
            name = entry.name.removeprefix("package/")
            if name in ("legacy/build/pdf.min.mjs", "legacy/build/pdf.worker.min.mjs"):
                name = Path(name).name.replace(".mjs", ".js")
            elif name != "LICENSE" and not re.fullmatch(r"(cmaps|standard_fonts)/[a-zA-Z0-9._-]+", name):
                continue
            target = DEST / name
            target.parent.mkdir(parents=True, exist_ok=True)
            target.write_bytes(archive.extractfile(entry).read())
    for name in ("LICENSE", "pdf.min.js", "pdf.worker.min.js"):
        assert (DEST / name).is_file()


if __name__ == "__main__":
    with urllib.request.urlopen(f"https://registry.npmjs.org/pdfjs-dist/-/pdfjs-dist-{VERSION}.tgz", timeout=60) as response:
        install(response.read())
