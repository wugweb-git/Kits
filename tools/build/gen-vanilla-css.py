#!/usr/bin/env python3
"""Generate each plugin's own plain CSS, icon helper and UI script from one template set.

Every plugin ships its own copy (own class prefix, own CSS variables, nothing shared, no theme or other-plugin dependency).

  python3 tools/build/gen-vanilla-css.py            write the files (same as --write)
  python3 tools/build/gen-vanilla-css.py --check    fail when a generated file differs from the template output (CI)

Templates:  tools/build/vanilla-css/{admin.css.tpl,front.css.tpl,icons.php.tpl,ui.js.tpl,icons.json}
Extras:     tools/build/vanilla-css/extras/<slug>.{admin.css,front.css,icons.json}   (plugin-specific rules that already existed)
Output:     plugins/<slug>/assets/admin.css
            plugins/<slug>/assets/css/<slug>-front.css      (plugins that print front-end markup)
            plugins/<slug>/includes/<slug>-icons.php
            plugins/<slug>/assets/js/<slug>-ui.js
            plugins/<slug>/LICENSE-icons.txt
"""
import json
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SRC = ROOT / "tools" / "build" / "vanilla-css"

PLUGINS = {
    "directoryweb": {"name": "DirectoryWeb", "front": True},
    "rankweb": {"name": "RankWeb", "front": True},
    "sourceweb": {"name": "SourceWeb", "front": True},
    "planweb": {"name": "PlanWeb", "front": False},
    "mailweb": {"name": "MailWeb", "front": False},
    "insightweb": {"name": "InsightWeb", "front": False},
}

# Status colours: (background, border, ink). Ink must reach 4.5:1 on its background and on white.
STATUS = {
    "success": ("#e8f5ed", "#7fbf98", "#0b5a2a"),
    "error": ("#fdeded", "#e29a98", "#9f1f1c"),
    "warning": ("#fff4dc", "#d9ac4a", "#6a4300"),
    "info": ("#e8f1fa", "#8db3d6", "#0a4a7d"),
    "neutral": ("#f0f0f0", "#b5b5b5", "#3a3a3a"),
}


def lum(h):
    h = h.lstrip("#")
    r, g, b = (int(h[i:i + 2], 16) / 255 for i in (0, 2, 4))
    f = lambda c: c / 12.92 if c <= 0.03928 else ((c + 0.055) / 1.055) ** 2.4
    return 0.2126 * f(r) + 0.7152 * f(g) + 0.0722 * f(b)


def ratio(a, b):
    la, lb = sorted((lum(a), lum(b)), reverse=True)
    return (la + 0.05) / (lb + 0.05)


def contrast_rows():
    rows = []
    for k, (bg, bd, ink) in STATUS.items():
        r1, r2 = ratio(ink, bg), ratio(ink, "#ffffff")
        if r1 < 4.5 or r2 < 4.5:
            sys.exit("status colour %s fails AA: %.2f on its background, %.2f on white" % (k, r1, r2))
        rows.append(" *   %-8s ink %s on %s = %.1f:1 (on white %.1f:1)" % (k, ink, bg, r1, r2))
    for label, fg, bg in (("body ink", "#1a1a1a", "#ffffff"), ("muted text", "#52575c", "#ffffff"), ("muted on grey", "#52575c", "#f6f6f6"), ("button text", "#ffffff", "#1a1a1a")):
        r = ratio(fg, bg)
        if r < 4.5:
            sys.exit("%s fails AA: %.2f" % (label, r))
        rows.append(" *   %-13s %s on %s = %.1f:1" % (label, fg, bg, r))
    return "\n".join(rows)


def fill(tpl, slug, cfg):
    out = tpl.replace("@CONTRAST@", contrast_rows())
    for k, (bg, bd, ink) in STATUS.items():
        out = out.replace("@%s_BG@" % k.upper(), bg).replace("@%s_BORDER@" % k.upper(), bd).replace("@%s_INK@" % k.upper(), ink)
    return out.replace("@NAME@", cfg["name"]).replace("@P@", slug + "-").replace("@S@", slug)


def read(p):
    return p.read_text(encoding="utf-8") if p.exists() else ""


def extras_of(slug, layer):
    """All extras files for a layer, in name order: <slug>.<layer>.css, then <slug>.<layer>.*.css."""
    files = sorted((SRC / "extras").glob("%s.%s*.css" % (slug, layer)))
    return "\n".join(read(f).strip("\n") for f in files)


