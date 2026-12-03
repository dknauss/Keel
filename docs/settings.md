# Keel settings

Every setting on Keel’s settings screen, in the order the screen shows them, with
what it does, where it starts, and what to watch for. The Settings in Detail tab
under Help on that screen links each setting to its section here.

Each Keel release links to this file as it stood at that release’s tag, so the
page you reach from the plugin describes the version you run. The copy on `main`
may describe changes that haven’t shipped yet.

When a switch is off, or a choice is set to Leave unchanged, Keel leaves that part
of WordPress alone: whatever WordPress, your host, or another plugin does there
carries on as before.

Four switches work the other way around:
[XML-RPC Pingbacks](#xmlrpc_allow_pingbacks),
[XML-RPC Remote Publishing](#xmlrpc_allow_remote_publishing),
[XML-RPC Multicall](#xmlrpc_allow_multicall), and
[Translations](#auto_update_translations). Each is named for something WordPress
does, not for something Keel changes, so on lets it happen and off makes Keel
stop it. With XML-RPC Multicall off, for example, Keel removes that XML-RPC
method, and with Translations off, Keel stops translation updates from installing
automatically. The three XML-RPC switches start off, and Translations starts on.

Developers will find the hooks in [Hooks reference](hooks.md), the constants in
[Constants and locked settings](constants-and-locks.md), and the code behind each
default in [WordPress default settings](wordpress-default-settings.md).

## Security and Attack Surface

<a id="restrict_rest_user_discovery"></a>

### REST User Discovery

Switch: “Hide users from anonymous REST requests.” On by default.

Stops the REST API from listing account login names to logged-out visitors. Without it, anyone can read `/wp/v2/users` and collect valid usernames — half of what a password-guessing attack needs, so the attacker no longer has to find the username first.

<a id="disable_rest"></a>

### REST Authentication

Switch: “Require authentication for all REST requests.” Off by default.

Blocks anonymous REST entirely and stops advertising the endpoint. The logged-in block editor still works, but public blocks, search, and integrations may not. `oembed/1.0` stays open so other sites can still embed your posts — it serves only what a published post already shows. Filter: `keel_public_rest_routes`.

<a id="xmlrpc_allow_pingbacks"></a>

### XML-RPC Pingbacks

Switch: “Accept incoming pingbacks.” Off by default.

Removes `pingback.ping` — a spam/reflection-DDoS vector — and the `X-Pingback` header.

<a id="xmlrpc_allow_remote_publishing"></a>

### XML-RPC Remote Publishing

Switch: “Allow remote publishing (blogging apps).” Off by default.

While this is off, Keel removes the `wp.*`, `metaWeblog.*`, `mt.*`, and `blogger.*` methods that sign in with a username and password, and drops the RSD discovery link from the page head. Turn it on for a desktop or mobile blogging app that publishes over XML-RPC. If Jetpack is active, test its connection and the features you use with this off before you leave it off.

<a id="xmlrpc_allow_multicall"></a>

### XML-RPC Multicall

Switch: “Allow `system.multicall`.” Off by default.

Leave off when using Jetpack: Keel still allows requests Jetpack verifies as signed by WordPress.com, which uses multicall to manage connected sites. Turning this on allows other multicalls too. If Site Health reports that Jetpack cannot verify these requests, update Jetpack or allow multicall until compatibility is restored. `system.multicall` bundles several XML-RPC calls into one request. Refusing unsigned multicalls reduces the available attack surface; WordPress has limited its use for password guessing since 4.4.

<a id="block_xmlrpc_endpoint"></a>

### XML-RPC Endpoint

Switch: “Block the endpoint entirely (returns 403).” Off by default.

Strictest tier — `xmlrpc.php` answers 403 for every request. Leave XML-RPC reachable while Jetpack is active, unless connection and feature testing proves Jetpack no longer needs it. The XML-RPC tab under Help on Keel’s settings screen explains why this runs inside WordPress and when blocking further out is better.

Whatever the four XML-RPC switches say, Keel always removes core’s two test methods, `demo.sayHello` and `demo.addTwoNumbers`. No site needs them, and scanners call them to test if the endpoint answers.

<a id="disable_application_passwords"></a>

### Application Passwords

Switch: “Prohibit application passwords.” Off by default.

Application passwords are hashed, revocable, per-application credentials for REST and XML-RPC, and usually the safest way to grant API access. They carry the owning account's full access and skip interactive 2FA, so prohibit them only when policy requires every login to pass 2FA or SSO, or when no integration needs API access at all.

<a id="uniform_login_answers"></a>

### Login Answers

Switch: “Answer failed logins and password resets the same whether or not the account exists.” On by default.

WordPress tells visitors whether an account exists: the login form gives an unknown username, an unknown email address and a wrong password three different messages, and the lost-password form answers "Check your email" only for a real account. With this on, every failed sign-in gets one message that repeats nothing typed and takes about as long for an unknown account as for a real one, and every reset request is sent to "Check your email", whether or not an account exists. Mail still goes only to real accounts, so a mistyped address gets no mail and no error. Covered: the login form at `wp-login.php` (including the session-expired re-login and forms that post to it) and its lost-password form. Not covered: registration, the profile and user-edit screens, the reset-link screens, lost-password response time (a real account still takes a little longer, because WordPress stores a reset key and sends mail), login attempt limiting, REST requests signed with an application password, and the messages of login forms other plugins render themselves through `wp_signon()`, such as WooCommerce My Account. Those forms still get the evened-out sign-in time. XML-RPC needs nothing from Keel here: core already answers every failed XML-RPC sign-in with the same message.

On multisite, every site shares one list of accounts, so this protects them only if every site has it on. One site with Login Answers off tells anyone which accounts exist on the whole network, and Site Health on the other sites can’t see that. A Super Admin can turn it on for every site at once under Network Admin → Settings → Network Policy. Also on multisite, a site’s lost-password link leads to the main site’s form when the site’s address has no path of its own (every site on a subdomain network, and any site with its own domain), so the main site’s setting, or network policy, decides it. A site at a path such as `/blog/` serves its own form.

<a id="require_strong_passwords"></a>

### Password Strength

Switch: “Require strong passwords.” On by default.

15+ characters, not your username or email name, not a common choice, and not found in a known breach. Every account is breach-screened, including roles listed under Password Policy Exemptions — the exemption covers the other rules only.

#### Why length and breaches, and not character types

Keel follows [NIST SP 800-63B-4 § 3.1.1.2](https://pages.nist.gov/800-63-4/sp800-63b/authenticators/#passwordver):
a minimum length, a check against known breached and common passwords, and no
rules demanding a mix of character types. Those rules push people toward
predictable patterns, like `Password1!`, without making them harder to guess.

WordPress’s strength meter stays, and its advice is good, but it runs only in the
browser. A password set through the REST API, WP-CLI, or a form with scripts
turned off never gets measured. Keel’s checks run on the server, so nothing skips
them. They ask how long a password is and whether it has leaked, though, not how
easy it is to guess, so the meter is still the better judge of an obvious choice.

#### What the breach check sends

The check sends [Have I Been Pwned](https://haveibeenpwned.com/API/v3#SearchingPwnedPasswordsByRange)
(HIBP) only the first five characters of a SHA-1 hash of the password, made on
this site, and compares the list that comes back here. Neither the password nor
its full hash leaves the site. Keel stores no replies. Each one answers the check
that asked for it and is then thrown away, and Keel trusts only a reply that
arrived whole and parsed cleanly.

#### When HIBP can’t answer

If HIBP is down, sends a bad reply, or this site has used up its allowance of
lookups, Keel lets the password through instead of blocking it. Otherwise nobody
could change a password during an outage. The length, common-password, and
username rules still apply.

By default each site (each network, on multisite) gets 10 lookups to start and
one more each minute, so a burst of password changes can’t flood the service.
Half of that allowance is held back for accounts that can write content or manage
the site, so they still get checked when the rest is gone.

When a lookup is skipped or can’t finish, Keel keeps a sample of the reason and
shows it in Site Health for an hour: the service couldn’t be reached, the reply
was cut short or incomplete, the service answered with an HTTP error, or this site
ran out of lookups. The breach check is the only part of the password rules that
depends on an outside service, so it is the only part that can stop working with
no change on this site. On multisite, only people who manage the network see the
details.

#### Passwords chosen before Keel

Checking passwords only when they are set would miss every password chosen before
Keel was active. So a login with a username or email address and password also
re-checks the password, at most once every 30 days per account. That covers every
role unless the `keel_password_rescreen_skip_roles` filter leaves some out.

A breached password still works. Its owner sees a warning on every admin screen
until they change it. Anyone who can list users sees a count in Site Health and a
Breached passwords view on the Users screen, with a link to send each person a
password reset.

#### Multisite

This setting is stored per site but doesn’t act per site. WordPress keeps one user
table for the whole network, so a password is checked against the rules of
whichever site the person sets it on, and once set, it is their password
everywhere. A Super Admin can settle this for everyone under Network Admin →
Settings → Network Policy: ticking a setting there decides it for the whole
network and locks it on every site. Left unticked, each site decides for itself.

#### Turning parts off

- To skip the breach check, define `KEEL_DISABLE_HIBP` in `wp-config.php` or
  return `true` from the `keel_disable_hibp` filter. Site Health then says the
  check is off on purpose.
- Roles listed under [Password Policy Exemptions](#password_exempt_roles) skip
  the length, common-password, and username rules. Everyone still gets the breach
  check.
- The length, blocklist, allowance, and re-check interval each have a filter,
  listed in [Hooks reference](hooks.md#passwords).

<a id="password_exempt_roles"></a>

### Password Policy Exemptions

Default: Subscriber.

Roles that skip the length, common-password and username rules; breach screening still applies to everyone. Only roles with no content or settings capabilities appear — which is why Contributor does not. A user is exempt only if every role they hold is listed in this setting. Filter: `keel_weak_roles`.

<a id="protect_public_names"></a>

### Public Names

Switch: “Keep logins and email addresses out of public names.” Off by default.

When an account is saved, a display name, nickname or author slug that repeats the login or email address is replaced with a safe one. Names that are already safe are kept, and logins, email addresses and passwords never change. To fix existing accounts, run the cleanup under Users → Public Names. On multisite networks, the same user account can be active on multiple sites, so network policy or the main site’s setting turns this protection on or off for every site. The cleanup is run from Network Admin, one site at a time.

<a id="limit_unfiltered_html_to_admins"></a>

### Unfiltered HTML

Switch: “Limit raw HTML and JavaScript to Administrators.” On by default.

Removes the `unfiltered_html` capability from Editors and every non-Administrator, so only Administrators (and Super Admins on multisite) can save raw, unfiltered HTML and scripts. Cuts stored-XSS risk from lower-privileged editorial accounts.

<a id="remove_version"></a>

### Version Fingerprint

Switch: “Remove the WordPress version fingerprint.” Off by default.

Removes the generator tag that names the WordPress version from the page head and from feeds. That is obscurity, not hardening. It trims scanner noise but doesn’t make an out-of-date site any safer, and the version still shows in the `?ver=` query strings on core scripts and styles and in the `readme.html` file WordPress ships.

<a id="security_headers"></a>

### Security Headers

Switch: “Send baseline security headers.” On by default.

`X-Content-Type-Options`: `nosniff` and `Referrer-Policy`: `strict-origin-when-cross-origin`. Both are low-risk. Framing is controlled separately, under Frame Options, because that is the one that can break a site. Already-set headers are never overwritten.

<a id="frame_options"></a>

### Frame Options

Default: SAMEORIGIN — only this site may frame it.

Controls who may embed this site in an iframe, by sending an `X-Frame-Options` header. `DENY` stops every site, this one included, from framing it. `SAMEORIGIN` permits framing only by this site, which is what the Customizer and other same-site previews need. Either one can block previews embedded on WordPress.com, partner sites, or other preview tools. Choose Leave unchanged if cross-origin previews or embeds are needed. This stops Keel adding the header; it does not remove a restriction set by your host, CDN, or another plugin. Test the preview after changing this setting.

<a id="disable_ai_connectors"></a>

### AI Connectors

Switch: “Disable AI provider connectors.” On by default.

Turns off WordPress 7.0 AI provider connectors via the `wp_supports_ai` gate and closes the core Connectors screen. Other plugins that read the same gate, Jetpack among them, switch their own AI features off as well. Also fires `keel_disable_ai_connectors` for AI integrations core does not know about.

## Updates

<a id="core_update_policy"></a>

### Core Auto-Updates

Default: Maintenance/security releases only — recommended.

Chooses which core updates install automatically. Minor releases are maintenance and security fixes; major releases are feature updates that can break incompatible themes and plugins.

- **Maintenance/security releases only**, the default, installs minor releases and leaves major ones for you.
- **All stable releases** installs major releases too.
- **No automatic core releases** turns core auto-updates off, security releases included. Choose it only when someone installs releases by hand or the host does it on a schedule. Site Health then says you install security releases yourself, and its Security patch status check tells you when one is waiting.
- **Leave unchanged** lets WordPress, the host, or another plugin decide.

If `wp-config.php` sets `WP_AUTO_UPDATE_CORE`, that wins, and this control is locked. If it sets `AUTOMATIC_UPDATER_DISABLED` or `DISALLOW_FILE_MODS`, WordPress installs no background updates at all, and this control, the plugin and theme policies, and Translations all say so. On multisite, WordPress updates core once for the whole network, so network policy or the main site’s setting decides.

<a id="plugin_auto_update_policy"></a>

### Plugin Auto-Updates

Default: Leave unchanged (WordPress per-item choices and other filters decide).

Applies to all eligible code updates, without a minor-only channel. Leave unchanged preserves WordPress’s per-item choices and other filters. Enabled or Disabled overrides those choices at Keel’s filter priority; later filters may still decide differently. Stored per-item choices are never rewritten. On multisite, network policy wins; otherwise the main site’s setting decides for the shared files. Global update restrictions still apply. Review effective decisions on the Updates screen.

<a id="theme_auto_update_policy"></a>

### Theme Auto-Updates

Default: Leave unchanged (WordPress per-item choices and other filters decide).

Applies to all eligible code updates, without a minor-only channel. Leave unchanged preserves WordPress’s per-item choices and other filters. Enabled or Disabled overrides those choices at Keel’s filter priority; later filters may still decide differently. Stored per-item choices are never rewritten. On multisite, network policy wins; otherwise the main site’s setting decides for the shared files. Global update restrictions still apply. Review effective decisions on the Updates screen.

<a id="auto_update_translations"></a>

### Translations

Switch: “Automatically update translation files.” On by default.

Installs available WordPress, plugin, and theme language updates. Turn it off and Keel stops WordPress installing them automatically; you can still install them from the Updates screen. Plugin and theme code updates use the Plugin Auto-Updates and Theme Auto-Updates policies. On multisite, network policy or the main site’s setting decides, because the language files are shared.

## Content and Public Surfaces

<a id="disable_comments"></a>

### Comments

Switch: “Disable comments, trackbacks, and pingbacks.” On by default.

Closes comments everywhere, hides existing threads, defaults new content to closed, and reports a count of zero. Removes the admin menu, admin-bar node, Recent Comments dashboard widget, comment feeds, and the comment blocks — both from the inserter and from what a block theme renders. Nothing is deleted: turn this off and every comment comes back.

<a id="disable_pingbacks"></a>

### Pingbacks On New Posts

Switch: “Close pingbacks and trackbacks on new posts by default.” On by default.

New posts start with pingbacks and trackbacks closed, and publishing a post no longer sends pingbacks to the sites it links to. These are the two pingback boxes under Settings → Discussion, and while this is on they show unchecked whatever was saved there. Posts that already exist keep the setting they have.

<a id="disable_self_pingbacks"></a>

### Self-Pingbacks

Switch: “Disable self-pingbacks.” On by default.

Stops links between your own posts from sending pingbacks.

<a id="disable_author_archives"></a>

### Author Archives

Switch: “Disable public author archives.” On by default.

Returns a 404 for `/author/{slug}/`, `?author=N` and their feeds, the same for real and unknown authors. Author pages leak usernames (like the REST users list) and are usually thin, duplicate content.

<a id="redirect_attachment_pages"></a>

### Attachment Pages

Switch: “Redirect attachment pages to the parent post.” On by default.

Sends thin attachment pages to the parent post, or to the file itself when the media is unattached. Skipped automatically when the theme provides `attachment.php` or `image.php`, since the theme means to render them. Core has its own switch since 6.4 (`wp_attachment_pages_enabled`); this prefers the parent post over the bare file.

<a id="disable_random_redirects"></a>

### Random Post Redirects

Switch: “Disable random post redirects.” On by default.

WordPress 7.2 answers `/random/`, `/random/category/{slug}/`, `/random/author/{slug}/`, and `?random` on any archive with a redirect to a random published post. A site that never asked for them gets new public addresses that a page cache cannot absorb: each redirect is sent uncacheable, and on a site without a persistent object cache some requests still sort posts randomly in the database. Any published post without a password can come up, including one an SEO plugin marks noindex, and so can posts of any public custom post type with an archive. Random author requests are closed by [Author Archives](#disable_author_archives), not by this setting: while Author Archives is on, the default, they answer 404 for every author, whether this setting is on or off. This returns false from `wp_enable_random_content_redirect`, which drops the rewrite rules and hides the Random base field on the Permalinks screen.

<a id="disable_emojis"></a>

### Emoji Script

Switch: “Disable the emoji detection script.” On by default.

Removes the emoji detection script and its styles from the front end and the admin, the emoji plugin from the Classic editor, and the emoji images WordPress swaps into feeds and email. Browsers draw emoji themselves now, so readers still see them.

<a id="disable_post_passwords"></a>

### Post Passwords

Switch: “Hide post password protection in the editor.” Off by default.

Hides the "Password protected" visibility option in the editor. WordPress post passwords are weak and are bypassed by full-page caching, which serves the same cached page regardless. Existing password-protected posts keep their field so they stay editable.

<a id="protect_search"></a>

### Protected Search Results

Switch: “Hide password-protected posts from searches without access.” On by default.

Keeps protected titles and excerpts out of site search unless the logged-in visitor can edit that post or has unlocked its password. Honors custom per-post capabilities and password-access filters. Does not change admin searches, direct links or stored content.

<a id="hide_shortcode_residue"></a>

### Broken Shortcodes

Switch: “Hide recognizable missing-shortcode markup from readers.” On by default.

Keeps enclosed text and stored content. People who can edit the post still see the residue. Site Health reports recent affected posts and tag names without scanning posts. Bare bracketed words, code examples, registered shortcodes and REST output stay unchanged. Does not restore missing plugin output.

<a id="post_revisions_limit"></a>

### Post Revision Retention

Default: 10 revisions.

Maximum revisions WordPress keeps for each post. Enter `-1` for unlimited or `0` to disable revisions. Changing this governs future saves; it does not immediately delete revisions already stored. A numeric or false `WP_POST_REVISIONS` value in `wp-config.php` takes precedence.

## Editor

<a id="force_classic_editor"></a>

### Classic Editor

Switch: “Use the Classic editor instead of the block editor.” Off by default.

Restores the pre-block editing experience for posts, pages, and custom post types, plus the classic Widgets screen. Front-end display of existing block content is unaffected, and on a block theme the Site Editor stays available.

## Media

<a id="lowercase_upload_filenames"></a>

### Upload Filenames

Switch: “Lowercase new upload filenames.” On by default.

Avoids case-sensitivity surprises when files move between case-insensitive local/staging and case-sensitive Linux production. Only new uploads are affected.

<a id="media_sizes_panel"></a>

### Image Sizes

Switch: “Show generated image sizes on attachments.” On by default.

Adds a read-only panel to the attachment edit screen listing each generated image size with its dimensions, file size, and URL — a quick way to confirm what WordPress produced.

## Email

<a id="mail_failure_notice"></a>

### Email Deliverability

Switch: “Warn when site email looks broken.” On by default.

Warns administrators when site email looks broken: a risky default From address (invalid, or an example/local/test domain) on a non-local site, and a bulk password reset that sent zero emails — replacing WordPress’s misleading "success" notice.

<a id="suppress_nonproduction_mail"></a>

### Non-Production Email

Switch: “Stop outgoing email unless this is the production site.” On by default.

A database copied from production brings real addresses and whatever mail service production used. A cron run or a bulk action then emails real people from a staging site or a laptop. Does nothing on production, so it cannot be left on by mistake. Override per site with `KEEL_ALLOW_NONPRODUCTION_MAIL` in `wp-config.php` or the `keel_suppress_nonproduction_mail` filter.

## Admin and Front-End UX

<a id="title_only_admin_search"></a>

### Admin Search

Switch: “Search titles only in admin list tables.” Off by default.

Searches on the Posts, Pages, Media list, and custom post type screens match post titles only, not content or excerpts, which is faster on big sites. It needs WordPress 6.2 or later. The Media grid, the Users and Comments screens, and front-end search are unchanged.

<a id="frontend_admin_bar_behavior"></a>

### Front-End Admin Bar

Default: Leave unchanged (WordPress default).

The WordPress toolbar shown across the top of the site for logged-in users. Hide it for non-admins or everyone, or auto-hide it so it slides out of the way as you scroll down and returns at the top of the page, as the pointer nears the top of the window, or on keyboard focus (desktop only).

This setting works on top of a choice each user makes for themselves. Every profile has a checkbox, “Show Toolbar when viewing site,” and when a user unticks it, WordPress draws no toolbar for them on the front end. Keel leaves that choice alone, so:

- **Leave unchanged** and **Auto-hide** can’t show a toolbar a user has turned off in their profile. Auto-hide has nothing to hide for that user, so it looks as if it isn’t working.
- **Hide for non-admins** and **Hide for everyone** win over a profile that shows the toolbar.

If Auto-hide seems to do nothing, check your own profile under Users → Profile first. Keel’s settings screen warns you when Auto-hide is chosen and your profile hides the toolbar.

Auto-hide keeps the space WordPress reserves above the page for the toolbar. At the top of the page the toolbar fills it; once you scroll down, that space has scrolled away with the page, so the page never jumps and no blank strip shows, whatever order a caching or optimization plugin prints the CSS in.

The top-of-page reveal is what keeps the toolbar reachable in browser full screen. With Chrome’s “Always Show Toolbar in Full Screen” turned off, moving the pointer to the top edge brings down Chrome’s own toolbar over the page, so Keel brings its toolbar down as the pointer approaches the top, before it reaches the edge. Scrolling to the top or pressing Tab works too.

<a id="admin_menu_width"></a>

### Admin Menu Width

Default: Leave unchanged.

Sets the width of the left admin menu, useful when plugin menu labels are long. WordPress default is 160px. Leave unchanged and Keel sets no width at all; choose 160px to assert core's width over a theme, host, or plugin that has widened the menu.

<a id="admin_list_tables"></a>

### Admin List Tables

Default: Leave unchanged.

Tidy sizes columns to their content, simplifies headings and dates, and initially hides optional columns where you haven’t saved a preference. Tidy + helper columns also adds ID, Image and Modified to post lists, file size to Media, and registration and last-login dates to Users. Where you haven’t saved a preference, Image starts visible; ID and Modified stay off until you tick them in Screen Options. Your saved Screen Options stay unchanged; use Screen Options to show or hide individual columns.

<a id="environment_indicator"></a>

### Environment Indicator

Switch: “Show the current environment in the admin bar.” Off by default.

Adds a color-coded label to the admin bar showing the current environment (Production, Staging, Development, or Local) from `wp_get_environment_type()`, or from the Environment setting when one is chosen — a quick guard against acting on the wrong site. Common local-development hosts are recognized automatically.

<a id="environment_override"></a>

### Environment

Default: Automatic (WordPress environment type).

What Keel treats this site as, for the environment indicator and for holding back non-production email. Automatic reads `WP_ENVIRONMENT_TYPE` and recognizes common local-development hosts. Choose an environment to override that when the site is mislabeled — for example, a live site whose `wp-config.php` was copied from a local install and still says `local`. This changes Keel only: WordPress and other plugins keep reading `WP_ENVIRONMENT_TYPE`, so fix that too.

## Login and Sessions

<a id="disable_remember_me"></a>

### Remember Me

Switch: “Disable Remember Me and remove the login checkbox.” Off by default.

Removes the Remember Me checkbox from the login form, so every login uses the Regular Session Length. Useful for shared or kiosk machines.

<a id="session_regular_days"></a>

### Regular Session Length

Default: 2 days.

How long a login stays signed in. WordPress’s default is 2 days. While both lengths match WordPress’s defaults, Keel adds nothing. Change either one and Keel sets both lengths late enough that another plugin filtering `auth_cookie_expiration` at the usual priority can’t quietly undo them. A new length applies at the next login; people already signed in keep the cookie they have.

<a id="remember_me_days"></a>

### Remember Me Length

Default: 14 days.

How long a remembered login stays signed in. WordPress’s default is 14 days. It can’t be shorter than the Regular Session Length; Keel raises it to match, so ticking Remember Me never shortens a login.

## Branding

<a id="login_logo_behavior"></a>

### Login Logo

Default: Keep the WordPress logo and wordpress.org link (WordPress default).

The default logo links to wordpress.org, off your site. Left untouched by default, since changing the login screen out of the box is intrusive. Removing, unlinking, or replacing the logo always points the header link at your home page. Replacing uses the logo set in the Customizer, or the site icon if there is no logo; with neither set, the WordPress logo stays.

## Performance

<a id="throttle_heartbeat"></a>

### Heartbeat API

Switch: “Slow background admin polling.” Off by default.

Slows admin polling to 60 seconds and drops it on the dashboard home. Off by default: Heartbeat also powers autosave and post-lock warnings, so turning this on makes them update less often. Filters: `keel_heartbeat_interval` sets the interval, and returning false from `keel_heartbeat_drop_on_dashboard` keeps Heartbeat running on the dashboard.
