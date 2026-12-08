#!/usr/bin/env bash
#
# Copies the version in .release-please-manifest.json into the plugin header,
# LANG_VERSION and readme.txt's Stable tag (when readme.txt exists), and stamps
# it over every `n.e.x.t` placeholder (for example `@since n.e.x.t`).
#
# The release-please workflow runs this on each release pull request, and a
# maintainer can run it locally with `bash bin/sync-versions.sh`.

set -euo pipefail

cd "$(dirname "$0")/.."

MAIN='lang.php'
VERSION=$(jq -r '."."' .release-please-manifest.json)

if [[ ! "$VERSION" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]]; then
	echo "Could not read a version from .release-please-manifest.json" >&2
	exit 1
fi

# `sed -i.bak` works on both GNU sed (Linux CI) and BSD sed (macOS).
sed -i.bak "s|^\( \* Version: *\).*$|\1${VERSION}|" "$MAIN"
sed -i.bak "s|^\(define( 'LANG_VERSION', '\)[^']*\(' );\)|\1${VERSION}\2|" "$MAIN"
rm -f "${MAIN}.bak"

grep -Eq "^ \* Version: +${VERSION//./\\.}$" "$MAIN" \
	|| { echo "Failed to update the plugin header version in ${MAIN}" >&2; exit 1; }
grep -qFx "define( 'LANG_VERSION', '${VERSION}' );" "$MAIN" \
	|| { echo "Failed to update LANG_VERSION in ${MAIN}" >&2; exit 1; }

if [[ -f readme.txt ]]; then
	sed -i.bak "s|^Stable tag: .*$|Stable tag: ${VERSION}|" readme.txt
	rm -f readme.txt.bak
fi

# Replace `n.e.x.t` in the plugin's own files.
grep -rlF --null 'n.e.x.t' \
	--include='*.php' --include='*.js' --include='*.txt' \
	--exclude-dir=.git --exclude-dir=vendor --exclude-dir=node_modules --exclude-dir=bin \
	. | while IFS= read -r -d '' file; do
	sed -i.bak "s|n\.e\.x\.t|${VERSION}|g" "$file"
	rm -f "${file}.bak"
done

echo "Synced version ${VERSION}."
