// Cross-tenant leak check over HTTP (#284). TEST INSTANCE ONLY.
// 1. php symfony tenant:leak-test --setup --password="$MT_PW"   (writes the fixtures JSON)
// 2. php symfony tenant:leak-test --check                        (in-process checks)
// 3. MT_BASE=http://<vm> MT_PW=... MT_FIXTURES=/tmp/tenant-leak-fixtures.json \
//    MT_ADMIN=admin@example MT_ADMIN_PW=... node tenant-leak-check.js
// 4. php symfony tenant:leak-test --teardown
// For each tenant user: the other tenant's record page and file must not answer 200,
// and its token must not appear in search, autocomplete or the home page after an
// administrator has warmed the shared caches. Own record must answer 200 (control).
// Exit code 1 on any FAIL. Masters must be routed through AtoM by nginx, or the
// file line fails: that is a real leak on that server.
const fs = require('fs');
const { chromium } = require('playwright');
const BASE = process.env.MT_BASE || 'http://192.168.122.170';
const f = JSON.parse(fs.readFileSync(process.env.MT_FIXTURES || '/tmp/tenant-leak-fixtures.json', 'utf8'));
let fails = 0;
const ok = (c, what) => { console.log((c ? 'PASS ' : 'FAIL ') + what); if (!c) fails++; };

async function login(b, email, pw) {
  const p = await (await b.newContext()).newPage();
  await p.goto(BASE + '/index.php/user/login', { waitUntil: 'domcontentloaded' });
  await p.locator('input[type=email], input[name=email]').last().fill(email);
  await p.locator('input[type=password]').last().fill(pw);
  await Promise.all([p.waitForLoadState('domcontentloaded'), p.locator('input[type=password]').last().press('Enter')]);
  ok(await p.locator('a[href*="/user/logout"]').count() > 0, `login ${email}`);
  return p;
}
const body = async (p, path) => { const r = await p.goto(BASE + path, { waitUntil: 'domcontentloaded' }); return [r.status(), await r.text()]; };

(async () => {
  const b = await chromium.launch();
  if (process.env.MT_ADMIN) {
    // Warm the shared caches as an administrator, who sees both tenants.
    const a = await login(b, process.env.MT_ADMIN, process.env.MT_ADMIN_PW);
    for (const t of Object.values(f.tenants)) { await body(a, t.record); await body(a, t.record); }
    await body(a, '/index.php/');
  }
  for (const [x, me] of Object.entries(f.tenants)) {
    const y = x === 'a' ? 'b' : 'a';
    const other = f.tenants[y];
    const p = await login(b, me.email, process.env.MT_PW);
    let [s] = await body(p, me.record);
    ok(s === 200, `user ${x}: own record answers 200 (control)`);
    [s] = await body(p, other.record);
    ok(s !== 200, `user ${x}: tenant ${y} record refused (${s})`);
    [s] = await body(p, other.record + '/edit');
    ok(s !== 200, `user ${x}: tenant ${y} edit page refused (${s})`);
    if (other.file) {
      [s] = await body(p, other.file);
      ok(s !== 200, `user ${x}: tenant ${y} file refused (${s})`);
    }
    for (const path of [
      '/index.php/informationobject/browse?topLod=0&query=' + other.token,
      '/index.php/glam/browse?query=' + other.token,
      '/index.php/search/autocomplete?query=' + other.token,
      '/index.php/',
    ]) {
      const [st, t] = await body(p, path);
      ok(!t.includes(other.token), `user ${x}: no tenant ${y} token in ${path} (${st})`);
    }
    const [, own] = await body(p, '/index.php/informationobject/browse?topLod=0&query=' + me.token);
    console.log((own.includes(me.token) ? 'INFO ' : 'INFO not found: ') + `user ${x}: own token in search (needs the index to be current)`);
  }
  await b.close();
  console.log(fails ? `${fails} FAILED` : 'all HTTP checks passed');
  process.exit(fails ? 1 : 0);
})().catch(err => { console.log('FATAL', err.message); process.exit(1); });
