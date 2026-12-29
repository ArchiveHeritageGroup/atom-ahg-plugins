#!/usr/bin/env python3
"""Route sweep for #252: request every route the installation registers and look for closed records in the answer.

run.py checks a chosen list of routes in depth. This script checks breadth: every route pattern found in the
plugin configurations and the stock routing.yml, with its parameters filled from a fixture record, signed out
and as a researcher. Any answer that carries a closed record's title, file bytes, file name or extracted text is
reported, whichever case it belongs to, so listings and feeds are caught too.

Usage: sweep.py BASE_URL ATOM_ROOT fixtures.json users.json --role anon|researcher [--workers 4] [--out res.json]
Pass 1 fills every route from the 'control' and 'draft' records. Routes whose control answer shows the control
record are record-serving; pass 2 repeats those for every other closed case. Run on a throwaway system only:
GET requests on badly written routes can write, so routes whose path names a write are skipped (listed in the
output) and the caller should compare the database before and after.
"""
import concurrent.futures as cf, glob, json, re, sys, threading, time, urllib.parse
import requests

BASE, ROOT = sys.argv[1].rstrip('/'), sys.argv[2]
FX, USERS = json.load(open(sys.argv[3])), json.load(open(sys.argv[4]))
arg = lambda k, d=None: sys.argv[sys.argv.index(k) + 1] if k in sys.argv else d
ROLE, WORKERS, OUT = arg('--role', 'anon'), int(arg('--workers', '4')), arg('--out')
CASES = FX['cases']
USAGE = {140: 'master', 141: 'reference', 142: 'thumbnail'}
FULL = ('draft', 'emb-full', 'class', 'donor', 'icip', 'odrl')  # the record itself is hidden
WRITE = re.compile(r'delete|remove|purge|destroy|revoke|logout|reset|clear|approve|reject|import|execute|install|'
                   r'send|mint|toggle|enable|disable|/run|process|sync|rebuild|reindex|regenerat|merge|rollback|'
                   r'restore|cancel|withdraw|activate|generate|unlock|lock|cron|webhook|callback|seed|migrat|update|save|'
                   r'store|replace|move|upload|/ai/|/ai-|chatbot|translat|/ask', re.I)


def patterns():
    out = set()
    files = glob.glob(ROOT + '/plugins/*/config/*.php') + glob.glob(ROOT + '/plugins/*/config/routing.yml') + \
        glob.glob(ROOT + '/plugins/*/lib/*Route*.php') + [ROOT + '/apps/qubit/config/routing.yml']
    for f in files:
        try:
            s = open(f, errors='ignore').read()
        except OSError:
            continue
        for m in re.finditer(r"""['"](/[A-Za-z0-9_/:.;{}\\\-*+?()\[\]|^$]*)['"]""", s):
            out.add(m.group(1))
        for m in re.finditer(r'^\s*url:\s*[\'"]?([^\s\'"]+)', s, re.M):
            out.add(m.group(1))
    keep = set()
    for u in out:
        if u.startswith('//') or re.search(r'\.(js|css|png|jpg|svg|gif|ico|woff2?|map|php)$', u) or len(u) < 2:
            continue
        if '\\' in u or '(' in u or '[' in u:  # a regular expression, not a route pattern
            u = re.sub(r'\(\?P<(\w+)>[^)]*\)', r':\1', u)
            if '\\' in u or '(' in u or '[' in u:
                continue
        keep.add(u)
    return sorted(keep)


def fill(u, c):
    """Fill a route pattern from case c; None when a parameter cannot be guessed."""
    def val(name):
        n = name.lower()
        if 'slug' in n or n in ('*', 'path'):
            return c['slug']
        if n.startswith('do') or 'digital' in n or n in ('file', 'fileid', 'mediaid', 'media_id'):
            return str(c['do']['140']['id'])
        if re.search(r'token|hash|key|secret|code|uuid|email|password|signature', n):
            return None
        if n in ('format', 'sf_format', 'type'):
            return 'xml'
        return str(c['id'])
    bad = []
    def sub(m):
        name = m.group(1) or m.group(2) or '*'
        v = val(name)
        if v is None:
            bad.append(name)
            return ''
        return urllib.parse.quote(v)
    p = re.sub(r'\{(\w+)(?::[^}]*)?\}|:(\w+)|\*', sub, u)
    return None if bad else p


def query(c):
    t = c['token']
    return urllib.parse.urlencode({'slug': c['slug'], 'id': c['id'], 'objectId': c['id'], 'object_id': c['id'],
                                   'informationObjectId': c['id'], 'resource': c['slug'], 'q': 't' + t,
                                   'query': 't' + t, 'term': 't' + t, 'limit': 100})


