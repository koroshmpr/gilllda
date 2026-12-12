/* Gilllda product landing — 3D scroll story (layout "3d"). Vanilla, no dependencies.
 *
 * The section [data-3d] is N viewports tall; its stage is sticky. Scroll progress is split into
 * chapters ([data-ch], weighted by data-w) and each frame derives a pose for the bag:
 *   intro  → bag beside the title, floating
 *   turn   → full 360° turntable; benefit callouts pop up one after another
 *   inside → tilts forward to the top shot, then the inside shot
 *   colors → steps through every colour set (or the one the visitor picked)
 *   end    → lands next to the price card
 * Turntable = the product's angle shots (front 0°, 3/4 45°, side 90°, back 180°; 180–360° mirrored)
 * cross-faded while each one keeps rotating in real CSS 3D, so it reads as one turning object.
 * With a .glb model set, a WebGL canvas (js/landing-gl.min.js) takes over the turning parts.
 */
(function () {
	'use strict';

	var root = document.querySelector('[data-3d]');
	if (!root || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

	var $ = function (s, c) { return (c || root).querySelector(s); };
	var $$ = function (s, c) { return Array.prototype.slice.call((c || root).querySelectorAll(s)); };
	var clamp = function (v, a, b) { return v < a ? a : v > b ? b : v; };
	var lerp = function (a, b, t) { return a + (b - a) * t; };
	var smooth = function (a, b, v) { var t = clamp((v - a) / (b - a), 0, 1); return t * t * (3 - 2 * t); };
	var ease = function (t) { return t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2; };

	/* ---------- chapters ---------- */
	var chapters = [], total = 0;
	$$('[data-ch]').forEach(function (el) {
		var w = parseFloat(el.dataset.w) || 1;
		chapters.push({ el: el, key: el.dataset.ch, w: w, start: total });
		total += w;
	});
	var rail = {};
	$$('[data-rail]').forEach(function (li) { rail[li.dataset.rail] = li; });
	var calls = $$('[data-call]');

	/* ---------- object ---------- */
	var rig = $('[data-rig]'), obj = $('[data-obj]'), ghost = $('[data-ghost]');
	var sets = $$('[data-set]').map(function (el) {
		var frames = $$('img[data-a]', el).map(function (img) { return { img: img, a: +img.dataset.a, o: -1, t: '' }; });
		frames.sort(function (x, y) { return x.a - y.a; });
		return { el: el, frames: frames, o: -1 };
	});
	if (!sets.length) return;
	var special = { top: $('[data-sp="top"]'), inside: $('[data-sp="inside"]') };
	var hasBack = sets[0].frames.some(function (f) { return f.a === 180; });
	var swatches = $$('[data-set-btn]');
	var colors = swatches.map(function (b) { return b.style.getPropertyValue('--c').trim(); });
	var pinned = -1;

	root.style.setProperty('--lp3-h', String(total + 1));
	root.classList.add('is-live');

	/* ---------- frame selection: angle → frame opacities / residual rotation ---------- */
	function paintSet(set, angle, weight) {
		var a = ((angle % 360) + 360) % 360;
		var mirror = a > 180, b = mirror ? 360 - a : a, sign = mirror ? -1 : 1;
		var F = set.frames, n = F.length, i = 0, out = [];
		for (var k = 0; k < n; k++) { out[k] = 0; if (F[k].a <= b) i = k; }
		var rot = [];
		if (n === 1) {
			out[0] = 1;
			rot[0] = Math.sin(a * Math.PI / 180) * 32; // single shot: fake the turn with a sway
		} else if (i === n - 1) {
			out[i] = 1;
			rot[i] = sign * clamp(b - F[i].a, -40, 40);
		} else {
			var span = F[i + 1].a - F[i].a, t = (b - F[i].a) / span;
			var s = smooth(0.36, 0.64, t), k2 = Math.min(30, span * 0.5);
			out[i] = 1 - s; out[i + 1] = s;
			rot[i] = sign * t * k2;
			rot[i + 1] = sign * (t - 1) * k2;
		}
		for (var j = 0; j < n; j++) {
			var f = F[j], o = out[j] * weight;
			if (Math.abs(o - f.o) > 0.002) {
				// hidden frames leave the GPU (no layer, no raster) instead of sitting there at opacity 0
				if ((o > 0) !== (f.o > 0)) f.img.style.visibility = o > 0 ? '' : 'hidden';
				f.img.style.opacity = o.toFixed(3); f.o = o;
			}
			if (o > 0) {
				// mirror only the in-between angles; front and back stay true (logos, clasps)
				var flip = mirror && f.a > 0 && f.a < 180 ? ' scaleX(-1)' : '';
				var tr = 'rotateY(' + (rot[j] || 0).toFixed(2) + 'deg)' + flip;
				if (tr !== f.t) { f.img.style.transform = tr; f.t = tr; }
			}
		}
		if (Math.abs(weight - set.o) > 0.002) { set.el.style.opacity = weight.toFixed(3); set.o = weight; }
	}

	/* ---------- poses ---------- */
	var wide = false, vw = 0, vh = 0;
	function measure() {
		// phones resize the viewport when the address bar hides/shows; re-posing on that makes the bag jump
		if (vw && innerWidth === vw && Math.abs(innerHeight - vh) < 160 && matchMedia('(pointer: coarse)').matches) return false;
		vw = innerWidth; vh = innerHeight; wide = vw >= 1024; return true;
	}
	measure();
	function pose(key) {
		if (wide) {
			switch (key) {
				case 'intro': return { x: -0.2 * vw, y: 0.02 * vh, s: 1 };
				case 'turn': return { x: 0, y: 0.04 * vh, s: 1.02 };
				default: return { x: -0.17 * vw, y: 0.02 * vh, s: 1 };
			}
		}
		return fit[key] || fit._ || { x: 0, y: -0.15 * vh, s: 0.92 };
	}

	/* Phones: fit the bag into the free band between each chapter's texts, so it never runs into
	   the title or the cards on short or tall screens. */
	var fit = {};
	function fitPhone() {
		fit = {};
		if (wide || !rig) return;
		var rw = rig.offsetWidth || 1, headTop = (parseFloat(getComputedStyle(root).getPropertyValue('--lp3-top')) || 96) + (parseFloat(getComputedStyle(document.body).getPropertyValue('--lp-ab')) || 0);
		var box = function (el) { if (!el) return null; var r = el.getBoundingClientRect(), o = root.querySelector('.lp3__sticky').getBoundingClientRect(); return { t: r.top - o.top, b: r.bottom - o.top }; };
		var band = function (top, bottom, maxS) {
			var h = Math.max(120, bottom - top - 16);
			var s = Math.min(maxS, h / (rw * 0.9));
			return { x: 0, y: (top + bottom) / 2 - vh / 2 + rw * s * 0.03, s: s };
		};
		chapters.forEach(function (c) {
			var top = headTop, bottom = vh - 24, el = c.el, t;
			if (c.key === 'intro') {
				t = box(el.querySelector('.lp-wrap'));
				if (t) bottom = t.t;
			} else if (c.key === 'turn') {
				t = box(el.querySelector('.lp3__label'));
				if (t) top = t.b + 8;
				calls.forEach(function (k) { var r = box(k); if (r) bottom = Math.min(bottom, r.t); });
			} else {
				t = box(el.querySelector('.lp3__panel, .lp3__card'));
				if (t) bottom = t.t - 4;
			}
			fit[c.key] = band(top, bottom, c.key === 'turn' ? 1.1 : 1);
		});
	}

	/* ---------- state from scroll ---------- */
	// progress = what is drawn; target = where the scroll is. Drawing eases toward the scroll
	// (frame-rate independent), so wheel steps and flicks turn into one continuous, buttery motion.
	var progress = -1, target = 0, lastT = 0;
	var touch = matchMedia('(pointer: coarse)').matches; // native touch scrolling is already smooth: no extra easing
	function readScroll(now) {
		var r = root.getBoundingClientRect();
		var range = root.offsetHeight - vh;
		target = range > 0 ? clamp(-r.top / range, 0, 1) : 0;
		if (progress < 0 || touch || Math.abs(target - progress) > 0.5) { progress = target; lastT = now; return false; }
		var dt = Math.min(64, now - (lastT || now)); lastT = now;
		var k = 1 - Math.pow(1 - 0.32, dt / 16.67);
		progress += (target - progress) * k;
		if (Math.abs(target - progress) < 0.00015) progress = target;
		return progress !== target;
	}

	function state() {
		var pos = progress * total, ci = chapters.length - 1;
		for (var i = 0; i < chapters.length; i++) {
			if (pos < chapters[i].start + chapters[i].w) { ci = i; break; }
		}
		var ch = chapters[ci], t = clamp((pos - ch.start) / ch.w, 0, 1);
		var prev = chapters[ci - 1];
		var p0 = prev ? pose(prev.key) : pose(ch.key), p1 = pose(ch.key), m = smooth(0, 0.3, t);
		var st = {
			ci: ci, key: ch.key, t: t,
			x: lerp(p0.x, p1.x, m), y: lerp(p0.y, p1.y, m), s: lerp(p0.s, p1.s, m),
			angle: 0, rx: 0, set: pinned >= 0 ? pinned : 0, setTo: -1, mix: 0, top: 0, inside: 0, photo: 0
		};
		switch (ch.key) {
			case 'intro':
				st.angle = -18 * smooth(0.4, 1, t);
				break;
			case 'turn':
				// near-linear: the bag turns evenly with the scroll (an ease here crammed the turn into the middle)
				var u = clamp((t - 0.04) / 0.92, 0, 1); u = u * 0.85 + smooth(0, 1, u) * 0.15;
				// no back shot: show both sides (0 → 90 → 0 → -90 → 0) instead of a full turn
				st.angle = hasBack ? -18 + 378 * u : -18 * (1 - u) + 90 * Math.sin(u * Math.PI * 2);
				break;
			case 'inside':
				st.top = special.top ? smooth(0.12, 0.24, t) * (1 - (special.inside ? smooth(0.52, 0.62, t) : 0)) : 0;
				st.inside = special.inside ? smooth(special.top ? 0.52 : 0.12, special.top ? 0.62 : 0.24, t) : 0;
				st.inside *= 1 - smooth(0.88, 0.97, t);
				st.top *= 1 - smooth(0.88, 0.97, t);
				st.rx = 14 * st.top;
				st.s *= 1 + 0.08 * st.inside;
				st.photo = 1;
				break;
			case 'colors':
				st.photo = 1;
				if (pinned >= 0) {
					st.angle = 28 * Math.sin(t * Math.PI);
				} else {
					var n = sets.length, f = clamp(t * n, 0, n - 0.0001), idx = Math.floor(f), v = f - idx;
					st.set = idx;
					if (idx < n - 1) { st.setTo = idx + 1; st.mix = smooth(0.78, 1, v); }
					st.angle = 35 * Math.sin(v * Math.PI);
				}
				break;
			case 'end':
				// coming from the colour carousel: glide back to the chosen (or first) colour
				var prevKey = prev && prev.key;
				if (prevKey === 'colors' && pinned < 0 && sets.length > 1) {
					st.set = sets.length - 1; st.setTo = 0; st.mix = smooth(0, 0.25, t);
				}
				st.angle = -32 * ease(smooth(0.05, 0.6, t)) + (st.mix > 0 && st.mix < 1 ? 50 * Math.sin(st.mix * Math.PI) : 0);
				break;
		}
		return st;
	}

	/* ---------- render ---------- */
	var lastCi = -1, lastCall = -2, lastTint = '', lastLx = '', tilt = { x: 0, y: 0, tx: 0, ty: 0 }, gl = null, glFit = 0;
	var intro = $('.lp3__intro .lp-wrap');

	function render() {
		var st = state();

		// chapters + rail
		if (st.ci !== lastCi) {
			chapters.forEach(function (c, i) {
				c.el.classList.toggle('is-on', i === st.ci);
				var li = rail[c.key];
				if (li) { li.classList.toggle('is-on', i === st.ci); li.classList.toggle('is-done', i < st.ci); }
			});
			lastCi = st.ci;
		}
		if (intro) {
			var it = st.key === 'intro' ? st.t : 1;
			intro.style.setProperty('--io', (1 - smooth(0.55, 0.95, it)).toFixed(3));
			intro.style.setProperty('--ix', (-70 * smooth(0.4, 1, it)).toFixed(1) + 'px');
		}
		var callOn = st.key === 'turn' && calls.length ? Math.min(calls.length - 1, Math.floor(clamp((st.t - 0.08) / 0.86, 0, 0.9999) * calls.length)) : -1;
		if (st.key === 'turn' && st.t < 0.08) callOn = -1;
		if (callOn !== lastCall) {
			calls.forEach(function (c, i) { c.classList.toggle('is-on', wide ? i <= callOn && i > callOn - 2 : i === callOn); });
			lastCall = callOn;
		}

		// colour tint
		var cIdx = st.mix > 0.5 && st.setTo >= 0 ? st.setTo : st.set;
		var tint = st.key === 'colors' || st.key === 'end' || pinned >= 0 ? (colors[cIdx] || '') : '';
		if (tint !== lastTint) { root.style.setProperty('--lp3-tint', tint || 'var(--lp-accent)'); lastTint = tint; }
		if (st.key === 'colors') swatches.forEach(function (b, i) { b.classList.toggle('is-current', i === cIdx); });

		// pointer tilt (desktop) eases toward its target
		tilt.x += (tilt.tx - tilt.x) * 0.08; tilt.y += (tilt.ty - tilt.y) * 0.08;
		var settling = Math.abs(tilt.tx - tilt.x) + Math.abs(tilt.ty - tilt.y) > 0.02;

		rig.style.transform = 'translate3d(' + st.x.toFixed(1) + 'px,' + st.y.toFixed(1) + 'px,0) scale(' + st.s.toFixed(3) + ')';
		obj.style.transform = 'rotateX(' + (st.rx + tilt.y).toFixed(2) + 'deg) rotateY(' + tilt.x.toFixed(2) + 'deg)';
		var lx = Math.round(st.x / 8) * 8 + 'px';
		if (lx !== lastLx) { root.style.setProperty('--lx', lx); lastLx = lx; }
		if (ghost) ghost.style.setProperty('--gx', ((progress - 0.35) * 70).toFixed(2) + 'vw');

		// photos
		var sp = Math.max(st.top, st.inside);
		sets.forEach(function (set, i) {
			var w = 0;
			if (i === st.set) w = st.setTo >= 0 ? 1 - st.mix : 1;
			else if (i === st.setTo) w = st.mix;
			if (i === 0 || i === st.set || i === st.setTo || set.o > 0) paintSet(set, st.angle, w * (1 - sp));
		});
		if (special.top) { special.top.style.opacity = st.top.toFixed(3); special.top.style.visibility = st.top > 0 ? '' : 'hidden'; }
		if (special.inside) { special.inside.style.opacity = st.inside.toFixed(3); special.inside.style.visibility = st.inside > 0 ? '' : 'hidden'; }

		// WebGL model: turning parts in 3D, inside/colours from the photos
		if (gl) {
			var ph = st.photo ? 1 : 0;
			root.style.setProperty('--ph-o', String(ph));
			root.style.setProperty('--gl-o', String(1 - ph));
			gl.canvas.style.transform = rig.style.transform;
			gl.ctl.render({ angle: st.angle, rx: tilt.y * 0.6, fit: glFit });
		}
		return settling;
	}

	/* ---------- render on demand: scroll / resize / pointer / pick, only while on screen ---------- */
	var visible = true, raf = 0;
	function frame(now) {
		raf = 0;
		if (!visible) { lastT = 0; return; }
		var easing = readScroll(now || performance.now());
		var moving = render() || easing;
		if (moving) raf = requestAnimationFrame(frame); else lastT = 0;
	}
	function kick() { if (!raf) raf = requestAnimationFrame(frame); }
	if ('IntersectionObserver' in window) {
		new IntersectionObserver(function (es) {
			visible = es[0].isIntersecting;
			kick();
		}).observe(root);
	}
	addEventListener('scroll', kick, { passive: true });
	addEventListener('resize', function () { if (measure()) { fitPhone(); fitGl(); kick(); } }, { passive: true });
	fitPhone();
	if (document.fonts && document.fonts.ready) document.fonts.ready.then(function () { fitPhone(); kick(); });
	kick();

	if (matchMedia('(hover: hover) and (min-width: 1024px)').matches) {
		addEventListener('pointermove', function (e) {
			tilt.tx = (e.clientX / vw - 0.5) * 14;
			tilt.ty = -(e.clientY / vh - 0.5) * 8;
			kick();
		}, { passive: true });
	}

	/* ---------- colours: swatches pin a set; the buy form's colour does too ---------- */
	function pin(i) {
		pinned = i;
		swatches.forEach(function (b, j) { b.classList.toggle('is-active', j === i); });
		kick();
	}
	swatches.forEach(function (b, i) { b.addEventListener('click', function () { pin(i); }); });
	var form = document.querySelector('[data-buy-form]');
	if (form) {
		form.addEventListener('change', function (e) {
			var r = e.target;
			if (!r || r.type !== 'radio') return;
			swatches.forEach(function (b, i) { if (b.dataset.pick === r.name && b.dataset.value === r.value) pin(i); });
		});
	}

	/* ---------- optional WebGL model ---------- */
	function fitGl() {
		if (rig) glFit = rig.offsetWidth * 0.95;
		if (gl) gl.ctl.resize();
	}
	var canvas = $('[data-gl]');
	function supportsGl() {
		try { var c = document.createElement('canvas'); return !!(c.getContext('webgl2') || c.getContext('webgl')); } catch (e) { return false; }
	}
	if (canvas && root.dataset.model && root.dataset.glSrc && supportsGl()) {
		var start = function () {
			var s = document.createElement('script');
			s.src = root.dataset.glSrc;
			s.async = true;
			s.onload = function () {
				if (!window.GLLP3D) return;
				window.GLLP3D.mount(canvas, root.dataset.model).then(function (ctl) {
					gl = { ctl: ctl, canvas: canvas };
					fitGl();
					root.classList.add('has-gl');
					kick();
				}).catch(function () { /* keep the photo turntable */ });
			};
			document.head.appendChild(s);
		};
		if (document.readyState === 'complete') setTimeout(start, 200);
		else addEventListener('load', function () { setTimeout(start, 200); });
	}
})();

/* ---------- the rest of the 3D landing as a journey ----------
 * 1) Sections after the story are stacked cards: each one is sticky at its own bottom edge
 *    (top = viewport − height, so tall sections still scroll fully), and the next slides up over it
 *    while it recedes (scale + dim).
 * 2) In-page links (header, CTAs, buy bar) don't smooth-scroll through the whole 3D story:
 *    a curtain slides up, the page jumps, the curtain slides away — like changing slides.
 */
(function () {
	'use strict';
	var html = document.documentElement;
	if (!html.classList.contains('lp-is3d')) return;
	var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	var main = document.getElementById('lp-main');
	if (!main) return;

	var panels = Array.prototype.slice.call(main.querySelectorAll(':scope > .lp-section, :scope > .lp-final'));
	// zero-height markers keep the natural (un-stuck) position of every panel for anchor jumps
	panels.forEach(function (el, i) {
		var mark = document.createElement('i');
		mark.className = 'lp-mark';
		mark.setAttribute('aria-hidden', 'true');
		el.parentNode.insertBefore(mark, el);
		el._mark = mark;
	});

	// Phones: no stacked cards. Every sticky card (and its dimmer) is a full-screen GPU layer; on a phone at
	// 3× density that is hundreds of MB and the scroll stutters. Sections just scroll, with their reveals.
	var coarse = matchMedia('(pointer: coarse)').matches;
	if (!reduce && panels.length && !coarse) {
		html.classList.add('lp-stack');
		// stacking order only for the cards (a z-index above the animated marquee promotes every later section to a GPU layer)
		panels.forEach(function (el, i) { el.style.zIndex = String(3 + i); });
		var vh = innerHeight;
		var lastW = innerWidth;
		var place = function (e) {
			if (e && e.type === 'resize' && coarse && innerWidth === lastW && Math.abs(innerHeight - vh) < 160) return;
			lastW = innerWidth;
			vh = innerHeight;
			// only cards that fit one screen stay put while the next slides over; taller ones just scroll
			// (freezing half-read content under the cursor feels like a jump)
			panels.forEach(function (el) { el.classList.toggle('is-stack', el.offsetHeight <= vh + 2); });
			tick();
		};
		var raf = 0;
		var tick = function () {
			raf = 0;
			for (var i = 0; i < panels.length - 1; i++) {
				var el = panels[i];
				if (!el.classList.contains('is-stack')) continue;
				var nt = panels[i + 1].getBoundingClientRect().top;
				var c = nt >= vh * 0.6 ? 0 : nt <= 0 ? 1 : 1 - nt / (vh * 0.6);
				c = Math.round(c * 50) / 50;
				if (c === el._c) continue;
				el._c = c;
				el.style.setProperty('--dim', (0.55 * c).toFixed(2));
			}
		};
		addEventListener('scroll', function () { if (!raf) raf = requestAnimationFrame(tick); }, { passive: true });
		addEventListener('resize', place, { passive: true });
		if ('ResizeObserver' in window) {
			var ro = new ResizeObserver(function () { place(); });
			panels.forEach(function (el) { ro.observe(el); });
		}
		place();
	}

	/* curtain transition for in-page links */
	var curtain = document.createElement('div');
	curtain.className = 'lp-curtain';
	curtain.setAttribute('aria-hidden', 'true');
	curtain.innerHTML = '<span></span>';
	document.body.appendChild(curtain);
	var busy = false;

	function targetY(el) {
		var ref = el._mark || el;
		var y = ref.getBoundingClientRect().top + scrollY;
		var head = parseFloat(getComputedStyle(html).scrollPaddingTop) || 0;
		return Math.max(0, el.classList.contains('lp3') ? y : y - (el._mark ? 0 : head));
	}

	document.addEventListener('click', function (e) {
		var a = e.target.closest && e.target.closest('a[href^="#"]');
		if (!a || e.defaultPrevented || e.metaKey || e.ctrlKey) return;
		var id = a.getAttribute('href').slice(1);
		var el = id && document.getElementById(id);
		if (!el) return;
		e.preventDefault();
		var y = targetY(el);
		if (Math.abs(y - scrollY) < innerHeight * 1.2 || reduce || busy) {
			window.scrollTo({ top: y, behavior: reduce ? 'auto' : 'smooth' });
			return;
		}
		busy = true;
		curtain.className = 'lp-curtain is-in';
		setTimeout(function () {
			html.style.scrollBehavior = 'auto';
			window.scrollTo(0, y);
			html.style.scrollBehavior = '';
			requestAnimationFrame(function () {
				curtain.className = 'lp-curtain is-out';
				el.classList.add('lp-arrive');
				setTimeout(function () { curtain.className = 'lp-curtain'; el.classList.remove('lp-arrive'); busy = false; }, 650);
			});
		}, 420);
	});
})();
