<?php
/**
 * Channels — migration from the old Telegram senders, then their removal.
 *
 * 1. First run (settings not saved yet): channels are seeded from the old theme module (option gl_telegram:
 *    blog_chat / shop_chat), the ACF option «channels» (t.me links) and the WP Telegram plugin (option wptelegram,
 *    p2tg channels). The bot token / API base move to gl_ch_bots.
 * 2. One-time admin step (first dashboard visit of an admin who may delete plugins): the WP Telegram plugin
 *    (wptelegram/) is deactivated and deleted, the old option gl_telegram and its cron events are removed.
 *    Result: option gl_ch_legacy_done (shown once as a notice on the channels page).
 *
 * @package bluebox
 */

defined( 'ABSPATH' ) || exit;

/** The WP Telegram plugin settings (stored as JSON or array, depending on the version). */
function gl_ch_wptelegram_settings() {
	$raw = get_option( 'wptelegram', array() );
	if ( is_string( $raw ) ) {
		$raw = json_decode( $raw, true );
	}
	return is_array( $raw ) ? $raw : array();
}

/** Move the old bot token / API base into gl_ch_bots when no token is saved yet. */
function gl_ch_migrate_bots() {
	$bots = get_option( 'gl_ch_bots', array() );
	$bots = is_array( $bots ) ? $bots : array();
	if ( ! empty( $bots['telegram']['token'] ) ) {
		return false;
	}
	$old   = get_option( 'gl_telegram', array() );
	$old   = is_array( $old ) ? $old : array();
	$wpt   = gl_ch_wptelegram_settings();
	$token = ! empty( $old['token'] ) ? $old['token'] : ( ! empty( $wpt['bot_token'] ) ? $wpt['bot_token'] : '' );
	if ( ! $token || ! preg_match( '/^\d+:[A-Za-z0-9_-]{20,}$/', trim( $token ) ) ) {
		return false;
	}
	$base = ! empty( $old['api_base'] ) && false === strpos( $old['api_base'], 'api.telegram.org' ) ? esc_url_raw( $old['api_base'] ) : '';
	$bots['telegram'] = array_merge(
		array( 'token' => '', 'base' => '', 'relay_header' => 'X-Relay-Secret', 'relay_secret' => '' ),
		isset( $bots['telegram'] ) && is_array( $bots['telegram'] ) ? $bots['telegram'] : array(),
		array( 'token' => trim( $token ), 'base' => $base )
	);
	update_option( 'gl_ch_bots', $bots, false );
	return true;
}

/** Channels for the first run. */
function gl_ch_seed_channels() {
	gl_ch_migrate_bots();
	$old  = get_option( 'gl_telegram', array() );
	$old  = is_array( $old ) ? $old : array();
	$acf  = function_exists( 'get_field' ) ? (array) get_field( 'channels', 'option' ) : array();
	$from = static function ( $row ) {
		$url = is_array( $row ) ? ( isset( $row['url'] ) ? $row['url'] : ( isset( $row['link'] ) ? $row['link'] : '' ) ) : '';
		return $url ? gl_ch_normalize_chat( $url ) : '';
	};
	$blog = ! empty( $old['blog_chat'] ) ? gl_ch_normalize_chat( $old['blog_chat'] ) : $from( isset( $acf['blog'] ) ? $acf['blog'] : null );
	$shop = ! empty( $old['shop_chat'] ) ? gl_ch_normalize_chat( $old['shop_chat'] ) : $from( isset( $acf['shop'] ) ? $acf['shop'] : null );
	$out  = array();
	if ( $blog ) {
		$out[] = array( 'id' => 'tgblog', 'net' => 'telegram', 'chat' => $blog, 'name' => 'کانال تلگرام مجله گیلدا', 'types' => array( 'post' ), 'on' => 1 );
	}
	if ( $shop ) {
		$out[] = array( 'id' => 'tgshop', 'net' => 'telegram', 'chat' => $shop, 'name' => 'کانال تلگرام فروشگاه گیلدا', 'types' => array( 'product' ), 'on' => 1 );
	}
	$wpt = gl_ch_wptelegram_settings();
	$p2  = isset( $wpt['p2tg']['channels'] ) ? (array) $wpt['p2tg']['channels'] : array();
	foreach ( array_slice( $p2, 0, 3 ) as $i => $chat ) {
		$chat = gl_ch_normalize_chat( is_array( $chat ) ? reset( $chat ) : $chat );
		if ( $chat && $chat !== $blog && $chat !== $shop ) {
			$out[] = array( 'id' => 'wpt' . $i, 'net' => 'telegram', 'chat' => $chat, 'name' => 'کانال افزونه WP Telegram (بررسی کنید)', 'types' => array( 'post' ), 'on' => 0 );
		}
	}
	return array_values( array_filter( array_map( 'gl_ch_sanitize_channel', $out ) ) );
}

