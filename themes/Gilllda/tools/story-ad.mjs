// Cinematic Instagram-story ad (1080×1920, 30fps, ~17s) for one product, in the 3D-landing studio look.
// All product data comes from the LIVE site (Store API + product page swatches): name, prices, images, colours.
// Scenes: hook → 360° turn + benefits → detail cuts → colours → price → phone teaser of the 3D landing.
// Rendered frame by frame (every element is a pure function of time), so motion is perfectly smooth.
//
// usage: node tools/story-ad.mjs <product-slug> <out.mp4> [landing-video.mp4]
//   landing-video: optional scroll recording of the landing (tools/story-video.mjs) shown in the phone.
// Needs ffmpeg on PATH, puppeteer-core in tools/, and the local site on http://localhost:10050 (fonts/logo).
import puppeteer from 'puppeteer-core';
import { spawn, execFileSync } from 'child_process';
import fs from 'fs';
import os from 'os';
import path from 'path';

const [slug, out, landingVideo] = process.argv.slice(2);
const LIVE = 'https://gilllda.ir';
const LOCAL = 'http://localhost:10050';
const FPS = 30;
const fa = (n) => String(n).replace(/\d/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[d]);
const money = (n) => fa(Math.round(n).toLocaleString('en-US'));

/* ---------------- live data ---------------- */
const prod = (await (await fetch(`${LIVE}/wp-json/wc/store/v1/products?slug=${encodeURIComponent(slug)}`)).json())[0];
if (!prod) throw new Error('product not found on live site: ' + slug);
const minor = prod.prices.currency_minor_unit || 0;
const price = +prod.prices.price / 10 ** minor;
const regular = +prod.prices.regular_price / 10 ** minor;
const off = regular > price ? Math.round(100 - (price / regular) * 100) : 0;
const page = await (await fetch(prod.permalink)).text();
const hexByName = {};
for (const m of page.matchAll(/data-label="([^"]+)"[\s\S]{0,600}?background-color:\s*(#[0-9a-f]{3,8})/gi)) hexByName[m[1].trim()] ??= m[2];
for (const m of page.matchAll(/background-color:\s*(#[0-9a-f]{3,8});?"[^>]*>\s*<\/span>\s*<span[^>]*>\s*([^<]+?)\s*</gi)) hexByName[m[2].trim()] ??= m[1];

// shot angle from the file name (same rules as gl_lp_angle_of() in inc/landing/landing.php)
function angleOf(url) {
	const n = url.split('/').pop().replace(/\.[a-z0-9]+$/i, '').toLowerCase().replace(/-(scaled|rotated|e\d{10,})$/, '');
	const map = [['inside', '(?:inside|interior|dakhel)(?:[-_]\\d+)?'], ['45', '(?:3[-_]?4|three[-_]?quarter|angle)'], ['0', 'front'], ['180', 'back'], ['90', '(?:side|profile)'], ['top', 'top']];
	for (const [a, re] of map) {
		const r = new RegExp('(^|[-_])' + re + '(?=$|[-_])');
		if (r.test(n)) {
			const prefix = n.replace(r, '').replace(/[-_]\d+$/, '').replace(/[-_]{2,}/g, '-').replace(/^[-_]+|[-_]+$/g, '');
			return [isNaN(+a) ? a : +a, prefix];
		}
	}
	return null;
}
const sets = new Map();
const special = {};
for (const img of prod.images) {
	const a = angleOf(img.src);
	if (!a || !a[1]) continue;
	if (!sets.has(a[1])) sets.set(a[1], { key: a[1], frames: {} });
	const s = sets.get(a[1]);
	if (typeof a[0] === 'number') s.frames[a[0]] ??= img.src;
	else special[a[0]] ??= img.src;
}
const colorAttr = prod.attributes.find((x) => /color|colour|رنگ/i.test((x.taxonomy || '') + x.name));
const terms = colorAttr ? colorAttr.terms : [];
for (const s of sets.values()) {
	const tokens = s.key.split(/[-_]+/);
	const t = terms.find((t) => tokens.includes(decodeURIComponent(t.slug).toLowerCase()));
	if (t) Object.assign(s, { name: t.name, slug: t.slug });
}
const left = [...sets.values()].filter((s) => !s.slug);
const free = terms.filter((t) => ![...sets.values()].some((s) => s.slug === t.slug));
if (left.length === 1 && free.length === 1) Object.assign(left[0], { name: free[0].name, slug: free[0].slug });
const mainKey = angleOf(prod.images[0].src)?.[1];
const setList = [...sets.values()].filter((s) => s.frames[0] || s.frames[45]).sort((a, b) => (a.key === mainKey ? -1 : b.key === mainKey ? 1 : 0));
const lum = (h) => { h = h.replace('#', ''); if (h.length === 3) h = [...h].map((c) => c + c).join(''); const [r, g, b] = [0, 2, 4].map((i) => parseInt(h.substr(i, 2), 16) / 255); return 0.2126 * r + 0.7152 * g + 0.0722 * b; };
setList.forEach((s) => { s.color = hexByName[s.name] || '#9d0617'; s.tint = lum(s.color) < 0.12 ? '#4f6488' : s.color; });
if (!setList.length) throw new Error('no angle shots found');

const benefits = [
	['ارسال به سراسر ایران', 'بسته‌بندی شیک، آماده‌ی هدیه'],
	['ضمانت تعویض ۷ روزه', 'به دلت ننشست؟ عوضش می‌کنیم'],
	['دوخت و متریال باکیفیت', 'یراق محکم، دوخت تمیز'],
];
const details = [
	special.inside && [special.inside, 'داخل کیف'],
	special.top && [special.top, 'نمای بالا'],
	setList[0].frames[90] && [setList[0].frames[90], 'نمای بغل'],
	setList[0].frames[45] && [setList[0].frames[45], 'جزئیات'],
].filter(Boolean).slice(0, 3);
const cat = (prod.categories && prod.categories[0] && prod.categories[0].name) || 'کالکشن گیلدا';
const home = await (await fetch(`${LIVE}/`)).text().catch(() => '');
const logo = (home.match(/<img[^>]*src="([^"]*logo[^"]*)"/i) || [])[1] || '';

const DATA = { name: prod.name, cat, price, regular, off, priceTxt: money(price), regTxt: money(regular), offTxt: fa(off), sets: setList.map((s) => ({ name: s.name || '', color: s.color, tint: s.tint, frames: s.frames })), details, benefits, logo };
console.log('live data:', JSON.stringify({ name: DATA.name, price, regular, off, colours: DATA.sets.map((s) => s.name + ' ' + s.color + ' ' + Object.keys(s.frames).join('/')), details: details.map((d) => d[1]) }));

/* ---------------- phone frames from the landing recording ---------------- */
const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'gl-ad-'));
let phoneFrames = 0;
if (landingVideo && fs.existsSync(landingVideo)) {
	execFileSync('ffmpeg', ['-v', 'error', '-ss', '1.2', '-t', '15', '-i', landingVideo, '-vf', 'fps=9,scale=520:-1', '-q:v', '3', path.join(tmp, 'ph-%03d.jpg')]);
	phoneFrames = fs.readdirSync(tmp).filter((f) => f.startsWith('ph-')).length;
}

/* ---------------- composition ---------------- */
const FONT = `${LOCAL}/wp-content/themes/Gilllda/theme/fonts/Peyda/fonts/woff2/PeydaWebFaNum`;
const html = `<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><style>
@font-face{font-family:P;font-weight:400;src:url(${FONT}-Regular.woff2)}
@font-face{font-family:P;font-weight:700;src:url(${FONT}-Bold.woff2)}
@font-face{font-family:P;font-weight:900;src:url(${FONT}-Black.woff2)}
*{box-sizing:border-box;margin:0}
html,body{width:1080px;height:1920px;overflow:hidden;background:#070b14;font-family:P,sans-serif;color:#f7f3ee}
#st{position:absolute;inset:0;overflow:hidden;--tint:#9d0617}
.a{position:absolute}
#bg{inset:0;background:radial-gradient(120% 75% at 50% 0%,#17325e 0%,#0c1a33 40%,#070b14 78%)}
#spot{left:50%;top:-6%;width:1300px;height:1650px;margin-left:-650px;background:radial-gradient(50% 100% at 50% 0%,rgba(255,255,255,.2),rgba(255,255,255,.06) 45%,transparent 72%);clip-path:polygon(39% 0,61% 0,100% 100%,0 100%)}
#glow{left:50%;top:1000px;width:1900px;height:1900px;margin:-950px 0 0 -950px;border-radius:50%;background:radial-gradient(circle,color-mix(in oklab,var(--tint) 46%,transparent) 0,color-mix(in oklab,var(--tint) 12%,transparent) 30%,transparent 58%)}
#ghost{top:820px;right:0;font-weight:900;font-size:520px;line-height:1;white-space:nowrap;color:transparent;-webkit-text-stroke:3px rgba(255,255,255,.07)}
#rig{left:540px;top:900px;width:820px;height:820px;margin:-410px 0 0 -410px;perspective:2600px}
#pool{position:absolute;left:-8%;right:-8%;bottom:-6%;height:26%;border-radius:50%;background:radial-gradient(closest-side,color-mix(in oklab,var(--tint) 60%,#fff 8%),color-mix(in oklab,var(--tint) 22%,transparent) 45%,transparent);opacity:.6}
#shadow{position:absolute;left:24%;right:24%;bottom:2%;height:9%;border-radius:50%;background:radial-gradient(closest-side,rgba(0,0,0,.8),transparent)}
#obj,.set,.f{position:absolute;inset:0}
#obj,.set{transform-style:preserve-3d}
.f{width:100%;height:100%;object-fit:contain;backface-visibility:hidden;opacity:0}
.k{font-weight:700;font-size:34px;color:color-mix(in oklab,var(--tint) 30%,#ffd2bd);display:flex;align-items:center;gap:16px;justify-content:center}
.k::before,.k::after{content:"";width:46px;height:3px;background:currentColor;opacity:.8}
h1,h2{font-weight:900;line-height:1.15;text-align:center;background:linear-gradient(180deg,#fff 35%,rgba(255,255,255,.7));-webkit-background-clip:text;background-clip:text;color:transparent}
#hook{left:0;right:0;top:1330px;text-align:center}
#hook h1{font-size:150px;margin-top:10px;background:none;color:#fff}
.w{display:inline-block;overflow:hidden;vertical-align:bottom;padding:0 .06em .1em}
.w>span{display:inline-block;color:#fff;text-shadow:0 10px 40px rgba(0,0,0,.5)}
#deg{left:0;right:0;top:250px;text-align:center}
#deg b{display:block;font-size:150px;font-weight:900;line-height:1;color:#fff}
#deg span{display:block;margin-top:6px;font-size:40px;font-weight:700;color:rgba(255,255,255,.75)}
.chip{white-space:nowrap;display:flex;gap:22px;align-items:center;padding:26px 30px;border-radius:34px;background:rgba(14,22,40,.9);border:2px solid rgba(255,255,255,.12);box-shadow:0 40px 80px -30px rgba(0,0,0,.9)}
.chip i{flex:none;width:76px;height:76px;border-radius:24px;display:grid;place-items:center;background:linear-gradient(140deg,var(--tint),color-mix(in oklab,var(--tint) 55%,#000));font-style:normal;font-size:38px;color:#fff}
.chip b{display:block;font-size:42px;line-height:1.3}
.chip small{display:block;font-size:30px;color:rgba(255,255,255,.66);margin-top:4px}
#detail{inset:0;background:radial-gradient(90% 60% at 50% 55%,#132a50,#070b14 75%)}
#detail img{position:absolute;left:50%;top:50%;width:1000px;height:1000px;margin:-560px 0 0 -500px;object-fit:contain;opacity:0}
#dl{left:50%;top:1420px;transform:translateX(-50%);padding:18px 40px;border-radius:999px;background:rgba(255,255,255,.1);border:2px solid rgba(255,255,255,.2);font-size:44px;font-weight:900;white-space:nowrap}
#sweep{inset:-20%;background:linear-gradient(105deg,transparent 40%,rgba(255,255,255,.85) 50%,transparent 60%);mix-blend-mode:screen}
#colors{left:0;right:0;top:250px;text-align:center}
#colors h2{font-size:84px;margin-top:14px}
#sw{left:0;right:0;top:1400px;display:flex;justify-content:center;gap:26px}
.sw{display:flex;align-items:center;gap:18px;padding:14px 34px 14px 16px;border-radius:999px;border:3px solid rgba(255,255,255,.18);background:rgba(255,255,255,.06);font-size:40px;font-weight:700}
.sw i{width:70px;height:70px;border-radius:50%;box-shadow:inset 0 0 0 3px rgba(255,255,255,.25)}
#price{left:0;right:0;top:1180px;text-align:center}
#price h2{font-size:96px}
#reg{position:relative;display:inline-block;margin-top:18px;font-size:62px;color:rgba(255,255,255,.5);font-weight:700}
#reg::after{content:"";position:absolute;left:-6px;right:-6px;top:52%;height:5px;background:#ff5a6a;transform-origin:right;transform:scaleX(var(--strike,0))}
#now{display:flex;justify-content:center;align-items:baseline;gap:20px;margin-top:6px}
#now b{font-size:128px;font-weight:900;color:#fff;letter-spacing:-.01em}
#now small{font-size:44px;color:rgba(255,255,255,.7)}
#offb{display:inline-block;margin-top:24px;padding:14px 38px;border-radius:999px;background:var(--tint);font-size:48px;font-weight:900;color:#fff;box-shadow:0 20px 60px -10px color-mix(in oklab,var(--tint) 85%,transparent)}
#end{inset:0}
#end .k{position:absolute;left:0;right:0;top:372px}
#end h2{position:absolute;left:0;right:0;top:420px;font-size:80px}
#logo{position:absolute;left:50%;top:250px;height:100px;transform:translateX(-50%);filter:brightness(0) invert(1)}
#phone{position:absolute;left:50%;top:560px;width:450px;height:900px;margin-left:-225px;border-radius:70px;background:#000;padding:16px;box-shadow:0 0 0 4px #2a3550,0 0 0 10px #10182b,0 60px 120px -30px rgba(0,0,0,.95),0 0 140px -20px color-mix(in oklab,var(--tint) 70%,transparent)}
#phone img{width:100%;height:100%;object-fit:cover;border-radius:56px;display:block}
#phone::before{content:"";position:absolute;top:30px;left:50%;width:130px;height:36px;margin-left:-65px;border-radius:20px;background:#000;z-index:2}
#cta{position:absolute;left:50%;top:1500px;transform:translateX(-50%);display:flex;align-items:center;gap:18px;padding:26px 56px;border-radius:999px;background:#fff;color:#0c1426;font-size:50px;font-weight:900;white-space:nowrap;box-shadow:0 30px 80px -20px rgba(255,255,255,.35)}
#cta svg{width:46px;height:46px}
#vig{inset:0;pointer-events:none;background:radial-gradient(120% 90% at 50% 45%,transparent 60%,rgba(0,0,0,.55))}
#fade{inset:0;background:#000}
</style></head><body><div id="st">
<div id="bg" class="a"></div><div id="spot" class="a"></div><div id="glow" class="a"></div><div id="ghost" class="a"></div>
<div id="rig" class="a"><i id="pool"></i><i id="shadow"></i><div id="obj"></div></div>
<div id="deg" class="a"><b></b><span>از هر زاویه ببینش</span></div>
<div id="hook" class="a"><p class="k"></p><h1></h1></div>
<div id="chips"></div>
<div id="detail" class="a"><span id="dl" class="a"></span></div>
<div id="colors" class="a"><p class="k"></p><h2>رنگ خودت رو انتخاب کن</h2></div>
<div id="sw" class="a"></div>
<div id="price" class="a"><h2></h2><div><span id="reg"></span></div><div id="now"><b></b><small>تومان</small></div><span id="offb"></span></div>
<div id="end" class="a"><img id="logo" alt=""><p class="k">روی سایت گیلدا</p><h2>این کیف رو سه‌بعدی ببین</h2><div id="phone"><img id="ph" alt=""></div>
<div id="cta"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M12 19V5M5 12l7-7 7 7"/></svg>لینک توی استوری</div></div>
<div id="sweep" class="a"></div><div id="vig" class="a"></div><div id="fade" class="a"></div>
</div>
<script>
const D = ${JSON.stringify(DATA)}, PH = ${phoneFrames};
const $ = (s) => document.querySelector(s);
const clamp = (v, a, b) => (v < a ? a : v > b ? b : v), lerp = (a, b, t) => a + (b - a) * t;
const sm = (a, b, v) => { const t = clamp((v - a) / (b - a), 0, 1); return t * t * (3 - 2 * t); };
const eo = (t) => 1 - Math.pow(1 - clamp(t, 0, 1), 3);
const back = (t) => { t = clamp(t, 0, 1); const c = 1.7; return 1 + (c + 1) * Math.pow(t - 1, 3) + c * Math.pow(t - 1, 2); };
const fa = (n) => String(n).replace(/\\d/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[d]);

/* build */
const obj = $('#obj');
const sets = D.sets.map((s) => {
  const el = document.createElement('div'); el.className = 'set'; obj.appendChild(el);
  const frames = Object.keys(s.frames).map(Number).sort((a, b) => a - b).map((a) => {
    const img = new Image(); img.className = 'f'; img.src = s.frames[a]; el.appendChild(img); return { a, img };
  });
  return { el, frames, color: s.tint };
});
const hasBack = sets[0].frames.some((f) => f.a === 180);
$('#hook .k').textContent = D.cat;
$('#hook h1').innerHTML = D.name.split(/\\s+/).map((w) => '<span class="w"><span>' + w + '</span></span>').join(' ');
$('#ghost').textContent = D.name;
const chips = D.benefits.map((b, i) => {
  const c = document.createElement('div'); c.className = 'chip a';
  c.innerHTML = '<i>' + ['✈','↺','✦'][i % 3] + '</i><span><b>' + b[0] + '</b><small>' + b[1] + '</small></span>';
  $('#chips').appendChild(c); return c;
});
const dimgs = D.details.map((d) => { const i = new Image(); i.src = d[0]; $('#detail').insertBefore(i, $('#dl')); return i; });
$('#colors .k').textContent = fa(D.sets.length) + ' رنگ';
const sws = D.sets.map((s) => { const b = document.createElement('div'); b.className = 'sw'; b.innerHTML = '<i style="background:' + s.color + '"></i>' + s.name; $('#sw').appendChild(b); return b; });
$('#price h2').textContent = D.name;
$('#reg').textContent = D.regular > D.price ? D.regTxt : '';
$('#offb').textContent = D.off ? fa(D.off) + '٪ تخفیف' : '';
if (D.logo) $('#logo').src = D.logo; else $('#logo').remove();
const words = [...document.querySelectorAll('#hook .w>span')];

/* turntable: angle → frame opacities + residual 3D rotation (same idea as the landing) */
function paint(set, angle, w) {
  const a = ((angle % 360) + 360) % 360, mirror = a > 180, b = mirror ? 360 - a : a, sign = mirror ? -1 : 1, F = set.frames;
  let i = 0; F.forEach((f, k) => { if (f.a <= b) i = k; });
  const o = F.map(() => 0), r = F.map(() => 0);
  if (F.length === 1) { o[0] = 1; r[0] = Math.sin(a * Math.PI / 180) * 32; }
  else if (i === F.length - 1) { o[i] = 1; r[i] = sign * clamp(b - F[i].a, -40, 40); }
  else { const span = F[i + 1].a - F[i].a, t = (b - F[i].a) / span, s = sm(0.4, 0.6, t), k = Math.min(30, span * 0.5); o[i] = 1 - s; o[i + 1] = s; r[i] = sign * t * k; r[i + 1] = sign * (t - 1) * k; }
  F.forEach((f, j) => { f.img.style.opacity = (o[j] * w).toFixed(3); f.img.style.transform = 'rotateY(' + r[j].toFixed(2) + 'deg)' + (mirror && f.a > 0 && f.a < 180 ? ' scaleX(-1)' : ''); });
}

/* timeline (seconds) */
const T = { turn: 2.4, det: 6.6, col: 8.6, price: 11.2, end: 13.6, out: 17.4 };
window.DUR = T.out;
let phLast = -1;
window.render = async (t) => {
  const st = $('#st');
  // spotlight flicker on
  const spot = t < 0.15 ? 0 : t < 0.22 ? 0.7 : t < 0.32 ? 0.15 : t < 0.42 ? 0.9 : t < 0.5 ? 0.5 : sm(0.5, 0.8, t);
  $('#spot').style.opacity = spot; $('#glow').style.opacity = 0.2 + 0.8 * sm(0.3, 1.2, t);
  $('#fade').style.opacity = 1 - sm(0, 0.25, t) + sm(T.out - 0.35, T.out, t);

  // ----- bag pose -----
  let angle = 0, x = 0, y = 0, s = 1, rx = 0, setA = 0, setB = -1, mix = 0, show = 1, tint = sets[0].color;
  if (t < T.turn) {
    const u = eo((t - 0.3) / 1.2);
    y = lerp(520, -80, u); s = lerp(0.7, 0.95, u); angle = lerp(-120, 0, u); show = sm(0.3, 0.7, t);
    y += -20 * sm(1.6, 2.4, t);
  } else if (t < T.det) {
    const u = clamp((t - T.turn) / (T.det - T.turn - 0.3), 0, 1);
    angle = hasBack ? 360 * (u * 0.8 + sm(0, 1, u) * 0.2) : 90 * Math.sin(u * Math.PI * 2);
    y = -100; s = 0.95;
  } else if (t < T.col) {
    show = 1 - sm(T.det, T.det + 0.12, t); y = -100; s = 0.95;
  } else if (t < T.price) {
    const n = sets.length, seg = (T.price - T.col) / n, k = Math.min(n - 1, Math.floor((t - T.col) / seg)), v = (t - T.col - k * seg) / seg;
    show = sm(T.col, T.col + 0.15, t); y = -90; s = 0.92;
    const spin = eo(v / 0.45);                          // whip spin at the start of each colour
    angle = (hasBack ? 360 : 0) * spin + (hasBack ? 0 : 90 * Math.sin(spin * Math.PI)) + 12 * Math.sin(v * Math.PI);
    setA = k; if (k > 0 && v < 0.45) { setA = k - 1; setB = k; mix = sm(0.15, 0.3, v); }
    tint = sets[mix > 0.5 && setB >= 0 ? setB : setA].color;
  } else if (t < T.end) {
    const u = eo((t - T.price) / 0.8);
    setA = sets.length > 1 ? sets.length - 1 : 0; tint = sets[setA].color;
    if (sets.length > 1) { setA = sets.length - 1; setB = 0; mix = sm(T.price, T.price + 0.5, t); tint = sets[mix > 0.5 ? 0 : setA].color; }
    angle = -32 * u; y = lerp(-90, -260, u); s = lerp(0.92, 0.78, u);
  } else {
    const u = eo((t - T.end) / 0.6);
    angle = -32; y = lerp(-260, -700, u); s = lerp(0.78, 0.4, u); show = 1 - sm(T.end, T.end + 0.45, t);
  }
  const fl = Math.sin(t * 1.2) * 12;
  $('#rig').style.transform = 'translate(' + x + 'px,' + (y + fl) + 'px) scale(' + s + ')';
  $('#rig').style.opacity = show;
  obj.style.transform = 'rotateX(' + rx + 'deg)';
  st.style.setProperty('--tint', tint);
  sets.forEach((set, i) => paint(set, angle, i === setA ? (setB >= 0 ? 1 - mix : 1) : i === setB ? mix : 0));
  $('#ghost').style.transform = 'translate(' + (-700 + t * 120) + 'px,-50%)';
  $('#ghost').style.opacity = 1 - sm(T.end, T.end + 0.4, t);

  // ----- hook text -----
  $('#hook').style.opacity = sm(0.8, 1.1, t) * (1 - sm(2.05, 2.35, t));
  $('#hook').style.transform = 'translateY(' + (-60 * sm(2.0, 2.4, t)) + 'px)';
  words.forEach((w, i) => { w.style.transform = 'translateY(' + (110 * (1 - eo((t - 1.0 - i * 0.12) / 0.6))) + '%)'; });

  // ----- 360 counter + benefit chips -----
  const inTurn = sm(T.turn, T.turn + 0.3, t) * (1 - sm(T.det - 0.25, T.det, t));
  $('#deg').style.opacity = inTurn;
  const prog = clamp((t - T.turn) / (T.det - T.turn - 0.3), 0, 1);
  $('#deg b').style.display = hasBack ? '' : 'none';
  $('#deg b').textContent = fa(Math.round(360 * (prog * 0.8 + sm(0, 1, prog) * 0.2))) + '°';
  const cw = (T.det - T.turn - 0.5) / chips.length;
  chips.forEach((c, i) => {
    const a0 = T.turn + 0.4 + i * cw, v = sm(a0, a0 + 0.3, t) * (1 - sm(a0 + cw - 0.3, a0 + cw, t));
    const dir = i % 2 === 0 ? 1 : -1;
    c.style.top = '1400px'; c.style.left = '50%';
    c.style.opacity = v;
    c.style.transform = 'translateX(calc(-50% + ' + (dir * 80 * (1 - v)) + 'px)) scale(' + (0.92 + 0.08 * v) + ')';
  });

  // ----- detail cuts -----
  const dOn = sm(T.det, T.det + 0.1, t) * (1 - sm(T.col - 0.1, T.col, t));
  $('#detail').style.opacity = dOn;
  const nd = Math.max(1, dimgs.length), dseg = (T.col - T.det) / nd, di = clamp(Math.floor((t - T.det) / dseg), 0, nd - 1), dv = (t - T.det - di * dseg) / dseg;
  dimgs.forEach((im, i) => { im.style.opacity = i === di ? 1 : 0; im.style.transform = 'scale(' + (1.05 + 0.2 * dv) + ') rotate(' + (i % 2 ? -1 : 1) * 2 * dv + 'deg)'; });
  $('#dl').textContent = D.details[di] ? D.details[di][1] : '';
  $('#dl').style.opacity = dOn * sm(0.08, 0.25, dv);
  // light sweep on every cut
  let sw = 0, cuts = [T.det, ...D.details.map((d, i) => T.det + i * dseg).slice(1), T.col];
  cuts.forEach((c) => { const v = (t - c + 0.18) / 0.36; if (v > 0 && v < 1) sw = Math.max(sw, 1); if (v > 0 && v < 1) $('#sweep').style.transform = 'translateX(' + lerp(-70, 70, v) + '%)'; });
  $('#sweep').style.opacity = sw;

  // ----- colours -----
  const cOn = sets.length > 1 ? sm(T.col + 0.1, T.col + 0.4, t) * (1 - sm(T.price - 0.25, T.price, t)) : 0;
  $('#colors').style.opacity = cOn; $('#sw').style.opacity = cOn;
  const cur = mix > 0.5 && setB >= 0 ? setB : setA;
  sws.forEach((b, i) => { const on = i === cur && t < T.price; b.style.borderColor = on ? '#fff' : 'rgba(255,255,255,.18)'; b.style.background = on ? 'rgba(255,255,255,.14)' : 'rgba(255,255,255,.06)'; b.style.transform = 'scale(' + (on ? 1.06 : 1) + ')'; });

  // ----- price -----
  const pOn = sm(T.price + 0.2, T.price + 0.5, t) * (1 - sm(T.end, T.end + 0.35, t));
  $('#price').style.opacity = pOn;
  $('#price').style.transform = 'translateY(' + (50 * (1 - pOn)) + 'px)';
  $('#reg').style.setProperty('--strike', sm(T.price + 0.6, T.price + 0.95, t));
  const cnt = eo((t - T.price - 0.4) / 0.9);
  const pv0 = cnt >= 1 ? D.price : Math.round(D.price * cnt / 10000) * 10000;
  $('#now b').textContent = fa(pv0.toLocaleString('en-US'));
  const ob = back((t - T.price - 1.25) / 0.45);
  $('#offb').style.transform = 'scale(' + ob + ') rotate(' + (-4 * (1 - sm(T.price + 1.25, T.price + 1.7, t))) + 'deg)';
  $('#offb').style.opacity = sm(T.price + 1.25, T.price + 1.35, t);

  // ----- landing teaser -----
  const eOn = sm(T.end + 0.25, T.end + 0.6, t);
  $('#end').style.opacity = eOn;
  const pv = eo((t - T.end - 0.2) / 0.8);
  $('#phone').style.transform = 'translateY(' + lerp(900, 0, pv) + 'px) rotate(' + lerp(8, 0, pv) + 'deg)';
  $('#end h2').style.transform = 'translateY(' + 40 * (1 - sm(T.end + 0.4, T.end + 0.8, t)) + 'px)';
  const cta = back((t - T.end - 1.0) / 0.5);
  $('#cta').style.transform = 'translateX(-50%) scale(' + (cta * (1 + 0.04 * Math.sin((t - T.end) * 6) * sm(T.end + 1.5, T.end + 1.8, t))) + ')';
  $('#cta').style.opacity = sm(T.end + 1.0, T.end + 1.1, t);
  if (PH) {
    const fi = clamp(Math.floor(((t - T.end) / (T.out - T.end)) * PH), 0, PH - 1);
    if (fi !== phLast && t >= T.end) { phLast = fi; const im = $('#ph'); im.src = '/__ph/ph-' + String(fi + 1).padStart(3, '0') + '.jpg'; await im.decode().catch(() => {}); }
  }
};
window.ready = Promise.all([...document.images].filter((i) => i.src).map((i) => i.decode().catch(() => {}))).then(() => document.fonts.ready);
</script></body></html>`;

/* ---------------- render ---------------- */
const b = await puppeteer.launch({ executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', headless: 'new', args: ['--hide-scrollbars'] });
const p = await b.newPage();
await p.setViewport({ width: 1080, height: 1920, deviceScaleFactor: 1 });
await p.setRequestInterception(true);
p.on('request', (r) => {
	const u = r.url();
	if (u === LOCAL + '/__ad') return r.respond({ status: 200, contentType: 'text/html; charset=utf-8', body: html });
	if (u.startsWith(LOCAL + '/__ph/')) {
		const f = path.join(tmp, path.basename(u));
		return fs.existsSync(f) ? r.respond({ status: 200, contentType: 'image/jpeg', body: fs.readFileSync(f) }) : r.respond({ status: 404, body: '' });
	}
	r.continue();
});
const errs = [];
p.on('pageerror', (e) => errs.push(e.message));
await p.goto(LOCAL + '/__ad', { waitUntil: 'networkidle0', timeout: 120000 });
await p.evaluate(() => window.ready);
const dur = await p.evaluate(() => window.DUR);
if (process.env.SHOT) {
	for (const t of process.env.SHOT.split(',')) { await p.evaluate((t) => window.render(t), +t); await p.screenshot({ path: `${out}-${t}.jpg`, type: 'jpeg', quality: 80 }); }
	console.log(await p.evaluate(() => [...document.querySelectorAll('#hook h1, #hook .w')].map((e) => e.className + ' ' + JSON.stringify(e.getBoundingClientRect()))));
	await b.close(); process.exit(0);
}
const ff = spawn('ffmpeg', ['-v', 'error', '-y', '-f', 'image2pipe', '-framerate', String(FPS), '-i', '-', '-c:v', 'libx264', '-preset', 'slow', '-crf', '17', '-pix_fmt', 'yuv420p', '-movflags', '+faststart', out], { stdio: ['pipe', 'inherit', 'inherit'] });
const frames = Math.round(dur * FPS);
for (let i = 0; i < frames; i++) {
	await p.evaluate((t) => window.render(t), i / FPS);
	const buf = await p.screenshot({ type: 'jpeg', quality: 95 });
	if (!ff.stdin.write(buf)) await new Promise((r) => ff.stdin.once('drain', r));
	if (i % 90 === 0) process.stdout.write(`${i}/${frames} `);
}
ff.stdin.end();
await new Promise((r) => ff.on('close', r));
fs.rmSync(tmp, { recursive: true, force: true });
console.log(`\n${out} — ${dur}s, ${frames} frames`, errs.length ? errs : '');
await b.close();
