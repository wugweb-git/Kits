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
            (a plugin in PATHS writes them where its own layout puts them)
            A plugin with "tokens_only" gets the token block of admin.css.tpl and its extras, scoped to its own body class
            ("scope"), and only the "parts" it names (Kits Core: the admin layer and the icon helper).
"""
import json
import re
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
    # Kits Core keeps WordPress's own markup (owner, 19 Dec 2026): only the token block with its extras (the navigation bar),
    # scoped to body.kits-ui, and the icon helper. CSS names use "kits-", PHP functions "kits_core_" (the theme has kits_icon()).
    "kits-core": {"name": "Kits Core", "front": False, "prefix": "kits", "php": "kits_core", "scope": "kits-ui", "tokens_only": True, "parts": ("admin", "icons")},
}

# Where a plugin's generated files go when its layout differs from the default (paths from the plugin folder).
DEFAULT_PATHS = {
    "admin": "assets/admin.css",
    "dashboard": "assets/dashboard.css",
    "front": "assets/css/{slug}-front.css",
    "icons": "includes/{slug}-icons.php",
    "js": "assets/js/{slug}-ui.js",
}
PATHS = {
    "directoryweb": {
        "admin": "assets/admin/admin.css",
        "dashboard": "assets/admin/dashboard.css",
        "front": "assets/public/front.css",
        "icons": "includes/core/icons.php",
        "js": "assets/shared/ui.js",
    },
    "sourceweb": {
        "icons": "includes/core/icons.php",
    },
    "rankweb": {
        "icons": "includes/core/icons.php",
    },
    "mailweb": {"icons": "includes/core/icons.php"},
    "planweb": {"icons": "includes/core/icons.php"},
}


def out_path(slug, kind):
    return (PATHS.get(slug, {}).get(kind) or DEFAULT_PATHS[kind]).format(slug=slug)


# The id of each plugin's WordPress Dashboard box: assets/dashboard.css is admin.css with body.pw-ui replaced by it.
WIDGET_ID = {
    "insightweb": "insightweb_dashboard",
    "planweb": "planweb_next",
    "mailweb": "mailweb_widget",
    "rankweb": "rankweb_dashboard",
    "sourceweb": "sourceweb_dashboard",
    "directoryweb": "dashboard_directoryweb",
}

# Status colours: (background, border, text, icon). Text must reach 4.5:1 on its background and on white; the icon 3:1 on both.
STATUS = {
    "success": ("#e8f5ed", "#7fbf98", "#0b5a2a", "#157a3c"),
    "error": ("#fdeded", "#e29a98", "#9f1f1c", "#c62828"),
    "warning": ("#fff4dc", "#d9ac4a", "#6a4300", "#935f00"),
    "info": ("#e8f1fa", "#8db3d6", "#0a4a7d", "#1565a8"),
    "neutral": ("#f0f0f0", "#b5b5b5", "#3a3a3a", "#5c5c5c"),
}
# Chart palette: six series colours (3:1 or better on white; no two closer than DELTA_E_MIN under normal, protan, deutan or
# tritan vision), a sequential ramp (light to dark) and a diverging ramp (one hue each side of a light middle).
SERIES = ["#3213ae", "#1788d3", "#bc2f67", "#7a1f1f", "#561f7a", "#d31717"]
SEQ = ["#eaf1f8", "#bcd4ea", "#7fa9d1", "#3f78ad", "#174a7a"]
DIV = ["#b45309", "#e8a35e", "#f2f2f2", "#7fa9d1", "#174a7a"]
DELTA_E_MIN = 15
SIM = {
    "protan": [[0.152286, 1.052583, -0.204868], [0.114503, 0.786281, 0.099216], [-0.003882, -0.048116, 1.051998]],
    "deutan": [[0.367322, 0.860646, -0.227968], [0.280085, 0.672501, 0.047413], [-0.011820, 0.042940, 0.968881]],
    "tritan": [[1.255528, -0.076749, -0.178779], [-0.078411, 0.930809, 0.147602], [0.004733, 0.691367, 0.303900]],
}


def _rgb(h):
    h = h.lstrip("#")
    return [int(h[i:i + 2], 16) / 255 for i in (0, 2, 4)]


def _lin(c):
    return c / 12.92 if c <= 0.04045 else ((c + 0.055) / 1.055) ** 2.4


def lum(h):
    r, g, b = [_lin(x) for x in _rgb(h)]
    return 0.2126 * r + 0.7152 * g + 0.0722 * b


def ratio(a, b):
    la, lb = sorted((lum(a), lum(b)), reverse=True)
    return (la + 0.05) / (lb + 0.05)


def _lab(h):
    r, g, b = [_lin(x) for x in _rgb(h)]
    x, y, z = (0.4124 * r + 0.3576 * g + 0.1805 * b) / 0.95047, 0.2126 * r + 0.7152 * g + 0.0722 * b, (0.0193 * r + 0.1192 * g + 0.9505 * b) / 1.08883
    f = lambda t: t ** (1 / 3) if t > 0.008856 else 7.787 * t + 16 / 116
    return 116 * f(y) - 16, 500 * (f(x) - f(y)), 200 * (f(y) - f(z))


def _sim(h, m):
    c = [_lin(x) for x in _rgb(h)]
    o = [max(0, min(1, sum(m[i][j] * c[j] for j in range(3)))) for i in range(3)]
    g = lambda v: 12.92 * v if v <= 0.0031308 else 1.055 * v ** (1 / 2.4) - 0.055
    return "#%02x%02x%02x" % tuple(round(g(v) * 255) for v in o)


def _de(a, b):
    return sum((p - q) ** 2 for p, q in zip(_lab(a), _lab(b))) ** 0.5


def series_separation():
    worst = 1e9
    for i, a in enumerate(SERIES):
        for b in SERIES[i + 1:]:
            worst = min(worst, _de(a, b), *[_de(_sim(a, m), _sim(b, m)) for m in SIM.values()])
    return worst


def contrast_rows():
    rows = []
    for k, (bg, bd, ink, ic) in STATUS.items():
        r1, r2 = ratio(ink, bg), ratio(ink, "#ffffff")
        if r1 < 4.5 or r2 < 4.5:
            sys.exit("status colour %s fails AA: %.2f on its background, %.2f on white" % (k, r1, r2))
        if ratio(ic, bg) < 3 or ratio(ic, "#ffffff") < 3:
            sys.exit("status icon colour %s fails 3:1" % k)
        rows.append(" *   %-8s text %s on %s = %.1f:1 (on white %.1f:1); icon %s %.1f:1" % (k, ink, bg, r1, r2, ic, ratio(ic, bg)))
    for label, fg, bg in (("body text", "#1a1a1a", "#ffffff"), ("muted text", "#52575c", "#ffffff"), ("muted on grey", "#52575c", "#f6f6f6"), ("button text", "#ffffff", "#1a1a1a")):
        r = ratio(fg, bg)
        if r < 4.5:
            sys.exit("%s fails AA: %.2f" % (label, r))
        rows.append(" *   %-13s %s on %s = %.1f:1" % (label, fg, bg, r))
    for c in SERIES:
        if ratio(c, "#ffffff") < 3:
            sys.exit("chart series colour %s fails 3:1 on white" % c)
    sep = series_separation()
    if sep < DELTA_E_MIN:
        sys.exit("chart series colours are too close for colour-blind readers (min CIE76 delta E %.1f < %d)" % (sep, DELTA_E_MIN))
    for name, ramp in (("sequential", SEQ), ("diverging", DIV)):
        ls = [lum(c) for c in ramp]
        if name == "sequential" and ls != sorted(ls, reverse=True):
            sys.exit("sequential ramp is not monotonic in lightness")
        if name == "diverging" and not (ls[0] < ls[1] < ls[2] and ls[2] > ls[3] > ls[4]):
            sys.exit("diverging ramp does not pass through a light middle")
    rows.append(" *   chart series: 6 colours, 3:1 or better on white, min colour-blind separation delta E %.0f (>= %d)" % (sep, DELTA_E_MIN))
    return "\n".join(rows)


def fill(tpl, slug, cfg):
    pre = cfg.get("prefix", slug)  # CSS and class prefix: the slug unless the plugin names its own
    out = tpl.replace("@CONTRAST@", contrast_rows())
    for k, (bg, bd, ink, ic) in STATUS.items():
        out = out.replace("@%s_BG@" % k.upper(), bg).replace("@%s_BORDER@" % k.upper(), bd).replace("@%s_INK@" % k.upper(), ink).replace("@%s_ICON@" % k.upper(), ic)
    for i, c in enumerate(SERIES):
        out = out.replace("@SERIES_%d@" % (i + 1), c)
    for i, c in enumerate(SEQ):
        out = out.replace("@SEQ_%d@" % (i + 1), c)
    for i, c in enumerate(DIV):
        out = out.replace("@DIV_%d@" % (i + 1), c)
    icons = json.loads(read(SRC / "icons.json"))["icons"]
    out = re.sub(r"@ICON:([a-z-]+)@", lambda m: icons[m.group(1)], out)
    out = out.replace("@package @S@", "@package " + slug).replace("@S@_", cfg.get("php", pre) + "_")
    return out.replace("@NAME@", cfg["name"]).replace("@P@", pre + "-").replace("@S@", pre)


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


def _lucide_version():
    try:
        return json.loads(read(SRC / "icons.json"))["_source"]["version"]
    except Exception:
        return "unknown"


def license_note(cfg):
    return (
        "%s icons\n\n"
        "The shapes in <icons> follow Lucide (https://lucide.dev), copyright the Lucide Contributors,\n"
        "released under the ISC licence:\n\n"
        "Permission to use, copy, modify, and/or distribute this software for any purpose with or without fee is\n"
        "hereby granted, provided that the above copyright notice and this permission notice appear in all copies.\n\n"
        "THE SOFTWARE IS PROVIDED \"AS IS\" AND THE AUTHOR DISCLAIMS ALL WARRANTIES WITH REGARD TO THIS SOFTWARE\n"
        "INCLUDING ALL IMPLIED WARRANTIES OF MERCHANTABILITY AND FITNESS. IN NO EVENT SHALL THE AUTHOR BE LIABLE FOR\n"
        "ANY SPECIAL, DIRECT, INDIRECT, OR CONSEQUENTIAL DAMAGES OR ANY DAMAGES WHATSOEVER RESULTING FROM LOSS OF USE,\n"
        "DATA OR PROFITS, WHETHER IN AN ACTION OF CONTRACT, NEGLIGENCE OR OTHER TORTIOUS ACTION, ARISING OUT OF OR IN\n"
        "CONNECTION WITH THE USE OR PERFORMANCE OF THIS SOFTWARE.\n\n"
        "No third-party brand logos are bundled. Sources and AI models get a neutral monogram; a site can supply its own\n"
        "mark through the <slug>_brand_icon filter.\n\n"
        "Upstream: lucide-static %s (ISC), vendored by tools/build/vendor-icons.py.\n" % (cfg["name"], _lucide_version())
    )


# Where the token block of admin.css.tpl ends: a tokens_only plugin takes the template up to here.
TOKENS_END = "\n/* Page chrome"


def tokens_only(tpl, cfg):
    """The token block of admin.css.tpl alone, with no component rules."""
    if TOKENS_END not in tpl:
        sys.exit("admin.css.tpl: the end of the token block (%r) is not found" % TOKENS_END.strip())
    head = tpl[: tpl.index(TOKENS_END)].rstrip("\n") + "\n"
    return head + "\n/* %s takes the token block only: no component rules, so WordPress's own screens keep their look. */\n" % cfg["name"]


def outputs():
    """Return {absolute path: content}."""
    res = {}
    admin_tpl, front_tpl = read(SRC / "admin.css.tpl"), read(SRC / "front.css.tpl")
    js_tpl = read(SRC / "ui.js.tpl")
    for slug, cfg in PLUGINS.items():
        base = ROOT / "plugins" / slug
        parts = cfg.get("parts", ("admin", "dashboard", "front", "icons", "js"))
        tpl = tokens_only(admin_tpl, cfg) if cfg.get("tokens_only") else admin_tpl
        admin = with_extras(fill(tpl, slug, cfg), extras_of(slug, "admin"), slug)
        if cfg.get("scope"):
            admin = admin.replace("body.pw-ui", "body." + cfg["scope"])
        res[base / out_path(slug, "admin")] = admin
        if "dashboard" not in parts:  # a plugin with fewer parts: the admin layer, and the icon helper when it asks for it
            if "icons" in parts:
                res[base / out_path(slug, "icons")] = icons_php(slug, cfg)
                res[base / "LICENSE-icons.txt"] = license_note(cfg).replace("<icons>", out_path(slug, "icons")).replace("<slug>", cfg.get("php", slug))
            continue
        # The WordPress Dashboard box: the same tokens and components, scoped to the box instead of body.pw-ui.
        res[base / out_path(slug, "dashboard")] = admin.replace("body.pw-ui .postbox", "#" + WIDGET_ID[slug]).replace("body.pw-ui", "#" + WIDGET_ID[slug]).replace("(generated by tools/build/gen-vanilla-css.py from admin.css.tpl", "(Dashboard box; generated by tools/build/gen-vanilla-css.py from admin.css.tpl", 1)
        if cfg["front"]:
            res[base / out_path(slug, "front")] = with_extras(fill(front_tpl, slug, cfg), extras_of(slug, "front"), slug)
        res[base / out_path(slug, "icons")] = icons_php(slug, cfg)
        res[base / out_path(slug, "js")] = fill(js_tpl, slug, cfg)
        res[base / "LICENSE-icons.txt"] = license_note(cfg).replace("<icons>", out_path(slug, "icons") if slug in PATHS else "includes/*-icons.php").replace("<slug>", slug) + read(SRC / "extras" / (slug + ".license.txt"))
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