/** Plugin files of WP Telegram (and its Pro add-on) that are installed. */
function gl_ch_wptelegram_files() {
	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	$out = array();
	foreach ( array_keys( get_plugins() ) as $file ) {
		if ( in_array( dirname( $file ), array( 'wptelegram', 'wptelegram-pro' ), true ) ) {
			$out[] = $file;
		}
	}
	return $out;
}

add_action(
	'admin_init',
	static function () {
		if ( get_option( 'gl_ch_legacy_done' ) || wp_doing_ajax() || ! current_user_can( 'delete_plugins' ) || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		gl_ch_settings(); // Seeds channels from the old settings if this is the first run.
		gl_ch_migrate_bots();
		$files  = gl_ch_wptelegram_files();
		$result = array( 't' => time(), 'found' => $files, 'deleted' => false, 'msg' => '' );
		if ( $files ) {
			deactivate_plugins( $files, true );
			require_once ABSPATH . 'wp-admin/includes/file.php';
			if ( 'direct' === get_filesystem_method() ) {
				$del               = delete_plugins( $files );
				$result['deleted'] = ( true === $del );
				$result['msg']     = true === $del ? 'افزونه WP Telegram غیرفعال و حذف شد.' : 'افزونه WP Telegram غیرفعال شد اما حذف نشد' . ( is_wp_error( $del ) ? ' (' . $del->get_error_message() . ')' : '' ) . '؛ از «افزونه‌ها» حذفش کنید.';
			} else {
				$result['msg'] = 'افزونه WP Telegram غیرفعال شد؛ این سرور حذف مستقیم فایل را اجازه نمی‌دهد، از «افزونه‌ها» حذفش کنید.';
			}
		}
		wp_unschedule_hook( 'gl_tg_send_event' );
		delete_option( 'gl_telegram' );
		delete_option( 'gl_telegram_last_error' );
		update_option( 'gl_ch_legacy_done', $result, false );
	},
	5
);

/**
 * One-time token hand-over: a bot token written to the option `options_gl_ch_bale_seed` / `options_gl_ch_telegram_seed`
 * (e.g. through the site's management API, so it never sits in the public repo) moves into gl_ch_bots when that network
 * has no token yet, then the seed is deleted. Afterwards the token is edited on «انتشار در کانال‌ها» like any other.
 */
add_action(
	'init',
	static function () {
		foreach ( array( 'bale', 'telegram' ) as $net ) {
			$key  = 'options_gl_ch_' . $net . '_seed';
			$seed = get_option( $key, null );
			if ( null === $seed ) {
				continue;
			}
			$seed = trim( (string) $seed );
			$bots = get_option( 'gl_ch_bots', array() );
			$bots = is_array( $bots ) ? $bots : array();
			if ( preg_match( '/^\d+:[A-Za-z0-9_-]{20,}$/', $seed ) && empty( $bots[ $net ]['token'] ) ) {
				$bots[ $net ] = array_merge(
					array( 'token' => '', 'base' => '', 'relay_header' => 'X-Relay-Secret', 'relay_secret' => '' ),
					isset( $bots[ $net ] ) && is_array( $bots[ $net ] ) ? $bots[ $net ] : array(),
					array( 'token' => $seed )
				);
				update_option( 'gl_ch_bots', $bots, false );
			}
			delete_option( $key );
			delete_option( '_' . $key );
		}
	},
	20
);
