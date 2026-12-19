#!/usr/bin/env python3
"""Run every InsightWeb WordPress suite (plugins/insightweb/tests/*-wp-test.php) on its own fresh WordPress Playground.

Each suite starts from the same clean install, with the plugin mounted and activated, so no suite sees another suite's
data and the order does not matter. The suite's output is captured and judged line by line:

  FAIL  when the Playground run exits non-zero, a suite prints a FAIL line (or "N FAILED"), a fatal or parse error appears,
        or it prints no "ok" or "FAIL" check line at all. A suite that stops early is a failure, not a pass.

A suite that cannot run on the default install goes in SKIP with its reason. Nothing is skipped silently: a skipped suite
is printed in the table with its reason.

It uses the same headless route as smoke.py (`wp-playground-cli run-blueprint`), with a blueprint generated per suite.

Usage, from tools/playground (as CI runs it):
  python3 wp-suites.py --plugin ../../plugins/insightweb [--only rec-handler-wp-test.php] [--jobs 3]
Exit code 1 if any suite fails. The per-suite output is written to --results (one file per suite).
"""
from __future__ import annotations

import argparse
import concurrent.futures
import json
import pathlib
import re
import shlex
import shutil
import subprocess
import sys
import tempfile
import time

# Suite file name -> the reason it cannot run on this route. Printed in the table; nothing is skipped silently.
SKIP: dict[str, str] = {}

# Suite file name -> the set-up the suite needs before it runs, declared here and printed in the table.
#   "php":    PHP run in its own request after activation (the install the suite is about, e.g. plain permalinks)
#   "script": a script under the plugin folder, run in its own request after activation (fixture set-up, as run by hand)
#   "multisite": the install is a network (enableMultisite) and the plugin is network-activated, as the suite requires
PLAIN_PERMALINKS = ("update_option( 'permalink_structure', '' ); global $wp_rewrite; "
                    "$wp_rewrite->set_permalink_structure( '' ); $wp_rewrite->flush_rules( true );")
SEED_SCRIPT = "tests/playground-runner/rec-seed.php"
SETUP: dict[str, dict] = {
    "plain-page-keys-wp-test.php": {"php": PLAIN_PERMALINKS, "label": "plain permalinks (set in this runner)"},
    "rec-handler-wp-test.php": {"script": SEED_SCRIPT, "label": SEED_SCRIPT},
    "rec-preview-wp-test.php": {"script": SEED_SCRIPT, "label": SEED_SCRIPT},
    "uninstall-site-delete-wp-test.php": {"multisite": True, "label": "multisite network, plugin network-active (set in this runner)"},
    "uninstall-resume-wp-test.php": {"multisite": True, "label": "multisite network, plugin network-active (set in this runner)"},
    "uninstall-attachments-wp-test.php": {"multisite": True, "label": "multisite network, plugin network-active (set in this runner)"},
}

FATAL = re.compile(r"Fatal error|PHP Fatal|Uncaught |Parse error")
CHECK_OK = re.compile(r"^ok\b", re.M)
CHECK_FAIL = re.compile(r"^FAIL\b", re.M)
SUMMARY_FAILED = re.compile(r"^\d+ FAILED\b", re.M)


def blueprint(suite: str) -> dict:
    """A clean install, the plugin activated in one request, the suite's declared set-up (if any) in its own request, then
    the suite in its own request.

    The plugin creates its tables when WordPress loads it (on plugins_loaded), so it must be active before a request starts:
    activating it inside the suite's own request is too late. Each request's output is written to /results as it runs.
    """
    setup = SETUP.get(suite, {})
    network = bool(setup.get("multisite"))
    activate = f"""<?php
require '/wordpress/wp-load.php';
require_once '/wordpress/wp-admin/includes/plugin.php';
activate_plugin( 'insightweb/insightweb.php', '', {"true" if network else "false"}, true );
"""
    steps = [{"step": "enableMultisite"}] if network else []
    steps.append({"step": "runPHP", "code": activate})
    if "script" in setup:
        steps.append({"step": "runPHP", "code": f"""<?php
require '/wordpress/wp-load.php';
ob_start( static function ( $buffer ) {{
	file_put_contents( '/results/{suite}.setup.txt', $buffer, FILE_APPEND );
	return '';
}}, 1 );
require '/wordpress/wp-content/plugins/insightweb/{setup["script"]}';
"""})
    run = f"""<?php
require '/wordpress/wp-load.php';
{setup.get("php", "")}
// Each chunk of output is written as it is produced (chunk size 1): a suite may exit() without running shutdown
// functions, and the output must still reach the results file.
ob_start( static function ( $buffer ) {{
	file_put_contents( '/results/{suite}.txt', $buffer, FILE_APPEND );
	return '';
}}, 1 );
require '/wordpress/wp-content/plugins/insightweb/tests/{suite}';
"""
    steps.append({"step": "runPHP", "code": run})
    return {"preferredVersions": {"php": "8.2", "wp": "7.1"}, "steps": steps}


