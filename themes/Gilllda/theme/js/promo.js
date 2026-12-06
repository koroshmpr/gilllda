/*
 * Promo runtime (inc/promo): countdown timers, top bar, popups, banners, coupon copy, stats.
 * No dependencies. Schedules are evaluated here every second in the site timezone (window.GLP.tz = offset in
 * seconds), mirroring gl_pr_sched_state() in inc/promo/core.php, so cached pages switch on/off on time.
 */
(function () {
	'use strict';

	var C = window.GLP || {};
	var TZ = +C.tz || 12600;
	var AJAX = C.ajax || '/wp-admin/admin-ajax.php';
	var MAX = C.max == null ? 1 : +C.max;
	var GAP = (C.gap == null ? 3 : +C.gap) * 60;
	var doc = document, html = doc.documentElement;
	var FA = '۰۱۲۳۴۵۶۷۸۹';

	function fa(s) { return String(s).replace(/\d/g, function (d) { return FA[d]; }); }
	function pad(n) { return n < 10 ? '0' + n : String(n); }
	function now() { return Math.floor(Date.now() / 1000); }
	function $$(sel, root) { return Array.prototype.slice.call((root || doc).querySelectorAll(sel)); }
	function cfgOf(el, attr) { try { return JSON.parse(el.getAttribute(attr || 'data-glp')) || {}; } catch (e) { return {}; } }

	/* ---------- schedule (mirror of gl_pr_sched_state) ---------- */
	function dayStart(ts) { var l = ts + TZ; return l - (((l % 86400) + 86400) % 86400) - TZ; }
	function weekday(ts) { return new Date((ts + TZ) * 1000).getUTCDay(); }
	function state(s, n) {
		if (!s || s.m === 'always') return { on: true, end: 0, next: 0, over: false };
		if (s.e && n >= s.e) return { on: false, end: 0, next: 0, over: true };
		if (s.m === 'range') {
			if (s.s && n < s.s) return { on: false, end: 0, next: s.s, over: false };
			return { on: true, end: s.e || 0, next: 0, over: false };
		}
		if (!s.d || !s.d.length) return { on: false, end: 0, next: 0, over: true };
		var d0 = dayStart(n), next = 0, to = s.t > s.f ? s.t : s.t + 1440;
		for (var k = -1; k <= 8; k++) {
			var day = d0 + k * 86400;
			if (s.d.indexOf(weekday(day + 3600)) < 0) continue;
			var ws = day + s.f * 60, we = day + to * 60;
			if (s.s) { if (we <= s.s) continue; ws = Math.max(ws, s.s); }
			if (s.e) { if (ws >= s.e) continue; we = Math.min(we, s.e); }
			if (n >= ws && n < we) return { on: true, end: we, next: 0, over: false };
			if (ws > n && (!next || ws < next)) next = ws;
		}
		return { on: false, end: 0, next: next, over: !next && !!s.e };
	}

	/* ---------- visitor memory ---------- */
	function load(store, key) { try { return JSON.parse(store.getItem(key) || '{}') || {}; } catch (e) { return {}; } }
	var LS = {}, SS = {};
	try { LS = load(localStorage, 'glp'); SS = load(sessionStorage, 'glp_s'); } catch (e) { /* private mode */ }
	['s', 'x', 'c'].forEach(function (k) { LS[k] = LS[k] || {}; });
	['s', 'v'].forEach(function (k) { SS[k] = SS[k] || {}; });
	function save() {
		try { localStorage.setItem('glp', JSON.stringify(LS)); sessionStorage.setItem('glp_s', JSON.stringify(SS)); } catch (e) { /* ignore */ }
	}
	if (!SS.on) { SS.on = 1; LS.n = (LS.n || 0) + 1; save(); } // visits = sessions

	function audOk(c) {
		var logged = doc.body.classList.contains('logged-in') || +C.user === 1;
		switch (c.aud) {
			case 'new': return (LS.n || 1) <= 1;
			case 'returning': return (LS.n || 1) > 1;
			case 'guest': return !logged;
			case 'user': return logged;
			default: return true;
		}
	}
	var desk = window.matchMedia ? window.matchMedia('(min-width: 1024px)') : { matches: true };
	function devOk(c) { return c.dev === 'mobile' ? !desk.matches : c.dev === 'desktop' ? desk.matches : true; }

	/* ---------- stats ---------- */
	function hit(c, ev) {
		if (!c || !c.id || c.pv) return;
		if (ev === 'v') { if (SS.v[c.id]) return; SS.v[c.id] = 1; save(); }
		try {
			var fd = new FormData();
			fd.append('action', 'gl_promo_hit'); fd.append('id', c.id); fd.append('ev', ev);
			if (navigator.sendBeacon) navigator.sendBeacon(AJAX, fd);
			else fetch(AJAX, { method: 'POST', body: fd, keepalive: true, credentials: 'same-origin' });
		} catch (e) { /* ignore */ }
	}

	/* ---------- timers ---------- */
	var timers = [];
	function initTimer(el) {
		if (el._glt) return;
		var t = { el: el, c: cfgOf(el, 'data-glt'), u: {}, was: el.getAttribute('data-state') };
		$$('[data-u]', el).forEach(function (b) { t.u[b.getAttribute('data-u')] = b; });
		el._glt = t;
		timers.push(t);
		tickTimer(t);
	}
	function tickTimer(t) {
		var n = now(), st = state(t.c.s, n), mode = 'off', target = 0;
		if (st.on && st.end) { mode = 'on'; target = st.end; }
		else if (!st.on && t.c.soon && st.next) { mode = 'soon'; target = st.next; }
		if (mode !== t.was) {
			var ended = t.was === 'on' && !st.on; // an open window without an end date is not an ending
			t.was = mode;
			t.el.setAttribute('data-state', mode);
			if (ended) finish(t);
		}
		if (t.done) return;
		if (mode === 'off') { t.el.hidden = true; return; }
		t.el.hidden = false;
		var left = Math.max(0, target - n);
		var d = Math.floor(left / 86400), h = Math.floor(left % 86400 / 3600), m = Math.floor(left % 3600 / 60), s = left % 60;
		if (t.u.d) { t.u.d.textContent = fa(d); t.u.d.parentNode.hidden = d === 0; }
		if (t.u.h) t.u.h.textContent = fa(pad(h));
		if (t.u.m) t.u.m.textContent = fa(pad(m));
		if (t.u.s) t.u.s.textContent = fa(pad(s));
	}
	// At most one automatic reload per page a minute, so a stale or mismatched timer can never loop.
	function reloadOk() {
		try {
			var k = 'glt_rl:' + location.pathname, last = +sessionStorage.getItem(k) || 0;
			if (now() - last < 60) return false;
			sessionStorage.setItem(k, String(now()));
		} catch (err) { /* private mode: allow */ }
		return true;
	}
	function finish(t) {
		t.done = true;
		t.el.hidden = false;
		t.el.classList.add('is-done');
		t.el.dispatchEvent(new CustomEvent('glp:end', { bubbles: true }));
		if (t.c.reload && reloadOk()) { setTimeout(function () { location.reload(); }, 3000); return; }
		setTimeout(function () { t.done = false; t.el.classList.remove('is-done'); tickTimer(t); }, 4000);
	}

	/* ---------- top bars ---------- */
	function measureBars() {
		var h = 0;
		$$('.glp-bars .glp-bar').forEach(function (b) { if (!b.hidden && b.offsetParent !== null) h += b.offsetHeight; });
		html.style.setProperty('--glp-bar', h + 'px');
		html.classList.toggle('glp-has-bar', h > 0);
	}
	// One bar at a time: the first eligible bar in priority order (server order); the rest wait their turn.
	function barOk(b) {
		var c = b._c;
		return !!c && (c.pv || (state(c.s, now()).on && audOk(c) && devOk(c) && !LS.x[c.id] && !b._x));
	}
	function pickBar() {
		var shown = false;
		$$('.glp-bar[data-glp]').forEach(function (b) {
			var ok = !shown && barOk(b);
			if (ok) shown = true;
			if (ok && b.hidden) hit(b._c, 'v');
			b.hidden = !ok;
		});
		measureBars();
	}
	function initBars() {
		$$('.glp-bar[data-glp]').forEach(function (b) {
			b._c = cfgOf(b);
			b.hidden = true;
			var c = b._c;
			var x = b.querySelector('[data-glp-close]');
			if (x) x.addEventListener('click', function () {
				b._x = 1; if (!c.pv) { LS.x[c.id] = now(); save(); } hit(c, 'x'); pickBar();
			});
		});
		pickBar();
		window.addEventListener('resize', measureBars, { passive: true });
	}

	/* ---------- banners ---------- */
	function evalBanner(el) {
		var c = el._c, ok = c.pv || (state(c.s, now()).on && audOk(c));
		if (ok === !el.hidden) return;
		el.hidden = !ok;
	}
	function initBanners() {
		var io = 'IntersectionObserver' in window ? new IntersectionObserver(function (es) {
			es.forEach(function (e) { if (e.isIntersecting && !e.target.hidden) { hit(e.target._c, 'v'); io.unobserve(e.target); } });
		}, { threshold: 0.5 }) : null;
		$$('.glp-banner[data-glp]').forEach(function (el) {
			el._c = cfgOf(el);
			evalBanner(el);
			if (io) io.observe(el);
		});
	}

	/* ---------- popups ---------- */
	var opened = 0, current = null, lastFocus = null;
	function eligible(c) {
		if (c.pv) return true;
		if (!state(c.s, now()).on || !audOk(c) || !devOk(c) || LS.c[c.id]) return false;
		var last = LS.s[c.id];
		if (c.fq === 'once' && last) return false;
		if (c.fq === 'session' && SS.s[c.id]) return false;
		if (c.fq === 'days' && last && now() - last < (c.fd || 1) * 86400) return false;
		return true;
	}
	function focusables(root) {
		return $$('a[href],button:not([disabled]),input,select,textarea,[tabindex]:not([tabindex="-1"])', root).filter(function (e) { return e.offsetParent !== null; });
	}
	function onKey(e) {
		if (!current) return;
		if (e.key === 'Escape') { close(current, true); return; }
		if (e.key !== 'Tab' || current.c.pos === 'corner') return;
		var f = focusables(current.dialog);
		if (!f.length) return;
		if (e.shiftKey && doc.activeElement === f[0]) { e.preventDefault(); f[f.length - 1].focus(); }
		else if (!e.shiftKey && doc.activeElement === f[f.length - 1]) { e.preventDefault(); f[0].focus(); }
	}
	function open(p) {
		if (current || (opened >= MAX && !p.c.pv)) return;
		if (!p.c.pv && SS.last && now() - SS.last < GAP) return;
		if (!eligible(p.c)) return;
		current = p; opened++;
		p.el.hidden = false;
		lastFocus = doc.activeElement;
		var corner = p.el.classList.contains('glp-pos-corner');
		p.c.pos = corner ? 'corner' : '';
		if (!corner) html.classList.add('glp-lock');
		requestAnimationFrame(function () { requestAnimationFrame(function () { p.el.classList.add('is-open'); }); });
		setTimeout(function () { try { p.dialog.focus({ preventScroll: true }); } catch (e) { p.dialog.focus(); } }, 60);
		if (!p.c.pv) { LS.s[p.c.id] = now(); SS.s[p.c.id] = 1; SS.last = now(); save(); }
		hit(p.c, 'v');
		doc.addEventListener('keydown', onKey);
	}
	function close(p, byUser) {
		p.el.classList.remove('is-open');
		html.classList.remove('glp-lock');
		doc.removeEventListener('keydown', onKey);
		setTimeout(function () { p.el.hidden = true; }, 450);
		if (byUser) hit(p.c, 'x');
		if (lastFocus && lastFocus.focus) { try { lastFocus.focus({ preventScroll: true }); } catch (e) { /* ignore */ } }
		current = null;
	}
	function arm(p) {
		var c = p.c, fired = false, t = null, lastY = window.scrollY, lastT = Date.now(), start = Date.now();
		function off() {
			clearTimeout(t);
			window.removeEventListener('scroll', onScroll);
			doc.removeEventListener('mouseout', onOut);
		}
		function go() { if (fired) return; fired = true; off(); open(p); }
		function onScroll() {
			var y = window.scrollY, max = Math.max(1, doc.documentElement.scrollHeight - window.innerHeight);
			if (c.trg === 'scroll' && y / max * 100 >= (c.sc || 40)) go();
			if (c.trg === 'exit' && !desk.matches) { // phones: a fast scroll up after reading a while
				var dt = Date.now() - lastT;
				if (Date.now() - start > 12000 && lastY - y > 140 && dt < 350 && y > 300) go();
				lastY = y; lastT = Date.now();
			}
		}
		function onOut(e) { if (!e.relatedTarget && e.clientY <= 4) go(); }
		if (c.trg === 'delay') t = setTimeout(go, (c.dl || 0) * 1000);
		if (c.trg === 'scroll' || c.trg === 'exit') window.addEventListener('scroll', onScroll, { passive: true });
		if (c.trg === 'exit') {
			if (desk.matches) doc.addEventListener('mouseout', onOut);
			t = setTimeout(go, 45000); // never-leaving readers still see it once
		}
	}
	function initPopups() {
		var list = $$('.glp-pop[data-glp]').map(function (el) {
			var p = { el: el, c: cfgOf(el), dialog: el.querySelector('.glp-dialog') };
			$$('[data-glp-close]', el).forEach(function (b) { b.addEventListener('click', function () { close(p, true); }); });
			return p;
		});
		list.sort(function (a, b) { return (b.c.pr || 0) - (a.c.pr || 0); });
		var pv = list.filter(function (p) { return p.c.pv; })[0];
		if (pv) { setTimeout(function () { open(pv); }, 300); return; }
		list.forEach(function (p) { if (eligible(p.c)) arm(p); });
	}

	/* ---------- clicks + coupon copy ---------- */
	doc.addEventListener('click', function (e) {
		var copy = e.target.closest && e.target.closest('[data-glp-copy]');
		if (copy) {
			var code = copy.getAttribute('data-glp-copy');
			var done = function () { copy.classList.add('is-copied'); setTimeout(function () { copy.classList.remove('is-copied'); }, 2200); };
			if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(code).then(done, done);
			else { var ta = doc.createElement('textarea'); ta.value = code; ta.style.position = 'fixed'; ta.style.opacity = '0'; doc.body.appendChild(ta); ta.select(); try { doc.execCommand('copy'); } catch (er) { /* ignore */ } ta.remove(); done(); }
			return;
		}
		var a = e.target.closest && e.target.closest('[data-glp-click]');
		if (a) {
			var host = a.closest('[data-glp]');
			if (!host) return;
			var c = host._c || cfgOf(host);
			hit(c, 'c');
			if (c.tp === 'popup' && !c.pv) { LS.c[c.id] = 1; save(); }
		}
	});

	/* ---------- boot ---------- */
	function boot() {
		$$('[data-glt]').forEach(initTimer);
		initBars();
		initBanners();
		initPopups();
		var n = 0;
		setInterval(function () {
			timers.forEach(tickTimer);
			if (++n % 20 === 0) {
				pickBar();
				$$('.glp-banner[data-glp]').forEach(function (b) { if (b._c) evalBanner(b); });
			}
		}, 1000);
		// Timers that arrive later (AJAX-loaded product cards).
		if ('MutationObserver' in window) {
			new MutationObserver(function (ms) {
				ms.forEach(function (m) {
					m.addedNodes && Array.prototype.forEach.call(m.addedNodes, function (nd) {
						if (nd.nodeType !== 1) return;
						if (nd.hasAttribute('data-glt')) initTimer(nd);
						$$('[data-glt]', nd).forEach(initTimer);
					});
				});
			}).observe(doc.body, { childList: true, subtree: true });
		}
	}
	window.GLPromo = { state: state, initTimer: initTimer };
	if (doc.readyState === 'loading') doc.addEventListener('DOMContentLoaded', boot); else boot();
})();
