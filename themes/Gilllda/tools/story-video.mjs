// Instagram-story video (1080×1920, 30fps) of a 3D product landing, rendered frame by frame:
// every frame sets the scroll position and the clock of every CSS animation/transition, so the
// result is perfectly smooth regardless of how slow the capture is.
// usage: node tools/story-video.mjs <landing-url> <out.mp4> [price] [regularPrice]
// Needs ffmpeg on PATH and puppeteer-core in tools/ (npm i --no-save puppeteer-core@23.11.1).
import puppeteer from 'puppeteer-core';
import { spawn } from 'child_process';

const [url, out, price = '', regular = ''] = process.argv.slice(2);
const FPS = 30;

// Instagram story safe zones: profile bar on top, reply bar at the bottom (in CSS px of a 540×960 view)
const SAFE_CSS = `
.lp-top,.lp-bar,.lp-preview-bar,#wpadminbar{display:none!important}
.lp3{--lp3-top:150px}
.lp3.is-live .lp3__rail{top:118px!important}
.lp3.is-live .lp3__label{top:140px!important}
.lp3.is-live .lp3__intro{padding-bottom:178px!important;padding-top:150px!important}
.lp3.is-live .lp3__hint{display:none!important}
.lp3.is-live .lp3__call{bottom:170px!important}
.lp3.is-live .lp3__inside,.lp3.is-live .lp3__colors,.lp3.is-live .lp3__end{padding-bottom:170px!important}
.lp-section{padding-top:150px!important}
`;

const fa = (n) => String(n).replace(/\d/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[d]);
const money = (n) => fa(Number(n).toLocaleString('en-US'));

const b = await puppeteer.launch({ executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', headless: 'new', args: ['--hide-scrollbars'] });
const p = await b.newPage();
await p.setViewport({ width: 540, height: 960, deviceScaleFactor: 2, isMobile: true, hasTouch: true });
await p.evaluateOnNewDocument((css) => {
	new MutationObserver((m, o) => {
		if (document.head) {
			const s = document.createElement('style');
			s.textContent = css;
			document.head.appendChild(s);
			o.disconnect();
		}
	}).observe(document, { childList: true, subtree: true });
}, SAFE_CSS);
// THEME_CSS=1: serve the local theme's landing CSS instead of the live one (preview unreleased style fixes)
if (process.env.THEME_CSS) {
	const { readFileSync } = await import('fs');
	const dir = new URL('../theme/css/', import.meta.url);
	await p.setRequestInterception(true);
	p.on('request', (r) => {
		const m = r.url().match(/\/css\/(landing(?:-3d)?\.css)/);
		m ? r.respond({ status: 200, contentType: 'text/css', body: readFileSync(new URL(m[1], dir)) }) : r.continue();
	});
}
await p.goto(url, { waitUntil: 'networkidle2', timeout: 90000 });
await p.evaluate(
	(price, regular, priceTxt, regTxt, off) => {
		document.documentElement.style.scrollBehavior = 'auto';
		if (price) {
			document.querySelectorAll('.lp-price').forEach((el) => {
				el.innerHTML = (regular > price ? `<del>${regTxt}</del>` : '') + `<strong data-price>${priceTxt} <small>تومان</small></strong>` + (off ? `<span class="lp-off">${off}٪</span>` : '');
			});
		}
		window.__seen = new WeakMap();
		window.__sync = (T) => {
			for (const a of document.getAnimations()) {
				if (!window.__seen.has(a)) window.__seen.set(a, T);
				a.pause();
				a.currentTime = (T - window.__seen.get(a)) * 1000;
			}
		};
		window.__step = (y, T) =>
			new Promise((res) => {
				window.scrollTo(0, y);
				requestAnimationFrame(() => requestAnimationFrame(() => { window.__sync(T); res(); }));
			});
	},
	+price, +regular, money(price), money(regular), regular > 0 && +regular > +price ? fa(Math.round(100 - (price / regular) * 100)) : ''
);
await p.evaluate(() => document.fonts && document.fonts.ready);
await new Promise((r) => setTimeout(r, 1200));

const g = await p.evaluate(() => {
	const story = document.querySelector('[data-3d]');
	const gal = document.getElementById('lp-gallery');
	const ch = [...story.querySelectorAll('[data-ch]')].map((e) => ({ k: e.dataset.ch, w: +e.dataset.w }));
	return { range: story.offsetHeight - innerHeight, ch, gallery: gal ? gal.getBoundingClientRect().top + scrollY : 0 };
});
const total = g.ch.reduce((s, c) => s + c.w, 0);
// progress at the start of each chapter
const at = {};
let acc = 0;
g.ch.forEach((c) => { at[c.k] = acc / total; acc += c.w; });
const P = (f) => Math.round(f * g.range);

// timeline: [seconds, scrollY] keyframes, eased between
const kf = [[0, 0], [1.8, 0]];
let t = 1.8;
const add = (dur, y, hold = 0, lin = false) => { t += dur; kf.push([t, y, lin]); if (hold) { t += hold; kf.push([t, y]); } };
add(1.0, P(at.turn), 0);                                       // intro text leaves
add(6.2, P(at.inside ?? at.colors ?? at.end), 0.3, true);     // 360° turn with the callouts, steady speed
if (at.inside !== undefined) add(2.2, P(at.colors ?? at.end) - 2, 0.2);
if (at.colors !== undefined) add(2.4, P(at.end) - 2, 0.2);
add(1.3, P(1) , 1.6);                                          // land next to the buy card, hold
if (g.gallery) add(1.6, Math.round(g.gallery - 20), 1.8);      // into the gallery
const dur = t;

const ease = (x) => (x < 0.5 ? 2 * x * x : 1 - Math.pow(-2 * x + 2, 2) / 2);
const yAt = (s) => {
	for (let i = 1; i < kf.length; i++) {
		if (s <= kf[i][0]) {
			const [t0, y0] = kf[i - 1], [t1, y1] = kf[i];
			const x = (s - t0) / (t1 - t0);
			return t1 === t0 ? y1 : y0 + (y1 - y0) * (kf[i][2] ? x : ease(x));
		}
	}
	return kf[kf.length - 1][1];
};

const ff = spawn('ffmpeg', ['-v', 'error', '-y', '-f', 'image2pipe', '-framerate', String(FPS), '-i', '-', '-c:v', 'libx264', '-preset', 'slow', '-crf', '18', '-pix_fmt', 'yuv420p', '-movflags', '+faststart', '-r', String(FPS), out], { stdio: ['pipe', 'inherit', 'inherit'] });
const frames = Math.round(dur * FPS);
for (let i = 0; i < frames; i++) {
	const s = i / FPS;
	await p.evaluate((y, T) => window.__step(y, T), Math.round(yAt(s)), s);
	const buf = await p.screenshot({ type: 'jpeg', quality: 95 });
	if (!ff.stdin.write(buf)) await new Promise((r) => ff.stdin.once('drain', r));
	if (i % 60 === 0) process.stdout.write(`${i}/${frames} `);
}
ff.stdin.end();
await new Promise((r) => ff.on('close', r));
console.log(`\n${out} — ${dur.toFixed(1)}s, ${frames} frames`);
await b.close();
