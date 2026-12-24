#!/usr/bin/env bash
# Takes the WordPress.org screenshots (assets/screenshot-1.png to -3.png) from the
# local wp-env site, with a sample PDF and demo pages.
#
#   bin/take-screenshots.sh                    # Docker runtime (default)
#   WP_ENV_RUNTIME=php bin/take-screenshots.sh   # wp-env's PHP runtime
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"
RUNTIME="${WP_ENV_RUNTIME:-docker}"

bin/build.sh >/dev/null
npx wp-env start --runtime="$RUNTIME" >/dev/null

if [ "$RUNTIME" = "php" ]; then
	[ -f build/wp-cli.phar ] || curl -sSLo build/wp-cli.phar https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar
	SITE="$(npx wp-env status --runtime=php --json 2>/dev/null | python3 -c 'import json,sys; print(json.load(sys.stdin)["installPath"])')/php"
	TESTS_IN_WP="$ROOT/tests"
	wp() { php build/wp-cli.phar --allow-root --path="$SITE" "$@"; }
else
	TESTS_IN_WP="/var/www/html/wp-content/zeeblefoon-tests"
	wp() { npx wp-env run cli wp "$@" 2>/dev/null; }
fi

mkdir -p tests/output
node tests/screenshots/take.mjs pdf tests/output/winter-program-guide.pdf
wp plugin deactivate google-document-embedder >/dev/null 2>&1 || true
wp plugin activate zeeblefoon-pdf-embed classic-editor >/dev/null 2>&1
wp eval-file "$TESTS_IN_WP/screenshots/setup.php" "$TESTS_IN_WP/output/winter-program-guide.pdf" > tests/output/screenshots.json
node tests/screenshots/take.mjs shoot tests/output/screenshots.json
