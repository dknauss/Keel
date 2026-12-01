# Login Answers lab (#378)

HTTP probes for `docs/review/probes/378-uniform-login.md`, on throwaway sites.
Lab-only: nothing here ships (`bin/build-zip.sh` ships only what it lists). The PHP
instruments (a mail and `wp_login_failed` recorder, a lockout switch, an
`allow_password_reset` refusal for one account, a settings helper that saves
through Keel's own sanitizer, and a `php -S` router for subdirectory
multisite) are written by `setup.sh` into the lab directory.

Needs: MariaDB server binaries, PHP with mysqli and pdo_sqlite, WP-CLI, Python 3.9 or later, Node with Playwright and its Chromium (for P32, `a11y.js`),
a WordPress git clone with the tags you test, and for the SQLite cell a clone of
`WordPress/sqlite-database-integration`.

```sh
export KEEL_LA_LAB=/tmp/keel-login-answers-lab   # scratch; deleted at the end
export KEEL_LA_WP_GIT=/path/to/WordPress          # git clone https://github.com/WordPress/WordPress.git (fetch tags 6.4.7, 7.1.3)
export KEEL_LA_SQLITE_GIT=/path/to/sqlite-database-integration
export KEEL_LA_WPCLI=wp
export KEEL_LA_KEEL_092=/path/to/keel-0.9.2       # git worktree add <dir> v0.9.2, for P2
export KEEL_LA_WOO=/path/to/woocommerce           # unzipped plugin folder, optional, for P25
mkdir -p "$KEEL_LA_LAB/state"; openssl rand -hex 12 > "$KEEL_LA_LAB/state/.pw"

H=tests/integration/login-answers-lab
$H/setup.sh "s71 7.1.3 mysql 0" "s64 6.4.7 mysql 0" "sq 7.1.3 sqlite 0" "ms 7.1.3 mysql 1"
$H/run.sh s71 -- single s71      # P3, P5-P23, P32 (also s64, sq)
$H/run.sh s71 -- fresh s71       # P1, P31, P33
$H/run.sh s64 -- upgrade s64     # P2 (0.9.2 -> this branch, no save)
$H/run.sh s71 -- editor s71      # P30 single site
$H/run.sh ms -- multisite        # P26-P30 multisite
$H/run.sh s71 -- woo s71         # P25
$H/run.sh s71 -- timing s71      # P24 (also sq)
```

Each run starts MariaDB and `php -S` inside the one command and stops both on
exit. Results land in `$KEEL_LA_LAB/results/<phase>-<site>.json`; a line per
probe is printed as it runs. `.pw` holds the fixture password for the lab's
lifetime; delete `$KEEL_LA_LAB` afterwards.

## Login timing (#383)

`probes383.py` runs the probes in `docs/review/probes/383-login-timing.md` on the
same sites, through `run.sh <sites> -- 383 <phase> <site>`. `setup.sh` adds the
instruments it needs to the lab mu-plugin: a hash counter on core's
`check_password` filter (count, user ID passed, algorithm and cost prefix, an
8-character fingerprint), a write counter on `wpdb`'s `query` filter (statement
type and table), and switches for "every check passes", bcrypt cost 12 and a
pluggable `wp_hash_password()`/`wp_check_password()` pair. `hash-rows.php` lists
password-hash-shaped values stored in options tables and sitemeta;
`hash-tamper.php` deletes or damages them for P27. Nothing records a password,
a full hash or a query's values.

```sh
export KEEL_LA_OPCACHE=1     # timing runs: opcache on, files re-checked on every request
$H/setup.sh "sq64 6.4.7 sqlite 0" "up 6.4.7 mysql 0"   # in addition to the four sites above
$H/run.sh s71 -- 383 checks s71      # P2, P3, P5-P10, P16-P23, P27-P29 (also s64, sq, sq64); uninstalls last
$H/run.sh s71 -- 383 timing s71      # P1, P3, P16, P19, P20, P32 (also s64, sq, sq64)
$H/run.sh s71 -- 383 hashing s71     # P11, P12 (also s64)
$H/run.sh up -- 383 upgrade up       # P13-P15: swaps up's core 6.4.7 -> 7.1.3 -> 6.4.7
$H/run.sh ms -- 383 multisite ms     # P24-P26, P28 network
$H/run.sh s71 -- 383 scope s71       # P30, P31 (WooCommerce too, when installed by setup.sh)
$H/run.sh s71 -- 383 email s71       # I2 (implementer probe): a login that is itself an email address
$H/run.sh s71 -- 383 oldemail s71    # docs/review/probes/383-login-timing-old-email.md: a login that is an old email address
$H/run.sh s71 -- 383 php s71         # P34, after the others
```

P4 is the #378 `single` phase; P33 is a unit test. Results land in
`$KEEL_LA_LAB/results/383-<phase>-<site>.json`. A timing probe run with opcache
off is recorded as REPORT, not PASS or FAIL.

The `oldemail` phase uses two more fixtures: `moved` (login `old@example.test`,
email changed to `new@example.test`, added by `setup.sh`) and `legacy` (a
phpass hash, made by the phase itself on sites built before it), plus a
`lab_multi` endpoint in the lab mu-plugin that runs `wp_authenticate()` several
times in one request and answers each call's error code and checks.
