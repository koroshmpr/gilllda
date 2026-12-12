import './compare.js';
import './search.js';
import './cart.js';
import './category-sheet.js';
import './restock.js';
import './showcase.js';
// Only the Swiper modules the theme uses (the full bundle added ~60 KB to every page).
import Swiper from 'swiper';
import { Navigation, Pagination, Autoplay, FreeMode, Thumbs } from 'swiper/modules';
import './motion.js';
import Alpine from 'alpinejs';
import intersect from '@alpinejs/intersect';

Swiper.use([Navigation, Pagination, Autoplay, FreeMode, Thumbs]);
window.Swiper = Swiper;

document.addEventListener('DOMContentLoaded', function () {
	window.Alpine = Alpine;
	Alpine.plugin(intersect);
	Alpine.start();

	const initPageSliders = () => {
		document.querySelectorAll('.post-slider').forEach((slider, i) => {
			if (slider.classList.contains('swiper-initialized')) return;
			let autoplaySpeed = slider.dataset.autoplay ? parseFloat(slider.dataset.autoplay) : 0;
			let perPage = slider.dataset.perpage ? parseFloat(slider.dataset.perpage) : 4.5;
			let perPageLapTop = slider.dataset.laptop ? parseFloat(slider.dataset.laptop) : 3.5;
			let perPageTablet = slider.dataset.tablet ? parseFloat(slider.dataset.tablet) : 1.7;
			let perPageMobile = slider.dataset.mobile ? parseFloat(slider.dataset.mobile) : 1.1;
			let perPageWide = slider.dataset.wide ? parseFloat(slider.dataset.wide) : perPage;
			let perfix = slider.dataset.perfix ?? 'slider';
			let direction = slider.dataset.direction ?? 'horizontal';
			let index = slider.dataset.index ?? i;
			let space = slider.dataset.space ? parseFloat(slider.dataset.space) : 20;
			let speed = slider.dataset.speed ? parseFloat(slider.dataset.speed) : 1000;
			let free = slider.dataset.free === '1';
			let loop = slider.dataset.loop === '1';

			new Swiper(slider, {
				direction: direction,
				grabCursor: true,
				speed: speed,
				loop: loop,
				effect: 'slide',
				freeMode: free,
				spaceBetween: space,
				slidesPerView: perPageMobile,
				centeredSlides: false,
				// Breakpoints follow the container widths (640 / 768 / 1024 / 1280 / 1536) so a card keeps
				// roughly the same size everywhere: data-mobile < 576 ≤ (between) < 768 ≤ data-tablet
				// < 1024 ≤ data-laptop < 1280 ≤ data-perpage < 1536 ≤ data-wide (defaults to data-perpage).
				breakpoints: {
					576: {
						slidesPerView: Math.round(((perPageMobile + perPageTablet) / 2) * 10) / 10,
					},
					768: {
						slidesPerView: perPageTablet,
					},
					1024: {
						slidesPerView: perPageLapTop,
					},
					1280: {
						slidesPerView: perPage,
					},
					1536: {
						slidesPerView: perPageWide,
					}
				},
				pagination: {
					el: slider.querySelector('.swiper-pagination'),
					clickable: true,
					dynamicBullets: true, // Optional: Looks great for boutique stores
				},
				navigation: {
					nextEl: `.${perfix}-next-${index}`,
					prevEl: `.${perfix}-prev-${index}`,
				},
				autoplay: autoplaySpeed > 0 ? {
					delay: autoplaySpeed,
					disableOnInteraction: true,
					pauseOnMouseEnter: true,
				} : false,
			});
		});
	};

	initPageSliders();

	window.initModalGallery = function () {
		setTimeout(() => {
			const thumbSlider = new Swiper(".thumb-modal-slider", {
				spaceBetween: 8,      // Unified gap
				slidesPerView: 'auto', // Important: allows thumbnails to respect CSS sizes
				freeMode: true,
				watchSlidesProgress: true,
				slideToClickedSlide: true, // Better UX for Digikala style
				centerInsufficientSlides: true,
			});

			const mainSlider = new Swiper(".main-modal-slider", {
				spaceBetween: 20,
				speed: 600,
				grabCursor: true,
				thumbs: {
					swiper: thumbSlider,
				},
				on: {
					slideChange: function () {
						// Safe check for the element
						const sliderEl = document.querySelector('.main-modal-slider');
						if (!sliderEl) return;

						const portfolioIndex = parseInt(sliderEl.dataset.portfolioStart);
						window.dispatchEvent(new CustomEvent('slide-changed', {
							detail: {
								index: this.activeIndex,
								portfolioStart: portfolioIndex
							}
						}));
					}
				}
			});

			window.modalSwiperInstance = mainSlider;
		}, 100); // Slightly higher delay for teleport stability
	};
});
