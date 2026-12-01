/**
 * «خبرم کن» back-in-stock form — Alpine component `glRestock`.
 * Markup: theme/template-parts/product/restock-form.php
 * Server: theme/inc/product/restock.php (gl_restock_token / gl_restock_submit)
 *
 * Open from anywhere: $dispatch('gl-restock', { variation: 123 }) or a #restock hash
 * (product cards link to permalink#restock, optionally with ?attribute_pa_color=…).
 */
import Alpine from 'alpinejs';

const FOCUSABLE =
	'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]):not([tabindex="-1"]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

const toLatin = (v) =>
	String(v ?? '')
		.replace(/[۰-۹]/g, (d) => String(d.charCodeAt(0) - 1776))
		.replace(/[٠-٩]/g, (d) => String(d.charCodeAt(0) - 1632));

const faNum = (v) =>
	String(v ?? '').replace(/\d/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[d]);

function normMobile(raw) {
	const digits = toLatin(raw).replace(/\D+/g, '');
	const m = digits.match(/^(?:0098|98|0)?(9\d{9})$/);
	return m ? '0' + m[1] : '';
}

document.addEventListener('alpine:init', () => {
	const A = window.Alpine || Alpine;
	A.data('glRestock', (cfg = {}) => ({
		open: !cfg.modal,
		step: 'form',
		loading: false,
		error: '',
		field: '',
		more: false,
		nonce: '',
		tokenPromise: null,
		name: '',
		mobile: '',
		email: '',
		note: '',
		website: '',
		qty: 1,
		variation: cfg.variation || 0,
		others: 0,
		again: false,
		doneMobile: '',
		lastFocus: null,
		faNum,

		get chosen() {
			return (cfg.options || []).find((o) => o.id === this.variation) || null;
		},
		get chosenLabel() {
			return this.chosen ? this.chosen.label : '';
		},
		get optionImage() {
			return this.chosen && this.chosen.image ? this.chosen.image : '';
		},

		init() {
			if (!cfg.modal) {
				this.token();
				return;
			}
			const fromHash = () => {
				if (window.location.hash === '#restock') {
					const color = new URLSearchParams(window.location.search).get('attribute_pa_color');
					const match = color && (cfg.options || []).find((o) => o.slug === color);
					this.openWith(match ? { variation: match.id } : {});
				}
			};
			fromHash();
			window.addEventListener('hashchange', fromHash);
		},

		openWith(detail = {}) {
			if (detail && detail.variation) {
				const ok = (cfg.options || []).some((o) => o.id === Number(detail.variation));
				if (ok) this.variation = Number(detail.variation);
			}
			this.lastFocus = document.activeElement;
			this.open = true;
			document.documentElement.classList.add('overflow-hidden');
			this.token();
			window.setTimeout(() => {
				const target = this.mobile ? this.$refs.close : this.$refs.mobile;
				if (target) target.focus({ preventScroll: true });
			}, 120);
		},

		close() {
			if (!cfg.modal) return;
			this.open = false;
			document.documentElement.classList.remove('overflow-hidden');
			if (window.location.hash === '#restock') {
				history.replaceState(null, '', window.location.pathname + window.location.search);
			}
			if (this.step === 'done') {
				window.setTimeout(() => (this.step = 'form'), 300);
			}
			const el = this.lastFocus;
			this.lastFocus = null;
			if (el && typeof el.focus === 'function' && document.contains(el)) {
				window.setTimeout(() => el.focus({ preventScroll: true }), 220);
			}
		},

		trap(e) {
			const panel = this.$refs.panel;
			const items = Array.from(panel.querySelectorAll(FOCUSABLE)).filter(
				(el) => el.offsetParent !== null
			);
			if (!items.length) return;
			const first = items[0];
			const last = items[items.length - 1];
			if (e.shiftKey && document.activeElement === first) {
				e.preventDefault();
				last.focus();
			} else if (!e.shiftKey && document.activeElement === last) {
				e.preventDefault();
				first.focus();
			}
		},

		token(force = false) {
			if (this.nonce && !force) return Promise.resolve(this.nonce);
			if (this.tokenPromise && !force) return this.tokenPromise;
			const url = cfg.ajax + '?action=gl_restock_token&_=' + Date.now();
			this.tokenPromise = fetch(url, { credentials: 'same-origin', cache: 'no-store' })
				.then((r) => r.json())
				.then((res) => {
					const d = (res && res.data) || {};
					this.nonce = d.nonce || '';
					if (!this.name && d.name) this.name = d.name;
					if (!this.mobile && d.mobile) this.mobile = d.mobile;
					if (!this.email && d.email) this.email = d.email;
					return this.nonce;
				})
				.catch(() => '')
				.finally(() => {
					this.tokenPromise = null;
				});
			return this.tokenPromise;
		},

		fail(message, field = '') {
			this.error = message;
			this.field = field;
			if (field === 'mobile' && this.$refs.mobile) this.$refs.mobile.focus();
		},

		async submit(retry = true) {
			if (this.loading) return;
			this.error = '';
			this.field = '';

			if (cfg.needPick && !cfg.allowAny && !this.variation) {
				return this.fail('لطفاً رنگ مورد نظر را انتخاب کنید.', 'variation');
			}
			const mobile = normMobile(this.mobile);
			if (!mobile) {
				return this.fail('شماره موبایل معتبر نیست (مثل ۰۹۱۲۳۴۵۶۷۸۹).', 'mobile');
			}
			const email = this.email.trim();
			if (email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
				this.more = true;
				return this.fail('ایمیل معتبر نیست.', 'email');
			}

			this.loading = true;
			try {
				const nonce = await this.token();
				const body = new FormData();
				body.append('action', 'gl_restock_submit');
				body.append('nonce', nonce);
				body.append('product', cfg.product);
				body.append('variation', this.variation || 0);
				body.append('name', this.name.trim());
				body.append('mobile', mobile);
				body.append('email', email);
				body.append('qty', this.qty);
				body.append('note', this.note.trim());
				body.append('website', this.website);

				const res = await fetch(cfg.ajax, {
					method: 'POST',
					credentials: 'same-origin',
					body,
				});
				const json = await res.json().catch(() => null);
				const data = (json && json.data) || {};

				if (!json || !json.success) {
					if (data.field === 'nonce' && retry) {
						this.nonce = '';
						await this.token(true);
						this.loading = false;
						return this.submit(false);
					}
					return this.fail(data.message || 'ثبت درخواست ممکن نشد؛ دوباره تلاش کنید.', data.field || '');
				}

				this.doneMobile = data.mobile || mobile;
				this.others = Number(data.others) || 0;
				this.again = !!data.again;
				this.step = 'done';
				this.$nextTick(() => {
					if (this.$refs.panel) this.$refs.panel.scrollTop = 0;
				});
			} catch {
				this.fail('اتصال برقرار نشد؛ دوباره تلاش کنید.');
			} finally {
				this.loading = false;
			}
		},
	}));
});
