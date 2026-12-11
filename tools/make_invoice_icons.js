// One-off: renders the phone/mail icons used in the invoice PDF support block. Then run: php tools/normalize_png.php
const path = require('path');
const { chromium } = require(path.join(__dirname, '..', 'tests', 'e2e', 'node_modules', '@playwright', 'test'));
const ICONS = {
  phone: '<path fill="#0f1f3d" d="M6.6 10.8a15 15 0 0 0 6.6 6.6l2.2-2.2a1 1 0 0 1 1-.25 11.4 11.4 0 0 0 3.6.57 1 1 0 0 1 1 1V20a1 1 0 0 1-1 1A17 17 0 0 1 3 4a1 1 0 0 1 1-1h3.5a1 1 0 0 1 1 1c0 1.25.2 2.45.57 3.57a1 1 0 0 1-.25 1z"/>',
  mail: '<path fill="#0f1f3d" d="M3 5h18a1 1 0 0 1 1 1v.4l-10 6.6L2 6.4V6a1 1 0 0 1 1-1zm19 3.4V18a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1V8.4l10 6.6z"/>',
};
(async () => {
  const br = await chromium.launch();
  const page = await br.newPage({ deviceScaleFactor: 4, viewport: { width: 100, height: 100 } });
  for (const [k, svg] of Object.entries(ICONS)) {
    await page.setContent(`<body style="margin:0;background:#fff"><svg id=i viewBox="0 0 24 24" width="24" height="24" style="display:block">${svg}</svg>`);
    await page.locator('#i').screenshot({ path: path.join(__dirname, '..', 'image', 'invoice-icons', `${k}.png`) });
  }
  await br.close();
})();
