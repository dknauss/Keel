# Evidence record: Login Answers sign-in timing (#383)

Probes: `docs/review/probes/383-login-timing.md` (P1–P34), committed first by a
separate tester session (adb2cd0, `Lab-Role: tester`), with the lab changes in
db7427a and a P26 lab-order fix in 3a6a2a4 (cherry-picked as 65f1701). Build: 239749d, 1ca5878, 8643e99, 45fcd3d. Lab runs on 8643e99 (2026-11-29) and
45fcd3d (2026-11-30); the table shows 45fcd3d where it was re-run.

- **Implementer:** Claude (Anthropic), builder thread.
- **Tester:** Claude (Anthropic), separate tester thread, same model family.
- **Tester independence:** the tester wrote and pushed the probes (adb2cd0)
  blind. Afterwards it saw the builder's memory notes, and later the
  independent review, so its lab re-runs (including P26) are not blind. The
  probe file was not changed after the push (bin/check-lab-probes passes).
- **Independent review:** a third session reviewed the first build (239749d).
  Its findings (dormant phpass accounts, fingerprint churn, copy, autoload)
  were fixed in 8643e99 before this run. A final review of 8643e99 found
  SF1–SF5: SF1 (bcrypt padding cost), SF2 (PHP default costs in the
  fingerprint) and SF3 (an email-as-login account checked twice) are fixed in
  45fcd3d; SF4 (hook registration untested) is covered by the tester's
  `tests/login-timing-hooks.php` (571dfa1); SF5 (multi-network uninstall) is
  deferred to #406.
- **Environment:** PHP 8.3.6, `php -S` with opcache on
  (`KEEL_LA_OPCACHE=1`, `revalidate_freq=0`), MariaDB 10.11 and SQLite
  (sqlite-database-integration trunk), WordPress 6.4.7 and 7.1.3. One machine,
  one connection per request. Raw results:
  `/mnt/project-files/keel-383-login-timing/lab-results-8643e99/` and
  `lab-results-45fcd3d/` (project files, not shipped).
- **Timing test:** as the probe file defines it: 20 warm-up rounds discarded,
  200 interleaved rounds (100 where a probe says so) shuffled by a recorded
  seed, median and IQR in ms. Pass: each unknown median within 10% of the real
  median for the same kind of entry, and IQRs overlap.

## Results

