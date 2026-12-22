#!/bin/sh
# Builds the zip a release carries, from a clean checkout of its tag.
#
#   sh scripts/release-zip.sh <tag> <folder>
#
# It writes <folder>/mood-ring with copy-release.mjs, exactly as a product's copy is written,
# MANIFEST.sha256 included, then <folder>/mood-ring-<version>.zip holding that one folder, and
# unzips the zip elsewhere and holds it to the manifest with check-copy.mjs. The folder must not
# exist yet. It prints the zip's path last.
set -eu

if [ "$#" -ne 2 ]; then
	echo "Usage: sh scripts/release-zip.sh <tag> <folder>" >&2
	exit 2
fi

tag=$1
out=$2
here=$(cd "$(dirname "$0")" && pwd)

# -e says no of a link that points at nothing.
if [ -e "$out" ] || [ -L "$out" ]; then
	echo "$out already exists." >&2
	exit 1
fi

node "$here/copy-release.mjs" "$tag" "$out/mood-ring"
node "$here/check-copy.mjs" "$out/mood-ring"

version=${tag#v}
zip_name="mood-ring-$version.zip"
(cd "$out" && zip -q -r -X "$zip_name" mood-ring)

unzipped=$(mktemp -d)
unzip -q "$out/$zip_name" -d "$unzipped"
node "$here/check-copy.mjs" "$unzipped/mood-ring"
rm -rf "$unzipped"

echo "$out/$zip_name"
