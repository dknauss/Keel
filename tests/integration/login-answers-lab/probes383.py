#!/usr/bin/env python3
"""HTTP probe runner for Keel #383 (login timing gap). Lab-only; not shipped.

Probes: docs/review/probes/383-login-timing.md. Shares the #378 runner's helpers and sites.

Usage (through run.sh, which starts MariaDB and php -S):
  run.sh <site> -- 383 checks <site>     P2, P3 counts, P5-P10, P16-P23, P27-P29 (P28 last: it uninstalls)
  run.sh <site> -- 383 timing <site>     P1, P3 timing, P16, P19, P20, P32 timing (KEEL_LA_OPCACHE=1)
  run.sh s71  -- 383 hashing <site>      P11 (7.x only), P12
  run.sh up   -- 383 upgrade up          P13, P14, P15 (site "up" made on 6.4.7)
  run.sh ms   -- 383 multisite ms        P24-P26, P28 network
  run.sh s71  -- 383 scope s71           P30, P31
  run.sh s71  -- 383 php s71             P34 (reads every site's debug log)
  run.sh s71  -- 383 email s71           I2: a login that is an email address (implementer probe, review SF3)
Writes $KEEL_LA_LAB/results/383-<phase>-<site>.json. Only counts, statement types, timings and hash
prefixes or 8-character fingerprints are recorded: no password, full hash or mail body.
"""
import json
import os
import random
import re
import statistics
import subprocess
import sys
import threading
import urllib.parse

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import probes as L  # noqa: E402
from probes import LAB, KEEL, PW, wp, req, login, lostpw, login_error, shaped, same, logged, flag, record, keel, setting, network  # noqa: E402

U1, U2, R1, R2 = ('nobody', 'x-wrong'), ('nobody@example.test', 'x-wrong'), ('riley', 'x-wrong'), ('riley@example.test', 'x-wrong')
FOUR = {'U1': U1, 'U2': U2, 'R1': R1, 'R2': R2}
SWITCHES = ('check-yes', 'cost12', 'pluggable', 'lockout', 'mail-fail')
HASH_RE = re.compile(r'\$lab\$\$2[aby]\$\d\d\$[./A-Za-z0-9]{53}|(\$wp)?\$2[aby]\$\d\d\$[./A-Za-z0-9]{53}|\$P\$[./A-Za-z0-9]{31}|\$argon2[a-z]*\$v=\d+\$')


# ---------------------------------------------------------------- instruments

def checks(site, rid):
    return [x for x in logged(site, 'hash.log', rid) if x['kind'] == 'check']


def generated(site, rid):
    return len([x for x in logged(site, 'hash.log', rid) if x['kind'] == 'generate'])


def writes(site, rid):
    return sorted(f"{x['op']} {x['table']}" for x in logged(site, 'writes.log', rid))


def stored(site, url=None):
    return json.loads(wp(site, 'eval-file', f'{LAB}/hash-rows.php', url=url) or '[]')


def stored_values(site):
    return [r['value'] for r in json.loads(wp(site, 'eval-file', f'{LAB}/hash-rows.php', 'values') or '[]')]


def tamper(site, mode):
    return wp(site, 'eval-file', f'{LAB}/hash-tamper.php', mode)


def fresh_prefix(site):
    return wp(site, 'eval', 'echo keel_lab_hash_prefix( wp_hash_password( "lab-probe" ) );')


def user_prefix(site, who='riley'):
    return wp(site, 'eval', f'echo keel_lab_hash_prefix( get_user_by( "login", "{who}" )->user_pass );')


def reset_pw(site, who='riley'):
    wp(site, 'user', 'update', who, f'--user_pass={PW}', '--skip-email')


def ini(site, path='/'):
    return json.loads(req(site, 'GET', f'{path}?lab_ini=1')['body'])


def wp_version(site):
    return wp(site, 'core', 'version')


def is_64(site):
    return wp_version(site).startswith('6.4')


def debug_on(site):
    """WP_DEBUG_LOG with display off, so P34 can read what PHP said without changing any response."""
    d = f'{LAB}/state/{site}'
    os.makedirs(d, exist_ok=True)
    wp(site, 'config', 'set', 'WP_DEBUG', 'true', '--raw')
    wp(site, 'config', 'set', 'WP_DEBUG_DISPLAY', 'false', '--raw')
    wp(site, 'config', 'set', 'WP_DEBUG_LOG', f'{d}/debug.log')


def keel_lines(site):
    p = f'{LAB}/state/{site}/debug.log'
    if not os.path.exists(p):
        return []
    return [l.strip() for l in open(p, errors='replace') if 'keel-defaults/' in l or KEEL in l]


def all_off(site):
    for f in SWITCHES:
        flag(site, f, False)


def attempt(site, pair, path='/wp-login.php', host=None):
    return login(site, pair[0], pair[1], path=path, host=host)


def signon(site, log, pwd):
    """The lab's own wp_signon() form (lab-mu.php); answers OK or ERR:<code>:<message>."""
    return req(site, 'POST', '/', {'lab_signon': '1', 'log': log, 'pwd': pwd})


def raw_login(site, body):
    return req(site, 'POST', '/wp-login.php', body)


# ---------------------------------------------------------------- the timing test

def stats(v):
    q = statistics.quantiles(v, n=4)
    d = statistics.quantiles(v, n=10)
    return {'median': round(statistics.median(v), 2), 'q1': round(q[0], 2), 'q3': round(q[2], 2), 'p10': round(d[0], 2), 'p90': round(d[8], 2), 'n': len(v)}


