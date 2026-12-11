// Responsive audit of every page (public, customer portal, admin, super-admin) at phone / tablet / laptop widths.
//   node manual/responsive-audit.js            -> prints failures, writes test-results/responsive-audit.json
//   node manual/responsive-audit.js --shots    -> also screenshots failing pages
// LOCAL TEST SERVER ONLY.
const fs = require('fs');
const path = require('path');
const { chromium } = require('@playwright/test');

const BASE = process.env.E2E_BASE_URL || 'http://localhost:8080';
if (!['localhost', '127.0.0.1'].includes(new URL(BASE).hostname)) throw new Error('local test server only');
const { PW, VIEWPORTS, GROUPS, login, MEASURE } = require('../responsive-lib');
const SHOTS = process.argv.includes('--shots');
const ALL_SHOTS = process.argv.includes('--all-shots'); // phone-width screenshot of every page
const outDir = path.join(__dirname, '..', 'test-results');

(async () => {
  const br = await chromium.launch();
  const results = [];
  const groups = GROUPS;
  for (const vp of VIEWPORTS) {
    for (const [group, loginKind, urls] of groups) {
      const ctx = await br.newContext({ baseURL: BASE, viewport: { width: vp.width, height: vp.height }, isMobile: vp.mobile, hasTouch: vp.mobile });
      const page = await ctx.newPage();
      if (loginKind) await login(page, loginKind);
      for (const url of urls) {
        let status = 0;
        try {
          const resp = await page.goto(url, { waitUntil: 'load', timeout: 30000 });
          status = resp ? resp.status() : 0;
          await page.waitForTimeout(500);
          const m = await page.evaluate(MEASURE);
          const entry = { vp: vp.name, group, url, status, ...m };
          entry.bad = m.over > 1 || m.cut > 0 || !m.hasViewport || m.errorPage || status >= 500;
          if (ALL_SHOTS && vp.name === 'phone-360') {
            fs.mkdirSync(path.join(outDir, 'responsive', 'all'), { recursive: true });
            await page.screenshot({ path: path.join(outDir, 'responsive', 'all', `${group}__${url.replace(/[^a-z0-9]+/gi, '_')}.png`), fullPage: false });
          }
          if (entry.bad && SHOTS) {
            const f = `resp-${vp.name}-${url.replace(/[^a-z0-9]+/gi, '_')}.png`;
            fs.mkdirSync(path.join(outDir, 'responsive'), { recursive: true });
            await page.screenshot({ path: path.join(outDir, 'responsive', f), fullPage: false });
            entry.shot = f;
          }
          results.push(entry);
        } catch (e) {
          results.push({ vp: vp.name, group, url, status, bad: true, error: String(e.message).slice(0, 120) });
        }
      }
      await ctx.close();
    }
  }
  await br.close();
  fs.mkdirSync(outDir, { recursive: true });
  fs.writeFileSync(path.join(outDir, 'responsive-audit.json'), JSON.stringify(results, null, 1));
  const bad = results.filter((r) => r.bad);
  console.log(`checked ${results.length} page loads, ${bad.length} with problems`);
  for (const b of bad) {
    console.log(`[${b.vp}] ${b.group} ${b.url} status=${b.status} over=${b.over} cutoff=${b.cut} viewportMeta=${b.hasViewport} ${b.errorPage ? 'ERRORPAGE ' : ''}${b.error || ''}`);
    for (const l of b.leaks || []) console.log(`     leak: ${l.sel} right=${l.right} width=${l.w}`);
  }
})();
