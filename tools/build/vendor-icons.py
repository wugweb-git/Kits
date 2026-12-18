#!/usr/bin/env python3
"""Vendor the utility icons (Lucide, ISC) from the lucide-static npm package. Brand logos are NOT bundled: InsightWeb resolves
them from the site's Media Library (see insightweb_brand_icon()).

  npm install --ignore-scripts --prefix <scratch dir> lucide-static     (never into the repo)
  python3 tools/build/vendor-icons.py <scratch dir>

Writes tools/build/vanilla-css/icons.json (utility icons, exact upstream path data, by name) and
It records the package version and licence.
The plugin icon names on the left are ours; the right-hand side is the upstream file name.
"""
import json
import re
import sys
from pathlib import Path

SRC = Path(__file__).resolve().parent / "vanilla-css"

# our name -> Lucide file name
LUCIDE = {
    "add": "plus", "bell": "bell", "calendar": "calendar", "check": "check", "clock": "clock", "cpu": "cpu",
    "delete": "trash-2", "dot": "dot", "download": "download", "duplicate": "copy", "edit": "pencil",
    "error": "circle-x", "external-link": "external-link", "filter": "funnel", "globe": "globe", "help": "circle-question-mark",
    "inbox": "inbox", "info": "info", "key": "key-round", "link": "link", "loading": "loader-circle", "lock": "lock",
    "mail": "mail", "map-pin": "map-pin", "newspaper": "newspaper", "pause": "pause", "play": "play",
    "refresh": "refresh-cw", "rss": "rss", "search": "search", "settings": "settings", "success": "circle-check",
    "tag": "tag", "upload": "upload", "view": "eye", "warning": "triangle-alert", "x": "x",
    # added for InsightWeb's screens
    "image": "image", "wifi-off": "wifi-off", "chevron-left": "chevron-left", "chevron-right": "chevron-right",
    "trending-up": "trending-up", "trending-down": "trending-down", "bar-chart": "chart-column", "line-chart": "chart-line",
    "file": "file", "file-text": "file-text", "chevron-up": "chevron-up", "chevron-down": "chevron-down",
    "chevron-left": "chevron-left", "chevron-right": "chevron-right", "arrow-up": "arrow-up", "arrow-down": "arrow-down",
    "sort": "arrow-up-down", "shield": "shield", "shield-check": "shield-check", "bot": "bot", "server": "server",
    "plug": "plug", "unplug": "unplug", "save": "save", "restore": "rotate-ccw", "test": "flask-conical",
    "minus": "minus", "arrow-right": "arrow-right", "dashboard": "layout-dashboard", "checklist": "list-checks",
    "activity": "activity", "gauge": "gauge", "zap": "zap", "users": "users", "power": "power", "sparkles": "sparkles",
    "import": "file-up", "export": "file-down", "wifi-off": "wifi-off", "ban": "ban", "alert-circle": "circle-alert",
    "list": "list", "mouse": "mouse-pointer-click", "database": "database", "history": "history", "clipboard": "clipboard-check", "stale": "history", "eye-off": "eye-off", "pen-line": "pen-line", "circle": "circle",
    # added for MailWeb's screens and the shared back/forward arrows
    "reply": "reply", "forward": "forward", "archive": "archive", "paperclip": "paperclip", "send": "send", "folder": "folder", "arrow-left": "arrow-left",
}
ALIASES = {
    "trash": "delete", "eye": "view", "plus": "add", "copy": "duplicate", "feed": "rss", "check-circle": "success",
    "x-circle": "error", "alert-triangle": "warning", "alert": "warning", "spinner": "loading", "pencil": "edit",
    "cog": "settings", "world": "globe", "run": "play", "trending": "trending-up", "chart": "bar-chart",
    "chevron": "chevron-down", "loader": "loading", "robot": "bot", "connect": "plug", "disconnect": "unplug",
    "remove": "delete", "test-connection": "test", "restore-defaults": "restore", "sort-arrows": "sort",
}
def main():
    root = Path(sys.argv[1]) / "node_modules"
    lv = json.loads((root / "lucide-static" / "package.json").read_text())["version"]
    icons = {}
    for ours, up in LUCIDE.items():
        f = root / "lucide-static" / "icons" / (up + ".svg")
        inner = re.search(r"<svg[^>]*>(.*)</svg>", f.read_text(), re.S).group(1)
        icons[ours] = re.sub(r"\s*\n\s*", "", inner.strip()).replace(" />", "/>")
    (SRC / "icons.json").write_text(json.dumps({
        "_credits": "Exact path data from lucide-static %s (https://lucide.dev, ISC licence), vendored by tools/build/vendor-icons.py. 24px grid, stroke 1.75 at render, currentColor." % lv,
        "_source": {"package": "lucide-static", "version": lv, "licence": "ISC", "upstream": LUCIDE},
        "icons": icons, "aliases": ALIASES, "required": json.loads((SRC / "icons.json").read_text()).get("required", []),
    }, indent=0, ensure_ascii=False) + "\n", encoding="utf-8")
    print("lucide %s: %d icons" % (lv, len(icons)))


if __name__ == "__main__":
    main()
