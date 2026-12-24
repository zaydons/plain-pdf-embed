#!/usr/bin/env python3
"""Checks the rendered test pages. Used by tests/run-tests.sh.

Usage: check.py <state.json> <out dir> <mode>
  mode: classic | block | gde

Reads the HTML fetched by run-tests.sh from <out dir> and prints one PASS or
FAIL line per check. Exits 1 if any check failed.
"""
import html
import json
import math
import os
import re
import sys

state_path, out_dir, mode = sys.argv[1], sys.argv[2], sys.argv[3]
state = json.load(open(state_path))
failures = 0


def check(name, ok, detail=""):
    global failures
    if not ok:
        failures += 1
    print(("PASS " if ok else "FAIL ") + f"[{mode}] {name}" + ("" if ok else f" -- {detail}"))


def read(name):
    with open(os.path.join(out_dir, name), encoding="utf-8") as f:
        return f.read()


def sections(page_html):
    """Split a page into {case: html} using the CASE markers in the content."""
    parts = re.split(r"CASE (\w+)", page_html)
    return {parts[i]: parts[i + 1] for i in range(1, len(parts) - 1, 2)}


def fmt_bytes(n):
    units = ["B", "KB", "MB", "GB", "TB"]
    p = min(int(math.floor(math.log(n) / math.log(1024))), len(units) - 1)
    v = n / (1024 ** p)
    if units[p] == "KB":
        return f"{int(round(v))}KB"
    r = round(v, 2)
    s = (f"{r:.2f}").rstrip("0").rstrip(".")
    return s + units[p]


def embed(sec):
    """Return (iframe attrs dict, link href, link text) of the embed in a section."""
    m = re.search(r'<div class="zeeblefoon-pdf-embed">(.*?)</div>', sec, re.S)
    if not m:
        return None
    block = m.group(1)
    f = re.search(r"<iframe ([^>]*)>", block)
    attrs = dict(re.findall(r'(\w[\w-]*)="([^"]*)"', f.group(1))) if f else {}
    attrs = {k: html.unescape(v) for k, v in attrs.items()}
    a = re.search(r'<a href="([^"]*)">([^<]*)</a>', block)
    link = (html.unescape(a.group(1)), html.unescape(a.group(2))) if a else (None, None)
    return attrs, link[0], link[1], m.group(0)


def expect_pdf(sec, case, url, size, width="100%", height="500px", link=True):
    e = embed(sec)
    check(f"{case}: viewer rendered", e is not None, "no .zeeblefoon-pdf-embed block")
    if e is None:
        return None
    attrs, href, text, raw = e
    check(f"{case}: iframe src", attrs.get("src") == url + "#view=FitH", attrs.get("src"))
    style = attrs.get("style", "")
    check(f"{case}: width {width}", f"width:{width};" in style, style)
    check(f"{case}: height {height}", f"height:{height};" in style, style)
    check(f"{case}: no third-party viewer", "google" not in raw.lower(), raw)
    if link:
        want = f"Download (PDF, {fmt_bytes(size)})" if size else "Download (PDF)"
        check(f"{case}: download link href", href == url, href)
        check(f"{case}: download link text '{want}'", text == want, text)
    else:
        check(f"{case}: no download link (save=0)", href is None, href)
    return raw


NOTICE = "zeeblefoon-pdf-embed-notice"
pdfs = state["pdfs"]

# ---- [plain_pdf] page --------------------------------------------------------
for who in ("anon", "editor"):
    s = sections(read(f"plain-{who}.html"))
    tag = f"plain_pdf/{who}"
    expect_pdf(s["p1"], f"{tag} p1", pdfs[0]["url"], pdfs[0]["size"])
    expect_pdf(s["p2"], f"{tag} p2", pdfs[1]["url"], pdfs[1]["size"])
    expect_pdf(s["p3_custom"], f"{tag} p3 save=0 640px x 80%", pdfs[2]["url"], 0, "640px", "80%", link=False)
    expect_pdf(s["external"], f"{tag} external URL (no size)", state["external"], 0)
    expect_pdf(s["query"], f"{tag} query string", pdfs[0]["url"] + "?ver=2&x=1", pdfs[0]["size"])
    doc = s["doc"]
    check(f"{tag} .doc: no viewer", "zeeblefoon-pdf-embed-frame" not in doc and ".doc#" not in doc)
    if who == "anon":
        check(f"{tag} .doc: no visitor output", NOTICE not in doc and "zeeblefoon-test.doc" not in doc, doc[:300])
    else:
        check(f"{tag} .doc: editor notice shown", NOTICE in doc and "Only PDF files are supported" in doc, doc[:300])

