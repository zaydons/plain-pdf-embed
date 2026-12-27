#!/usr/bin/env bash
# Weekly security and compatibility check for Zeeblefoon PDF Embed.
#
# Runs, in order:
#   1. bin/check-versions.py: readme and CI against the newest WordPress and
#      PHP releases and the WordPress.org listing.
#   2. PHPCS with the newest WordPress Coding Standards release (installed
#      apart from the locked one, so the repository is left unchanged).
#   3. Psalm taint analysis.
#   4. The full end-to-end suite (tests/run-tests.sh) on the WordPress
#      nightly build with the newest PHP release, on the newest WordPress
#      with this machine's PHP, and on the oldest supported WordPress with
#      PHP 8.1.
#   5. WordPress Plugin Check on the newest WordPress.
#
# Writes a Markdown report to build/weekly-report.md and its status
# (pass, attention or fail) to build/weekly-status.
#
# Exit codes: 0 everything passed; 1 something needs attention (a newer
# WordPress or PHP release, or the nightly build failing); 2 a check failed.
#
# Needs PHP, Composer, Node.js with npm, Python 3, curl and a running Docker
# daemon (other PHP versions run in the official php:<version>-cli images),
# and Playwright with Chromium where Node can require('playwright').
set -uo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT" || exit 2

REPORT="build/weekly-report.md"
LOGS="build/weekly-logs"
SHIM="$ROOT/tests/php-shim"
FAILED=0
ATTENTION=0
ROWS=()
DETAILS=()

mkdir -p build "$LOGS"
export COMPOSER_ALLOW_SUPERUSER=1

row() { ROWS+=("| $1 | $2 | $3 |"); }
fail() { FAILED=1; row "$1" "❌ Failed" "$2"; }
attention() { ATTENTION=1; row "$1" "⚠️ Attention" "$2"; }
pass() { row "$1" "✅ Passed" "$2"; }
detail() { DETAILS+=("" "### $1" "" '```' "$(tail -n "${3:-40}" "$2")" '```'); }
step() { printf '\n==== %s ====\n' "$*"; }

if ! docker info >/dev/null 2>&1; then
	echo "Docker is not running; it is needed for other PHP versions and for Psalm." >&2
	exit 2
fi

step "Dependencies"
composer install --no-interaction --no-progress -q || { echo "composer install failed" >&2; exit 2; }
composer install --no-interaction --no-progress -q -d tools/psalm || { echo "composer install (psalm) failed" >&2; exit 2; }
npm ci --no-audit --no-fund --silent || { echo "npm ci failed" >&2; exit 2; }

# Newest PHP release that php.net lists as supported, and WordPress releases.
NEWEST_PHP="$(curl -fsS https://www.php.net/releases/active.php | python3 -c '
import json, sys
versions = {v for branch in json.load(sys.stdin).values() for v in branch}
print(max(versions, key=lambda s: tuple(int(p) for p in s.split("."))))')"
MIN_BRANCH="$(sed -n 's/^Requires at least: *//p' readme.txt | tr -d '[:space:]')"
MIN_WP="$(curl -fsS https://api.wordpress.org/core/stable-check/1.0/ | python3 -c '
import json, sys
v = sys.argv[1]
releases = [k for k in json.load(sys.stdin) if k == v or k.startswith(v + ".")]
print(max(releases, key=lambda s: tuple(int(p) for p in s.split("."))))' "$MIN_BRANCH")"
LOCAL_PHP="$(php -r 'echo PHP_MAJOR_VERSION, ".", PHP_MINOR_VERSION;')"
if [ -z "$NEWEST_PHP" ] || [ -z "$MIN_WP" ]; then
	echo "Could not reach php.net or WordPress.org." >&2
	exit 2
fi
echo "Newest PHP: $NEWEST_PHP; oldest supported WordPress: $MIN_WP; local PHP: $LOCAL_PHP"

step "1. Versions"
python3 bin/check-versions.py "$LOGS/versions.md" > "$LOGS/versions.txt" 2>&1
case $? in
	0) pass "Versions up to date" "WordPress, PHP and the WordPress.org listing are current" ;;
	1) attention "Versions up to date" "Something is behind; see below"
		DETAILS+=("" "$(sed 's/^## /### /' "$LOGS/versions.md")") ;;
	*) fail "Versions up to date" "WordPress.org or php.net could not be reached"; detail "Version check" "$LOGS/versions.txt" ;;
esac

step "2. PHPCS with the newest WordPress Coding Standards"
LATEST="build/latest-wpcs"
rm -rf "$LATEST" && mkdir -p "$LATEST" && cp composer.json "$LATEST/"
if composer update --no-interaction --no-progress -q -d "$LATEST" > "$LOGS/wpcs-install.txt" 2>&1; then
	WPCS="$(composer show -d "$LATEST" wp-coding-standards/wpcs 2>/dev/null | sed -n 's/^versions *: *\* *//p')"
	if "$LATEST/vendor/bin/phpcs" --standard=phpcs.xml.dist -q --no-colors > "$LOGS/phpcs.txt" 2>&1; then
		pass "PHPCS (WordPress Coding Standards $WPCS)" "Including the WordPress.Security and WordPress.DB sniffs"
	else
		fail "PHPCS (WordPress Coding Standards $WPCS)" "Coding standards or security sniffs failed"; detail "PHPCS" "$LOGS/phpcs.txt" 60
	fi
else
	fail "PHPCS" "Could not install the newest WordPress Coding Standards"; detail "PHPCS install" "$LOGS/wpcs-install.txt"
