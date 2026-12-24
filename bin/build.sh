#!/usr/bin/env bash
# Build the release folder and installable zip, leaving out everything in .distignore.
# Output: build/zeeblefoon-pdf-embed/ and dist/zeeblefoon-pdf-embed.zip
set -euo pipefail

SLUG="zeeblefoon-pdf-embed"
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

rm -f "dist/$SLUG.zip"
mkdir -p "build/$SLUG" dist

rsync -a --delete --exclude-from=.distignore ./ "build/$SLUG/"

(cd build && zip -qr "../dist/$SLUG.zip" "$SLUG")

echo "Built dist/$SLUG.zip:"
unzip -l "dist/$SLUG.zip"
