#!/bin/sh
# Runs each plugin's tests/more-from-kits-test.php (which runs tools/validate/more-page-test.php for it) and checks the
# generated files are up to date.
set -e
cd "$(dirname "$0")/../.."
python3 tools/build/gen-more-page.py --check
for slug in directoryweb rankweb insightweb sourceweb mailweb planweb kits-core; do
  php "plugins/$slug/tests/more-from-kits-test.php"
done
for slug in directoryweb rankweb insightweb sourceweb mailweb planweb; do
  php "plugins/$slug/tests/no-visible-kits-core-test.php"
done
