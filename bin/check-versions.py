#!/usr/bin/env python3
"""Report what is out of date for Zeeblefoon PDF Embed.

Checks, against live data from WordPress.org and php.net:

  * readme.txt "Tested up to" against the newest WordPress release.
  * The PHP versions CI tests against the newest supported PHP release.
  * The WordPress.org listing against the repository: a "Stable tag" that was
    never deployed, or a readme change (such as "Tested up to") that has not
    been pushed to WordPress.org yet.

Prints a Markdown report. Exits 0 when everything is current, 1 when something
needs attention, 2 when a source could not be reached.

    bin/check-versions.py              # report to stdout
    bin/check-versions.py report.md    # also write the report to a file
"""

import json
import re
import sys
import urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
SLUG = "zeeblefoon-pdf-embed"
WORKFLOWS = [ROOT / ".github/workflows/ci.yml", ROOT / ".github/workflows/compat.yml"]


def fetch_json(url):
    request = urllib.request.Request(url, headers={"User-Agent": "zeeblefoon-version-check"})
    with urllib.request.urlopen(request, timeout=30) as response:
        return json.load(response)


def major_minor(version):
    parts = [int(p) for p in re.findall(r"\d+", version)[:2]]
    return tuple(parts + [0] * (2 - len(parts)))


def readme_field(name):
    text = (ROOT / "readme.txt").read_text(encoding="utf-8")
    match = re.search(rf"^{re.escape(name)}:\s*(.+?)\s*$", text, re.MULTILINE)
    return match.group(1) if match else None


def workflow_php_versions(path):
    """PHP versions listed in a workflow's matrix (php: [...] or php: '8.x')."""
    text = path.read_text(encoding="utf-8")
    found = set()
    for value in re.findall(r"\bphp:\s*(\[[^\]]*\]|'[^']*'|\"[^\"]*\"|[\d.]+)", text):
        found.update(re.findall(r"\d+\.\d+", value))
    return found


def main():
    problems = []
    notes = []

    try:
        wp_latest = fetch_json("https://api.wordpress.org/core/version-check/1.7/")["offers"][0]["current"]
        php_active = fetch_json("https://www.php.net/releases/active.php")
        listing = fetch_json(
            "https://api.wordpress.org/plugins/info/1.2/?action=plugin_information"
            f"&request%5Bslug%5D={SLUG}&request%5Bfields%5D%5Bsections%5D=0"
        )
    except Exception as error:  # noqa: BLE001 - any network failure is reported the same way
        print(f"Could not reach WordPress.org or php.net: {error}")
        return 2

    # WordPress: "Tested up to" only needs to name the major.minor release.
    tested = readme_field("Tested up to") or "0"
    if major_minor(wp_latest) > major_minor(tested):
        problems.append(
            f"**WordPress {wp_latest} is out**; readme.txt says `Tested up to: {tested}`. "
            "Check the latest Compatibility run passed on it, then set `Tested up to` to "
            f"`{'.'.join(map(str, major_minor(wp_latest)))}` and run the *Update readme on WordPress.org* workflow."
        )
    else:
        notes.append(f"WordPress {wp_latest}: covered by `Tested up to: {tested}`.")

    # PHP: the newest supported release should be in every CI matrix.
    active = sorted({v for branch in php_active.values() for v in branch}, key=major_minor)
    newest_php = active[-1]
    for path in WORKFLOWS:
        if not path.exists():
            continue
        tested_php = workflow_php_versions(path)
        if not tested_php:
            continue
        if major_minor(newest_php) > max(major_minor(v) for v in tested_php):
            problems.append(
                f"**PHP {newest_php} is out**; `{path.relative_to(ROOT)}` tests up to "
                f"{max(tested_php, key=major_minor)}. Add {newest_php} to its matrix."
            )
    if not any(p.startswith(f"**PHP {newest_php}") for p in problems):
        notes.append(f"PHP {newest_php} (newest supported): in every CI matrix.")

    required_php = readme_field("Requires PHP") or ""
    if required_php and major_minor(required_php) < major_minor(active[0]):
        notes.append(
            f"`Requires PHP: {required_php}` is below the oldest supported PHP release "
            f"({active[0]}). That is allowed; raise it only to use newer PHP features."
        )

    # WordPress.org listing against the repository.
    if "error" in listing:
        problems.append(f"WordPress.org has no listing for `{SLUG}`: {listing['error']}")
    else:
        stable = readme_field("Stable tag") or ""
        if listing.get("version") != stable:
            problems.append(
                f"readme.txt says `Stable tag: {stable}` but WordPress.org serves "
                f"{listing.get('version')}. Publish a GitHub release tagged `{stable}`."
            )
        elif listing.get("tested") and major_minor(listing["tested"]) < major_minor(tested):
            problems.append(
                f"readme.txt says `Tested up to: {tested}` but WordPress.org still shows "
                f"{listing['tested']}. Run the *Update readme on WordPress.org* workflow."
            )
        else:
            notes.append(f"WordPress.org listing matches: version {listing.get('version')}, tested up to {listing.get('tested')}.")

    lines = ["## Zeeblefoon PDF Embed: version check", ""]
    if problems:
        lines += ["Needs attention:", ""] + [f"- {p}" for p in problems] + [""]
    else:
        lines += ["Everything is current.", ""]
    lines += ["Current:", ""] + [f"- {n}" for n in notes]
    report = "\n".join(lines) + "\n"

    print(report)
    if len(sys.argv) > 1:
        Path(sys.argv[1]).write_text(report, encoding="utf-8")
    return 1 if problems else 0


if __name__ == "__main__":
    sys.exit(main())
