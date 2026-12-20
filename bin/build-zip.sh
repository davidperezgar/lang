#!/usr/bin/env bash
#
# Builds lang.zip in the repository root: the plugin in a `lang/` folder,
# without the paths listed in .distignore.
#
# Usage: bash bin/build-zip.sh

set -euo pipefail

cd "$(dirname "$0")/.."

# The editor script is built from src/ and is not in the repository.
npm ci --no-audit --no-fund
npm run build

BUILD=$(mktemp -d)
trap 'rm -rf "$BUILD"' EXIT

# rsync reads .distignore as-is: `#` lines are comments and a leading `/`
# anchors a path to the repository root.
rsync -a --exclude-from=.distignore ./ "$BUILD/lang/"

rm -f lang.zip
( cd "$BUILD" && zip -qr - lang ) > lang.zip

echo "Built lang.zip:"
unzip -l lang.zip | tail -n +4 | head -n -2 | awk '{ print $4 }'
