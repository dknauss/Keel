# Evidence record: a login that is an old email address (#383 follow-up)

Probes: `docs/review/probes/383-login-timing-old-email.md` (P1–P12), committed
first by a separate tester session (2745e4d, `Lab-Role: tester`), with the lab
changes in 37d53b2. Build: c0f7e81. Lab run on c0f7e81, 2026-11-30.

- **Implementer:** Claude (Anthropic), builder thread.
- **Tester:** Claude (Anthropic), separate tester thread, same model family.
  It wrote the probes from SF1 of the independent review of AX #37 and
  Keel `main`, without seeing this branch.
- **Environment:** PHP 8.3.6, `php -S` with opcache on, MariaDB, WordPress
  7.1.3, cell `s71`, fresh site. Raw results:
  `/mnt/project-files/login-timing-old-email/lab-results-build/` (project
  files, not shipped). Tester's `main` baseline:
  `/mnt/project-files/login-timing-old-email/tester-baseline-main.md`.
- **Timing test:** 20 warm-up rounds, 100 interleaved seeded rounds, median in ms.

## Results

| ID | Result | Evidence |
| --- | --- | --- |
| P1 | PASS | `moved` found by login `old@example.test` and email `new@example.test`; nobody holds `old@` as an email; `legacy` holds `$P$B` |
| P2 | PASS | One check per request for M and U2, both `$wp$2y$10$` (main: two for M) |
| P3 | PASS | Setting off and plugin inactive: M 1 check, U2 0, as core does |
| P4 | PASS | U2 87.46 vs M 87.77 ms, ratio 1.00 (main: 82.9 vs 144.0) |
| P5–P7 | PASS | Same uniform answer for M and U2; `wp_login_failed` once with `old@example.test`; `wp_signon()` gives `invalid_email` on and off |
| P8 | PASS | Right password signs in with `old@` and `new@` on `wp-login.php` (302, logged-in cookie) and `wp_signon()` |
| P9 | PASS | U1, U2, R1, R2, E one check each; `legacy` its own `$P$B` check plus one site-prefix dummy |
| P10 | PASS | Medians U1 87.21, R1 87.48, U2 87.46, R2 87.79, E 88.45, L 88.74, M 87.77 |
| P11 | PASS | Two sign-ins in one request: one check per call in (a)–(e); after M, U1 and U2 still pay their dummy check |
| P12 | PASS | No PHP messages naming the plugin |

## For Dan

The fix skips the dummy check once a real account's check has failed in the
same sign-in. The record is cleared at the start of each sign-in, so P11's
back-to-back sign-ins in one request stay correct.