def timed(inputs, rounds=200, warm=20, seed=None):
    """Interleaved: every round sends one request per input, in an order shuffled for that round."""
    seed = random.randrange(1 << 30) if seed is None else seed
    rng = random.Random(seed)
    names = list(inputs)
    t = {n: [] for n in names}
    for i in range(warm + rounds):
        order = names[:]
        rng.shuffle(order)
        for n in order:
            r = inputs[n]()
            if i >= warm:
                t[n].append(r['secs'] * 1000)
    return {'seed': seed, 'rounds': rounds, 'warm_up_rounds': warm, 'stats': {n: stats(v) for n, v in t.items()}}


def close(st, a, b):
    """Pass rule: medians within 10% of the real account's, and interquartile ranges overlap."""
    A, B = st[a], st[b]
    return abs(A['median'] - B['median']) <= 0.10 * B['median'] and A['q1'] <= B['q3'] and B['q1'] <= A['q3']


def login_inputs(site, pairs, path='/wp-login.php', host=None):
    return {k: (lambda p=p: attempt(site, p, path=path, host=host)) for k, p in pairs.items()}


def prime(site, pairs, path='/wp-login.php', host=None):
    """The first unknown attempt may also create the dummy; it never counts."""
    for p in pairs:
        attempt(site, p, path=path, host=host)


# ---------------------------------------------------------------- phases

