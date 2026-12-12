// Viewport screenshots walking down a page (sticky/stacked layouts render correctly, unlike full-page shots).
// usage: node tools/walk.mjs <url> <out-prefix> <width>x<height> [stepFraction]
import puppeteer from 'puppeteer-core';
const [url, out, size = '390x844', stepF = '0.8'] = process.argv.slice(2);
const [w, h] = size.split('x').map(Number);
const b = await puppeteer.launch({ executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', headless: 'new', args: ['--hide-scrollbars'] });
const p = await b.newPage();
const errors = [];
p.on('pageerror', (e) => errors.push(e.message));
await p.setViewport({ width: w, height: h, isMobile: w < 900, hasTouch: w < 900, deviceScaleFactor: 1 });
await p.goto(url, { waitUntil: 'networkidle2', timeout: 90000 });
const H = await p.evaluate(() => {
	document.documentElement.style.scrollBehavior = 'auto';
	return document.documentElement.scrollHeight;
});
let i = 0;
for (let y = 0; y < H - h + h * +stepF; y += Math.round(h * +stepF)) {
	await p.evaluate((v) => scrollTo(0, v), Math.min(y, H - h));
	await new Promise((r) => setTimeout(r, 650));
	await p.screenshot({ path: `${out}-${String(i++).padStart(2, '0')}.png` });
}
const ov = await p.evaluate(() => document.documentElement.scrollWidth > innerWidth);
console.log(JSON.stringify({ size, shots: i, H, overflowX: ov, errors }));
await b.close();
