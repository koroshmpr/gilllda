/**
 * Gilllda stories — rail + full-screen viewer (no dependencies). Data from inc/stories/stories.php.
 *
 * Seen state: localStorage `gl_st_seen` = { d: 'YYYY-MM-DD' (site day), k: { frameKey: 1 } }; a new site day
 * clears it, so every circle has a red ring again tomorrow. Circles whose frames were all seen today get a grey
 * ring and move to the end of the rail.
 *
 * Viewer: text is RTL but the movement follows the Instagram habit — tap the right part → next, the left third →
 * back, bars fill left to right; hold → pause; swipe left → next circle, right → previous; swipe down → close;
 * swipe up → open the link. Keys: → next, ← back, Space pause, Esc close.
 *
 * Stats (inc/stories/stats.php): events are queued and sent in batches with sendBeacon to cfg.ev —
 * o = circle opened, d = circle watched to the end (key = group id), v = item seen once per page view,
 * c = button tapped (key = item key «group.id»). A tap also sets cookie gl_st_src for order attribution.
 */
(function () {
	'use strict';

	var root = document.querySelector('[data-gl-st]');
	if (!root) {
		return;
	}
	var cfgEl = root.querySelector('.gl-st__cfg');
	var cfg;
	try {
		cfg = JSON.parse(cfgEl.textContent);
	} catch (e) {
		return;
	}

	var STORE = 'gl_st_seen';
	var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	var data = null; // { d, groups: [{ id, title, thumb, badge, frames: [...] }] }
	var loading = null;

	/* ---------------------------------------------------------------- day + seen */

	function today() {
		return new Date(Date.now() + (cfg.tz || 0) * 1000).toISOString().slice(0, 10);
	}

	function readSeen() {
		var s;
		try {
			s = JSON.parse(localStorage.getItem(STORE) || 'null');
		} catch (e) {
			s = null;
		}
		if (!s || s.d !== today() || typeof s.k !== 'object') {
			s = { d: today(), k: {} };
		}
		return s;
	}

	var seen = readSeen();

	function markSeen(key) {
		if (!key) {
			return;
		}
		if (seen.d !== today()) {
			seen = { d: today(), k: {} };
		}
		if (seen.k[key]) {
			return;
		}
		seen.k[key] = 1;
		try {
			localStorage.setItem(STORE, JSON.stringify(seen));
		} catch (e) {}
	}

	function keysOf(id) {
		if (data) {
			for (var i = 0; i < data.groups.length; i++) {
				if (data.groups[i].id === id) {
					return data.groups[i].frames.map(function (f) {
						return f.k;
					});
				}
			}
		}
		return (cfg.keys && cfg.keys[id]) || [];
	}

	function groupSeen(id) {
		var keys = keysOf(id);
		if (!keys.length) {
			return false;
		}
		for (var i = 0; i < keys.length; i++) {
			if (!seen.k[keys[i]]) {
				return false;
			}
		}
		return true;
	}

	/* ---------------------------------------------------------------- stats */

	var queue = [];
	var sentV = {};
	var sentD = {};

	function itemKey(f) {
		return f && f.k ? f.k.split('.').slice(0, 2).join('.') : '';
	}

	function ev(key, e) {
		if (!key || !cfg.ev) {
			return;
		}
		queue.push([key, e]);
		if (queue.length >= 40) {
			flush();
		}
	}

	function flush() {
		if (!queue.length || !cfg.ev) {
			return;
		}
		var body = JSON.stringify({ d: cfg.d, e: queue.splice(0, queue.length) });
		try {
			if (navigator.sendBeacon && navigator.sendBeacon(cfg.ev, new Blob([body], { type: 'text/plain' }))) {
				return;
			}
		} catch (e) {}
		try {
			fetch(cfg.ev, { method: 'POST', body: body, keepalive: true, credentials: 'omit', headers: { 'Content-Type': 'text/plain' } }).catch(function () {});
		} catch (e) {}
	}

	window.addEventListener('pagehide', flush);
	document.addEventListener('visibilitychange', function () {
		if (document.hidden) {
			flush();
		}
	});

	/* ---------------------------------------------------------------- rail */

	function circles() {
		return Array.prototype.slice.call(root.querySelectorAll('.gl-st__c'));
	}

	/** Grey ring for seen circles; unseen first (CSS order, so nothing re-renders). */
	function paintRail() {
		var list = circles();
		var n = list.length;
		list.forEach(function (btn, i) {
			var s = groupSeen(btn.getAttribute('data-g'));
			btn.classList.toggle('is-seen', s);
			btn.parentNode.style.order = String(s ? n + i : i);
		});
	}

	/** Rebuild the circles from fresh data (the cached page was printed on another day). */
	function rebuildRail() {
		var ul = root.querySelector('.gl-st__rail');
		ul.textContent = '';
		data.groups.forEach(function (g) {
			var li = el('li', 'gl-st__item');
			var b = el('button', 'gl-st__c');
			b.type = 'button';
			b.setAttribute('data-g', g.id);
			b.setAttribute('aria-label', 'استوری ' + g.title);
			var ring = el('span', 'gl-st__ring');
			if (g.thumb) {
				var img = el('img');
				img.src = g.thumb;
				img.alt = '';
				img.width = 150;
				img.height = 150;
				img.decoding = 'async';
				ring.appendChild(img);
			}
			b.appendChild(ring);
			if (g.badge) {
				b.appendChild(el('span', 'gl-st__badge', g.badge));
			}
			b.appendChild(el('span', 'gl-st__t', g.title));
			li.appendChild(b);
			ul.appendChild(li);
		});
		paintRail();
	}

	function load() {
		if (data) {
			return Promise.resolve(data);
		}
		if (!loading) {
			var url = cfg.api + (cfg.api.indexOf('?') > -1 ? '&' : '?') + 'd=' + today();
			loading = fetch(url, { credentials: 'omit' })
				.then(function (r) {
					if (!r.ok) {
						throw new Error(r.status);
					}
					return r.json();
				})
				.then(function (j) {
					data = j;
					var stale = j.d !== cfg.d || circles().length !== j.groups.length;
					cfg.d = j.d;
					if (stale) {
						rebuildRail();
					} else {
						paintRail();
					}
					return data;
				})
				.catch(function (e) {
					loading = null;
					throw e;
				});
		}
		return loading;
	}

	root.addEventListener('click', function (e) {
		var btn = e.target.closest('.gl-st__c');
		if (!btn) {
			return;
		}
		var id = btn.getAttribute('data-g');
		btn.classList.add('is-loading');
		load()
			.then(function () {
				btn.classList.remove('is-loading');
				open(id, btn);
			})
			.catch(function () {
				btn.classList.remove('is-loading');
			});
	});

	// Warm the data as soon as the visitor shows interest.
	['pointerenter', 'touchstart', 'focusin'].forEach(function (ev) {
		root.addEventListener(
			ev,
			function () {
				load().catch(function () {});
			},
			{ once: true, passive: true }
		);
	});

	paintRail();

	// A page printed yesterday (page cache): fetch today's circles.
	if (cfg.d !== today()) {
		load().catch(function () {});
	}

	/* ---------------------------------------------------------------- viewer */

	function el(tag, cls, text) {
		var n = document.createElement(tag);
		if (cls) {
			n.className = cls;
		}
		if (text != null && text !== '') {
			n.textContent = text;
		}
		return n;
	}

	var V = null; // DOM refs
	var order = []; // group ids in rail order at open time
	var gi = 0; // group index in `order`
	var fi = 0; // frame index
	var group = null;
	var dur = 5000;
	var elapsed = 0;
	var last = 0;
	var raf = 0;
	var paused = false;
	var ready = false;
	var isOpen = false;
	var opener = null;
	var tick = 0;
	var pushed = false;
	var seq = 0;
	var opened = {}; // groups opened during this viewing
	var vid = null; // <video> of the current frame
	var soundOn = false; // the visitor turned sound on (kept for the next videos)

	function byId(id) {
		for (var i = 0; i < data.groups.length; i++) {
			if (data.groups[i].id === id) {
				return data.groups[i];
			}
		}
		return null;
	}

	function build() {
		if (V) {
			return V;
		}
		V = {};
		V.root = el('div', 'gl-sv');
		V.root.setAttribute('role', 'dialog');
		V.root.setAttribute('aria-modal', 'true');
		V.root.setAttribute('aria-label', 'استوری');
		V.root.hidden = true;
		V.card = el('div', 'gl-sv__card');
		V.bars = el('div', 'gl-sv__bars');
		V.head = el('div', 'gl-sv__head');
		V.avatar = el('img', 'gl-sv__avatar');
		V.avatar.alt = '';
		V.name = el('span', 'gl-sv__name');
		V.pause = el('button', 'gl-sv__btn gl-sv__pause');
		V.pause.type = 'button';
		V.pause.setAttribute('aria-label', 'توقف');
		V.close = el('button', 'gl-sv__btn gl-sv__close');
		V.close.type = 'button';
		V.close.setAttribute('aria-label', 'بستن');
		V.close.innerHTML = '<svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>';
		V.sound = el('button', 'gl-sv__btn gl-sv__sound');
		V.sound.type = 'button';
		V.sound.hidden = true;
		V.sound.addEventListener('click', function () {
			soundOn = !soundOn;
			paintSound();
			if (vid) {
				vid.muted = !soundOn;
			}
		});
		V.head.append(V.avatar, V.name, V.sound, V.pause, V.close);
		V.stage = el('div', 'gl-sv__stage');
		V.foot = el('div', 'gl-sv__foot');
		V.cta = el('a', 'gl-sv__cta');
		V.foot.appendChild(V.cta);
		V.prevBtn = el('button', 'gl-sv__nav gl-sv__nav--prev');
		V.prevBtn.type = 'button';
		V.prevBtn.setAttribute('aria-label', 'قبلی');
		V.prevBtn.innerHTML = '<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path d="M15 6l-6 6 6 6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
		V.nextBtn = el('button', 'gl-sv__nav gl-sv__nav--next');
		V.nextBtn.type = 'button';
		V.nextBtn.setAttribute('aria-label', 'بعدی');
		V.nextBtn.innerHTML = '<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path d="M9 6l6 6-6 6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
		V.card.append(V.stage, V.bars, V.head, V.foot);
		V.root.append(V.prevBtn, V.card, V.nextBtn);
		document.body.appendChild(V.root);

		V.close.addEventListener('click', function () {
			close();
		});
		V.cta.addEventListener('click', function () {
			var k = V.cta.getAttribute('data-k');
			if (k) {
				ev(k, 'c');
				try {
					document.cookie = 'gl_st_src=' + k + ';path=/;max-age=604800;SameSite=Lax' + (location.protocol === 'https:' ? ';Secure' : '');
				} catch (e) {}
			}
			flush();
		});
		V.pause.addEventListener('click', function () {
			setPaused(!paused, true);
		});
		V.prevBtn.addEventListener('click', prev);
		V.nextBtn.addEventListener('click', next);
		V.root.addEventListener('click', function (e) {
			if (e.target === V.root) {
				close();
			}
		});
		gestures(V.stage);
		return V;
	}

	function open(id, btn) {
		build();
		order = circles()
			.slice()
			.sort(function (a, b) {
				return (parseInt(a.parentNode.style.order, 10) || 0) - (parseInt(b.parentNode.style.order, 10) || 0);
			})
			.map(function (b) {
				return b.getAttribute('data-g');
			})
			.filter(byId);
		gi = Math.max(0, order.indexOf(id));
		opened = {};
		opener = btn || null;
		isOpen = true;
		V.root.hidden = false;
		document.documentElement.classList.add('gl-sv-open');
		if (!pushed) {
			try {
				history.pushState({ glStory: 1 }, '');
				pushed = true;
			} catch (e) {}
		}
		requestAnimationFrame(function () {
			V.root.classList.add('is-in');
		});
		showGroup(true);
		V.close.focus({ preventScroll: true });
	}

	function close(fromHistory) {
		if (!isOpen) {
			return;
		}
		isOpen = false;
		cancelAnimationFrame(raf);
		clearInterval(tick);
		flush();
		dropVideo();
		V.root.classList.remove('is-in');
		document.documentElement.classList.remove('gl-sv-open');
		setTimeout(
			function () {
				if (!isOpen) {
					V.root.hidden = true;
					V.stage.textContent = '';
				}
			},
			reduce ? 0 : 220
		);
		paintRail();
		// Unseen circles were moved to the start: show them.
		var rail = root.querySelector('.gl-st__rail');
		if (rail && rail.scrollTo) {
			rail.scrollTo({ left: 0, behavior: reduce ? 'auto' : 'smooth' });
		}
		if (pushed && !fromHistory) {
			pushed = false;
			history.back();
		}
		if (opener && document.contains(opener)) {
			opener.focus({ preventScroll: true });
		}
	}

	window.addEventListener('popstate', function () {
		if (isOpen) {
			pushed = false;
			close(true);
		}
	});
	// Back from a product page (bfcache): the viewer must not stay open.
	window.addEventListener('pageshow', function (e) {
		if (e.persisted && isOpen) {
			pushed = false;
			close(true);
		}
	});
	document.addEventListener('visibilitychange', function () {
		if (!isOpen) {
			return;
		}
		if (document.hidden) {
			setPaused(true);
		} else if (!V.root.classList.contains('is-held')) {
			setPaused(false);
		}
	});
	document.addEventListener('keydown', function (e) {
		if (!isOpen) {
			return;
		}
		if (e.key === 'Escape') {
			close();
		} else if (e.key === 'ArrowRight') {
			next();
		} else if (e.key === 'ArrowLeft') {
			prev();
		} else if (e.key === ' ' && e.target === document.body) {
			e.preventDefault();
			setPaused(!paused, true);
		}
	});

	/** Show group `gi`, starting at its first frame not seen today. */
	function showGroup(resume, atEnd) {
		group = byId(order[gi]);
		if (!group) {
			close();
			return;
		}
		fi = 0;
		if (atEnd) {
			fi = group.frames.length - 1;
		} else if (resume) {
			for (var i = 0; i < group.frames.length; i++) {
				if (!seen.k[group.frames[i].k]) {
					fi = i;
					break;
				}
			}
		}
		if (!opened[group.id]) {
			opened[group.id] = 1;
			ev(group.id, 'o');
		}
		V.bars.textContent = '';
		group.frames.forEach(function () {
			var b = el('span', 'gl-sv__bar');
			b.appendChild(el('i'));
			V.bars.appendChild(b);
		});
		V.avatar.src = group.thumb || '';
		V.avatar.hidden = !group.thumb;
		V.name.textContent = group.title;
		V.card.classList.remove('is-swap');
		void V.card.offsetWidth;
		if (!reduce) {
			V.card.classList.add('is-swap');
		}
		V.prevBtn.disabled = gi === 0 && fi === 0;
		showFrame();
	}

	function showFrame() {
		var f = group.frames[fi];
		cancelAnimationFrame(raf);
		clearInterval(tick);
		dropVideo();
		ready = false;
		elapsed = 0;

		// Bars: done / current / to come.
		var bars = V.bars.children;
		for (var i = 0; i < bars.length; i++) {
			bars[i].firstChild.style.transform = 'scaleX(' + (i < fi ? 1 : 0) + ')';
		}

		var len = (f.text || '').length + (f.title || '').length / 2;
		dur = f.type === 'text' ? Math.min(11000, Math.max(5000, 3500 + len * 45)) : 5000;

		V.stage.textContent = '';
		var node = renderFrame(f);
		V.stage.appendChild(node);
		V.cta.href = f.url || '#';
		V.cta.textContent = f.cta || 'مشاهده';
		V.cta.hidden = !f.url;
		V.cta.setAttribute('data-k', itemKey(f));
		V.prevBtn.disabled = gi === 0 && fi === 0;

		markSeen(f.k);
		var ik = itemKey(f);
		if (ik && !sentV[ik]) {
			sentV[ik] = 1;
			ev(ik, 'v');
		}

		V.sound.hidden = !(f.type === 'video' && f.audio);
		if (!V.sound.hidden) {
			paintSound();
		}

		var imgs = node.querySelectorAll('img');
		var wait = imgs.length;
		var token = ++seq;
		var go = function () {
			if (!ready && token === seq && isOpen) {
				ready = true;
				node.classList.add('is-ready');
				last = performance.now();
				if (vid) {
					if (vid.duration && isFinite(vid.duration)) {
						dur = vid.duration * 1000;
					}
					if (!paused) {
						vid.play().catch(function () {
							// Autoplay refused (rare when muted): fall back to a timed frame.
							vid = null;
						});
					}
				}
				loop();
			}
		};
		if (f.type === 'video') {
			vid = node.querySelector('video');
			vid.muted = !(soundOn && f.audio);
			dur = 15000;
			vid.addEventListener('loadeddata', go, { once: true });
			vid.addEventListener('error', function () {
				vid = null;
				dur = 5000;
				go();
			}, { once: true });
			vid.addEventListener('ended', function () {
				if (token === seq && isOpen) {
					next();
				}
			});
			setTimeout(go, 6000); // slow network: start the bar anyway (the video catches up)
		} else if (!wait) {
			go();
		} else {
			Array.prototype.forEach.call(imgs, function (img) {
				if (img.complete) {
					if (--wait === 0) {
						go();
					}
				} else {
					var done = function () {
						if (--wait === 0) {
							go();
						}
					};
					img.addEventListener('load', done, { once: true });
					img.addEventListener('error', done, { once: true });
				}
			});
			setTimeout(go, 4000); // slow network: start anyway
		}

		if (f.end) {
			var cd = node.querySelector('.gl-sv__count');
			var upd = function () {
				var s = Math.max(0, Math.floor(f.end - Date.now() / 1000));
				var h = Math.floor(s / 3600);
				var m = Math.floor((s % 3600) / 60);
				var sec = s % 60;
				var p = function (n) {
					return (n < 10 ? '0' : '') + n;
				};
				cd.textContent = fa((h > 99 ? Math.floor(h / 24) + ' روز ' : p(h) + ':') + p(m) + ':' + p(sec));
			};
			if (cd) {
				upd();
				tick = setInterval(upd, 1000);
			}
		}
		preload();
	}

	function fa(s) {
		return String(s).replace(/\d/g, function (d) {
			return '۰۱۲۳۴۵۶۷۸۹'[d];
		});
	}

	function imgEl(src, cls) {
		var i = el('img', cls);
		i.src = src;
		i.alt = '';
		i.decoding = 'async';
		i.draggable = false;
		return i;
	}

	function renderFrame(f) {
		var look = f.look || 'navy';
		var w = el('div', 'gl-sf gl-sf--' + f.type + ' gl-sf--' + look);

		if (f.type === 'video') {
			var v = document.createElement('video');
			v.className = 'gl-sf__bg gl-sf__vid';
			v.muted = true;
			v.defaultMuted = true;
			v.playsInline = true;
			v.setAttribute('playsinline', '');
			v.setAttribute('muted', '');
			v.preload = 'auto';
			v.disablePictureInPicture = true;
			if (f.img) {
				v.poster = f.img;
			}
			v.src = f.src;
			w.appendChild(v);
			return w;
		}

		if (f.type === 'banner') {
			// A finished 9:16 design: the image alone, the button below does the rest.
			w.appendChild(imgEl(f.img, 'gl-sf__bg'));
			return w;
		}

		if (f.type === 'cover' || f.type === 'photo') {
			if (f.img) {
				w.appendChild(imgEl(f.img, 'gl-sf__bg'));
			}
			w.appendChild(el('div', 'gl-sf__shade'));
			var box = el('div', 'gl-sf__over');
			if (f.tag) {
				box.appendChild(el('span', 'gl-sf__tag', f.tag));
			}
			if (f.title) {
				box.appendChild(el(f.type === 'cover' ? 'h2' : 'p', 'gl-sf__title', f.title));
			}
			if (f.text) {
				box.appendChild(el('p', 'gl-sf__text', f.text));
			}
			if (f.end) {
				box.appendChild(timer(f));
			} else if (f.note) {
				box.appendChild(el('span', 'gl-sf__note', f.note));
			}
			w.appendChild(box);
			return w;
		}

		if (f.type === 'text') {
			var t = el('div', 'gl-sf__body');
			t.appendChild(el('span', 'gl-sf__tag', f.tag));
			t.appendChild(el('p', 'gl-sf__quote', f.text));
			t.appendChild(el('span', 'gl-sf__src', f.title));
			if (f.end) {
				t.appendChild(timer(f));
			}
			w.appendChild(t);
			return w;
		}

		// product / colors
		var top = el('div', 'gl-sf__top');
		if (f.tag) {
			top.appendChild(el('span', 'gl-sf__tag', f.tag));
		}
		w.appendChild(top);
		var media = el('div', 'gl-sf__media');
		if (f.type === 'colors' && f.grid) {
			media.classList.add('gl-sf__grid', 'n' + f.grid.length);
			f.grid.forEach(function (src) {
				media.appendChild(imgEl(src));
			});
		} else if (f.img) {
			media.appendChild(imgEl(f.img));
		}
		w.appendChild(media);
		var info = el('div', 'gl-sf__info');
		info.appendChild(el('h2', 'gl-sf__title', f.title));
		if (f.price) {
			var pr = el('p', 'gl-sf__price');
			if (f.reg) {
				pr.appendChild(el('del', '', f.reg));
			}
			pr.appendChild(el('strong', '', f.price));
			info.appendChild(pr);
		}
		if (f.end) {
			info.appendChild(timer(f));
		}
		w.appendChild(info);
		return w;
	}

	function timer(f) {
		var c = el('p', 'gl-sf__timer');
		c.appendChild(el('span', '', f.note || 'تا پایان'));
		var n = el('b', 'gl-sv__count');
		n.dir = 'ltr';
		c.appendChild(n);
		return c;
	}

	/** Warm the next two frame images. */
	function preload() {
		var list = [];
		var g = group;
		var i = fi + 1;
		var k = gi;
		while (list.length < 2 && g) {
			if (i < g.frames.length) {
				var f = g.frames[i++];
				if (f.img) {
					list.push(f.img);
				} else if (f.grid) {
					list = list.concat(f.grid);
				}
			} else {
				k++;
				g = k < order.length ? byId(order[k]) : null;
				i = 0;
			}
		}
		list.forEach(function (src) {
			var im = new Image();
			im.decoding = 'async';
			im.src = src;
		});
	}

	function loop() {
		cancelAnimationFrame(raf);
		raf = requestAnimationFrame(function step(now) {
			if (!isOpen) {
				return;
			}
			if (!paused && ready) {
				elapsed += now - last;
			}
			last = now;
			var p;
			if (vid && vid.duration && isFinite(vid.duration)) {
				// The bar follows the video (buffering stalls it too); `ended` moves on.
				p = Math.min(1, vid.currentTime / vid.duration);
				var bv = V.bars.children[fi];
				if (bv) {
					bv.firstChild.style.transform = 'scaleX(' + p + ')';
				}
				raf = requestAnimationFrame(step);
				return;
			}
			p = Math.min(1, elapsed / dur);
			var bar = V.bars.children[fi];
			if (bar) {
				bar.firstChild.style.transform = 'scaleX(' + p + ')';
			}
			if (p >= 1) {
				next();
				return;
			}
			raf = requestAnimationFrame(step);
		});
	}

	function paintSound() {
		V.sound.setAttribute('aria-label', soundOn ? 'بی‌صدا' : 'صدا');
		V.sound.setAttribute('aria-pressed', soundOn ? 'true' : 'false');
		V.sound.innerHTML = soundOn
			? '<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path d="M4 9v6h4l5 4V5L8 9H4z" fill="currentColor"/><path d="M16 8.5a5 5 0 010 7M18.5 6a8.5 8.5 0 010 12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>'
			: '<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path d="M4 9v6h4l5 4V5L8 9H4z" fill="currentColor"/><path d="M17 9l5 6M22 9l-5 6" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>';
	}

	/** Stop and unload the video of the frame we leave (frees memory and data on phones). */
	function dropVideo() {
		if (vid) {
			try {
				vid.pause();
				vid.removeAttribute('src');
				vid.load();
			} catch (e) {}
			vid = null;
		}
	}

	function setPaused(v, byButton) {
		paused = v;
		if (vid && ready) {
			if (v) {
				vid.pause();
			} else {
				vid.play().catch(function () {});
			}
		}
		V.root.classList.toggle('is-paused', v);
		V.pause.setAttribute('aria-label', v ? 'ادامه' : 'توقف');
		V.pause.setAttribute('aria-pressed', v ? 'true' : 'false');
		if (byButton) {
			V.root.classList.toggle('is-held', v);
		}
	}

	function next() {
		if (!isOpen) {
			return;
		}
		if (fi < group.frames.length - 1) {
			fi++;
			showFrame();
			return;
		}
		done();
		if (gi < order.length - 1) {
			gi++;
			showGroup(true);
		} else {
			close();
		}
	}

	/** The last frame of the circle was reached and passed. */
	function done() {
		if (group && !sentD[group.id]) {
			sentD[group.id] = 1;
			ev(group.id, 'd');
		}
	}

	function prev() {
		if (!isOpen) {
			return;
		}
		if (fi > 0) {
			fi--;
			showFrame();
		} else if (gi > 0) {
			gi--;
			showGroup(false);
		} else {
			showFrame(); // restart the first frame
		}
	}

	function nextGroup() {
		if (gi < order.length - 1) {
			gi++;
			showGroup(true);
		} else {
			close();
		}
	}

	function prevGroup() {
		if (gi > 0) {
			gi--;
			showGroup(true);
		} else {
			showFrame();
		}
	}

	/* ---------------------------------------------------------------- gestures */

	function gestures(stage) {
		var sx = 0;
		var sy = 0;
		var down = false;
		var held = false;
		var holdT = 0;
		var t0 = 0;

		stage.addEventListener('pointerdown', function (e) {
			if (e.button > 0) {
				return;
			}
			down = true;
			held = false;
			sx = e.clientX;
			sy = e.clientY;
			t0 = Date.now();
			clearTimeout(holdT);
			holdT = setTimeout(function () {
				held = true;
				if (!V.root.classList.contains('is-held')) {
					setPaused(true);
				}
			}, 220);
		});

		var end = function (e, cancel) {
			if (!down) {
				return;
			}
			down = false;
			clearTimeout(holdT);
			var dx = e.clientX - sx;
			var dy = e.clientY - sy;
			if (held && !V.root.classList.contains('is-held')) {
				setPaused(false);
			}
			if (cancel) {
				return;
			}
			if (Math.abs(dy) > 80 && Math.abs(dy) > Math.abs(dx)) {
				if (dy > 0) {
					close();
				} else if (V.cta.href && !V.cta.hidden) {
					V.cta.click();
				}
				return;
			}
			if (Math.abs(dx) > 60) {
				// Like Instagram: pull the next circle in from the right.
				if (dx < 0) {
					nextGroup();
				} else {
					prevGroup();
				}
				return;
			}
			if (held || Date.now() - t0 > 500) {
				return;
			}
			var r = stage.getBoundingClientRect();
			if (e.clientX - r.left < r.width * 0.33) {
				prev();
			} else {
				next();
			}
		};
		stage.addEventListener('pointerup', function (e) {
			end(e, false);
		});
		stage.addEventListener('pointercancel', function (e) {
			end(e, true);
		});
		stage.addEventListener('contextmenu', function (e) {
			e.preventDefault();
		});
	}

	// Deep link: #story-<id> opens that circle (e.g. a link in a channel post).
	var m = /^#story-([\w-]+)$/.exec(location.hash);
	if (m) {
		load()
			.then(function () {
				if (byId(m[1])) {
					history.replaceState(null, '', location.pathname + location.search);
					open(m[1], root.querySelector('.gl-st__c[data-g="' + m[1] + '"]'));
				}
			})
			.catch(function () {});
	}
})();