def phase_checks(site):
    cell = site
    debug_on(site)
    all_off(site)
    keel(site, False)
    before = stored(site)
    keel(site, True)
    setting(site, 'yes')
    after_activation = stored(site)

    # P9: stored once, by the site's own wp_hash_password(), and the very hash U1 is checked against.
    r = attempt(site, U1)
    first = checks(site, r['rid'])
    rows = stored(site)
    fp = fresh_prefix(site)
    p9 = len(rows) == 1 and bool(first) and first[-1]['fp'] == rows[0]['fp'] and rows[0]['prefix'] == fp
    record('P9', cell, 'PASS' if p9 else 'FAIL', {'before_activation': before, 'after_activation': after_activation, 'after_first_U1': rows,
                                                 'checked_on_first_U1': first, 'fresh_wp_hash_password_prefix': fp})

    # P2 / P10: equal hash work, same algorithm and cost as riley's hash; the site's algorithm.
    rp = user_prefix(site)
    seen = {}
    for k, p in FOUR.items():
        rr = attempt(site, p)
        seen[k] = checks(site, rr['rid'])
    counts = {k: len(v) for k, v in seen.items()}
    unk = [c for k in ('U1', 'U2') for c in seen[k]]
    p2 = set(counts.values()) == {1} and all(c['prefix'] == rp for c in unk) and all(c['user'] in ('', '0') for c in unk)
    record('P2', cell, 'PASS' if p2 else 'FAIL', {'checks_per_request': counts, 'riley_prefix': rp,
                                                 'checked': {k: [(c['prefix'], c['user']) for c in v] for k, v in seen.items()}})
    want = '$P$B' if is_64(site) else '$wp$2y$10$'
    got = [c['prefix'] for c in unk]
    record('P10', cell, 'PASS' if got and all(g == want for g in got) else 'FAIL', {'wp': wp_version(site), 'expected_prefix': want, 'unknown_checked_prefixes': got})

    # P3 counts: setting off, and Keel inactive.
    def counts_now():
        return {k: len(checks(site, attempt(site, p)['rid'])) for k, p in FOUR.items()}
    setting(site, 'no')
    off = counts_now()
    keel(site, False)
    inactive = counts_now()
    keel(site, True)
    setting(site, 'yes')
    want3 = {'U1': 0, 'U2': 0, 'R1': 1, 'R2': 1}
    record('P3', f'{cell}:counts', 'PASS' if off == want3 and inactive == want3 else 'FAIL', {'setting_off': off, 'keel_inactive': inactive})

    # P5: wp_login_failed once per failure with what was typed; wp_signon() codes as with Keel inactive.
    hook = {k: [x['username'] for x in logged(site, 'login-failed.log', attempt(site, p)['rid'])] for k, p in FOUR.items()}
    hook_ok = all(hook[k] == [FOUR[k][0]] for k in FOUR)

    def codes():
        return {k: signon(site, *p)['body'].split(':')[:2] for k, p in FOUR.items()}
    codes_on = codes()
    keel(site, False)
    codes_off = codes()
    keel(site, True)
    setting(site, 'yes')
    record('P5', cell, 'PASS' if hook_ok and codes_on == codes_off else 'FAIL',
           {'wp_login_failed': hook, 'signon_codes_on': codes_on, 'signon_codes_keel_inactive': codes_off,
            'note': 'edge inputs are checked against Keel inactive in P19-P22 (core fires no wp_login_failed for empty fields)'})

    # P6: no trace of an account.
    snap = lambda: wp(site, 'eval', 'global $wpdb; echo wp_json_encode( array( (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->users" ), '
                      '(int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->usermeta" ), md5( implode( ",", $wpdb->get_col( "SELECT CONCAT(ID, \':\', user_activation_key) FROM $wpdb->users ORDER BY ID" ) ) ) ) );')
    s0 = snap()
    mails, cookies = 0, set()
    for _ in range(200):
        for p in (U1, U2):
            rr = attempt(site, p)
            mails += sum(x['recipients'] for x in logged(site, 'mail.log', rr['rid']))
            cookies.update(rr['cookie_names'])
    s1 = snap()
    logged_in = sorted(c for c in cookies if c.startswith('wordpress_logged_in'))
    record('P6', cell, 'PASS' if s0 == s1 and mails == 0 and not logged_in else 'FAIL',
           {'users_usermeta_keys_before': s0, 'after_400_attempts': s1, 'mails': mails, 'logged_in_cookies': logged_in})

    # P7: never a sign-in for an account that doesn't exist, even if every check says yes.
    ref = login_error(attempt(site, U1)['body'])
    dummies = stored_values(site)
    flag(site, 'check-yes', True)
    p7 = {}
    for label, pwd in [('x-wrong', 'x-wrong'), ('lab_password', PW)] + [(f'stored_dummy_{i}', v) for i, v in enumerate(dummies)]:
        for who in ('nobody', 'nobody@example.test'):
            rr = login(site, who, pwd)
            p7[f'{who} / {label}'] = {'status': rr['status'], 'logged_in': any(n.startswith('wordpress_logged_in') for n in rr['cookie_names']),
                                      'uniform': login_error(rr['body']) == ref,
                                      'failed_hook': len(logged(site, 'login-failed.log', rr['rid']))}
    ctl = login(site, 'riley', 'x-wrong')
    flag(site, 'check-yes', False)
    control = ctl['status'] == 302 and any(n.startswith('wordpress_logged_in') for n in ctl['cookie_names'])
    ok7 = control and bool(dummies) and all(not v['logged_in'] and v['uniform'] and v['failed_hook'] == 1 for v in p7.values())
    record('P7', cell, 'PASS' if ok7 else 'FAIL', {'unknown': p7, 'positive_control_riley_signs_in': control, 'stored_dummies_sent': len(dummies)})

    # P8: no hash in anything that ships.
    ignore = [l.strip().lstrip('/') for l in open(f'{KEEL}/.distignore') if l.strip() and not l.startswith('#')]
    files = subprocess.run(['git', '-C', KEEL, 'ls-files'], capture_output=True, text=True).stdout.split()
    hits = []
    for f in files:
        if any(f == i or f.startswith(i.rstrip('/') + '/') or (('*' in i) and re.fullmatch(i.replace('.', r'\.').replace('*', '[^/]*'), f)) for i in ignore):
            continue
        try:
            text = open(os.path.join(KEEL, f), errors='replace').read()
        except (IsADirectoryError, FileNotFoundError):
            continue
        hits += [f'{f}: {m.group(0)[:12]}...' for m in HASH_RE.finditer(text)]
    record('P8', cell, 'PASS' if not hits else 'FAIL', {'shipped_files_scanned': len(files), 'hash_shaped_strings': hits})

    # P16 counts: success by username and email, and real wrong password, each one check (core's own).
    succ = {}
    for who in ('riley', 'riley@example.test'):
        rr = login(site, who, PW)
        succ[who] = {'status': rr['status'], 'checks': len(checks(site, rr['rid'])), 'user_passed': [c['user'] for c in checks(site, rr['rid'])]}
    wrong = {k: len(checks(site, attempt(site, FOUR[k])['rid'])) for k in ('R1', 'R2')}
    ok16 = all(v['status'] == 302 and v['checks'] == 1 for v in succ.values()) and set(wrong.values()) == {1}
    record('P16', f'{cell}:counts', 'PASS' if ok16 else 'FAIL', {'success': succ, 'real_wrong': wrong})

    # P17: once the dummy exists, the same writes as with the setting off, and none to options or sitemeta.
    def write_set():
        out = {'U1x20': [], 'R1x5': []}
        for _ in range(20):
            out['U1x20'] += writes(site, attempt(site, U1)['rid'])
        for _ in range(5):
            out['R1x5'] += writes(site, attempt(site, R1)['rid'])
        out['GET /'] = writes(site, req(site, 'GET', '/')['rid'])
        out['GET wp-login.php'] = writes(site, req(site, 'GET', '/wp-login.php')['rid'])
        return {k: sorted(v) for k, v in out.items()}
    # Warm-up: a site's first front-page request makes one-off rows (theme templates, transients) on any setting.
    for _ in range(2):
        req(site, 'GET', '/')
        req(site, 'GET', '/wp-login.php')
    control17 = writes(site, lostpw(site, 'riley')['rid'])
    users_tbl = wp(site, 'eval', 'global $wpdb; echo $wpdb->users;')
    if not any(w.startswith('UPDATE') and w.endswith(users_tbl) for w in control17):
        record('P17', cell, 'NOT RUN', {'reason': 'write counter positive control (lost-password reset key) logged no UPDATE of the users table on this engine', 'control': control17})
    else:
        on17 = write_set()
        setting(site, 'no')
        off17 = write_set()
        setting(site, 'yes')
        meta = [w for v in on17.values() for w in v if w.endswith('options') or w.endswith('sitemeta')]
        record('P17', cell, 'PASS' if on17 == off17 and not meta else 'FAIL', {'setting_on': on17, 'setting_off': off17, 'options_or_sitemeta_writes': meta, 'control': control17})

    # P18: non-sign-in requests check no password.
    ck = L.admin_cookies(site, 'riley')
    p18 = {'GET /': req(site, 'GET', '/'), 'GET wp-login.php': req(site, 'GET', '/wp-login.php'),
           'GET /wp-json/': req(site, 'GET', '/?rest_route=/'), 'GET wp-admin (riley)': req(site, 'GET', '/wp-admin/', cookies=ck)}
    p18 = {k: len(checks(site, v['rid'])) for k, v in p18.items()}
    record('P18', cell, 'PASS' if set(p18.values()) == {0} else 'FAIL', p18)

    # P19-P22 edge inputs, each against Keel inactive for the hooks and messages.
    def edge_case(log, pwd, raw=None):
        rr = raw_login(site, raw) if raw is not None else login(site, log, pwd)
        return {'status': rr['status'], 'error': login_error(rr['body']), 'checks': len(checks(site, rr['rid'])),
                'failed_hook': [x['username'] for x in logged(site, 'login-failed.log', rr['rid'])], 'shape': shaped(rr, log or None)}

    def edges():
        e = {}
        for pwd in ('', '0'):
            e[f'nobody / pwd={pwd!r}'] = edge_case('nobody', pwd)
            e[f'riley / pwd={pwd!r}'] = edge_case('riley', pwd)
        e['empty user / x-wrong'] = edge_case('', 'x-wrong')
        e['both empty'] = edge_case('', '')
        for n in (1000, 5000):
            e[f'nobody / {n} chars'] = edge_case('nobody', 'p' * n)
            e[f'riley / {n} chars'] = edge_case('riley', 'p' * n)
        odd = {'user non-utf8': ('log=no%FF%FEbody&pwd=x-wrong', 'log=riley%FF%FE&pwd=x-wrong'),
               'user NUL': ('log=no%00body&pwd=x-wrong', 'log=riley%00&pwd=x-wrong'),
               'pwd non-utf8': ('log=nobody&pwd=%FF%FE%C3%28', 'log=riley&pwd=%FF%FE%C3%28'),
               'pwd NUL': ('log=nobody&pwd=x%00wrong', 'log=riley&pwd=x%00wrong'),
               'pwd array': ('log=nobody&pwd%5B%5D=x', 'log=riley&pwd%5B%5D=x')}
        for k, (u, r_) in odd.items():
            e[f'{k} / unknown'] = edge_case(None, None, raw=u + '&wp-submit=Log+In')
            e[f'{k} / real'] = edge_case(None, None, raw=r_ + '&wp-submit=Log+In')
        for name in ('nobody@example.test', 'no@body', 'nobody@'):
            e[f'email-shaped {name}'] = edge_case(name, 'x-wrong')
        return e

    lines0 = len(keel_lines(site))
    on_e = edges()
    keel(site, False)
    lines1 = len(keel_lines(site))
    off_e = edges()
    keel(site, True)
    setting(site, 'yes')
    keel_msgs = keel_lines(site)[lines0:lines1]
    hook_same = {k: on_e[k]['failed_hook'] == off_e[k]['failed_hook'] for k in on_e}
    pick = lambda keys: {k: {x: on_e[k][x] for x in ('status', 'checks', 'error')} for k in keys}

    k19 = [k for k in on_e if 'pwd=' in k or k in ('empty user / x-wrong', 'both empty')]
    p19 = all(on_e[k]['checks'] == 0 for k in k19) and all(same(on_e[f'nobody / pwd={p!r}']['shape'], on_e[f'riley / pwd={p!r}']['shape']) for p in ('', '0')) \
        and all(on_e[k]['error'] == off_e[k]['error'] for k in ('empty user / x-wrong', 'both empty')) and all(hook_same[k] for k in k19)
    record('P19', f'{cell}:checks', 'PASS' if p19 else 'FAIL', dict(pick(k19), hooks_as_keel_inactive={k: hook_same[k] for k in k19}))

    p20 = {n: on_e[f'nobody / {n} chars']['checks'] == on_e[f'riley / {n} chars']['checks'] and on_e[f'nobody / {n} chars']['error'] == on_e[f'riley / {n} chars']['error']
           for n in (1000, 5000)}
    record('P20', f'{cell}:checks', 'PASS' if all(p20.values()) else 'FAIL', dict(pick([k for k in on_e if 'chars' in k]), equal=p20))

    p21 = {}
    for k in ('user non-utf8', 'user NUL', 'pwd non-utf8', 'pwd NUL'):
        u, r_ = on_e[f'{k} / unknown'], on_e[f'{k} / real']
        p21[k] = u['status'] == r_['status'] and u['error'] == r_['error'] and u['checks'] == r_['checks'] and hook_same[f'{k} / unknown']
    ua, ra, uo = on_e['pwd array / unknown'], on_e['pwd array / real'], off_e['pwd array / unknown']
    p21['pwd array'] = ua['status'] in (uo['status'], ra['status'])
    record('P21', cell, 'PASS' if all(p21.values()) and not keel_msgs else 'FAIL',
           dict(pick([k for k in on_e if ' / unknown' in k or ' / real' in k]), equal=p21, keel_php_messages=keel_msgs[:5],
                pwd_array_core={'unknown_keel_inactive': uo['status'], 'real_keel_inactive': off_e['pwd array / real']['status']}))

    k22 = [k for k in on_e if k.startswith('email-shaped')]
    p22 = all(on_e[k]['checks'] == 1 and on_e[k]['error'] == ref and hook_same[k] for k in k22)
    record('P22', cell, 'PASS' if p22 else 'FAIL', pick(k22))

    # P23: another plugin's lockout from authenticate.
    flag(site, 'lockout', True)
    lk = {}
    for k, p in FOUR.items():
        rr = attempt(site, p)
        lk[k] = (re.sub('</?p>', '', login_error(rr['body']) or ''), len(checks(site, rr['rid'])))
    flag(site, 'lockout', False)
    p23 = all(v[0] == 'Locked out for 20 minutes.' for v in lk.values()) and len({v[1] for v in lk.values()}) == 1
    record('P23', cell, 'PASS' if p23 else 'FAIL', lk)

    # P27: a deleted dummy rebuilt once under a burst; a damaged one replaced with a real hash.
    lines0 = len(keel_lines(site))
    print(tamper(site, 'delete'))
    gone = stored(site)
    burst = []
    th = [threading.Thread(target=lambda: burst.append(attempt(site, U1))) for _ in range(10)]
    [t.start() for t in th]
    [t.join() for t in th]
    after_burst = stored(site)
    print(tamper(site, 'garbage'))
    rr = attempt(site, U1)
    after_damage = checks(site, rr['rid'])
    rows = stored(site)
    fp = fresh_prefix(site)
    msgs = keel_lines(site)[lines0:]
    ok27 = not gone and all(login_error(b['body']) == ref for b in burst) and len(after_burst) == 1 \
        and login_error(rr['body']) == ref and bool(after_damage) and after_damage[-1]['prefix'] == fp and after_damage[-1]['fp'] != L_fp('garbage') \
        and len(rows) == 1 and rows[0]['prefix'] == fp and not msgs
    record('P27', cell, 'PASS' if ok27 else 'FAIL', {'rows_after_delete': gone, 'burst_uniform': all(login_error(b['body']) == ref for b in burst),
                                                  'burst_status': sorted({b['status'] for b in burst}), 'rows_after_burst': after_burst,
                                                  'checked_after_damage': after_damage, 'rows_after_damage': rows, 'keel_php_messages': msgs[:5]})

    # P29: copy (mechanical part; the record adds a human read).
    if cell == 's71':
        phase_copy(site)

    # P28: uninstall (single site). Last: it removes Keel's data.
    wp(site, 'eval', f'define("WP_UNINSTALL_PLUGIN","keel-defaults/keel.php"); include "{KEEL}/uninstall.php";')
    left = stored(site)
    krows = wp(site, 'eval', 'global $wpdb; echo implode( " ", $wpdb->get_col( "SELECT option_name FROM $wpdb->options WHERE option_name LIKE \'keel%\'" ) );')
    record('P28', cell, 'PASS' if not left and not krows.strip() else 'FAIL', {'stored_hashes_after_uninstall': left, 'keel_rows': krows.split()})
    keel(site, False)
    keel(site, True)


