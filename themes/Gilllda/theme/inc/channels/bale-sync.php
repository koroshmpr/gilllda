<?php
/**
 * Channels — Bale mirrors of the Telegram channels, and a one-time catch-up.
 *
 * 1. Each Telegram channel listed in gl_ch_bale_pairs() gets a Bale row with the same content types
 *    (added once; edit or switch it off on the settings page as usual).
 * 2. Catch-up: everything the module already posted to a Telegram channel (log or old-module meta) and the
 *    extra items in gl_ch_bale_extra() are sent to its Bale twin, oldest first, 4 minutes apart, inside the
 *    posting window. It waits until a Bale bot token is saved. Each item goes only to the Bale channel
 *    (gl_ch_dispatch with $only), so Telegram never gets a duplicate.
 * 3. From then on both rows are active, so every new item (and every drip item) goes to both networks.
 *
 * @package bluebox
 */

defined( 'ABSPATH' ) || exit;

/** Telegram chat → Bale chat. */
function gl_ch_bale_pairs() {
	return (array) apply_filters(
		'gl_ch_bale_pairs',
		array(
			'@gillldactionary' => array( '@gillldactionary', 'کانال بله مجله گیلدا' ),
			'@gillldastore'    => array( '@gilllda', 'کانال بله فروشگاه گیلدا' ),
		)
	);
}

/** Items posted by hand in a Telegram channel (not in the module log) that Bale should get too: Telegram chat → product slugs. */
function gl_ch_bale_extra() {
	return (array) apply_filters( 'gl_ch_bale_extra', array( '@gillldastore' => array( 'lili-backpack', 'parastoo' ) ) );
}

/** Step 1: add the Bale rows (once). */
function gl_ch_bale_add_rows() {
	if ( get_option( 'gl_ch_bale_rows_v1' ) ) {
		return;
	}
	$s     = gl_ch_settings( true );
	$have  = array();
	foreach ( $s['channels'] as $c ) {
		$have[ $c['net'] . strtolower( $c['chat'] ) ] = true;
	}
	$added = 0;
	foreach ( $s['channels'] as $c ) {
		$key = strtolower( $c['chat'] );
		if ( 'telegram' !== $c['net'] || ! isset( gl_ch_bale_pairs()[ $key ] ) ) {
			continue;
		}
		list( $chat, $name ) = gl_ch_bale_pairs()[ $key ];
		if ( isset( $have[ 'bale' . strtolower( $chat ) ] ) ) {
			continue;
		}
		$row = gl_ch_sanitize_channel( array( 'id' => 'bl' . substr( $c['id'], 0, 10 ), 'net' => 'bale', 'chat' => $chat, 'name' => $name, 'types' => $c['types'], 'on' => 1 ) );
		if ( $row ) {
			$s['channels'][] = $row;
			$have[ 'bale' . strtolower( $chat ) ] = true;
			$added++;
		}
	}
	if ( $added ) {
		gl_ch_save_settings( $s );
	}
	update_option( 'gl_ch_bale_rows_v1', array( 't' => time(), 'added' => $added ), false );
}

/** The Bale twin row of a Telegram row, or null. */
function gl_ch_bale_twin( $tg ) {
	$pair = gl_ch_bale_pairs()[ strtolower( $tg['chat'] ) ] ?? null;
	if ( ! $pair ) {
		return null;
	}
	foreach ( gl_ch_settings()['channels'] as $c ) {
		if ( 'bale' === $c['net'] && strtolower( $c['chat'] ) === strtolower( $pair[0] ) && ! empty( $c['on'] ) ) {
			return $c;
		}
	}
	return null;
}

