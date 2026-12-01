# Setup wizard: a default profile from a few answers

Status: proposed (Dan, 2026-12-01). Not scheduled. Nothing here ships until the
open questions at the end have evidence behind them.

## The problem

Keel’s defaults are one profile: the best fit for the most common site, a
small single-site install where a few people publish and nobody else signs in.
Most of the 47 settings are right everywhere. A handful are right for that site
and wrong for others. Comments are off by default, which is wrong for a site
whose readers talk back. Subscribers are exempt from the password policy, which
is wrong for a site with no public accounts. Application Passwords stay on,
which is more than a site with no outside integrations needs. Today an
administrator has to know which of the 47 those are.

A wizard asks a few questions on first activation, works out the rest from the
site itself, shows the settings it would change, and writes them as ordinary
settings. There is no hidden “profile” state: after the wizard, the settings
screen is the whole truth, as it is now.

## Rules for the wizard

- **Detect before asking.** Ask only what the site can’t tell Keel.
- **Defaults first.** Skipping the wizard leaves today’s defaults. Every answer
  has a “not sure” that also leaves them.
- **Show the change, then apply.** A confirmation step lists each setting that
  would change, from what to what, with the answer or detection that caused it.
- **Never overwrite a choice.** A setting the administrator, a constant, or a
  filter already set is shown as kept, not changed.
- **Rerunnable.** Available from the settings screen later, as Review my
  setup, for when a site starts taking comments or opens registration.
- **Scriptable.** `wp keel setup --answers=...` and the posture export carry
  the same answers, so agencies can apply one profile to many sites.
- **Nothing leaves the site.** Detection reads local state only.
- **Multisite:** the network administrator runs it once in Network Admin.
  Answers set the network defaults; settings that sites manage themselves
  stay per site.

## Defaults everyone gets

No question changes these. They match Keel’s current defaults:

| Area | Settings |
|---|---|
| Accounts and login | REST user discovery restricted, uniform login answers, strong passwords for every role that can publish, unfiltered HTML limited to administrators |
| XML-RPC | Multicall off, pingbacks over XML-RPC off |
| Headers | Security headers on, frame options `SAMEORIGIN`, AI connectors off |
| Updates | Core minor releases automatic, translations automatic |
| Content | Self-pingbacks off, attachment pages redirected, random post redirects off, emoji script off, protected search results, broken shortcodes hidden, 10 revisions |
| Media and mail | Lowercase upload filenames, image sizes panel, mail failure notice, non-production mail suppressed |

Admin conveniences (menu width, list tables, admin search, admin bar, login
logo, Heartbeat) stay out of the wizard. They are taste, not posture.

## What Keel can detect

| Signal | How | Settings it decides |
|---|---|---|
| Multisite | `is_multisite()` | Network scope; core already limits unfiltered HTML to super admins |
| Jetpack | `keel_defaults_jetpack_active()` | XML-RPC endpoint never blocked; Jetpack-signed requests allowed, as now |
| Environment | `wp_get_environment_type()` and Keel’s override | Environment indicator on, outgoing mail suppressed, off production |
| Open registration | `users_can_register`, and WooCommerce, a membership, or a forum plugin active | Pre-answers question 1 with “the public” |
| People | Users by role; how many accounts have published | Author archives, public names |
| Comments in use | Approved comments in the last 12 months; Jetpack Comments active | Pre-answers question 2 |
| Integrations in use | Application Passwords that have been used; recent authenticated XML-RPC or REST requests, if Keel records them | Pre-answers question 3 |
| Managed host | Host constants (WordPress.com, Pressable, WP Engine, and others), checked the same way as the auto-update provenance work | Pre-answers question 4 |

Detection stays a suggestion: a pre-selected answer the administrator can
change, never a silent decision.

## The four questions

Four questions cover every setting that varies by site. On most sites
detection answers at least two, so the administrator sees one or two.

### 1. Who signs in to this site?

- **Just me, or a few people I know** (today’s default)
- **A team that publishes** (editors, authors, contributors)
- **The public** (customers, members, or readers with accounts)