def L_fp(s):
    import hashlib
    return hashlib.sha256(s.encode()).hexdigest()[:8]


def phase_copy(site):
    """P29: no copy says a real account takes longer to log in; each still names lost-password response time."""
    keel(site, True)
    texts = {'readme.txt': open(f'{KEEL}/readme.txt').read(), 'docs/wordpress-default-settings.md': open(f'{KEEL}/docs/wordpress-default-settings.md').read(),
             'settings detail': wp(site, 'eval', 'echo keel_defaults_strings()["uniform_login_answers"]["detail"];')}
    for v in ('yes', 'no'):
        setting(site, v)
        texts[f'site health ({v})'] = json.loads(wp(site, 'eval', 'wp_set_current_user(1); echo wp_json_encode( keel_defaults_site_health_login_answers() );'))['description']
    setting(site, 'yes')
    ck = L.admin_cookies(site)
    texts['help tab'] = req(site, 'GET', '/wp-admin/options-general.php?page=keel', cookies=ck)['body'].split('Login Answers', 1)[-1][:20000]
    out = {}
    for k, t in texts.items():
        flat = re.sub(r'\s+', ' ', re.sub('<[^>]+>', ' ', t)).lower()
        old = [p for p in ('checks its password', 'a real account still takes longer to answer', 'a real account still takes a little longer to answer') if p in flat]
        near = [m.start() for m in re.finditer('response time', flat)]
        lost = any(re.search(r'lost[- ]password|reset', flat[max(0, i - 250):i + 250]) for i in near)
        out[k] = {'old_login_claims': old, 'response_time_mentions': len(near), 'lost_password_named_near_it': lost}
    log = texts['readme.txt'].split('== Changelog ==', 1)[-1][:1500]
    ok = all(not v['old_login_claims'] and v['lost_password_named_near_it'] for v in out.values())
    record('P29', site, 'PASS (mechanical; human read in the record)' if ok else 'FAIL', {'copy': out, 'newest_changelog': log[:600]})


