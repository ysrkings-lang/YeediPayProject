// One-off generator: renders the fixed Telugu lines used by the invoice PDF to PNG with a real browser (correct Telugu shaping).
// PdfDocument has no Telugu font/shaping, so the PDF embeds these images. Run: node tools/make_invoice_telugu.js  (needs tests/e2e/node_modules), then php tools/normalize_png.php
const path = require('path');
const { chromium } = require(path.join(__dirname, '..', 'tests', 'e2e', 'node_modules', '@playwright', 'test'));
const LINES = {
  head: 'ముఖ్య గమనిక',
  w1: 'మీ పేమెంట్ పూర్తయ్యింది. ఈ పేమెంట్‌కు మీకు బిల్/రసీదు అందుతుంది.',
  w2: 'మా కంపెనీ పేరుతో ఎవరికీ డబ్బు పంపవద్దు.',
  w3: 'లోన్, పెట్టుబడి లేదా షేర్ మార్కెట్ మోసాలను ప్రోత్సహించవద్దు.',
  w4: 'ఈ పేమెంట్ మీరు చేయకపోతే లేదా సందేహం ఉంటే మా హెల్ప్‌లైన్‌ను సంప్రదించండి.',
  thanks: 'మీ పేమెంట్‌కు ధన్యవాదాలు.',
};
const BG = { head: '#fff7ed', w1: '#fff7ed', w2: '#fff7ed', w3: '#fff7ed', w4: '#fff7ed', thanks: '#ffffff' };
(async () => {
  const br = await chromium.launch();
  const page = await br.newPage({ deviceScaleFactor: 3, viewport: { width: 1400, height: 200 } });
  for (const [k, text] of Object.entries(LINES)) {
    await page.setContent(`<body style="margin:0;background:${BG[k]}"><span id=t style="display:inline-block;padding:2px 3px;font:${k === 'head' ? 700 : 400} 18px 'Noto Sans Telugu','Nirmala UI','Gautami',sans-serif;color:${k === 'head' ? '#9a3412' : '#7c2d12'};white-space:nowrap;line-height:1.5">${text}</span>`);
    await page.locator('#t').screenshot({ path: path.join(__dirname, '..', 'image', 'invoice-te', `${k}.png`) });
  }
  await br.close();
})();
