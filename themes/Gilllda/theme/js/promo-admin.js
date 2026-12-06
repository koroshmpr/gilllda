/*
 * Promo dashboard (inc/promo/admin.php, flash-admin.php): conditional fields, Jalali date picker, media picker,
 * flash-sale price example and the live campaign preview (an iframe, so phone / desktop layouts are real).
 */
(function () {
	'use strict';

	var A = window.GLPA || {};
	var doc = document;
	var FA = '۰۱۲۳۴۵۶۷۸۹';
	var MONTHS = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];
	var WD = ['یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه', 'شنبه'];

	function fa(s) { return String(s).replace(/\d/g, function (d) { return FA[d]; }); }
	function en(s) { return String(s || '').replace(/[۰-۹]/g, function (d) { return FA.indexOf(d); }).replace(/[٠-٩]/g, function (d) { return d.charCodeAt(0) - 1632; }); }
	function $$(sel, root) { return Array.prototype.slice.call((root || doc).querySelectorAll(sel)); }
	function pad(n) { return n < 10 ? '0' + n : String(n); }
	function money(n) { return fa(Math.round(n).toLocaleString('en-US').replace(/,/g, '٬')); }

	/* ---------- Jalali ⇄ Gregorian ---------- */
	function g2j(gy, gm, gd) {
		var gdm = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
		var gy2 = gm > 2 ? gy + 1 : gy;
		var days = 355666 + 365 * gy + Math.floor((gy2 + 3) / 4) - Math.floor((gy2 + 99) / 100) + Math.floor((gy2 + 399) / 400) + gd + gdm[gm - 1];
		var jy = -1595 + 33 * Math.floor(days / 12053); days %= 12053;
		jy += 4 * Math.floor(days / 1461); days %= 1461;
		if (days > 365) { jy += Math.floor((days - 1) / 365); days = (days - 1) % 365; }
		var jm = days < 186 ? 1 + Math.floor(days / 31) : 7 + Math.floor((days - 186) / 30);
		var jd = 1 + (days < 186 ? days % 31 : (days - 186) % 30);
		return [jy, jm, jd];
	}
	function j2g(jy, jm, jd) {
		jy += 1595;
		var days = -355668 + 365 * jy + Math.floor(jy / 33) * 8 + Math.floor(((jy % 33) + 3) / 4) + jd + (jm < 7 ? (jm - 1) * 31 : (jm - 7) * 30 + 186);
		var gy = 400 * Math.floor(days / 146097); days %= 146097;
		if (days > 36524) { days--; gy += 100 * Math.floor(days / 36524); days %= 36524; if (days >= 365) days++; }
		gy += 4 * Math.floor(days / 1461); days %= 1461;
		if (days > 365) { gy += Math.floor((days - 1) / 365); days = (days - 1) % 365; }
		var gd = days + 1, leap = (gy % 4 === 0 && gy % 100 !== 0) || gy % 400 === 0;
		var ml = [0, 31, leap ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31], gm;
		for (gm = 0; gm < 13 && gd > ml[gm]; gm++) gd -= ml[gm];
		return [gy, gm, gd];
	}
	function jMonthLen(y, m) {
		if (m <= 6) return 31;
		if (m <= 11) return 30;
		var a = j2g(y + 1, 1, 1), b = j2g(y, 12, 1);
		return Math.round((Date.UTC(a[0], a[1] - 1, a[2]) - Date.UTC(b[0], b[1] - 1, b[2])) / 864e5);
	}
	function parseJ(v) {
		var m = en(v).trim().match(/^(\d{4})[\/\-.](\d{1,2})[\/\-.](\d{1,2})$/);
		if (!m) return null;
		var y = +m[1], mo = +m[2], d = +m[3];
		if (y > 1700) { var j = g2j(y, mo, d); y = j[0]; mo = j[1]; d = j[2]; }
		if (mo < 1 || mo > 12 || d < 1 || d > jMonthLen(y, mo)) return null;
		return [y, mo, d];
	}
	function fmtJ(j) { return j[0] + '/' + pad(j[1]) + '/' + pad(j[2]); }
	function todayJ() { return parseJ(A.today) || (function () { var t = new Date(); return g2j(t.getFullYear(), t.getMonth() + 1, t.getDate()); })(); }
	function utcDay(j) { var g = j2g(j[0], j[1], j[2]); return Date.UTC(g[0], g[1] - 1, g[2]); }
	function addDays(j, n) { var t = new Date(utcDay(j) + n * 864e5); return g2j(t.getUTCFullYear(), t.getUTCMonth() + 1, t.getUTCDate()); }
	function human(j) {
		var wd = WD[new Date(utcDay(j)).getUTCDay()];
		var diff = Math.round((utcDay(j) - utcDay(todayJ())) / 864e5);
		var rel = diff === 0 ? 'امروز' : diff === 1 ? 'فردا' : diff === -1 ? 'دیروز' : diff > 0 ? fa(diff) + ' روز دیگر' : fa(-diff) + ' روز پیش';
		return wd + ' ' + fa(j[2]) + ' ' + MONTHS[j[1] - 1] + ' ' + fa(j[0]) + ' · ' + rel;
	}

	/* ---------- date fields + picker ---------- */
	var picker = null, pickFor = null, view = null;
	function showOut(input) {
		var out = input.parentNode.querySelector('.glpa-dt-out');
		if (!out) return;
		var j = parseJ(input.value);
		out.textContent = input.value.trim() === '' ? '' : (j ? human(j) : 'تاریخ نامعتبر است');
		out.classList.toggle('is-bad', !!input.value.trim() && !j);
	}
	function buildPicker() {
		picker = doc.createElement('div');
		picker.className = 'glpa-cal';
		picker.setAttribute('role', 'dialog');
		picker.addEventListener('mousedown', function (e) { e.preventDefault(); });
		picker.addEventListener('click', function (e) {
			var b = e.target.closest('button');
			if (!b) return;
			if (b.dataset.nav) { view[1] += +b.dataset.nav; if (view[1] < 1) { view[1] = 12; view[0]--; } if (view[1] > 12) { view[1] = 1; view[0]++; } render(); return; }
			if (b.dataset.d) { pickFor.value = fmtJ([view[0], view[1], +b.dataset.d]); pickFor.dispatchEvent(new Event('input', { bubbles: true })); hide(); }
			if (b.dataset.clear) { pickFor.value = ''; pickFor.dispatchEvent(new Event('input', { bubbles: true })); hide(); }
		});
		doc.body.appendChild(picker);
	}
	function render() {
		var y = view[0], m = view[1], len = jMonthLen(y, m);
		var first = new Date(utcDay([y, m, 1])).getUTCDay(); // 0 Sun … 6 Sat
		var lead = (first + 1) % 7; // Saturday-first grid
		var sel = parseJ(pickFor.value), t = todayJ();
		var h = '<div class="glpa-cal-h"><button type="button" data-nav="-1" aria-label="ماه قبل">›</button><b>' + MONTHS[m - 1] + ' ' + fa(y) + '</b><button type="button" data-nav="1" aria-label="ماه بعد">‹</button></div><div class="glpa-cal-g">';
		['ش', 'ی', 'د', 'س', 'چ', 'پ', 'ج'].forEach(function (w) { h += '<span class="w">' + w + '</span>'; });
		for (var i = 0; i < lead; i++) h += '<span></span>';
		for (var d = 1; d <= len; d++) {
			var cls = (sel && sel[0] === y && sel[1] === m && sel[2] === d ? ' is-sel' : '') + (t[0] === y && t[1] === m && t[2] === d ? ' is-today' : '');
			h += '<button type="button" data-d="' + d + '" class="' + cls + '">' + fa(d) + '</button>';
		}
		h += '</div><div class="glpa-cal-f"><button type="button" data-clear="1">پاک کردن</button></div>';
		picker.innerHTML = h;
	}
	function show(input) {
		if (!picker) buildPicker();
		pickFor = input;
		var j = parseJ(input.value) || todayJ();
		view = [j[0], j[1]];
		render();
		var r = input.getBoundingClientRect();
		picker.style.top = (window.scrollY + r.bottom + 6) + 'px';
		picker.style.left = (window.scrollX + Math.max(8, r.right - 260)) + 'px';
		picker.hidden = false;
	}
	function hide() { if (picker) picker.hidden = true; }
	doc.addEventListener('focusin', function (e) { if (e.target.classList && e.target.classList.contains('glpa-jdate')) show(e.target); });
	doc.addEventListener('focusout', function (e) { if (e.target.classList && e.target.classList.contains('glpa-jdate')) setTimeout(hide, 120); });
	doc.addEventListener('input', function (e) { if (e.target.classList && e.target.classList.contains('glpa-jdate')) showOut(e.target); });
	doc.addEventListener('click', function (e) {
		var q = e.target.closest('.glpa-quick button');
		if (q) {
			var input = q.closest('.glpa-dt').querySelector('.glpa-jdate');
			input.value = fmtJ(addDays(todayJ(), +q.dataset.days));
			input.dispatchEvent(new Event('input', { bubbles: true }));
		}
		var all = e.target.closest('.glpa-days-all');
		if (all) {
			$$('input', all.parentNode).forEach(function (c) { c.checked = true; });
			all.parentNode.querySelector('input').dispatchEvent(new Event('change', { bubbles: true }));
		}
	});

	/* ---------- conditional sections ---------- */
	function checked(root, sel) { var r = root.querySelector(sel + ':checked'); return r ? r.value : ''; }
	function toggle(nodes, value, attr) {
		nodes.forEach(function (n) { var list = n.getAttribute(attr).split(' '); n.hidden = list.indexOf(value) < 0; });
	}
	function refresh(root) {
		root = root || doc;
		var form = doc.getElementById('glpa-form');
		if (form) {
			var type = checked(form, '[data-type-pick]') || 'popup';
			form.setAttribute('data-type', type);
			toggle($$('[data-show-type]', form), type, 'data-show-type');
			toggle($$('[data-link-show]', form), checked(form, '[data-link-type] input'), 'data-link-show');
			toggle($$('[data-timer-show]', form), checked(form, '[data-timer] input'), 'data-timer-show');
			toggle($$('[data-trigger-show]', form), checked(form, '[data-trigger] input'), 'data-trigger-show');
			var fq = form.querySelector('[data-freq]');
			if (fq) toggle($$('[data-freq-show]', form), fq.value, 'data-freq-show');
		}
		$$('[data-sched]', root).forEach(function (s) {
			var mode = checked(s, '[data-sched-mode] input');
			s.setAttribute('data-mode', mode);
			toggle($$('[data-sched-show]', s), mode, 'data-sched-show');
			schedSummary(s, mode);
		});
		$$('[data-flash]', root).forEach(flashExample);
		var box = doc.getElementById('gl-flash-box');
		if (box) {
			var sw = box.querySelector('input[name="gl_flash[on]"]'), panel = box.querySelector('.gl-ui-panel');
			if (sw && panel) panel.classList.toggle('is-off', !sw.checked);
		}
	}

	/* ---------- «all pages» checkbox ---------- */
	doc.addEventListener('change', function (e) {
		var t = e.target;
		if (!t.closest) return;
		var box = t.closest('.glpa-checks');
		if (box && t.name === 'c[pages][]') {
			var all = box.querySelector('[data-pages-all]');
			if (t === all && t.checked) $$('input', box).forEach(function (c) { if (c !== all) c.checked = false; });
			else if (t !== all && t.checked && all) all.checked = false;
			if (!$$('input:checked', box).length && all) all.checked = true;
		}
	});

	/* ---------- schedule: optional date range of "daily" + live plain-language summary ---------- */
	doc.addEventListener('click', function (e) {
		var tog = e.target.closest('[data-dates-tog]');
		if (!tog) return;
		var box = tog.closest('[data-dates]'), open = !box.classList.contains('is-open');
		box.classList.toggle('is-open', open);
		if (!open) { // collapsing = no date limit: clear the dates so hidden values can't apply
			$$('.glpa-jdate', box).forEach(function (i) { i.value = ''; i.dispatchEvent(new Event('input', { bubbles: true })); });
		} else {
			var first = box.querySelector('.glpa-jdate'); if (first) first.focus();
		}
		box.dispatchEvent(new Event('change', { bubbles: true }));
	});
	function val(s, sel) { var i = s.querySelector(sel); return i ? String(i.value || '').trim() : ''; }
	function schedSummary(s, mode) {
		var out = s.querySelector('[data-sched-sum]');
		if (!out) return;
		var sd = val(s, 'input[name$="[start_d]"]'), ed = val(s, 'input[name$="[end_d]"]'), et = val(s, 'input[name$="[end_t]"]');
		var txt, bad = false;
		if (mode === 'always') txt = 'همیشه';
		else if (mode === 'range') {
			txt = (sd ? 'از ' + fa(sd) : 'از همین حالا') + (ed ? ' تا ' + fa(ed) + (et ? ' ساعت ' + fa(et) : '') : ' — بدون پایان (همیشه فعال)');
		} else {
			var days = $$('.glpa-days input', s).filter(function (c) { return c.checked; }).map(function (c) { return c.nextElementSibling.textContent; });
			var from = val(s, 'input[name$="[from]"]'), to = val(s, 'input[name$="[to]"]');
			bad = !days.length;
			txt = days.length === 7 ? 'هر روز' : days.length ? days.join('، ') : 'هیچ روزی انتخاب نشده — روزهای هفته را انتخاب کنید';
			if (!bad) {
				txt += ' ساعت ' + fa(from || '--:--') + ' تا ' + fa(to || '--:--');
				if (sd) txt += ' · از ' + fa(sd);
				if (ed) txt += ' · تا ' + fa(ed);
			}
		}
		out.textContent = txt;
		out.classList.toggle('is-bad', bad);
	}

	/* ---------- flash price example ---------- */
	function flashExample(wrap) {
		var reg = +wrap.dataset.regular || 0, cur = +wrap.dataset.current || 0;
		var pct = +(wrap.querySelector('[data-flash-pct]') || {}).value || 0;
		var rnd = +(wrap.querySelector('[data-flash-round]') || {}).value || 1000;
		var out = wrap.querySelector('[data-flash-ex]');
		if (!out || !reg) return;
		var p = Math.round(reg * (100 - pct) / 100 / rnd) * rnd;
		var eff = cur && cur < p ? cur : p;
		out.innerHTML = 'نمونه: <del>' + money(reg) + '</del> ← <b>' + money(eff) + '</b> تومان' + (cur && cur <= p ? ' <em>(حراج فعلی ارزان‌تر است؛ درصد را بیشتر کنید)</em>' : '');
	}

	/* ---------- media picker ---------- */
	doc.addEventListener('click', function (e) {
		var pick = e.target.closest('[data-media-pick]'), clear = e.target.closest('[data-media-clear]');
		if (!pick && !clear) return;
		var box = (pick || clear).closest('[data-media]');
		var input = box.querySelector('input[type=hidden]'), thumb = box.querySelector('.glpa-media-thumb'), img = thumb.querySelector('img');
		var del = box.querySelector('[data-media-clear]');
		if (clear) { input.value = ''; thumb.hidden = true; del.hidden = true; input.dispatchEvent(new Event('change', { bubbles: true })); return; }
		if (!window.wp || !wp.media) return;
		var frame = wp.media({ title: 'انتخاب تصویر', button: { text: 'استفاده از این تصویر' }, library: { type: 'image' }, multiple: false });
		frame.on('select', function () {
			var a = frame.state().get('selection').first().toJSON();
			input.value = a.id;
			img.src = (a.sizes && (a.sizes.medium || a.sizes.full) || a).url;
			thumb.hidden = false; del.hidden = false;
			input.dispatchEvent(new Event('change', { bubbles: true }));
		});
		frame.open();
	});

	/* ---------- live preview ---------- */
	var form = doc.getElementById('glpa-form');
	var stage = doc.querySelector('[data-prev-stage]');
	var prevBox = doc.querySelector('[data-prev]');
	var frame = null, timer = null, seq = 0, device = 'desktop';

	function shell(html, type) {
		var f = A.font || '';
		var css = '@font-face{font-family:Peyda;font-weight:400;src:url(' + f + 'PeydaWebFaNum-Regular.woff2) format("woff2")}' +
			'@font-face{font-family:Peyda;font-weight:500;src:url(' + f + 'PeydaWebFaNum-Medium.woff2) format("woff2")}' +
			'@font-face{font-family:Peyda;font-weight:700 900;src:url(' + f + 'PeydaWebFaNum-Bold.woff2) format("woff2")}' +
			'html,body{margin:0;min-height:100%;background:#f6f7f9;font-family:Peyda,Tahoma,sans-serif;color:#102542}' +
			'.fk-h{height:58px;background:#fff;border-bottom:1px solid #eceef1;display:flex;align-items:center;justify-content:space-between;padding:0 28px}' +
			'.fk-h b{font-weight:900;font-size:20px;letter-spacing:.02em}.fk-h i{display:flex;gap:10px}.fk-h i:before,.fk-h i:after{content:"";width:60px;height:10px;border-radius:6px;background:#e5e7eb}' +
			'.fk-c{max-width:1180px;margin:22px auto;padding:0 16px}.fk-l{height:14px;border-radius:7px;background:#e5e7eb;margin:12px 0}.fk-g{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin-top:18px}.fk-g div{aspect-ratio:3/4;border-radius:20px;background:#fff;border:1px solid #eceef1}' +
			'@media(max-width:700px){.fk-g{grid-template-columns:repeat(2,1fr)}.fk-h{padding:0 14px}}';
		var page = '<div class="fk-h"><b>GILLLDA</b><i></i></div><div class="fk-c">' + (type === 'banner' ? html : '') + '<div class="fk-l" style="width:40%"></div><div class="fk-l" style="width:70%"></div><div class="fk-g"><div></div><div></div><div></div><div></div></div></div>';
		var body = type === 'bar' ? html + page : type === 'popup' ? page + html : page;
		return '<!doctype html><html dir="rtl" lang="fa"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="' + A.css + '"><style>' + css + '</style>' +
			'<script>window.GLP=' + JSON.stringify(A.glp || {}) + ';document.addEventListener("click",function(e){if(e.target.closest("a"))e.preventDefault();},true);<\/script></head><body>' + body +
			'<script src="' + A.js + '"><\/script></body></html>';
	}
	function fit() {
		if (!frame || !prevBox) return;
		var w = device === 'mobile' ? 390 : 1280, h = device === 'mobile' ? 760 : 760;
		var avail = prevBox.clientWidth;
		var s = Math.min(1, avail / w);
		frame.style.width = w + 'px';
		frame.style.height = h + 'px';
		frame.style.transform = 'scale(' + s + ')';
		stage.style.height = Math.round(h * s) + 'px';
		stage.style.width = Math.round(w * s) + 'px';
	}
	function preview() {
		if (!form || !stage) return;
		var fd = new FormData(form), my = ++seq;
		fd.delete('action'); fd.delete('_wpnonce');
		fd.append('action', 'gl_pr_preview');
		fd.append('nonce', A.nonce);
		fetch(A.ajax, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (res) {
			if (my !== seq || !res || !res.success) return;
			var d = res.data, type = form.getAttribute('data-type');
			if (!frame) {
				frame = doc.createElement('iframe');
				frame.className = 'glpa-frame';
				frame.setAttribute('title', 'پیش‌نمایش');
				stage.appendChild(frame);
			}
			frame.srcdoc = shell(d.html, type);
			fit();
			var st = doc.querySelector('[data-prev-state]');
			if (st) { st.textContent = d.state || ''; st.classList.toggle('is-on', !!d.on); }
			var cw = form.querySelector('[data-coupon-warn]');
			if (cw) { cw.textContent = d.coupon || ''; cw.hidden = !d.coupon; }
		}).catch(function () { /* ignore */ });
	}
	function queue() { clearTimeout(timer); timer = setTimeout(preview, 350); }
	if (form) {
		form.addEventListener('input', function () { refresh(); queue(); });
		form.addEventListener('change', function () { refresh(); queue(); });
		$$('.glpa-dev button').forEach(function (b) {
			b.addEventListener('click', function () {
				device = b.dataset.dev;
				$$('.glpa-dev button').forEach(function (x) { x.classList.toggle('is-on', x === b); });
				prevBox.setAttribute('data-dev-view', device);
				fit();
			});
		});
		window.addEventListener('resize', fit);
		preview();
		// Leaving with unsaved changes.
		var dirty = false;
		form.addEventListener('input', function () { dirty = true; });
		form.addEventListener('submit', function () { dirty = false; });
		window.addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
	}
	doc.addEventListener('input', function (e) { if (e.target.closest && (e.target.closest('[data-flash]') || e.target.closest('[data-sched]'))) refresh(); });
	doc.addEventListener('change', function (e) { if (e.target.closest && (e.target.closest('[data-flash]') || e.target.closest('#gl-flash-box') || e.target.closest('[data-sched]'))) refresh(); });

	refresh();
	$$('.glpa-jdate').forEach(showOut);
})();