def with_extras(body, extras, slug):
    extras = extras.strip("\n")
    if not extras:
        return body.rstrip("\n") + "\n"
    return body.rstrip("\n") + "\n\n/* Plugin-specific rules (tools/build/vanilla-css/extras/%s). */\n%s\n" % (slug, extras)


def php_str(s):
    return "'" + s.replace("\\", "\\\\").replace("'", "\\'") + "'"


def icons_php(slug, cfg):
    base = json.loads(read(SRC / "icons.json"))
    extra = json.loads(read(SRC / "extras" / (slug + ".icons.json")) or "{}")
    icons = dict(base["icons"])
    icons.update(extra.get("icons", {}))
    aliases = dict(base["aliases"])
    aliases.update(extra.get("aliases", {}))
    pre = extra.get("prefix_aliases", {})
    rows = "\n".join("\t\t\t%s => %s," % (php_str(k), php_str(v)) for k, v in sorted(icons.items()))
    arows = "\n".join("\t\t\t%s => %s," % (php_str(k), php_str(v)) for k, v in sorted(aliases.items()) if k not in icons)
    prows = "\n".join("\t\t\t%s => %s," % (php_str(k), php_str(v)) for k, v in sorted(pre.items()))
    out = fill(read(SRC / "icons.php.tpl"), slug, cfg)
    return out.replace("@ICON_ROWS@", rows).replace("@ALIAS_ROWS@", arows).replace("@PREFIX_ROWS@", prows)


def license_note(cfg):
    return (
        "%s icons\n\n"
        "The shapes in includes/*-icons.php follow Lucide (https://lucide.dev), copyright the Lucide Contributors,\n"
        "released under the ISC licence:\n\n"
        "Permission to use, copy, modify, and/or distribute this software for any purpose with or without fee is\n"
        "hereby granted, provided that the above copyright notice and this permission notice appear in all copies.\n\n"
        "THE SOFTWARE IS PROVIDED \"AS IS\" AND THE AUTHOR DISCLAIMS ALL WARRANTIES WITH REGARD TO THIS SOFTWARE\n"
        "INCLUDING ALL IMPLIED WARRANTIES OF MERCHANTABILITY AND FITNESS. IN NO EVENT SHALL THE AUTHOR BE LIABLE FOR\n"
        "ANY SPECIAL, DIRECT, INDIRECT, OR CONSEQUENTIAL DAMAGES OR ANY DAMAGES WHATSOEVER RESULTING FROM LOSS OF USE,\n"
        "DATA OR PROFITS, WHETHER IN AN ACTION OF CONTRACT, NEGLIGENCE OR OTHER TORTIOUS ACTION, ARISING OUT OF OR IN\n"
        "CONNECTION WITH THE USE OR PERFORMANCE OF THIS SOFTWARE.\n\n"
        "No third-party brand logos are bundled. Sources and AI models get a neutral monogram; a site can supply its own\n"
        "mark through the <slug>_brand_icon filter.\n" % cfg["name"]
    )


def outputs():
    """Return {absolute path: content}."""
    res = {}
    admin_tpl, front_tpl = read(SRC / "admin.css.tpl"), read(SRC / "front.css.tpl")
    js_tpl = read(SRC / "ui.js.tpl")
    for slug, cfg in PLUGINS.items():
        base = ROOT / "plugins" / slug
        res[base / "assets" / "admin.css"] = with_extras(fill(admin_tpl, slug, cfg), extras_of(slug, "admin"), slug)
        if cfg["front"]:
            res[base / "assets" / "css" / (slug + "-front.css")] = with_extras(fill(front_tpl, slug, cfg), extras_of(slug, "front"), slug)
        res[base / "includes" / (slug + "-icons.php")] = icons_php(slug, cfg)
        res[base / "assets" / "js" / (slug + "-ui.js")] = fill(js_tpl, slug, cfg)
        res[base / "LICENSE-icons.txt"] = license_note(cfg).replace("<slug>", slug)
    return res


def main():
    check = "--check" in sys.argv
    bad = []
    for path, content in outputs().items():
        have = path.read_text(encoding="utf-8") if path.exists() else None
        if have == content:
            continue
        if check:
            bad.append(str(path.relative_to(ROOT)))
        else:
            path.parent.mkdir(parents=True, exist_ok=True)
            path.write_text(content, encoding="utf-8")
            print("wrote", path.relative_to(ROOT))
    if check:
        if bad:
            print("Generated files differ from the templates (run python3 tools/build/gen-vanilla-css.py):")
            print("\n".join("  " + b for b in bad))
            sys.exit(1)
        print("vanilla CSS: %d generated files match their templates" % len(outputs()))


if __name__ == "__main__":
    main()
