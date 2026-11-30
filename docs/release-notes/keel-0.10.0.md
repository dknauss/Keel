**Upgrade notice:** Adds Login Answers, on by default: failed logins and password resets get one answer whether or not the account exists. Turn it off under Settings → Site Defaults. With Author Archives off, author pages return a 404. Requires PHP 8.1; older sites stay on 0.9.2. Saved settings carry over.

## Changelog

* Added: a Login Answers setting, on by default, including on sites that update. WordPress's login form answers an unknown username, an unknown email address and a wrong password with three different messages, and its lost-password form says "Check your email" only for a real account, so together they tell anyone which accounts exist. Keel now gives every failed sign-in at `wp-login.php` one message that repeats nothing typed, and answers every reset request with "Check your email". Mail still goes only to real accounts. Errors other plugins add, such as lockouts or CAPTCHA, are kept, and `wp_login_failed` fires as before, so login limiters count what they counted before. Registration, the profile and reset-link screens, response time, application passwords, XML-RPC and other plugins' login forms are not covered. On multisite, network policy can decide it for every site.
* Added: a Login Answers check in Site Health, which says what the setting covers and what it does not.
* Security: with Author Archives off, every author request now gets a plain 404: `/?author=N`, `/author/{slug}/` and their feeds, for real and unknown authors alike. Real authors used to be redirected to the home page while unknown ones got a 404, so `/?author=N` could still tell anyone which author IDs exist, and a redirect home for a page that is gone is a soft 404. With Author Archives on, an author with no published posts, or an author slug that names no one, now gets the same 404 as an unknown `?author=N` instead of a 200 page.
* Changed: the Random Post Redirects help matches WordPress 7.2 RC3. Core no longer runs a random-order query over every post on every request, though it still falls back to one when random samples miss, and `?random` on a search now returns to the search. The help now leads with what this setting is for: uncacheable public addresses the site never asked for, and posts an SEO plugin marks noindex coming up at random. Random author requests are closed by Author Archives, whatever this setting says.
* Changed: Keel now requires PHP 8.1 or newer. PHP 7.4 and 8.0 no longer get security fixes. WordPress does not offer an update to a site whose PHP is older than a plugin requires, so sites on PHP 7.4 or 8.0 stay on 0.9.2 until their PHP is upgraded.

Requires WordPress 6.4+ and PHP 8.1+, tested up to WordPress 7.1.

Download `keel.zip` below to install by hand, or update from **Plugins** in wp-admin. This release has no `SHA256SUMS` file; check the download against GitHub's own digest for `keel.zip`, SHA-256 `a35a01724e8d1902608f9347dd3029ef684f55fcf604faa5d8e2dcbe5d6d9bbb`.

## Pull requests

* Record the 0.9.2 release and fix a stale breach-check note (#373)
* Simplify readme credits and link the projects they name (#374)
* Roadmap: keep agents from weakening the checks that grade them (#375)
* Judge probes from main with pull_request_target; label-gate edits to the checks (#376)
* R13: confirm the guard checks attach under the ruleset (#377)
* Simplify the guard: Dan merges, so drop the label job (#385)
* Add AGENTS.md with rules for short pull request descriptions (#386)
* Login Answers: one answer from the login and lost-password forms (#378, #380)
* Add WordPress.org readme preview comments on pull requests (#390)
* Roadmap: try core Feature Notifications 0.3.0 around Dec 1 (#388)
* Prepare 0.10.0 (#391)
* Random redirects: match WordPress 7.2 RC2 (#392)
* Require PHP 8.1 (#393)
* Publish the rolling build to a branch, not a release (#394)
* readme: lead with what Keel does for the site owner (#397)

**Full diff:** https://github.com/newlocalmedia/Keel/compare/v0.9.2...v0.10.0