# ---- [gview] page ------------------------------------------------------------
for who in ("anon", "editor"):
    page = read(f"gview-{who}.html")
    s = sections(page)
    tag = f"gview/{who}"
    if mode == "gde":
        check(f"{tag}: [gview] left to Google Doc Embedder", "docs.google.com/viewer" in page and "zeeblefoon-pdf-embed-frame" not in page)
        continue
    g1 = expect_pdf(s["g1"], f"{tag} g1", pdfs[0]["url"], pdfs[0]["size"])
    expect_pdf(s["g2_relative"], f"{tag} g2 relative path", state["uploads_url"] + pdfs[1]["relative"], pdfs[1]["size"])
    expect_pdf(s["g3_profile"], f"{tag} g3 profile=2 ignored", pdfs[2]["url"], pdfs[2]["size"])
    expect_pdf(s["g4_users"], f"{tag} g4 save=users shows link", pdfs[3]["url"], pdfs[3]["size"])
    expect_pdf(s["g5"], f"{tag} g5 500 x 700px", pdfs[4]["url"], pdfs[4]["size"], "500px", "700px")
    doc = s["doc"]
    check(f"{tag} .doc: no viewer", "zeeblefoon-pdf-embed-frame" not in doc)
    if who == "anon":
        check(f"{tag} .doc: no visitor output", NOTICE not in doc and "zeeblefoon-test.doc" not in doc, doc[:300])
    else:
        check(f"{tag} .doc: editor notice shown", NOTICE in doc and "Only PDF files are supported" in doc, doc[:300])

    # Same PDF, same default attributes: both shortcodes give identical markup.
    p1 = embed(sections(read(f"plain-{who}.html"))["p1"])
    check(f"{tag}: [gview] and [plain_pdf] render identically (page)", g1 is not None and p1 is not None and g1 == p1[3])

# ---- do_shortcode() comparison for every PDF ---------------------------------
cmp_path = os.path.join(out_dir, "compare.json")
if mode != "gde" and os.path.exists(cmp_path):
    for row in json.load(open(cmp_path)):
        check(f"do_shortcode identical for {os.path.basename(row['file'])} {row['atts']}", row["same"], row)

# ---- Outbound HTTP during render ---------------------------------------------
log = read("http.log") if os.path.exists(os.path.join(out_dir, "http.log")) else ""
lines = [l for l in log.splitlines() if l.strip()]
ours = [l for l in lines if "shortcode=plain_pdf" in l or (mode != "gde" and "shortcode=gview" in l)]
check("zero outbound HTTP requests while rendering our shortcodes", not ours, "\n".join(ours))
if mode != "gde":
    check("zero outbound HTTP requests during the page loads at all", not lines, "\n".join(lines))
else:
    gde_lines = [l for l in lines if "shortcode=gview" in l]
    print(f"INFO [gde] Google Doc Embedder made {len(gde_lines)} HTTP request(s) while rendering [gview] (expected; not ours)")

# ---- Media Library insert (Classic Editor) -----------------------------------
mi_path = os.path.join(out_dir, "media-insert.json")
if mode in ("classic", "gde") and os.path.exists(mi_path):
    mi = json.load(open(mi_path))
    want = f'[plain_pdf file="{pdfs[0]["url"]}"]'
    check("media insert: PDF inserts [plain_pdf file=...]", mi.get("pdf", "").strip() == want, mi.get("pdf"))
    d = mi.get("doc", "").strip()
    if mode == "gde":
        # GDE's own media hook still turns non-PDFs into [gview]; ours must leave that alone.
        check("media insert: .doc left to GDE's own hook", d == f'[gview file="{state["doc"]["url"]}"]', d)
    else:
        check("media insert: .doc keeps WordPress's normal link", d.startswith("<a href=") and state["doc"]["url"] in d and "[" not in d, d)
elif mode in ("classic", "gde"):
    check("media insert results present", False, "media-insert.json missing")

# ---- Admin notice ------------------------------------------------------------
adm_path = os.path.join(out_dir, "admin.html")
if os.path.exists(adm_path):
    adm = read("admin.html")
    shown = "Google Doc Embedder is still active" in adm
    if mode == "gde":
        check("admin notice shown while GDE is active", shown)
        check("admin notice is dismissible", re.search(r'notice-warning is-dismissible"><p><strong>Zeeblefoon PDF Embed:', adm) is not None)
    else:
        check("no GDE admin notice while GDE is inactive", not shown)

sys.exit(1 if failures else 0)