def phase_timing(site):
    cell = site
    debug_on(site)
    all_off(site)
    keel(site, True)
    setting(site, 'yes')
    st = ini(site)
    opc = bool(st.get('opcache_running'))
    graded = (lambda ok: 'PASS' if ok else 'FAIL') if opc else (lambda ok: 'REPORT (opcache off)')

    # P1: the gap is closed.
    prime(site, (U1, U2))
    t = timed(login_inputs(site, FOUR))
    p1 = close(t['stats'], 'U1', 'R1') and close(t['stats'], 'U2', 'R2')
    record('P1', cell, graded(p1), dict(t, server=st, U1_vs_R1=close(t['stats'], 'U1', 'R1'), U2_vs_R2=close(t['stats'], 'U2', 'R2')))

    # P19 / P20 timing.
    t19 = timed({'U1': lambda: login(site, 'nobody', ''), 'R1': lambda: login(site, 'riley', '')}, rounds=100)
    record('P19', f'{cell}:timing', graded(close(t19['stats'], 'U1', 'R1')), t19)
    t20 = {}
    for n in (1000, 5000):
        t20[n] = timed({'U1': lambda n=n: login(site, 'nobody', 'p' * n), 'R1': lambda n=n: login(site, 'riley', 'p' * n)}, rounds=100)
    record('P20', f'{cell}:timing', graded(all(close(v['stats'], 'U1', 'R1') for v in t20.values())), t20)

    # P32: lost password, report only.
    t32 = timed({'unknown': lambda: lostpw(site, 'nobody'), 'real': lambda: lostpw(site, 'riley')})
    rr = lostpw(site, 'nobody')
    record('P32', cell, 'REPORT', dict(t32, checks_unknown=len(checks(site, rr['rid'])), p24_ms={'unknown': 13.4, 'real': 22.6}))

    # P16 timing: successful sign-in, setting on then off (batched: the setting can't change between requests). Report.
    on16 = timed({'success': lambda: login(site, 'riley', PW)}, rounds=100)
    setting(site, 'no')
    off16 = timed({'success': lambda: login(site, 'riley', PW)}, rounds=100)

    # P3 timing: setting off, the old gap is back on 7.x.
    t3 = timed(login_inputs(site, {'U1': U1, 'R1': R1}))
    setting(site, 'yes')
    record('P16', f'{cell}:timing', 'REPORT', {'setting_on': on16['stats']['success'], 'setting_off': off16['stats']['success']})
    if is_64(site):
        record('P3', f'{cell}:timing', 'REPORT', t3)
    else:
        record('P3', f'{cell}:timing', graded(t3['stats']['U1']['median'] < 0.5 * t3['stats']['R1']['median']), t3)