def leaks(body):
    """Every closed case this answer gives away, across all cases."""
    found = []
    for name, c in CASES.items():
        if name == 'control' or c.get('observe'):
            continue
        t, hidden = c['token'].encode(), [int(u) for u in c['closed']]
        hide = name.split('-child')[0] in FULL
        f = [f'BYTES {USAGE[u]}' for u in hidden if b'RFX-%s-%d-RFX' % (t, u) in body]
        if 140 in hidden and (hide or 141 in hidden) and b'extracted x' + t in body:
            f.append('TEXT')
        if hide:
            f += [f'NAME {USAGE[u]}' for u in hidden if c['do'][str(u)]['name'].encode() in body]
            if b'Restricted fixture %s t%s' % (name.encode(), t) in body:
                f.append('RECORD')
        found += [f'{name}:{x}' for x in f]
    return found


_local = threading.local()


def session():
    if getattr(_local, 's', None):
        return _local.s
    s = requests.Session()
    s.headers['User-Agent'] = 'ahg-restricted-sweep'
    if ROLE != 'anon':
        email, pw = USERS[ROLE]
        page = s.get(BASE + '/index.php/user/login', timeout=60).text
        tok = re.search(r'name="_csrf_token"[^>]*value="([^"]+)"', page) or \
            re.search(r'value="([^"]+)"[^>]*name="_csrf_token"', page)
        s.post(BASE + '/index.php/user/login', allow_redirects=False, timeout=60,
               data={'email': email, 'password': pw, **({'_csrf_token': tok[1]} if tok else {})})
        if s.cookies.get('atom_authenticated') != '1':
            raise SystemExit('login failed: ' + ROLE)
    _local.s = s
    return s


def get(job):
    pat, case, path = job
    try:
        r = session().get(BASE + path, allow_redirects=False, timeout=90)
        body = r.content if r.status_code < 300 else b''
        ctl = CASES['control']
        shows_control = case == 'control' and b'Restricted fixture control t%s' % ctl['token'].encode() in body
        return dict(pattern=pat, case=case, path=path, status=r.status_code, leaks=leaks(body), record=shows_control)
    except requests.RequestException as e:
        return dict(pattern=pat, case=case, path=path, status=type(e).__name__, leaks=[], record=False)


def run(jobs, label):
    out, n, t0 = [], len(jobs), time.time()
    with cf.ThreadPoolExecutor(WORKERS) as ex:
        for i, x in enumerate(ex.map(get, jobs), 1):
            out.append(x)
            if i % 200 == 0 or i == n:
                print(f'{label} {i}/{n} {int(time.time() - t0)}s', file=sys.stderr, flush=True)
    return out


pats = patterns()
skipped = [p for p in pats if WRITE.search(p)]
pats = [p for p in pats if not WRITE.search(p)]
jobs, unfilled = [], []
for p in pats:
    has_param = re.search(r'\{\w+|:\w+|\*', p)
    for case in ('control', 'draft'):
        path = fill(p, CASES[case])
        if path is None:
            unfilled.append(p)
            break
        jobs.append((p, case, path))
        if not has_param:
            jobs.append((p, case, path + ('&' if '?' in path else '?') + query(CASES[case])))
res = run(jobs, f'pass1 {ROLE}')
serving = sorted({x['pattern'] for x in res if x['record']})
jobs2 = []
for p in serving:
    for case in CASES:
        if case in ('control', 'draft', 'x') or CASES[case].get('observe'):
            continue
        path = fill(p, CASES[case])
        if path:
            jobs2.append((p, case, path))
            if not re.search(r'\{\w+|:\w+|\*', p):
                jobs2.append((p, case, path + ('&' if '?' in path else '?') + query(CASES[case])))
res += run(jobs2, f'pass2 {ROLE}')

bad = [x for x in res if x['leaks']]
errs = [x for x in res if not isinstance(x['status'], int) or x['status'] >= 500]
for x in bad:
    print('LEAK', ROLE, x['status'], x['path'], ','.join(x['leaks']), sep=' | ')
for x in errs:
    print('ERROR', ROLE, x['status'], x['path'], sep=' | ')
print(f'patterns {len(pats) + len(skipped)}, skipped as writes {len(skipped)}, unfilled {len(set(unfilled))}, '
      f'record-serving {len(serving)}, requests {len(res)}, leaks {len(bad)}, errors {len(errs)}')
if OUT:
    json.dump(dict(results=res, skipped=skipped, unfilled=sorted(set(unfilled)), serving=serving), open(OUT, 'w'), indent=1)
sys.exit(1 if bad else 0)
