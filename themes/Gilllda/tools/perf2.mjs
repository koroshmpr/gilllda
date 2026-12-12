// Scroll the whole landing at retina DPR and report frame times. usage: node tools/perf2.mjs <url> [cpuRate]
import puppeteer from 'puppeteer-core';
const [url, rate = '2'] = process.argv.slice(2);
const b = await puppeteer.launch({ executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', headless: 'new', args: ['--hide-scrollbars'] });
const p = await b.newPage();
await p.setViewport({ width: 1470, height: 860, deviceScaleFactor: 2 });
await p.goto(url, { waitUntil: 'networkidle2' });
const c = await p.target().createCDPSession();
await c.send('Emulation.setCPUThrottlingRate', { rate: +rate });
const r = await p.evaluate(async () => {
  document.documentElement.style.scrollBehavior = 'auto';
  const story = document.querySelector('[data-3d]'); const s0 = story ? story.offsetHeight : 0;
  const H = document.documentElement.scrollHeight - innerHeight;
  const seg = { story: [], rest: [] }; let last = performance.now(), y = 0;
  await new Promise(res => { function f(t) { (y < s0 - innerHeight ? seg.story : seg.rest).push(t - last); last = t; y += 30; scrollTo(0, y); if (y < H) requestAnimationFrame(f); else res(); } requestAnimationFrame(f); });
  const st = a => { a.sort((x, y) => x - y); return { n: a.length, med: +a[a.length >> 1].toFixed(1), p95: +a[Math.floor(a.length * .95)].toFixed(1), jank: a.filter(d => d > 25).length }; };
  return { story: st(seg.story), rest: st(seg.rest) };
});
console.log(JSON.stringify(r));
await b.close();