| ID | Result | Cells | Evidence |
| --- | --- | --- | --- |
| P1 | PASS | s71, s64, sq, sq64 | 45fcd3d medians, U1 / U2 / R1 / R2: s71 76.3 / 77.1 / 76.7 / 77.7; s64 17.4 / 17.5 / 17.7 / 18.0; sq 79.5 / 80.1 / 79.7 / 80.2; sq64 20.3 / 20.6 / 20.7 / 21.0. (8643e99: s71 77.6 / 77.7 / 78.2 / 78.9, seeds in the earlier results) |
| P2 | PASS | all four | One check per request for U1, U2, R1, R2; unknown inputs check `$wp$2y$10$` on 7.1 and `$P$B` on 6.4, the same prefix as `riley`'s hash, with no user ID |
| P3 | PASS (counts); timing PASS on s71, sq, REPORT on s64, sq64 | all four | Setting off and Keel inactive: 0 checks unknown, 1 real. Off timing: s71 U1 18.5 vs R1 78.1; sq 20.0 vs 79.0; s64 17.1 vs 18.4 and sq64 19.6 vs 21.3 (phpass is cheap, so the old gap was small there) |
| P4 | PASS | s71, s64, sq | #378 `single` phase exits 0 on all three (8643e99 and 45fcd3d) |
| P5 | PASS | all four | `wp_login_failed` once per failure with what was typed; `wp_signon()` codes `invalid_username`, `invalid_email`, `incorrect_password`, same as Keel inactive |
| P6 | PASS | all four | Users/usermeta counts and activation keys unchanged after 400 attempts; 0 mails; no auth cookie |
| P7 | PASS | all four | With every check forced true, unknown inputs (including the stored dummy sent as the password) still fail; R1 signs in |
| P8 | PASS | all four | 438 shipped files scanned, no hash-shaped string |
| P9 | PASS | all four | One stored hash, the one checked for U1; prefix matches a fresh `wp_hash_password()`. On 45fcd3d the first run FAILED in all four cells: rows left by the earlier hashing phase and by 8643e99's fingerprint were still stored, and the probe counts every row. After deleting the option, PASS in all four. Suggestion for the tester: count only rows the run created |
| P10 | PASS | all four | `$P$B` on 6.4.7, `$wp$2y$10$` on 7.1.3 |
| P11 | PASS on s71; NOT RUN on s64 | s71 | Cost 12: unknown checks `$wp$2y$12$`; U1 254.3 vs R1 255.7 ms (45fcd3d); switch off returns to `$wp$2y$10$`. s64: `wp_hash_password_options` exists from 6.8 |
| P12 | PASS | s71, s64 | Replacement pair: unknown checks `$lab$`; U1 138.1 vs R1 138.1 (s71), 137.2 vs 137.5 (s64) (45fcd3d); 0 replacement hash calls in 20 later attempts |
| P13 | PASS | up | 6.4.7 → 7.1.3: one stored `$wp$2y$` dummy; U1 78.6 vs R1 79.6 (45fcd3d) |
| P14 | PASS | up | 7.1.3 → 6.4.7: one stored `$P$` dummy; U1 19.9 vs R1 20.1 (45fcd3d) |
| P15 | REPORT | up | Dormant account `legacy` with a 6.4 phpass hash on 7.1.3: 45fcd3d: U1 80.8 vs legacy 83.3 (8643e99: 79.4 vs 81.0). Without 8643e99's floor it would have answered in about 1 ms |
| P16 | PASS (counts); timing REPORT | all four | One check on success and on real wrong passwords. Success median on vs off: s71 80.7 vs 83.8; sq 83.3 vs 82.8; s64 23.2 vs 27.8; sq64 24.8 vs 25.7 |
| P17 | PASS | all four | No writes for 20 U1, 5 R1, front page and login GETs once the dummy exists; same as setting off; control logged the reset-key UPDATE |
| P18 | PASS | all four | 0 checks on front page, login GET, `/wp-json/`, signed-in admin page |
| P19 | PASS | all four | Empty password, `pwd=0`, empty username, both empty: 0 checks for real and unknown; timing passes |
| P20 | PASS | all four | 1,000 and 5,000 characters: same check count, uniform answer, timing passes |
| P21 | PASS | all four | Non-UTF-8, NUL, `pwd[]`: same status, answer and check count; no new PHP message |
| P22 | PASS | all four | `nobody@example.test`, `no@body`, `nobody@`: one check each, uniform answer |
| P23 | PASS | all four | Lab lockout message unchanged; same check count for all four inputs |
| P24 | PASS | ms | One stored hash in `wp_sitemeta`; the same fingerprint checked on main, `site2` and mapped `site3` |
| P25 | PASS | ms | `netonly`, `spammy`, `pendingone` one check each on `site2`; `pendingone` 80.8 vs R1 81.6 (45fcd3d) |
| P26 | PASS after a tester lab-order fix (3a6a2a4) | ms | First run on 85d52e7: DISPUTED. The runner saved `site2` off while network policy had it locked, a save Keel refuses (#378 P4/P26), so `site2` still resolved on. The tester's fix saves first, then sets the policy. Re-run on 65f1701: policy on, `site2` own value `no`, resolved `yes`, 1 check; no policy, `site2` resolves `no`, 0 checks; main 1 check. P24, P25, P28 re-run PASS too |
| P27 | PASS | all four | Deleted dummy: 10 simultaneous U1 leave one row, uniform answers. Damaged to `garbage`: U1 checks a fresh hash with the site's prefix. No PHP message. (Failed on 239749d; fixed in 1ca5878) |
| P28 | PASS | all four, ms | No stored hash and no `keel%` row after uninstall |
| P29 | PASS | s71 | Mechanical check passes (failed on 239749d; wording fixed in 1ca5878). Human read below |
| P30 | PASS (answers); REPORT (timing) | s71 | XML-RPC answers identical to Keel inactive ("Incorrect username or password."). On: 1 check each, nobody 76.0 vs riley 76.9 (45fcd3d). Off: nobody 16.0 vs riley 74.4 |
| P31 | PASS (codes); REPORT (timing) | s71 | `wp_signon()` codes identical to Keel inactive. On (45fcd3d): U1 73.3, U2 73.5, R1 74.4, R2 74.5. WooCommerce not installed: NOT RUN |
| P32 | REPORT | all four | Lost password, unknown vs real: s71 13.9 vs 20.4; s64 16.3 vs 24.8; sq 14.9 vs 22.1; sq64 17.9 vs 27.5 (P24 had 13.4 vs 22.6). Still not covered, as the copy says |
| P33 | PASS | — | `tests/login-timing.php` failed before 239749d (functions missing), its damaged-value cases failed against 239749d's build before 1ca5878, and its storage and floor cases failed against 1ca5878 before 8643e99. 102 assertions pass on 45fcd3d (the SF1–SF3 cases were seen failing against 8643e99 first) |
| P34 | PASS (8.3); PHP 7.4 NOT RUN | all cells | No line naming a Keel file in any cell's debug log. Keel requires PHP 8.1, so 7.4 is below the floor |

### Implementer probe

| ID | Behaviour | Result | Evidence |
| --- | --- | --- | --- |
| I1 | P26 with the saves in an order Keel accepts: with policy on and `site2` saved off, the policy decides; with no policy, `site2` off and main on | PASS | Policy on: 1 check on `site2` (and the locked save left `site2` stored as `yes`). No policy, `site2` saved off: 0 checks on `site2`; main on: 1 check; `site2` on again: 1 check |
| I2 | A login that is itself an email address (`ella@example.test`, review SF3), lab fixture by the tester (68f80be) | PASS | Tester's run on 45fcd3d, s71: one check for a wrong password (core alone makes two) and one for an unknown email; 100 rounds, unknown email 80.3 vs `ella` 79.4 ms, IQRs overlap; `wp_signon()` gives `incorrect_password`, the right password signs in |

### P29 human read

Read on 8643e99: the setting's help detail, the Site Health result in both
states, the readme FAQ and changelog entry, and
`docs/wordpress-default-settings.md`. (After #405 merged, the help detail
moved to `docs/settings.md`; the merge 8b43cf5 carries the same wording there.)
None says a real account takes longer to
log in. Each says a failed sign-in takes *about* as long for an unknown account
as for a real one, and names lost-password response time as not covered. The
readme and settings help say XML-RPC and other plugins' login forms are not
covered for their messages, while their sign-in time is evened out. The docs
add the two limits found in review: a stored hash that costs more than the
dummy (after a cost decrease) can't be evened out, and a replacement
`wp_hash_password()` that reads its cost from its own setting keeps its old
dummy until something the fingerprint covers changes.

## For Dan

- **P15:** decided in the build rather than left as a report: both the tester
  and the independent reviewer recommended padding dormant accounts, and the
  lab shows it works (79.4 vs 81.0 ms). Say if you'd rather not.
- **P26:** passes after the tester's lab-order fix, which agrees with I1.
- **SF5:** multi-network uninstall cleanup is #406, not this PR; every other
  network-wide Keel key has the same gap.
- **P30/P31 scope:** the build covers every `authenticate` caller. XML-RPC
  and `wp_signon()` forms now match within 2%; with the setting off, XML-RPC
  showed the full 58 ms gap, and its message is already uniform there.