fi

step "3. Psalm taint analysis"
if php -r 'exit(version_compare(PHP_VERSION, "8.3.16", ">=") ? 0 : 1);'; then
	tools/psalm/vendor/bin/psalm --no-cache --no-progress --taint-analysis --output-format=compact > "$LOGS/psalm.txt" 2>&1
else
	docker run --rm -v "$ROOT:$ROOT" -w "$ROOT" php:8.4-cli php -d memory_limit=1G \
		tools/psalm/vendor/bin/psalm --no-cache --no-progress --taint-analysis --output-format=compact > "$LOGS/psalm.txt" 2>&1
fi
case $? in
	0) pass "Psalm taint analysis" "No path from request input to output, SQL, shell, files or redirects" ;;
	2) fail "Psalm taint analysis" "Tainted data found"; detail "Psalm" "$LOGS/psalm.txt" 60 ;;
	*) fail "Psalm taint analysis" "Psalm did not run"; detail "Psalm" "$LOGS/psalm.txt" ;;
esac

# Runs tests/run-tests.sh on a fresh site. $1 label, $2 WordPress zip or "",
# $3 PHP version ("local" for this machine's PHP), $4 "warn" to report a
# failure as attention rather than failure.
run_suite() {
	local label="$1" core="$2" php="$3" mode="${4:-}" log
	log="$LOGS/tests-$(echo "$label" | tr -c 'a-zA-Z0-9.' '-').txt"
	npx wp-env destroy --force --runtime=php >/dev/null 2>&1
	(
		[ -n "$core" ] && export WP_ENV_CORE="$core"
		if [ "$php" != "local" ]; then
			export PHP_VERSION_UNDER_TEST="$php"
			export PATH="$SHIM:$PATH"
		fi
		WP_ENV_RUNTIME=php timeout 1800 tests/run-tests.sh
	) > "$log" 2>&1
	local status=$?
	local versions passes failures
	versions="$(grep -m1 ' / WordPress ' "$log" | tr -d '\r')"
	passes="$(grep -c '^PASS' "$log")"
	failures="$(grep -c '^FAIL' "$log")"
	if [ "$status" = 0 ]; then
		pass "Tests: $label" "PHP ${versions:-?}: $passes checks passed"
	elif [ "$mode" = "warn" ]; then
		attention "Tests: $label" "PHP ${versions:-?}: $failures of $((passes + failures)) checks failed (early warning)"
		detail "Tests: $label" <(grep -E '^FAIL|Fatal|Result|TESTS' "$log") 40
	else
		fail "Tests: $label" "PHP ${versions:-?}: $failures of $((passes + failures)) checks failed"
		detail "Tests: $label" <(grep -E '^FAIL|Fatal|Result|TESTS' "$log") 40
	fi
}

step "4. Test suite"
run_suite "WordPress nightly" "https://wordpress.org/nightly-builds/wordpress-latest.zip" "$NEWEST_PHP" warn
run_suite "Oldest supported WordPress" "https://wordpress.org/wordpress-$MIN_WP.zip" "8.1"
run_suite "Newest WordPress" "" "local"

step "5. Plugin Check"
# The newest WordPress site from the last test run is still installed; start it again.
npx wp-env start --runtime=php >/dev/null 2>&1
SITE="$(npx wp-env status --runtime=php --json 2>/dev/null | python3 -c 'import json,sys; print(json.load(sys.stdin)["installPath"])')/php"
[ -f build/wp-cli.phar ] || curl -sSLo build/wp-cli.phar https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar
PC_VERSION="$(php build/wp-cli.phar --allow-root --path="$SITE" plugin update plugin-check >/dev/null 2>&1; php build/wp-cli.phar --allow-root --path="$SITE" plugin get plugin-check --field=version 2>/dev/null)"
php build/wp-cli.phar --allow-root --path="$SITE" plugin check zeeblefoon-pdf-embed \
	--include-experimental --include-low-severity-errors --include-low-severity-warnings \
	--require="$SITE/wp-content/plugins/plugin-check/cli.php" > "$LOGS/plugin-check.txt" 2>&1
if grep -q "No errors found" "$LOGS/plugin-check.txt"; then
	pass "Plugin Check ${PC_VERSION}" "All categories, including security, on the built plugin"
else
	fail "Plugin Check ${PC_VERSION}" "Plugin Check reported problems"; detail "Plugin Check" "$LOGS/plugin-check.txt" 60
fi
npx wp-env stop --runtime=php >/dev/null 2>&1

if [ "$FAILED" = 1 ]; then STATUS=fail; SUMMARY="❌ A check failed."
elif [ "$ATTENTION" = 1 ]; then STATUS=attention; SUMMARY="⚠️ Everything passed, but something needs attention."
else STATUS=pass; SUMMARY="✅ Everything passed."; fi

{
	echo "## Zeeblefoon PDF Embed: weekly check"
	echo ""
	echo "$SUMMARY Run on $(date -u '+%Y-%m-%d %H:%M UTC') at commit \`$(git rev-parse --short HEAD)\`."
	echo ""
	echo "| Check | Result | Details |"
	echo "| --- | --- | --- |"
	printf '%s\n' "${ROWS[@]}"
	if [ "${#DETAILS[@]}" -gt 0 ]; then
		printf '%s\n' "${DETAILS[@]}"
	fi
} > "$REPORT"
echo "$STATUS" > build/weekly-status

step "Report"
cat "$REPORT"
case "$STATUS" in pass) exit 0 ;; attention) exit 1 ;; *) exit 2 ;; esac
