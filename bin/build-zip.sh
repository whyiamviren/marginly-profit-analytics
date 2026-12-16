#!/usr/bin/env bash
# Builds the WordPress.org release ZIP (only runtime files) into dist/.
set -euo pipefail
cd "$(dirname "$0")/.."
SLUG=marginly-profit-analytics
VERSION=$(grep -m1 "Version:" "$SLUG.php" | awk '{print $NF}')
STABLE=$(grep -m1 "Stable tag:" readme.txt | awk '{print $NF}')
[ "$VERSION" = "$STABLE" ] || { echo "Version ($VERSION) and Stable tag ($STABLE) differ"; exit 1; }
rm -rf dist && mkdir -p "dist/$SLUG"
rsync -a --exclude-from=.distignore ./ "dist/$SLUG/"
( cd dist && zip -qr "$SLUG-$VERSION.zip" "$SLUG" )
echo "dist/$SLUG-$VERSION.zip"
