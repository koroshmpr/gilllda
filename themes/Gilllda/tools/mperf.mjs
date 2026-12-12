// Phone scroll perf: mobile emulation, CPU ×4, real touch scroll gestures; reports frame times and
// where main-thread time goes (style / layout / paint / script) per page segment.
// usage: node tools/mperf.mjs <url> [cssDir]   cssDir: serve landing CSS/JS from the local theme
import puppeteer from 'puppeteer-core';
import fs from 'fs';
const [url, local] = process.argv.slice(2);
const b = await puppeteer.launch({ executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', headless: 'new', args: ['--enable-gpu-rasterization'] });
const p = await b.newPage();
await p.setViewport({ width: 390, height: 844, deviceScaleFactor: 3, isMobile: true, hasTouch: true });
await p.setUserAgent('Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1');
if (local) {
	await p.setRequestInterception(true);
	p.on('request', (r) => {
		const m = r.url().match(/\/theme\/((?:css|js)\/landing[\w-]*\.(?:css|js))/);
		m && fs.existsSync(local + '/' + m[1]) ? r.respond({ status: 200, contentType: m[1].endsWith('css') ? 'text/css' : 'application/javascript', body: fs.readFileSync(local + '/' + m[1]) }) : r.continue();
	});
}
await p.goto(url, { waitUntil: 'networkidle2', timeout: 90000 });
await new Promise((r) => setTimeout(r, 2000));
const c = await p.target().createCDPSession();
await c.send('Emulation.setCPUThrottlingRate', { rate: 4 });
await p.evaluate(() => {
	window.__f = []; let last = performance.now();
	const loop = (t) => { window.__f.push([t - last, scrollY]); last = t; requestAnimationFrame(loop); };
	requestAnimationFrame(loop);
});
await p.tracing.start({ categories: ['devtools.timeline', 'disabled-by-default-devtools.timeline'] });
const H = await p.evaluate(() => document.documentElement.scrollHeight - innerHeight);
let y = 0;
while (y < H - 10) {
	await c.send('Input.synthesizeScrollGesture', { x: 195, y: 600, yDistance: -600, speed: 1400, gestureSourceType: 'touch', preventFling: false });
	y = await p.evaluate(() => scrollY);
	await new Promise((r) => setTimeout(r, 150));
}
const trace = JSON.parse(Buffer.from(await p.tracing.stop()).toString());
const f = await p.evaluate(() => window.__f);
const seg = {};
for (const [dt, sy] of f.slice(2)) {
	const k = Math.floor(sy / 1000);
	(seg[k] ||= []).push(dt);
}
console.log('page height', H + 844);
for (const k of Object.keys(seg)) {
	const a = seg[k].sort((x, y) => x - y), n = a.length;
	console.log(`y ${k}k: frames ${n}, p50 ${a[n >> 1].toFixed(1)}ms, p95 ${a[Math.floor(n * 0.95)].toFixed(1)}ms, >34ms ${a.filter((x) => x > 34).length}`);
}
const sum = {};
for (const e of trace.traceEvents) if (e.ph === 'X' && e.dur && /^(UpdateLayoutTree|Layout|Paint|PrePaint|Layerize|Commit|FunctionCall|EventDispatch|RasterTask|CompositeLayers|ParseHTML|IntersectionObserverController::computeIntersections|HitTest|ScrollLayer|UpdateLayer|Decode Image|ImageDecodeTask)$/.test(e.name)) sum[e.name] = (sum[e.name] || 0) + e.dur / 1000;
console.log(Object.entries(sum).sort((a, b) => b[1] - a[1]).map(([k, v]) => k + ' ' + v.toFixed(0) + 'ms').join(' | '));
await b.close();
