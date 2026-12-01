#!/usr/bin/env bash
#
# Build the distributable plugin zip.
#
# release.yml builds the tagged zip and ci.yml builds the rolling one the
# Playground demo installs. Both call this script, so what the demo serves is
# what a release ships.
#
# What ships is the list below, and nothing else. A file added anywhere else in
# the repository stays out of the package until someone adds it here, so a
# forgotten exclusion can't put tooling, notes, or an untracked directory in
# front of every site that installs Keel. Until 2026-12 the build copied the
# whole tree and deleted an exclusion list; that leaked a stale build/, then
# .changeset/, and needed a guard for each case. tests/build-package.php states
# the expected package independently of this list.
#
# CONTRIBUTING.md and SECURITY.md ship on purpose. SECURITY.md is how someone
# who found a hole in an installed copy learns where to report it privately,
# and a reporter who has only the zip has nowhere else to look.
#
# The folder inside the zip is `keel-defaults`, the wordpress.org slug and so
# the directory the plugin installs into. WordPress identifies a plugin by
# folder/file.php, so it has to be the name it has on a real install.
#
# Usage: bash bin/build-zip.sh [output-dir]   (default: build)
set -euo pipefail

FILES=( keel.php uninstall.php readme.txt LICENSE CONTRIBUTING.md SECURITY.md )
DIRS=( includes assets languages )

OUT="${1:-build}"
ROOT="$( cd "$( dirname "${BASH_SOURCE[0]}" )/.." && pwd -P )"

cd "$ROOT"

# Resolve the output directory to a real absolute path before it is deleted.
if [ -d "$OUT" ]; then
	OUT_ABS="$( cd "$OUT" && pwd -P )"
else
	OUT_PARENT="$( dirname "$OUT" )"
	mkdir -p "$OUT_PARENT"
	OUT_ABS="$( cd "$OUT_PARENT" && pwd -P )/$( basename "$OUT" )"
fi

# The next step is `rm -rf` on this path. `bash bin/build-zip.sh .` once deleted
# the checkout it was run in, so refuse the source tree, any ancestor of it, and
# the root of the filesystem.
case "$OUT_ABS" in
	/ ) echo "build-zip: refusing to build into /" >&2 ; exit 1 ;;
esac
if [ "$OUT_ABS" = "$ROOT" ] || [ "${ROOT#"$OUT_ABS"/}" != "$ROOT" ]; then
	echo "build-zip: refusing to build into '$OUT_ABS' — it contains the source tree, and the next step deletes it." >&2
	exit 1
fi

OUT="$OUT_ABS"
PKG="$OUT/keel-defaults"

rm -rf "$OUT"
mkdir -p "$OUT/keel-defaults"

for path in "${FILES[@]}" "${DIRS[@]}"; do
	if [ ! -e "$path" ]; then
		echo "build-zip: '$path' is missing, so the package would be incomplete." >&2
		exit 1
	fi
	cp -R "$path" "$PKG/"
done

# Inside the listed directories, three things stay behind:
#  - compiled translations (*.po, *.mo). wordpress.org builds and delivers the
#    catalogues for every locale from the strings in the code, so a bundled copy
#    is a second source that can only drift. The .pot ships for translators.
#  - languages/imported/, the record of what was imported on
#    translate.wordpress.org.
#  - hidden files, such as .DS_Store, which no install needs.
rm -rf "$PKG/languages/imported"
find "$PKG/languages" -maxdepth 1 -type f \( -name '*.po' -o -name '*.mo' \) -delete
find "$PKG" -name '.*' -exec rm -rf {} +

( cd "$OUT" && zip -rq keel.zip keel-defaults )

echo "== zip contents =="
unzip -l "$OUT/keel.zip"