def phase_hashing(site):
    cell = site
    debug_on(site)
    all_off(site)
    keel(site, True)
    setting(site, 'yes')
    opc = bool(ini(site).get('opcache_running'))
    graded = (lambda ok: 'PASS' if ok else 'FAIL') if opc else (lambda ok: 'REPORT (opcache off)')

    # P11: cost 12 (6.8+ only).
    if is_64(site):
        record('P11', cell, 'NOT RUN', {'reason': 'wp_hash_password_options exists from 6.8'})
    else:
        flag(site, 'cost12', True)
        reset_pw(site)
        prime(site, (U1,))
        c = checks(site, attempt(site, U1)['rid'])
        t = timed(login_inputs(site, {'U1': U1, 'R1': R1}), rounds=100)
        flag(site, 'cost12', False)
        reset_pw(site)
        prime(site, (U1,))
        back = checks(site, attempt(site, U1)['rid'])
        ok = bool(c) and c[-1]['prefix'] == '$wp$2y$12$' and user_prefix(site) == '$wp$2y$10$' and bool(back) and back[-1]['prefix'] == '$wp$2y$10$'
        record('P11', cell, graded(ok and close(t['stats'], 'U1', 'R1')), dict(t, cost12_checked=[x['prefix'] for x in c], after_switch_off=[x['prefix'] for x in back]))

    # P12: a pluggable replacement of both functions.
    flag(site, 'pluggable', True)
    reset_pw(site)
    rp = user_prefix(site)
    prime(site, (U1,))
    c = checks(site, attempt(site, U1)['rid'])
    later = sum(generated(site, attempt(site, U1)['rid']) for _ in range(20))
    t = timed(login_inputs(site, {'U1': U1, 'R1': R1}), rounds=100)
    flag(site, 'pluggable', False)
    reset_pw(site)
    prime(site, (U1,))
    ok = rp == '$lab$' and bool(c) and c[-1]['prefix'] == '$lab$' and later == 0
    record('P12', cell, graded(ok and close(t['stats'], 'U1', 'R1')), dict(t, riley_prefix=rp, unknown_checked=[x['prefix'] for x in c], generate_calls_in_20_later_attempts=later))


def swap_core(site, tag):
    """Replace a site's core files with another tag, keeping wp-config.php and wp-content."""
    d = f'{LAB}/sites/{site}'
    git = subprocess.Popen(['git', '-C', os.environ['KEEL_LA_WP_GIT'], 'archive', tag], stdout=subprocess.PIPE)
    subprocess.run(['tar', '-x', '-C', d, '--exclude=wp-content', '--exclude=wp-config-sample.php'], stdin=git.stdout, check=True)
    git.wait()


def phase_upgrade(site):
    cell = site
    debug_on(site)
    all_off(site)
    keel(site, True)
    setting(site, 'yes')
    opc = bool(ini(site).get('opcache_running'))
    graded = (lambda ok: 'PASS' if ok else 'FAIL') if opc else (lambda ok: 'REPORT (opcache off)')
    start = wp_version(site)
    wp(site, 'user', 'create', 'legacy', 'legacy@example.test', '--role=subscriber', f'--user_pass={PW}', check=False)
    prime(site, (U1,))
    on64 = stored(site)

    def after(tag, want):
        swap_core(site, tag)
        wp(site, 'core', 'update-db', check=False)
        reset_pw(site)
        prime(site, (U1,))
        rows = stored(site)
        c = checks(site, attempt(site, U1)['rid'])
        t = timed(login_inputs(site, {'U1': U1, 'R1': R1}), rounds=100)
        ok = len(rows) == 1 and rows[0]['prefix'].startswith(want) and bool(c) and c[-1]['fp'] == rows[0]['fp']
        return ok, dict(t, wp=wp_version(site), rows=rows, unknown_checked=[(x['prefix'], x['fp']) for x in c])

    ok, ev = after('7.1.3', '$wp$2y$')
    record('P13', cell, graded(ok and close(ev['stats'], 'U1', 'R1')), dict(ev, started_on=start, rows_on_64=on64))

    # P15: an account still on its pre-6.8 hash, never signed in since. Report.
    t15 = timed(login_inputs(site, {'U1': U1, 'legacy': ('legacy', 'x-wrong')}), rounds=100)
    record('P15', cell, 'REPORT', dict(t15, legacy_prefix=user_prefix(site, 'legacy')))

    ok, ev = after('6.4.7', '$P$')
    record('P14', cell, graded(ok and close(ev['stats'], 'U1', 'R1')), ev)


