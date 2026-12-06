/**
 * Customer showcase — Alpine components.
 *
 *   glShowcase  the form at /r/{key}/ (theme/showcase-share.php → AJAX gl_sc_submit, inc/showcase/form.php)
 *   glGallery   lightbox of the gallery page (theme/archive-gl_showcase.php)
 *
 * Photos are shrunk in the browser before upload: longest side ≤ 2048 px, JPEG quality 0.86. A 10 MB phone
 * photo becomes ~0.4–0.8 MB with no visible difference; the canvas copy carries no EXIF (location), so the
 * server keeps it as it is instead of compressing it a second time.
 */
import Alpine from 'alpinejs';

const MAX_SIDE = 2048;
const QUALITY = 0.86;

const faNum = (v) => String(v ?? '').replace(/\d/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[d]);

const sizeLabel = (bytes) => {
	const mb = bytes / 1048576;
	return mb >= 1 ? faNum(mb.toFixed(1)).replace('.', '٫') + ' مگابایت' : faNum(Math.max(1, Math.round(bytes / 1024))) + ' کیلوبایت';
};

/** Decode an image file (EXIF orientation applied). */
async function decode(file) {
	if (window.createImageBitmap) {
		try {
			return await createImageBitmap(file, { imageOrientation: 'from-image' });
		} catch (e) {
			/* fall back to <img> (e.g. HEIC on Safari) */
		}
	}
	const url = URL.createObjectURL(file);
	try {
		const img = new Image();
		img.decoding = 'async';
		img.src = url;
		await img.decode();
		return img;
	} finally {
		setTimeout(() => URL.revokeObjectURL(url), 1000);
	}
}

/** Shrink to a JPEG blob; keeps the original when it is already small and the copy would not be lighter. */
async function shrink(file) {
	const img = await decode(file);
	const w = img.width || img.naturalWidth;
	const h = img.height || img.naturalHeight;
	if (!w || !h) throw new Error('decode');
	const scale = Math.min(1, MAX_SIDE / Math.max(w, h));
	const canvas = document.createElement('canvas');
	canvas.width = Math.round(w * scale);
	canvas.height = Math.round(h * scale);
	const ctx = canvas.getContext('2d');
	ctx.fillStyle = '#fff';
	ctx.fillRect(0, 0, canvas.width, canvas.height);
	ctx.imageSmoothingQuality = 'high';
	ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
	if (img.close) img.close();
	const blob = await new Promise((res) => canvas.toBlob(res, 'image/jpeg', QUALITY));
	if (!blob) throw new Error('encode');
	return { blob, w: canvas.width, h: canvas.height };
}

