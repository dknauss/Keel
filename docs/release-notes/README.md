# GitHub release notes

The notes each GitHub release carries. `bin/release-notes.sh X.Y.Z` builds them from
`readme.txt` at the tag, and `release.yml` uses it, so new releases need no file here.

The files here replaced the "see readme.txt" notes on 0.9.1, 0.9.2 and 0.10.0
(`gh release edit vX.Y.Z --notes-file docs/release-notes/keel-X.Y.Z.md`). The 0.10.0
file also gives the `keel.zip` digest, because that release has no `SHA256SUMS`.