def phase_multisite(site='ms'):
    s2 = 'http://ms.test/site2/'
    debug_on(site)
    all_off(site)
    keel(site, False)
    wp(site, 'plugin', 'activate', 'keel-defaults', '--network')
    network(site, 'unset')
    for url in (None, s2, 'http://mapped.test/'):
        setting(site, 'yes', url=url)
    opc = bool(ini(site).get('opcache_running'))
    graded = (lambda ok: 'PASS' if ok else 'FAIL') if opc else (lambda ok: 'REPORT (opcache off)')

    # P24: one stored dummy for the network.
    seen = {}
    for label, path, host in (('main', '/wp-login.php', None), ('site2', '/site2/wp-login.php', None), ('site3', '/wp-login.php', 'mapped.test')):
        attempt(site, U1, path=path, host=host)
        seen[label] = [x['fp'] for x in checks(site, attempt(site, U1, path=path, host=host)['rid'])]
    rows = stored(site)
    sitemeta = wp(site, 'eval', 'global $wpdb; echo $wpdb->sitemeta;')
    ok24 = len(rows) == 1 and rows[0]['table'] == sitemeta and all(v == [rows[0]['fp']] for v in seen.values())
    record('P24', 'ms', 'PASS' if ok24 else 'FAIL', {'stored': rows, 'checked_fp_per_site': seen})

    # P25: network user not a member, spammed, pending signup.
    p25 = {who: len(checks(site, login(site, who, 'x-wrong', path='/site2/wp-login.php')['rid'])) for who in ('netonly', 'spammy', 'pendingone')}
    t = timed(login_inputs(site, {'pendingone': ('pendingone', 'x-wrong'), 'R1': R1}, path='/site2/wp-login.php'), rounds=100)
    record('P25', 'ms', graded(set(p25.values()) == {1} and close(t['stats'], 'pendingone', 'R1')), dict(t, checks=p25))

    # P26: the network policy decides.
    # Site2's own choice is saved before the policy locks it: a save while locked doesn't take, by design.
    stored_s2 = lambda: wp(site, 'eval', 'echo ( get_option( KEEL_DEFAULTS_OPTION ) ?: array() )["uniform_login_answers"] ?? "(absent)";', url=s2)
    resolved = lambda url=None: wp(site, 'eval', 'echo keel_defaults_get( "uniform_login_answers" );', url=url)
    setting(site, 'no', url=s2)
    setting(site, 'yes')
    print(network(site, 'yes'))
    ev = {'site2_own_value_under_policy': stored_s2(), 'site2_resolved_under_policy': resolved(s2)}
    ev['policy_on_site2_off'] = len(checks(site, attempt(site, U1, path='/site2/wp-login.php')['rid']))
    network(site, 'unset')
    ev['site2_own_value_no_policy'] = stored_s2()
    ev['site2_resolved_no_policy'] = resolved(s2)
    ev['main_resolved_no_policy'] = resolved()
    ev['no_policy_site2_off'] = len(checks(site, attempt(site, U1, path='/site2/wp-login.php')['rid']))
    ev['no_policy_main_on'] = len(checks(site, attempt(site, U1)['rid']))
    ok26 = ev['site2_own_value_under_policy'] != 'yes' and ev['site2_resolved_under_policy'] == 'yes' and ev['policy_on_site2_off'] == 1 \
        and ev['site2_resolved_no_policy'] == 'no' and ev['main_resolved_no_policy'] == 'yes' and ev['no_policy_site2_off'] == 0 and ev['no_policy_main_on'] == 1
    record('P26', 'ms', 'PASS' if ok26 else 'FAIL', ev)
    setting(site, 'yes', url=s2)

    # P28 network: uninstall leaves no stored hash and no Keel rows anywhere.
    wp(site, 'eval', f'define("WP_UNINSTALL_PLUGIN","keel-defaults/keel.php"); include "{KEEL}/uninstall.php";')
    left = stored(site)
    krows = wp(site, 'eval', 'global $wpdb; $o = array(); foreach ( get_sites( array( "number" => 0 ) ) as $s ) { $t = $wpdb->get_blog_prefix( $s->blog_id ) . "options"; '
                             'foreach ( $wpdb->get_col( "SELECT option_name FROM $t WHERE option_name LIKE \'keel%\'" ) as $n ) { $o[] = "$t:$n"; } } '
                             'foreach ( $wpdb->get_col( "SELECT meta_key FROM $wpdb->sitemeta WHERE meta_key LIKE \'keel%\'" ) as $n ) { $o[] = "sitemeta:$n"; } echo implode( " ", $o );')
    record('P28', 'ms', 'PASS' if not left and not krows.strip() else 'FAIL', {'stored_hashes_after_uninstall': left, 'keel_rows': krows.split()})
    wp(site, 'plugin', 'deactivate', 'keel-defaults', '--network', check=False)
    wp(site, 'plugin', 'activate', 'keel-defaults', '--network')


def phase_scope(site):
    cell = site
    debug_on(site)
    all_off(site)
    keel(site, True)
    setting(site, 'yes')

    # P30: XML-RPC wp.getUsersBlogs. Remote publishing on for the probe, as in #378 P23.
    wp(site, 'eval-file', f'{LAB}/set-setting.php', 'xmlrpc_allow_remote_publishing', 'yes')

    def rpc(who):
        x = f'<?xml version="1.0"?><methodCall><methodName>wp.getUsersBlogs</methodName><params><param><value>{who}</value></param><param><value>x-wrong</value></param></params></methodCall>'
        return req(site, 'POST', '/xmlrpc.php', x, headers={'Content-Type': 'text/xml'})

    def rpc_answer(r):
        m = re.search(r'<string>(.*?)</string>', r['body'])
        return (r['status'], m.group(1) if m else r['body'][:80])
    ans_on = {w: rpc_answer(rpc(w)) for w in ('nobody', 'riley')}
    cnt_on = {w: len(checks(site, rpc(w)['rid'])) for w in ('nobody', 'riley')}
    rpc('nobody')
    t_on = timed({'nobody': lambda: rpc('nobody'), 'riley': lambda: rpc('riley')})
    setting(site, 'no')
    cnt_off = {w: len(checks(site, rpc(w)['rid'])) for w in ('nobody', 'riley')}
    t_off = timed({'nobody': lambda: rpc('nobody'), 'riley': lambda: rpc('riley')})
    keel(site, False)
    ans_inactive = {w: rpc_answer(rpc(w)) for w in ('nobody', 'riley')}
    keel(site, True)
    setting(site, 'yes')
    wp(site, 'eval-file', f'{LAB}/set-setting.php', 'xmlrpc_allow_remote_publishing', 'no')
    record('P30', cell, ('PASS' if ans_on == ans_inactive else 'FAIL') + ' (answers); timing and checks: REPORT, Dan decides',
           {'answers_on': ans_on, 'answers_keel_inactive': ans_inactive, 'checks_on': cnt_on, 'checks_off': cnt_off,
            'timing_on': t_on, 'timing_off': t_off, 'nobody_close_to_riley_on': close(t_on['stats'], 'nobody', 'riley')})

    # P31: a wp_signon() form.
    def codes():
        return {k: signon(site, *p)['body'].split(':')[:2] for k, p in FOUR.items()}
    codes_on = codes()
    cnt = {k: len(checks(site, signon(site, *p)['rid'])) for k, p in FOUR.items()}
    t = timed({k: (lambda p=p: signon(site, *p)) for k, p in FOUR.items()})
    keel(site, False)
    codes_off = codes()
    keel(site, True)
    setting(site, 'yes')
    woo = None
    if os.path.isdir(f'{LAB}/sites/{site}/wp-content/plugins/woocommerce'):
        woo = woo_checks(site)
    record('P31', cell, ('PASS' if codes_on == codes_off else 'FAIL') + ' (error codes); timing and checks: REPORT, Dan decides',
           {'codes_on': codes_on, 'codes_keel_inactive': codes_off, 'checks_on': cnt, 'timing_on': t,
            'U1_close_to_R1': close(t['stats'], 'U1', 'R1'), 'U2_close_to_R2': close(t['stats'], 'U2', 'R2'), 'woocommerce': woo})


