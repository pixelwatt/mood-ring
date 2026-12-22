#!/bin/sh
# Builds the zip a release carries, from a clean checkout of its tag.
#
#   sh scripts/release-zip.sh <tag> <folder>
#
# It writes <folder>/mood-ring with copy-release.mjs, exactly as a product's copy is written,
# MANIFEST.sha256 included, then <folder>/mood-ring-<version>.zip holding that one folder, and
# unzips the zip elsewhere and holds it to the manifest with check-copy.mjs. The folder must not
# exist yet, and a link that points at nothing counts as there. It prints the path it
# wrote the zip to last: the folder's resolved path, whole, however the folder was named.
set -eu

if [ "$#" -ne 2 ]; then
	echo "Usage: sh scripts/release-zip.sh <tag> <folder>" >&2
	exit 2
fi

tag=$1
out=$2
here=$(cd "$(dirname "$0")" && pwd)

# The folder's path as copy-release.mjs reads it: whole, and with no slash, "/." or ".." left in it.
# As it was given it will not do, because the shell looks through a link whose path ends in a slash.
folder=$(node -e 'process.stdout.write( require( "node:path" ).resolve( process.argv[ 1 ] ) )' -- "$out")

# -e says no of a link that points at nothing, and -L says yes.
if [ -e "$folder" ] || [ -L "$folder" ]; then
	echo "$out already exists." >&2
	exit 1
fi

node "$here/copy-release.mjs" "$tag" "$folder/mood-ring"
node "$here/check-copy.mjs" "$folder/mood-ring"

version=${tag#v}
zip_name="mood-ring-$version.zip"
(cd "$folder" && zip -q -r -X "$zip_name" mood-ring)

unzipped=$(mktemp -d)
unzip -q "$folder/$zip_name" -d "$unzipped"
node "$here/check-copy.mjs" "$unzipped/mood-ring"
rm -rf "$unzipped"

printf '%s\n' "$folder/$zip_name"