def _core_ignore(root: pathlib.Path):
    """Files a previous install left in a WordPress folder: its config, database, uploads and debug log."""
    def ignore(directory: str, names: list[str]) -> set[str]:
        rel = pathlib.Path(directory).resolve().relative_to(root.resolve())
        if rel == pathlib.Path("."):
            return {"wp-config.php"} & set(names)
        if rel == pathlib.Path("wp-content"):
            return {"database", "uploads", "debug.log"} & set(names)
        return set()
    return ignore


def judge(text: str, rc: int) -> tuple[int, int, list[str]]:
    """Return (ok lines, FAIL lines, reasons for failing). A suite with no reasons passes."""
    oks = len(CHECK_OK.findall(text))
    fails = len(CHECK_FAIL.findall(text)) + len(SUMMARY_FAILED.findall(text))
    reasons = []
    if rc != 0:
        reasons.append(f"exit {rc}")
    if FATAL.search(text):
        reasons.append("fatal or parse error")
    if fails:
        reasons.append(f"{fails} FAIL")
    if oks + fails == 0:
        reasons.append("no result lines")
    return oks, fails, reasons


def run_suite(suite: str, plugin_dir: pathlib.Path, cli: str, timeout: int, results: pathlib.Path, wp_core: str) -> dict:
    t0 = time.monotonic()
    with tempfile.TemporaryDirectory() as tmp:
        work = pathlib.Path(tmp)
        res = work / "results"
        res.mkdir()
        bp = work / "blueprint.json"
        bp.write_text(json.dumps(blueprint(suite)))
        # Each suite gets its own copy of the plugin, so a suite cannot write into the checkout or into another suite's files.
        plugin_copy = work / "insightweb"
        shutil.copytree(plugin_dir, plugin_copy, ignore=shutil.ignore_patterns("__pycache__"))
        cmd = shlex.split(cli) + [
            "run-blueprint",
            f"--blueprint={bp}",
            f"--mount={res}:/results",
            f"--mount={plugin_copy}:/wordpress/wp-content/plugins/insightweb",
        ]
        if SETUP.get(suite, {}).get("multisite"):
            # Playground refuses to make a network on a host with a port ("WordPress multisites do not support custom
            # ports"), and run-blueprint defaults to http://127.0.0.1:<random port>. The site URL without a port avoids it.
            cmd += ["--site-url=http://127.0.0.1"]
        if wp_core:  # local runs without access to api.wordpress.org: a copy of WordPress already on disk, without a previous install
            wp_copy = work / "wordpress"
            shutil.copytree(wp_core, wp_copy, ignore=_core_ignore(pathlib.Path(wp_core)))
            cmd += ["--wordpress-install-mode=install-from-existing-files", f"--mount-before-install={wp_copy}:/wordpress"]
        try:
            proc = subprocess.run(cmd, capture_output=True, text=True, timeout=timeout)
            rc, log = proc.returncode, proc.stdout + proc.stderr
        except subprocess.TimeoutExpired as exc:
            rc = 124
            log = f"timed out after {timeout} s"
        out = res / f"{suite}.txt"
        text = out.read_text(errors="replace") if out.is_file() else ""
        setup_out = res / f"{suite}.setup.txt"
        setup_text = setup_out.read_text(errors="replace") if setup_out.is_file() else ""
    secs = time.monotonic() - t0
    oks, fails, reasons = judge(text, rc)
    label = SETUP.get(suite, {}).get("label", "")
    report = (f"--- set-up: {label} ---\n{setup_text}" if label else "") + text
    (results / f"{suite}.txt").write_text(report + ("\n--- playground log ---\n" + log[-4000:] if reasons else ""))
    return {"suite": suite, "ok": oks, "fail": fails, "secs": secs, "reasons": reasons, "setup": label}