def woo_checks(site):
    """WooCommerce My Account: password checks per attempt, setting on (report)."""
    wp(site, 'plugin', 'activate', 'woocommerce')
    page_id = wp(site, 'option', 'get', 'woocommerce_myaccount_page_id')
    out = {}
    for k, (log, pwd) in FOUR.items():
        page = req(site, 'GET', '/?page_id=' + page_id)
        nonce = re.search(r'name="woocommerce-login-nonce" value="([^"]+)"', page['body'])
        r = req(site, 'POST', '/?page_id=' + page_id, {'username': log, 'password': pwd, 'woocommerce-login-nonce': nonce.group(1) if nonce else '',
                                                        '_wp_http_referer': '/', 'login': 'Log in'}, cookies=page['jar'])
        out[k] = {'checks': len(checks(site, r['rid'])), 'secs': round(r['secs'] * 1000, 1)}
    wp(site, 'plugin', 'deactivate', 'woocommerce')
    return out


ELLA = 'ella@example.test'


def phase_email(site):
    """I2 (implementer probe, review SF3): a login that is itself an email address."""
    cell = site
    debug_on(site)
    all_off(site)
    keel(site, True)
    setting(site, 'yes')
    wp(site, 'user', 'create', ELLA, ELLA, '--role=author', f'--user_pass={PW}', check=False)
    login_is_email = wp(site, 'eval', f'$u = get_user_by( "login", "{ELLA}" ); echo $u && $u->user_email === $u->user_login ? "yes" : "no";')
    opc = bool(ini(site).get('opcache_running'))
    graded = (lambda ok: 'PASS' if ok else 'FAIL') if opc else (lambda ok: 'REPORT (opcache off)')
    ev = {'fixture_login_equals_email': login_is_email}
    ev['checks_ella_wrong'] = [len(checks(site, login(site, ELLA, 'x-wrong')['rid'])) for _ in range(3)]
    ev['checks_unknown_email'] = [len(checks(site, attempt(site, U2)['rid'])) for _ in range(3)]
    ev['signon_wrong'] = signon(site, ELLA, 'x-wrong')['body'].split(':')[:2]
    ev['signon_right'] = signon(site, ELLA, PW)['body'][:2]
    good = login(site, ELLA, PW)
    ev['wp_login_right'] = {'status': good['status'], 'logged_in': any(n.startswith('wordpress_logged_in') for n in good['cookie_names'])}
    prime(site, (U2,))
    t = timed(login_inputs(site, {'U2': U2, 'ella': (ELLA, 'x-wrong')}), rounds=100)
    ev['timing'] = t
    ev['U2_close_to_ella'] = close(t['stats'], 'U2', 'ella')
    ok = login_is_email == 'yes' and ev['checks_ella_wrong'] == [1, 1, 1] and ev['checks_unknown_email'] == [1, 1, 1] \
        and ev['signon_wrong'] == ['ERR', 'incorrect_password'] and ev['signon_right'] == 'OK' \
        and ev['wp_login_right'] == {'status': 302, 'logged_in': True} and ev['U2_close_to_ella']
    record('I2', cell, graded(ok), ev)


def phase_php(site):
    """P34: every Keel line in every lab site's debug log."""
    out = {}
    for s in sorted(os.listdir(f'{LAB}/state')):
        if os.path.isdir(f'{LAB}/state/{s}'):
            out[s] = keel_lines(s)
    php = subprocess.run(['php', '-r', 'echo PHP_VERSION;'], capture_output=True, text=True).stdout
    record('P34', site, 'PASS' if not any(out.values()) else 'FAIL', {'php': php, 'keel_lines': {k: v[:10] for k, v in out.items()},
                                                                     'php_7_4': 'NOT RUN unless a 7.4 lab is recorded'})


if __name__ == '__main__':
    phase = sys.argv[1]
    arg = sys.argv[2] if len(sys.argv) > 2 else 'ms'
    try:
        {'checks': phase_checks, 'timing': phase_timing, 'hashing': phase_hashing, 'upgrade': phase_upgrade,
         'multisite': phase_multisite, 'scope': phase_scope, 'php': phase_php, 'copy': phase_copy, 'email': phase_email}[phase](arg)
    finally:
        json.dump(L.R, open(f'{LAB}/results/383-{phase}-{arg}.json', 'w'), indent=1)
    failed = sorted(f'{pid} [{cell}]' for pid, cells in L.R.items() for cell, v in cells.items() if v['result'].startswith('FAIL'))
    if failed:
        print('FAILED: ' + ', '.join(failed), file=sys.stderr)
        sys.exit(1)
