#!/usr/bin/env bash
# Print the GitHub release notes for one Keel version, from readme.txt at that tag.
#
# Usage: bash bin/release-notes.sh 0.10.0 > notes.md
#        gh release create v0.10.0 --notes-file notes.md ...
#
# A release carries its own full changelog. readme.txt is not a substitute: its
# Changelog section is trimmed to stay under WordPress.org's 5,000-word limit and
# older entries move to changelog.txt, so "see readme.txt" stops pointing at the
# entry once it ages out. The notes are the version's upgrade notice and changelog
# entry, its requirements, the pull requests merged since the previous tag, and a
# compare link. Needs the tags in the clone (actions/checkout fetch-depth: 0).
set -euo pipefail

VERSION="${1:?usage: bin/release-notes.sh X.Y.Z}"
VERSION="${VERSION#v}"
TAG="v${VERSION}"
REPO_URL="https://github.com/newlocalmedia/Keel"

if git rev-parse -q --verify "refs/tags/${TAG}" >/dev/null; then
	REF="$TAG"
else
	REF="HEAD"
fi
README="$(git show "${REF}:readme.txt")"

# Body of "= VERSION =" inside "== HEADING ==", without the heading lines.
section() {
	printf '%s\n' "$README" | awk -v head="== $1 ==" -v ver="= ${VERSION} =" '
		/^== / { inhead = ($0 == head); keep = 0; next }
		inhead && /^= / { keep = ($0 == ver); next }
		keep { print }
	' | sed -e '/./,$!d' | sed -e ':a' -e '/^\n*$/{$d;N;ba' -e '}'
}

header() {
	printf '%s\n' "$README" | sed -n "s/^$1:[[:space:]]*//p" | head -n 1
}

CHANGELOG="$(section 'Changelog')"
NOTICE="$(section 'Upgrade Notice')"
if [ -z "$CHANGELOG" ]; then
	echo "readme.txt at ${REF} has no '= ${VERSION} =' changelog entry." >&2
	exit 1
fi

PREV="$(git describe --tags --abbrev=0 --match 'v[0-9]*' "${REF}^" 2>/dev/null || true)"

if [ -n "$NOTICE" ]; then
	printf '**Upgrade notice:** %s\n\n' "$(printf '%s' "$NOTICE" | tr '\n' ' ' | sed 's/ *$//')"
fi
printf '## Changelog\n\n%s\n\n' "$CHANGELOG"
printf 'Requires WordPress %s+ and PHP %s+, tested up to WordPress %s.\n\n' \
	"$(header 'Requires at least')" "$(header 'Requires PHP')" "$(header 'Tested up to')"
printf 'Download `keel.zip` below to install by hand, or update from **Plugins** in wp-admin. `SHA256SUMS` verifies that exact zip.\n'

if [ -n "$PREV" ]; then
	printf '\n## Pull requests\n\n'
	# Merge commits name the pull request in the subject and its title in the body;
	# squash merges end the subject with "(#N)".
	git log --first-parent --reverse --format='%s%x09%b%x1e' "${PREV}..${REF}" | awk '
		BEGIN { RS = "\036" }
		{
			sub(/^\n+/, "")
			if ($0 == "") next
			tab = index($0, "\t")
			subject = substr($0, 1, tab - 1)
			body = substr($0, tab + 1)
			sub(/\n.*/, "", body)
			if (match(subject, /^Merge pull request #[0-9]+ /)) {
				num = substr(subject, 21, RLENGTH - 21)
				print "* " body " (#" num ")"
			} else if (match(subject, /\(#[0-9]+\)$/)) {
				print "* " subject
			}
		}
	'
	printf '\n**Full diff:** %s/compare/%s...%s\n' "$REPO_URL" "$PREV" "$TAG"
fi
