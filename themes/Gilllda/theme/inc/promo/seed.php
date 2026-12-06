<?php
/**
 * One-time starter campaigns for gilllda.ir: the two shop banners (Lily backpack + the collection to scale)
 * and the Lily backpack popup (each with its own done-flag option).
 *
 * Runs once, only on a site that has the banner images (attachment ids below) and no campaigns yet; then it
 * marks itself done (option gl_pr_seeded). On another site it does nothing — delete this file when reusing
 * the promo module elsewhere.
 *
 * @package bluebox
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'init',
	static function () {
		if ( get_option( 'gl_pr_seeded' ) ) {
			return;
		}
		$imgs = array( 17742, 17743, 17744, 17745 );
		foreach ( $imgs as $id ) {
			if ( ! wp_attachment_is_image( $id ) ) {
				return;
			}
		}
		update_option( 'gl_pr_seeded', 1, true );
		if ( gl_pr_campaigns() ) {
			return;
		}
		gl_pr_save_campaign(
			array(
				'name'      => 'بنر کوله لیلی',
				'status'    => 'on',
				'type'      => 'banner',
				'title'     => 'کوله لیلی؛ ۲۵ × ۲۰ سانتی‌متر، سبک و جمع‌وجور',
				'image'     => 17742,
				'image_m'   => 17743,
				'layout'    => 'image',
				'link_type' => 'product',
				'link_id'   => 17505,
				'slot'      => 'shop',
				'priority'  => 20,
			)
		);
		gl_pr_save_campaign(
			array(
				'name'      => 'بنر کلکسیون به اندازه واقعی',
				'status'    => 'on',
				'type'      => 'banner',
				'title'     => 'هر کیف، به اندازهٔ واقعی؛ شش مدل گیلدا در یک مقیاس',
				'image'     => 17744,
				'image_m'   => 17745,
				'layout'    => 'image',
				'link_type' => 'shop',
				'slot'      => 'shop',
				'priority'  => 10,
			)
		);
		gl_flash_reschedule();
	},
	30
);

// Lily backpack popup (added 2026-12-07): once, on a site that has its two images.
add_action(
	'init',
	static function () {
		if ( get_option( 'gl_pr_seeded_lili_pop' ) || ! wp_attachment_is_image( 17747 ) || ! wp_attachment_is_image( 17748 ) ) {
			return;
		}
		update_option( 'gl_pr_seeded_lili_pop', 1, true );
		gl_pr_save_campaign(
			array(
				'name'      => 'پاپ‌آپ کوله لیلی',
				'status'    => 'on',
				'type'      => 'popup',
				'badge'     => 'کوله مینی گیلدا',
				'title'     => 'کوله لیلی؛ همیشه همراه',
				'text'      => "۲۵ × ۲۰ سانتی‌متر، با یک جیب زیپ‌دار جلو و دو جیب کناری؛ جای موبایل، کیف پول و وسایل روزانه‌ات.\nدر دو رنگ مشکی و نسکافه‌ای.",
				'image'     => 17747,
				'image_m'   => 17748,
				'cta'       => 'دیدن کوله لیلی',
				'link_type' => 'product',
				'link_id'   => 17505,
				'dismiss'   => 'بعداً',
				'theme'     => 'sand',
				'layout'    => 'split',
				'position'  => 'center',
				// Until the end of Azar 1405 (Yalda); extend or change it in «کمپین‌ها و پاپ‌آپ».
				'sched'     => array(
					'mode' => 'range',
					'end'  => gl_pr_parse_date( '1405/09/30', '23:59' ),
				),
				'pages'     => array( 'home', 'shop', 'blog' ),
				'trigger'   => 'delay',
				'delay'     => 12,
				'freq'      => 'days',
				'freq_days' => 3,
				'priority'  => 10,
			)
		);
		gl_flash_reschedule();
	},
	31
);

// Lily popup: if it was re-saved through the broken schedule form (before 2026-12-07) it lost its end date
// and became "always" — restore "until the end of Azar 1405". Once.
add_action(
	'init',
	static function () {
		if ( get_option( 'gl_pr_fixed_lili_pop' ) ) {
			return;
		}
		update_option( 'gl_pr_fixed_lili_pop', 1, true );
		foreach ( gl_pr_campaigns() as $c ) {
			if ( 'popup' === $c['type'] && 17505 === (int) $c['link_id'] && 17747 === (int) $c['image'] && 'always' === $c['sched']['mode'] && $c['updated'] > $c['created'] ) {
				$c['sched'] = array(
					'mode' => 'range',
					'end'  => gl_pr_parse_date( '1405/09/30', '23:59' ),
				);
				gl_pr_save_campaign( $c );
				gl_flash_reschedule();
			}
		}
	},
	33
);
