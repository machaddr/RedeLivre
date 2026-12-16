"""Check the language catalogues. Run from any directory with Python 3.10+ and PHP."""
import argparse
from pathlib import Path
import collections
import json
import re
import subprocess
ROOT = Path(__file__).resolve().parents[1]
errors = []


def php(path):
    script = "echo json_encode(require $argv[1], JSON_THROW_ON_ERROR);"
    return json.loads(subprocess.check_output(["php", "-r", script, str(path)], cwd=ROOT))


def check(code, surface, catalog, base, pattern):
    for key, value in catalog.items():
        if key not in base:
            continue
        variables = lambda string: collections.Counter(re.findall(pattern, string))
        if not value.strip() or variables(value) != variables(base[key]):
            errors.append(f"{code}: check {surface} {key}")
    return len(catalog.keys() & base.keys())


parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("--report", action="store_true", help="Print resource counts per language")
mode = parser.add_mutually_exclusive_group()
mode.add_argument("--write-coverage", action="store_true", help="Refresh the coverage table in doc/translations.md")
mode.add_argument("--check-coverage", action="store_true", help="Fail if the documented coverage is stale")
args = parser.parse_args()
languages = php("config/languages.php")
rows = []
english = php("lang/en/messages.php")
for code in languages:
    path = ROOT / "lang" / code / "messages.php"
    labels = re.findall(r"^\s*'([\w.-]+)'\s*=>", path.read_text(encoding="utf-8"), flags=re.M)
    for key, count in collections.Counter(labels).items():
        if count > 1:
            errors.append(f"{code}: duplicate web string {key}")
    web = php(path)
    wc = check(code, "web", web, english, r"(?<![a-zA-Z0-9_]):[a-zA-Z_][a-zA-Z0-9_]*")
    rows.append(f"| {code} | {languages[code]} | {wc}/{len(english)} |")
    if args.report:
        print(f"{code:<8} web {wc:3}/{len(english)}")
if errors:
    raise SystemExit("\n".join(errors))
print(f"Verified placeholders and resource names for {len(languages)} languages.")

if args.write_coverage or args.check_coverage:
    path = ROOT / "doc/translations.md"
    current = path.read_text(encoding="utf-8")
    marker = "## Resource coverage\n"
    intro, found, _ = current.partition(marker)
    if not found:
        raise SystemExit("Missing coverage heading in doc/translations.md")
    header = "| Code | Language | Translated keys |\n| --- | --- | ---: |\n"
    updated = intro + marker + "\n" + header + "\n".join(rows) + "\n"
    if args.write_coverage:
        path.write_text(updated, encoding="utf-8", newline="\n")
    elif current != updated:
        raise SystemExit("Refresh the language table with python tests/translations.py --write-coverage")
