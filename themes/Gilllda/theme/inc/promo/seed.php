<?php
/**
 * One-time starter campaigns for gilllda.ir: the two shop banners (Lily backpack + the collection to scale).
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
