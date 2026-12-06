<?php
/**
 * Promo — «کمپین‌ها، بنر و پاپ‌آپ» + «تخفیف زمان‌دار» (timed / daily product discounts).
 *
 * Self-contained module (can be copied to another WooCommerce theme):
 *   inc/promo/core.php     dates (Jalali ⇄ Gregorian), schedule engine, campaign store, stats
 *   inc/promo/flash.php    product flash sales: price filters, timers, cache purge at window boundaries
 *   inc/promo/render.php   front end: top bar, popups, banner slots, coupon hand-over, stats endpoint
 *   inc/promo/admin.php    dashboard: «بازاریابی ← کمپین‌ها و پاپ‌آپ» (list, editor with live preview, flash list)
 *   inc/promo/flash-admin.php  product edit box «تخفیف زمان‌دار»
 *   inc/promo/seed.php     gilllda.ir only: one-time starter shop banners (delete when reusing the module)
 *   css/promo.css + js/promo.js            front (no Alpine / Tailwind dependency)
 *   css/promo-admin.css + js/promo-admin.js dashboard
 *
 * Data: option gl_pr_campaigns (list), gl_pr_stats, gl_pr_settings; product meta _gl_flash.
 * All times are Unix timestamps; schedules are evaluated in the site timezone in PHP and again in the browser
 * (js/promo.js receives the offset), so cached pages still switch on and off on time.
 *
 * @package bluebox
 */

defined( 'ABSPATH' ) || exit;

define( 'GL_PR_VERSION', '1.0.0' );
define( 'GL_PR_DIR', __DIR__ );
define( 'GL_PR_PAGE', 'gl-promo' );

require GL_PR_DIR . '/core.php';
require GL_PR_DIR . '/flash.php';
require GL_PR_DIR . '/render.php';
if ( is_readable( GL_PR_DIR . '/seed.php' ) ) {
	require GL_PR_DIR . '/seed.php';
}

if ( is_admin() ) {
	require GL_PR_DIR . '/admin.php';
	require GL_PR_DIR . '/flash-admin.php';
}
