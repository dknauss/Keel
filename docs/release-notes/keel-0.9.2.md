**Upgrade notice:** Security release. On multisite, the main site's network-wide settings now need a Super Admin. Breach screening no longer stores replies, keeps half its allowance for privileged accounts, and checks the login password as typed. Saved settings carry over.

## Changelog

* Security: on multisite, the main site's settings that every site shares now need a Super Admin. Where Network Policy leaves them unmanaged, the main site's three update policies, translation updates and Public Names apply to the whole network. A main-site administrator who cannot manage network options now sees them locked on Site Defaults, and a save keeps the stored values. Other sites, single sites and Network Policy are unchanged.
* Security: breach screening keeps no replies. A reply from Have I Been Pwned answers the check that asked for it and is then discarded, so no password, hash, hash prefix or reply is stored. The 64 rows earlier versions used are deleted when a site first loads this version. Checking the same password in two separate requests now spends the lookup allowance twice.
* Changed: half the breach-lookup allowance is kept for accounts that can write content or manage the site, so they can still be checked when the rest of the shared allowance is used up. With the default policy that is 5 of 10.
* Fixed: the login re-check screens the password as typed. WordPress hands the login form's password to plugins with slashes added, so a password containing a quote or a backslash was checked in a different form at login than when it was set.
* Changed: the Site Health check for email addresses in public names says whether Public Names is on, and links the setting and the one-time cleanup for people who can use them.

Requires WordPress 6.4+ and PHP 7.4+, tested up to WordPress 7.1.

Download `keel.zip` below to install by hand, or update from **Plugins** in wp-admin. `SHA256SUMS` verifies that exact zip.

## Pull requests

* Record the 0.9.1 publication (#368)
* README: list random post redirects among the exposure defaults (#369)
* Site Health: point the email-in-public-names advice at Public Names (#370)
* Breach lookup storage and allowance, login re-check, and network-shared settings (#371)
* Prepare 0.9.2 (#372)

**Full diff:** https://github.com/newlocalmedia/Keel/compare/v0.9.1...v0.9.2
