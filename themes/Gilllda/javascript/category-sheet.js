/**
 * Product-categories sheet (template-parts/product/category-modal.php).
 *
 * Open/close state is the global `categoryOpen` flag on <body x-data> (header.php).
 * This component adds: focus the dialog on open + restore focus on close, a Tab
 * focus trap, and swipe-down-to-close on the mobile bottom sheet (drag handle / header).
 */

const FOCUSABLE =
	'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

const CLOSE_DISTANCE = 90; // px dragged down before release closes the sheet

document.addEventListener('alpine:init', () => {
	window.Alpine.data('glCatSheet', () => ({
		lastFocus: null,

		init() {
			this.$watch('categoryOpen', (open) =>
				open ? this.onOpen() : this.onClose()
			);
			// x-ref children are registered after init(): wait a tick.
			this.$nextTick(() => this.initDrag());
		},

		onOpen() {
			this.lastFocus = document.activeElement;
			window.setTimeout(() => {
				const panel = this.$refs.panel;
				if (panel) panel.focus({ preventScroll: true });
			}, 60);
		},

		onClose() {
			const el = this.lastFocus;
			this.lastFocus = null;
			if (el && typeof el.focus === 'function' && document.contains(el)) {
				window.setTimeout(() => el.focus({ preventScroll: true }), 220);
			}
		},

		trap(e) {
			const panel = this.$refs.panel;
			if (!panel) return;
			const items = Array.from(panel.querySelectorAll(FOCUSABLE)).filter(
				(el) => el.offsetParent !== null
			);
			if (!items.length) return;
			const first = items[0];
			const last = items[items.length - 1];
			if (!panel.contains(document.activeElement) || document.activeElement === panel) {
				e.preventDefault();
				(e.shiftKey ? last : first).focus();
			} else if (e.shiftKey && document.activeElement === first) {
				e.preventDefault();
				last.focus();
			} else if (!e.shiftKey && document.activeElement === last) {
				e.preventDefault();
				first.focus();
			}
		},

		initDrag() {
			const panel = this.$refs.panel;
			if (!panel) return;
			let startY = null;
			let dy = 0;
			let zone = null;

			const start = (e) => {
				if (window.innerWidth >= 1024 || e.button > 0) return;
				// Leave taps on the close button / links alone.
				if (e.target.closest('a, button')) return;
				zone = e.currentTarget;
				startY = e.clientY;
				dy = 0;
				try {
					zone.setPointerCapture(e.pointerId);
				} catch {
					/* noop */
				}
				panel.style.transition = 'none';
			};
			const move = (e) => {
				if (startY === null) return;
				dy = Math.max(0, e.clientY - startY);
				panel.style.transform = `translateY(${dy}px)`;
			};
			const end = () => {
				if (startY === null) return;
				startY = null;
				zone = null;
				panel.style.transition = '';
				if (dy > CLOSE_DISTANCE) {
					// Keep the dragged offset: the leave transition slides on from there.
					this.categoryOpen = false;
					window.setTimeout(() => (panel.style.transform = ''), 320);
				} else {
					panel.style.transform = '';
				}
				dy = 0;
			};

			panel.querySelectorAll('[data-gl-drag]').forEach((el) => {
				el.addEventListener('pointerdown', start);
				el.addEventListener('pointermove', move);
				el.addEventListener('pointerup', end);
				el.addEventListener('pointercancel', end);
			});
		},
	}));
});
