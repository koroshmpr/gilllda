// Screenshots of the 3D landing story at several scroll positions.
// usage: node tools/story-shot.mjs <url> <out-prefix> [mobile|desktop] [p1,p2,…]
import puppeteer from 'puppeteer-core';
const [url, out, mode = 'desktop', ps = '0,0.12,0.25,0.35,0.45,0.55,0.65,0.75,0.85,0.97'] = process.argv.slice(2);
const browser = await puppeteer.launch({ executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', headless: 'new', args: ['--hide-scrollbars'] });
const page = await browser.newPage();
const mobile = mode === 'mobile';
await page.setViewport(mobile ? { width: 390, height: 844, deviceScaleFactor: 1, isMobile: true, hasTouch: true } : { width: 1440, height: 900, deviceScaleFactor: 1 });
const errors = [];
page.on('pageerror', e => errors.push('pageerror: ' + e.message));
page.on('console', m => { if (m.type() === 'error') errors.push('console: ' + m.text()); });
await page.goto(url, { waitUntil: 'networkidle2', timeout: 90000 });
await page.evaluate(() => { document.documentElement.style.scrollBehavior = 'auto'; });
const info = await page.evaluate(() => { const r = document.querySelector('[data-3d]'); return { top: r.offsetTop, h: r.offsetHeight, vh: innerHeight, live: r.classList.contains('is-live'), w: document.documentElement.scrollWidth }; });
let i = 0;
for (const p of ps.split(',').map(Number)) {
  await page.evaluate((y) => window.scrollTo(0, y), Math.round(info.top + p * (info.h - info.vh)));
  await new Promise(r => setTimeout(r, 900));
  await page.screenshot({ path: `${out}-${String(i++).padStart(2, '0')}.png` });
}
console.log(JSON.stringify({ ...info, errors: errors.slice(0, 8) }));
await browser.close();
