# Probes: a login that is an old email address takes no longer to refuse than an unknown email

Tester: Claude (Anthropic), separate tester thread (old-email follow-up)
Implementer: Claude (Anthropic), builder thread
Saw: the tester brief `login-timing-old-email/tester-brief.md` (2026-11-30); SF1 of the independent review of AX #37 (`ax-383-login-timing/final-review.md`), which describes the gap and names the fix it proposes; Keel `main` at fd4a7bf (after #404 merged): `docs/review/probes/383-login-timing.md`, `docs/review/probes/README.md`, `tests/integration/login-answers-lab/` (README, env.sh, run.sh, setup.sh, probes.py, probes383.py); core `wp_authenticate()`, `wp_authenticate_username_password()` and `wp_authenticate_email_password()` at 7.1.3. No builder branch, notes or pull request.
Independence: tester and implementer are separate sessions on the same model family, so shared blind spots are possible. The review's proposed fix was in view; the probes below test outcomes (hash work, time, answers), not that mechanism. Dan decides anything marked "report, Dan decides".

## The case

An account signed up with its email address as its username, `old@example.test`, and later changed its email to `new@example.test`. A wrong password typed as `old@example.test` goes through core's username lookup (the account is found, the password check fails), then core's email lookup (no account holds `old@example.test` as its email), which replaces the error with `invalid_email`. On `main` that sign-in then also pays for the unknown-account dummy check: two checks, about twice the time of an unknown email.

## Lab fixture the probes assume

- **Cell.** `s71` (WordPress 7.1.3, MariaDB, bcrypt), as in the #383 lab. Other cells are not required by these probes; a run on them is reported.
- **Accounts.** As in the #383 lab: `riley` (`riley@example.test`), `ella@example.test` (a login that is its own email), and `labadmin`. Added for this pass:
  - `moved`: login `old@example.test`, made with email `old@example.test`, whose email is then changed to `new@example.test` (no account holds `old@example.test` as its email afterwards).
  - `legacy` (`legacy@example.test`): stored hash a phpass `$P$B` hash of the lab password, as a site upgraded from before 6.8 leaves an account that has not signed in since.
- **Inputs, wrong password `x-wrong`.** U1 `nobody`, U2 `nobody@example.test`, R1 `riley`, R2 `riley@example.test`, E `ella@example.test`, L `legacy`, M `old@example.test`.
- **Hash counter.** The #383 lab's counter on core's `check_password` filter: per request, the checks run, whether a user ID was passed, and the checked hash's algorithm and cost prefix. No password or full hash is recorded.
- **Two sign-ins in one request.** A lab endpoint that calls `wp_authenticate()` several times in one request, with a list of username and password pairs, and answers each call's error code and the checks that ran during that call (user ID passed or not, prefix). Lab-only, like the rest of the mu-plugin.
- **The timing test** is the #383 one (warm-up, interleaved shuffled rounds with a recorded seed, opcache on and confirmed, median, IQR, p10, p90), with 100 rounds. **Pass:** the paired input's median within 10% of its partner's, and their interquartile ranges overlap. Slower fails as surely as faster.

| ID | Behaviour to prove | Role | Artefact that proves it | Expected |
| --- | --- | --- | --- | --- |
| P1 | The fixture is what the probes assume | — | `get_user_by( 'login', 'old@example.test' )` and `get_user_by( 'email', ... )` for `old@` and `new@`; `legacy`'s stored hash prefix | `moved` found by login `old@example.test` and by email `new@example.test`; nobody holds email `old@example.test`; `legacy` holds `$P$B` |
| P2 | **Equal hash work:** a wrong password for M does exactly one check, as U2 does | anonymous | Hash counter for M and U2, three requests each, Login Answers on | One check per request for both; M's check has the same algorithm and cost prefix as U2's |
| P3 | **Setting off: core's own count, recorded** | anonymous | Hash counter for M and U2 with the setting off, and with Keel inactive | M: one check (core checks the account found by login once; the email lookup finds nobody and checks nothing). U2: zero. The same in both states |
| P4 | **The gap is closed:** M takes as long to refuse as an unknown email | anonymous | The timing test, U2 vs M, on `s71` (in the shared run of P10) | Pass. On `main` the same run shows M well above U2 (about twice), and the record gives both |
| P5 | **Same answer:** M gets the uniform failure an unknown email gets | anonymous | `wp-login.php` response for M and U2 with what was typed masked: status, redirect, cookies, body | Identical |
| P6 | `wp_login_failed` fires once, with what was typed | anonymous | Lab logger for one M attempt | Exactly one call, with `old@example.test` |
| P7 | `wp_signon()` returns the same code for M as on `main` | anonymous | The lab's `wp_signon()` form for M, Keel on vs Keel inactive (core); the `main` baseline record | The same code in both states and on `main` (`invalid_email`, core's own) |
| P8 | **Still signs in:** the right password works with both addresses | M (right password) | `wp-login.php` and the lab `wp_signon()` form with `old@example.test` and with `new@example.test` | `wp-login.php`: 302 with a `wordpress_logged_in` cookie for both; `wp_signon()`: `OK` for both |
| P9 | **No regression in hash work** for the other cases | anonymous | Hash counter for U1, U2, R1, R2, E, three requests each, and L | One check each for U1, U2, R1, R2 and E. L: two, as on `main`: its own `$P$B` check with its user ID, and one with no user ID at the site's prefix (in either order) |
| P10 | **No regression in timing** for the other cases | anonymous | One interleaved timing test over U1, U2, R1, R2, E, L and M (100 rounds) on `s71` | Pass for U1 vs R1, U2 vs R2, U2 vs E, U1 vs L (and P4, U2 vs M) |
| P11 | **Two sign-ins in one request:** the record of a failed real account doesn't leak into the next sign-in | anonymous | The lab endpoint, one request each: (a) M then U1; (b) M then U2; (c) R1 then U1; (d) U1 then M; (e) M then M | Each call does exactly one check. In (a), (b) and (c) the second call's check passes no user ID (the unknown account still pays its dummy check). Each call's error code is what that input returns on its own |
| P12 | No new PHP messages from Keel | — | `WP_DEBUG_LOG` lines naming Keel's files during this phase | None |