document.addEventListener('alpine:init', () => {
	const A = window.Alpine || Alpine;

	A.data('glShowcase', (cfg = {}) => ({
		cfg,
		faNum,
		product: (cfg.products || []).length === 1 ? cfg.products[0].id : 0,
		rating: 5,
		photos: [],
		text: '',
		name: cfg.name || '',
		showName: true,
		consent: false,
		website: '',
		busy: false,
		loading: false,
		progress: 0,
		error: '',
		field: '',
		done: false,
		doneMessage: '',
		left: 0,
		seq: 0,

		get savings() {
			if (!this.photos.length) return '';
			const before = this.photos.reduce((a, p) => a + p.before, 0);
			const after = this.photos.reduce((a, p) => a + p.blob.size, 0);
			return 'حجم ارسال: ' + sizeLabel(after) + (before > after * 1.1 ? ' (به‌جای ' + sizeLabel(before) + ')' : '');
		},

		get shortName() {
			const parts = this.name.trim().split(/\s+/).filter(Boolean);
			if (!parts.length) return 'مشتری گیلدا';
			return parts.length > 1 ? parts[0] + ' ' + parts[parts.length - 1].charAt(0) + '.' : parts[0];
		},

		async pick(e) {
			const files = Array.from(e.target.files || []);
			e.target.value = '';
			this.error = '';
			this.field = '';
			const room = this.cfg.max - this.photos.length;
			if (files.length > room) {
				this.error = 'حداکثر ' + faNum(this.cfg.max) + ' عکس؛ ' + faNum(room) + ' عکس اول اضافه شد.';
				this.field = 'photos';
			}
			this.busy = true;
			for (const file of files.slice(0, Math.max(0, room))) {
				try {
					const out = await shrink(file);
					this.photos.push({
						id: ++this.seq,
						blob: out.blob,
						url: URL.createObjectURL(out.blob),
						label: sizeLabel(out.blob.size),
						before: file.size,
					});
				} catch (err) {
					this.error = 'یکی از عکس‌ها باز نشد؛ از گالری گوشی یک عکس JPG یا PNG انتخاب کنید.';
					this.field = 'photos';
				}
			}
			this.busy = false;
		},

		remove(i) {
			const [ph] = this.photos.splice(i, 1);
			if (ph) URL.revokeObjectURL(ph.url);
		},

		submit() {
			this.error = '';
			this.field = '';
			if (!this.product) {
				this.error = 'کیفی را که عکسش را می‌فرستید انتخاب کنید.';
				this.field = 'product';
				return;
			}
			if (!this.photos.length && this.text.trim().length < 10) {
				this.error = 'دست‌کم یک عکس یا چند خط درباره تجربه‌تان بنویسید.';
				this.field = this.photos.length ? 'text' : 'photos';
				return;
			}
			const fd = new FormData();
			fd.append('action', 'gl_sc_submit');
			fd.append('nonce', this.cfg.nonce);
			fd.append('key', this.cfg.key);
			fd.append('product', this.product);
			fd.append('rating', this.rating);
			fd.append('text', this.text);
			fd.append('name', this.name);
			fd.append('show_name', this.showName ? '1' : '');
			fd.append('consent', this.consent ? '1' : '');
			fd.append('website', this.website);
			this.photos.forEach((ph, i) => fd.append('photos[]', ph.blob, 'photo-' + (i + 1) + '.jpg'));

			this.loading = true;
			this.progress = 0;
			const xhr = new XMLHttpRequest();
			xhr.open('POST', this.cfg.ajax);
			xhr.upload.onprogress = (ev) => {
				if (ev.lengthComputable) this.progress = Math.min(99, Math.round((ev.loaded / ev.total) * 100));
			};
			xhr.onload = () => {
				this.loading = false;
				let res = null;
				try {
					res = JSON.parse(xhr.responseText);
				} catch (e) {
					/* not JSON */
				}
				if (res && res.success) {
					this.done = true;
					this.doneMessage = res.data.message;
					this.left = res.data.left || 0;
					window.scrollTo({ top: 0, behavior: 'smooth' });
					return;
				}
				this.error =
					res && res.data && res.data.message
						? res.data.message
						: xhr.status === 413
							? 'حجم عکس‌ها زیاد است؛ تعداد عکس‌ها را کمتر کنید.'
							: 'ارسال انجام نشد؛ اتصال اینترنت را بررسی کنید و دوباره امتحان کنید.';
				this.field = res && res.data && res.data.field ? res.data.field : '';
			};
			xhr.onerror = () => {
				this.loading = false;
				this.error = 'ارسال انجام نشد؛ اتصال اینترنت را بررسی کنید و دوباره امتحان کنید.';
			};
			xhr.send(fd);
		},
	}));

	A.data('glGallery', (items = {}) => ({
		items,
		faNum,
		openId: 0,
		index: 0,

		get list() {
			return this.openId ? this.items[this.openId] || [] : [];
		},
		get current() {
			return this.list[this.index] || null;
		},

		open(id, i = 0) {
			if (!(this.items[id] || []).length) return;
			this.openId = id;
			this.index = i;
			document.documentElement.style.overflow = 'hidden';
		},
		close() {
			this.openId = 0;
			document.documentElement.style.overflow = '';
		},
		step(d) {
			if (!this.openId || this.list.length < 2) return;
			this.index = (this.index + d + this.list.length) % this.list.length;
		},
	}));
});
