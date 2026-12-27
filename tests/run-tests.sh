#!/usr/bin/env bash
# End-to-end tests for Zeeblefoon PDF Embed in a local wp-env site.
#
#   tests/run-tests.sh                   # Docker runtime (default)
#   WP_ENV_RUNTIME=php tests/run-tests.sh  # wp-env's PHP runtime (installed PHP + SQLite)
#
# Runs three passes: Classic Editor active, block editor only, and Google Doc
# Embedder 2.6.4 active alongside. Writes fetched pages and logs to tests/output/.
set -uo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

RUNTIME="${WP_ENV_RUNTIME:-docker}"
OUT="tests/output"
BASE="http://localhost:8888"
FAILED=0

wpenv() { npx wp-env "$@" --runtime="$RUNTIME"; }

if [ "$RUNTIME" = "php" ]; then
	# build/ does not exist yet in a fresh clone (bin/build.sh runs below).
	mkdir -p build
	[ -f build/wp-cli.phar ] || curl -fsSLo build/wp-cli.phar https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar || { echo "Could not download WP-CLI" >&2; exit 1; }
	SITE=""
	TESTS_IN_WP="$ROOT/tests"
	wp() { php build/wp-cli.phar --allow-root --path="$SITE" "$@"; }
else
	TESTS_IN_WP="/var/www/html/wp-content/zeeblefoon-tests"
	wp() { npx wp-env run cli wp "$@" 2>/dev/null; }
fi

step() { printf '\n== %s ==\n' "$*"; }

step "Build and start ($RUNTIME runtime)"
bin/build.sh >/dev/null
wpenv start >/dev/null
if [ "$RUNTIME" = "php" ]; then
	SITE="$(npx wp-env status --runtime=php --json 2>/dev/null | python3 -c 'import json,sys; print(json.load(sys.stdin)["installPath"])')/php"
fi
rm -rf "$OUT" && mkdir -p "$OUT"
chmod 777 "$OUT"

wp eval 'echo PHP_VERSION, " / WordPress ", get_bloginfo("version"), "\n";'
curl -sI "$BASE/" | grep -i '^x-powered-by' || true
wp plugin deactivate google-document-embedder >/dev/null 2>&1 || true
wp plugin activate zeeblefoon-pdf-embed classic-editor >/dev/null 2>&1
wp eval '@unlink( WP_CONTENT_DIR . "/debug.log" );'

step "Fixtures"
wp eval-file "$TESTS_IN_WP/setup.php" > "$OUT/state.json" || { echo "setup failed"; exit 1; }
STATE="$OUT/state.json"

fetch_pages() {
	local out="$1"
	rm -f "$OUT/http.log" "$OUT/cookies.txt"
	curl -s "$BASE/plain-pdf-test/" -o "$out/plain-anon.html"
	curl -s "$BASE/gview-test/" -o "$out/gview-anon.html"
	curl -s -c "$OUT/cookies.txt" -b "wordpress_test_cookie=WP%20Cookie%20check" \
		--data "log=admin&pwd=password&testcookie=1&wp-submit=Log+In" "$BASE/wp-login.php" -o /dev/null
	curl -s -b "$OUT/cookies.txt" "$BASE/plain-pdf-test/" -o "$out/plain-editor.html"
	curl -s -b "$OUT/cookies.txt" "$BASE/gview-test/" -o "$out/gview-editor.html"
	# Front-end requests only in the HTTP log; the dashboard makes core's own update checks.
	if [ -f "$OUT/http.log" ]; then mv "$OUT/http.log" "$out/http.log"; else : > "$out/http.log"; fi
	curl -s -b "$OUT/cookies.txt" "$BASE/wp-admin/" -o "$out/admin.html"
	rm -f "$OUT/http.log"
}

run_pass() {
	local mode="$1" dir="$OUT/$1"
	mkdir -p "$dir"
	fetch_pages "$dir"
	if [ "$mode" != "gde" ]; then
		wp eval-file "$TESTS_IN_WP/compare.php" "$TESTS_IN_WP/output/state.json" > "$dir/compare.json"
	fi
	if [ "$mode" != "block" ]; then
		node tests/browser.mjs media-insert "$STATE" "$dir/media-insert.json" >/dev/null
	fi
	python3 tests/check.py "$STATE" "$dir" "$mode" || FAILED=1
}

step "Pass 1: Classic Editor active"
wp plugin activate classic-editor >/dev/null 2>&1
run_pass classic

step "Pass 2: block editor (Classic Editor inactive)"
wp plugin deactivate classic-editor >/dev/null
run_pass block

step "Pass 3: Google Doc Embedder 2.6.4 active alongside (Classic Editor active)"
wp plugin activate classic-editor >/dev/null 2>&1
node tests/browser.mjs gde-activate "$STATE" "$OUT/gde-activate.json" >/dev/null
wp plugin list --fields=name,status,version | grep -E "google-document-embedder|zeeblefoon-pdf-embed"
run_pass gde
wp eval 'echo shortcode_exists("gview") ? "gview handler: " . $GLOBALS["shortcode_tags"]["gview"] . "\n" : "gview: none\n";'
node tests/browser.mjs gde-deactivate "$STATE" "$OUT/gde-deactivate.json" >/dev/null
wp plugin list --fields=name,status | grep google-document-embedder

step "PHP notices, warnings and deprecations (WP_DEBUG on)"
wp eval 'echo @file_get_contents( WP_CONTENT_DIR . "/debug.log" );' > "$OUT/debug.log"
if grep -q "zeeblefoon-pdf-embed" "$OUT/debug.log"; then
	echo "FAIL debug.log has entries from zeeblefoon-pdf-embed:"; grep "zeeblefoon-pdf-embed" "$OUT/debug.log"; FAILED=1
else
	echo "PASS no notices, warnings or deprecations from zeeblefoon-pdf-embed"
fi
if grep -q "Fatal" "$OUT/debug.log"; then
	echo "FAIL fatal error logged:"; grep "Fatal" "$OUT/debug.log"; FAILED=1
else
	echo "PASS no fatal errors"
fi
echo "INFO other debug.log lines (from other plugins): $(grep -vc "zeeblefoon-pdf-embed" "$OUT/debug.log" || true)"

wpenv stop >/dev/null 2>&1
docker rm -f zeeblefoon-php-server >/dev/null 2>&1 || true

step "Result"
if [ "$FAILED" = 0 ]; then echo "ALL TESTS PASSED"; else echo "SOME TESTS FAILED"; fi
exit "$FAILED"
