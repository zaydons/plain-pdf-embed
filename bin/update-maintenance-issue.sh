#!/usr/bin/env bash
# Keeps one open GitHub issue, labelled "maintenance", in step with a report:
# opens or updates it when the status is "attention" or "fail", and closes it
# with a comment when the status is "pass".
#
#   bin/update-maintenance-issue.sh <status> <report.md> [footer text]
#
# Needs an authenticated gh CLI (GH_TOKEN in GitHub Actions). Uses only the
# REST API. The repository comes from GITHUB_REPOSITORY, else
# zaydons/pdf-embedder.
set -euo pipefail

STATUS="${1:?status: pass, attention or fail}"
REPORT="${2:?path to the Markdown report}"
FOOTER="${3:-}"
REPO="${GITHUB_REPOSITORY:-zaydons/pdf-embedder}"
TITLE="Maintenance: weekly check needs attention"
LABEL="maintenance"

BODY="$(cat "$REPORT")"
if [ -n "$FOOTER" ]; then
	BODY="$(printf '%s\n\n---\n%s\n' "$BODY" "$FOOTER")"
fi

# Create the label once; an "already exists" error is fine.
gh api "repos/$REPO/labels" -f name="$LABEL" -f color=0f4c5c \
	-f description="Opened and closed by the weekly check" >/dev/null 2>&1 || true

NUMBER="$(gh api "repos/$REPO/issues?state=open&labels=$LABEL&per_page=100" \
	--jq "map(select(.pull_request == null and .title == \"$TITLE\")) | .[0].number // empty")"

case "$STATUS" in
	attention|fail)
		if [ -n "$NUMBER" ]; then
			gh api -X PATCH "repos/$REPO/issues/$NUMBER" -f body="$BODY" --jq '.html_url'
		else
			gh api "repos/$REPO/issues" -f title="$TITLE" -f body="$BODY" -f "labels[]=$LABEL" --jq '.html_url'
		fi
		;;
	pass)
		if [ -n "$NUMBER" ]; then
			gh api "repos/$REPO/issues/$NUMBER/comments" -f body="$BODY" >/dev/null
			gh api -X PATCH "repos/$REPO/issues/$NUMBER" -f state=closed -f state_reason=completed --jq '.html_url'
		else
			echo "Nothing to report; no open maintenance issue."
		fi
		;;
	*)
		echo "Unknown status: $STATUS" >&2
		exit 2
		;;
esac
