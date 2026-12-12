<?php
/**
 * «انتشار در کانال‌ها» — new articles, new products and approved customer-gallery posts → Telegram / Bale channels.
 *
 * Structure follows PSB-CO's channel-broadcast module:
 *   options.php  settings (option gl_ch_settings, no secrets), bots (gl_ch_bots, never autoloaded), channel helpers
 *   compose.php  the message per content type (article / product / showcase)
 *   send.php     Bot API transport (file upload, so it works when the bot servers cannot reach the site),
 *                dispatch + per-channel log, posting window, spacing, retries, gradual queue
 *   admin.php    dashboard «بازاریابی ← انتشار در کانال‌ها», post box, list column
 *   legacy.php   one-time migration from the old theme module (option gl_telegram) and the WP Telegram plugin,
 *                which is then deactivated and deleted
 *
 * Every channel says which content it receives (articles, products, customer gallery), so one bot can post the
 * magazine to @gillldactionary, products to @gillldastore and customer photos to a gallery channel.
 * Docs: themes/Gilllda/CHANNELS.md.
 *
 * @package bluebox
 */

defined( 'ABSPATH' ) || exit;

if ( defined( 'GL_CH_VERSION' ) ) {
	return;
}
define( 'GL_CH_VERSION', '1.0.0' );
define( 'GL_CH_DIR', __DIR__ );
define( 'GL_CH_PAGE', 'gl-channels' );
/** Parent dashboard menu shared with the customer showcase («بازاریابی»). */
define( 'GL_MARKETING_MENU', GL_CH_PAGE );

require GL_CH_DIR . '/options.php';
require GL_CH_DIR . '/compose.php';
require GL_CH_DIR . '/send.php';
require GL_CH_DIR . '/qa.php';
require GL_CH_DIR . '/legacy.php';
require GL_CH_DIR . '/bale-sync.php';

if ( is_admin() ) {
	require GL_CH_DIR . '/admin.php';
}
