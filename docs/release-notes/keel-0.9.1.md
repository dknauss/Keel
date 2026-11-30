**Upgrade notice:** Turns off WordPress 7.2's new random post redirects by default, including on sites that update. Adds an opt-in Public Names setting and a Site Health check for email addresses in public names. Setting descriptions are now one sentence, with the details under Help. Saved settings carry over.

## Changelog

* Added: a Random Post Redirects setting, on by default, including on sites that update. WordPress 7.2 adds `/random/` addresses, and `?random` on any archive or search, that redirect to a random published post. Each one runs an uncached random-order query, and the author form confirms which author slugs exist even while author archives are off. Keel turns them off and clears the saved rewrite rules. With Author Archives off, random author requests find nothing whatever this setting says. Before WordPress 7.2 the setting does not appear.
* Added: a Public Names setting, off by default. When an account is created or updated by any route, a display name, nickname or author slug that repeats its login, email address or the part of the address before the @ is replaced with a safe one. Safe names people chose are kept, and logins, addresses and passwords never change. A one-time cleanup under Users → Public Names fixes existing accounts in resumable batches, and updates their past comments only when asked. Old author addresses are not redirected, because a redirect would confirm which address belongs to an account. On multisite, network policy or the main site's setting decides, because accounts are shared.
* Added: a Site Health check for email addresses in public names. When a username is an email address, WordPress copies it into the public display name and builds the author slug from it. The check counts affected accounts, lists up to 20 administrators and editors with published posts or approved comments (never by the address), and says which public places Keel's other settings already hide. It only reports.
* Changed: every setting's description is now one sentence of 25 words or fewer, so a screen reader no longer reads a paragraph on every control. The full explanations moved to a new Settings in Detail tab under Help, on Site Defaults and on Network Policy.
* Changed: the settings Help tabs are copy-edited, and a new Updates tab explains what the core, plugin and theme update settings decide and what they cannot promise.
* Changed: the auto-hidden admin bar now waits a moment before it appears and before it hides, so a quick move to the browser's tabs or toolbar no longer pops it open. Keyboard focus still shows it at once.
* Fixed: on WordPress.com, the Help Center hid Keel's Help tabs on Site Defaults. The Help link is back on that screen; the Help Center is unchanged.
* Accessibility: the Keel update policy title on the Updates screen is now a heading, and the breached-passwords table caption says how many accounts it lists, because VoiceOver did not announce that table's size.
* Performance: the check that notices another plugin overriding a setting reads Keel's settings once instead of once per setting, about three times faster, and a test confirms it adds no database queries on a healthy site.

Requires WordPress 6.4+ and PHP 7.4+, tested up to WordPress 7.1.

Download `keel.zip` below to install by hand, or update from **Plugins** in wp-admin. `SHA256SUMS` verifies that exact zip.

## Pull requests

* Record the 0.9.0 publication (#345)
* Make the update policy title a heading and count breached-table rows (#346)
* Assert the conflict observer's healthy path costs nothing on a real install (#348)
* Copy-edit the settings Help tabs and add an Updates tab (#347)
* Record the en_CA import and track re-importing after each release (#349)
* Time the conflict diagnostics on MySQL, Redis and multisite (#350)
* Read the settings once when rebuilding the policy expectations (#351)
* Remove the former agency's name from docs and tests (#352)
* Restore Keel Help tabs on WordPress.com (#353)
* Clarify XML-RPC validation evidence and plan Jetpack coverage (#354)
* docs: roadmap entry for email-username exposure (#355) (#356)
* Give the auto-hide admin bar hover intent (#357)
* docs: roadmap question on separating author attribution from account discovery (#358)
* Add a separate-tester gate for lab probes (#359)
* Site Health check for email addresses in public names (#355) (#360)
* Public Names: opt-in enforcement and one-time cleanup (#355 Enforced tier) (#361)
* Settings: one-sentence help for every setting, details in a Help tab (#362)
* Retry the live matrix install when WordPress.org's package download fails (#363)
* Turn off WordPress 7.2 random post redirects by default (#364)
* Public Names: exact comment counts after a crash; fix "Checked 1 accounts" (#366)
* Prepare 0.9.1 (#365)
* 0.9.1 pre-tag copy: settings intro, Help titles, Setting Conflicts, update policy wording (#367)

**Full diff:** https://github.com/newlocalmedia/Keel/compare/v0.9.0...v0.9.1