/** Step 2: schedule the catch-up (once, as soon as a Bale bot token exists). */
function gl_ch_bale_schedule_catchup() {
	$state = get_option( 'gl_ch_bale_sync_v1', array() );
	if ( ! empty( $state['scheduled'] ) || ! gl_ch_bot_ready( 'bale' ) ) {
		return;
	}
	$jobs = array(); // [post_id, bale channel id, sort key]
	foreach ( gl_ch_settings( true )['channels'] as $tg ) {
		if ( 'telegram' !== $tg['net'] ) {
			continue;
		}
		$bale = gl_ch_bale_twin( $tg );
		if ( ! $bale ) {
			continue;
		}
		$types = array_values( array_intersect( (array) $tg['types'], array( 'post', 'product', 'gl_showcase' ) ) );
		$ids   = $types ? get_posts(
			array(
				'post_type'        => $types,
				'post_status'      => 'publish',
				'posts_per_page'   => 500,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => true,
			)
		) : array();
		$extra = array();
		foreach ( (array) ( gl_ch_bale_extra()[ strtolower( $tg['chat'] ) ] ?? array() ) as $slug ) {
			$p = get_page_by_path( $slug, OBJECT, array( 'product', 'post' ) );
			if ( $p && 'publish' === $p->post_status ) {
				$extra[ $p->ID ] = true;
			}
		}
		foreach ( array_unique( array_merge( $ids, array_keys( $extra ) ) ) as $id ) {
			$log = get_post_meta( $id, '_gl_ch_log', true );
			$log = is_array( $log ) ? $log : array();
			if ( ! empty( $log[ $bale['id'] ]['ok'] ) || gl_ch_blocked_reason( $id ) ) {
				continue; // already in Bale, or cannot be sent
			}
			$in_tg = ! empty( $log[ $tg['id'] ]['ok'] ) || gl_ch_legacy_sent( $id, $tg ) || isset( $extra[ $id ] );
			if ( ! $in_tg ) {
				continue; // not in Telegram yet: the drip / new-item flow sends it to both later
			}
			$t      = ! empty( $log[ $tg['id'] ]['t'] ) ? (int) $log[ $tg['id'] ]['t'] : (int) get_post_time( 'U', true, $id );
			$jobs[] = array( (int) $id, $bale['id'], $t );
		}
	}
	usort(
		$jobs,
		static function ( $a, $b ) {
			return $a[2] - $b[2];
		}
	);
	$at = time() + 120;
	foreach ( $jobs as $j ) {
		$at = gl_ch_window_slot( $at );
		if ( ! wp_next_scheduled( 'gl_ch_bale_one', array( $j[0], $j[1] ) ) ) {
			wp_schedule_single_event( $at, 'gl_ch_bale_one', array( $j[0], $j[1] ) );
		}
		$at += 4 * MINUTE_IN_SECONDS;
	}
	update_option( 'gl_ch_bale_sync_v1', array( 'scheduled' => time(), 'n' => count( $jobs ), 'until' => $at ), false );
}

/** One catch-up item → its Bale channel only; up to 3 tries, 20 minutes apart. */
add_action(
	'gl_ch_bale_one',
	static function ( $post_id, $channel_id ) {
		if ( get_transient( 'gl_ch_lock_' . (int) $post_id ) ) {
			wp_schedule_single_event( time() + 5 * MINUTE_IN_SECONDS, 'gl_ch_bale_one', array( $post_id, $channel_id ) );
			return;
		}
		$log = gl_ch_dispatch( (int) $post_id, $channel_id );
		$l   = $log[ $channel_id ] ?? null;
		if ( $l && empty( $l['ok'] ) && (int) $l['n'] < 3 ) {
			wp_schedule_single_event( gl_ch_window_slot( time() + 20 * MINUTE_IN_SECONDS ), 'gl_ch_bale_one', array( $post_id, $channel_id ) );
		}
	},
	10,
	2
);

add_action(
	'init',
	static function () {
		if ( ! get_option( 'gl_ch_bale_rows_v1' ) ) {
			gl_ch_bale_add_rows();
		}
		$state = get_option( 'gl_ch_bale_sync_v1', array() );
		if ( empty( $state['scheduled'] ) && gl_ch_bot_ready( 'bale' ) ) {
			gl_ch_bale_schedule_catchup();
		}
	},
	30
);

/** Admin notice while the catch-up waits for the Bale bot token / after it is scheduled. */
add_action(
	'admin_notices',
	static function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$state = get_option( 'gl_ch_bale_sync_v1', array() );
		$url   = function_exists( 'gl_ch_settings_url' ) ? gl_ch_settings_url() : admin_url();
		if ( empty( $state['scheduled'] ) && ! gl_ch_bot_ready( 'bale' ) ) {
			echo '<div class="notice notice-warning"><p><strong>کانال‌های بله آماده‌اند</strong> ولی توکن ربات بله وارد نشده. <a href="' . esc_url( $url ) . '">توکن را در «انتشار در کانال‌ها» وارد کنید</a> تا هرچه در تلگرام هست به بله هم فرستاده شود.</p></div>';
		} elseif ( ! empty( $state['scheduled'] ) && (int) ( $state['until'] ?? 0 ) > time() && ( isset( $_GET['page'] ) || 'dashboard' === ( get_current_screen()->id ?? '' ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="notice notice-info"><p>همگام‌سازی بله: ' . esc_html( gl_fa_num( (int) $state['n'] ) ) . ' مورد از تلگرام به ترتیب در کانال‌های بله منتشر می‌شود (هر ۴ دقیقه یکی، داخل ساعت مجاز).</p></div>';
		}
	}
);