def prime_wordpress(cli: str, timeout: int) -> str:
    """Download WordPress into the Playground cache once, before the suites start in parallel.

    On a cold cache, every parallel run downloads the same WordPress zip to the same ".partial" file, and the CLI fails
    in the runs that lose the race to rename it (ENOENT on rename, no suite output). One run here fills the cache first.
    Returns "" on success, or the end of the CLI's output when the download failed.
    """
    with tempfile.TemporaryDirectory() as tmp:
        bp = pathlib.Path(tmp) / "blueprint.json"
        bp.write_text(json.dumps({"preferredVersions": {"php": "8.2", "wp": "7.1"}, "steps": []}))
        try:
            proc = subprocess.run(shlex.split(cli) + ["run-blueprint", f"--blueprint={bp}"], capture_output=True, text=True, timeout=timeout)
        except subprocess.TimeoutExpired:
            return f"timed out after {timeout} s"
    return "" if proc.returncode == 0 else (proc.stdout + proc.stderr)[-4000:]


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--plugin", default="../../plugins/insightweb", help="the plugin folder (mounted into each Playground)")
    ap.add_argument("--only", default="", help="run only this suite file name")
    ap.add_argument("--cli", default="npx --no-install wp-playground-cli")
    ap.add_argument("--timeout", type=int, default=600, help="seconds per suite")
    ap.add_argument("--jobs", type=int, default=3, help="suites run at once, each on its own Playground")
    ap.add_argument("--results", default="../../dist/wp-suites", help="where the per-suite output is written")
    ap.add_argument("--wp-core", default="", help="a folder with WordPress already unpacked (for runs that cannot download it); CI does not pass this")
    args = ap.parse_args()

    plugin_dir = pathlib.Path(args.plugin).resolve()
    suites = sorted(p.name for p in (plugin_dir / "tests").glob("*-wp-test.php"))
    if args.only:
        suites = [s for s in suites if s == args.only]
    if not suites:
        print("no WordPress suites found", file=sys.stderr)
        return 1
    results = pathlib.Path(args.results).resolve()
    results.mkdir(parents=True, exist_ok=True)

    started = time.monotonic()
    rows: list[dict] = []
    to_run = [s for s in suites if s not in SKIP]
    for s in suites:
        if s in SKIP:
            rows.append({"suite": s, "skip": SKIP[s]})
    if to_run and not args.wp_core:
        failure = prime_wordpress(args.cli, args.timeout)
        if failure:
            print(f"could not download WordPress for the Playground runs, so no suite was run:\n{failure}", file=sys.stderr)
            return 1
    with concurrent.futures.ThreadPoolExecutor(max_workers=max(1, args.jobs)) as pool:
        futures = [pool.submit(run_suite, s, plugin_dir, args.cli, args.timeout, results, args.wp_core) for s in to_run]
        rows += [f.result() for f in futures]
    total = time.monotonic() - started
    rows.sort(key=lambda r: r["suite"])

    print(f"{'suite':<38} {'status':<7} {'ok':>4} {'FAIL':>4} {'secs':>6}  notes")
    failed = []
    for r in rows:
        if "skip" in r:
            print(f"{r['suite']:<38} {'SKIP':<7} {'':>4} {'':>4} {'':>6}  {r['skip']}")
            continue
        bad = bool(r["reasons"])
        if bad:
            failed.append(r["suite"])
        notes = ", ".join(r["reasons"])
        if r["setup"]:
            notes = f"set-up: {r['setup']}" + (f"; {notes}" if notes else "")
        print(f"{r['suite']:<38} {'FAIL' if bad else 'pass':<7} {r['ok']:>4} {r['fail']:>4} {r['secs']:>6.1f}  {notes}")
    ran = [r for r in rows if "skip" not in r]
    print(f"\n{len(ran)} suites run, {len(failed)} failed, {len(rows) - len(ran)} skipped; "
          f"{sum(r['ok'] for r in ran)} ok checks; total {total:.0f} s")
    if failed:
        print("FAILED: " + ", ".join(failed))
    return 1 if failed else 0


if __name__ == "__main__":
    sys.exit(main())