| Setting | Few people | Team | Public |
|---|---|---|---|
| Password policy exemptions | none | none | subscriber, customer |
| Public names | protected | protected | protected |
| Author archives | off | on if more than one person has published | on if more than one person has published |
| Remember Me length | 14 days | 14 days | 30 days |
| Regular session length | 2 days | 2 days | 2 days |
| REST authentication requirement | off; offered, not applied, when question 3 is “dashboard only”, since it also stops public blocks and search | off | off |

With open registration detected and “few people” chosen, the wizard says so
and offers to close registration. It never closes it without the click.

### 2. Do readers comment here?

- **Yes**: comments on, pingbacks on new posts kept as WordPress has them.
- **No** (today’s default): comments off, pingbacks off.

Asked only when detection is unsure: no comments in the last 12 months on a
site that has comments open, or the other way round.

### 3. Does anything outside the dashboard publish or manage this site?

- **No, only the dashboard**: Application Passwords off. XML-RPC endpoint
  blocked, unless Jetpack is active. Requiring REST authentication is offered
  with its cost spelled out, never applied by default.
- **The WordPress mobile or desktop apps**: Application Passwords on. XML-RPC
  remote publishing stays off unless the app still needs it; see the open
  questions.
- **Other services or a separate front end** (a headless site, automations,
  backups, or monitoring that sign in): Application Passwords on, REST left
  open, XML-RPC as detected.

### 4. Who keeps plugins and themes up to date?

- **WordPress, automatically**: plugin and theme auto-updates on.
- **My host, or a person, by hand** (today’s default): left unchanged.
- **Detected managed host**: core left to the host, plugins and themes
  unchanged, and the wizard says why.

## Profiles that come out

The answers combine into a few common profiles. These are names for the
confirmation screen, not stored modes:

| Profile | Answers | Differs from today’s defaults in |
|---|---|---|
| Personal | few, no comments, dashboard only | Application Passwords off, XML-RPC endpoint blocked, no password exemptions |
| Personal with conversation | few, comments, dashboard only | as above, with comments and pingbacks on |
| Publication | team, either, apps | author archives on for multi-author sites, no password exemptions |
| Community or store | public, either, any | password exemptions for customer roles, longer Remember Me |
| Connected | any, any, services | Application Passwords and REST kept open, whatever else is chosen |
| Network | multisite, plus any of the above | applied in Network Admin as network defaults |

## Building it

1. **A decision table, not code paths.** Encode the questions, the
   detections, and the setting each answer sets in one PHP array beside the
   schema, so tests can enumerate every answer combination and check it
   against `keel_defaults_schema()`. A setting the table names that the schema
   lacks fails CI.
2. **Detection functions with tests**, one per signal, each returning an
   answer and its evidence (“14 approved comments since March”).
3. **WP-CLI first:** `wp keel setup --dry-run` prints the diff;
   `--answers=team,comments,apps,manual` applies it. This gets the logic
   right before any screen exists.
4. **The screen:** a short first-run notice that links to a single-page form
   on Keel’s settings screen, with four fieldsets, detected answers
   pre-selected and labelled with their evidence, then the diff and Apply. Meet
   the bar of the focused accessibility lab: keyboard, screen reader, and
   200 per cent zoom.
5. **Posture export** gains the answers, so a profile can be copied between
   sites and audited.
6. **Labs:** one disposable site per profile in the backport matrix (single
   site, multisite, Jetpack connected, WooCommerce active, open
   registration), checking the diff and the resulting settings.

## Open questions

- Does the current WordPress mobile app on a self-hosted site still need
  XML-RPC, or only Application Passwords? Test before question 3 offers it.
- Which Jetpack features fail with REST authentication required or
  Application Passwords off? Fold into the Jetpack validation item above.
- What comment threshold counts as “in use”? Twelve months is a guess.
- Should the public profile exempt WooCommerce `customer` by default, or keep
  customers on the full policy, given that stores hold payment-adjacent
  accounts? Look at the password policy lab results first.
- Can Keel tell recent XML-RPC or REST use apart without adding logging it
  doesn’t have today? If not, question 3 stays a plain question.
- wordpress.org guideline check: a first-run notice must be dismissible and
  must not nag. One notice, dismissed for good on Skip.
