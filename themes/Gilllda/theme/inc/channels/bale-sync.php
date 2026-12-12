<?php
/**
 * Channels — Bale mirrors of the Telegram channels.
 *
 * 1. Each Telegram channel in gl_ch_bale_pairs() gets a Bale row with the same content types (once, no duplicates).
 *    From then on every new item and every drip item goes to both networks.
 * 2. One-time «mirror» (option gl_ch_bale_mirror_v4), started automatically as soon as a Bale bot token exists:
 *    a) wipe: every message the bot can reach in the Bale channels is deleted (logged message ids, then every id
 *       below a fresh probe message, newest first, 30 per minute);
 *    b) send: the clean set of what Telegram shows, in Telegram order, one item every 2 minutes inside the
 *       posting window — module posts (log) via the normal composer, plus the hand-made store posts in
 *       hand-made posts via the gl_ch_bale_manual filter (none at the moment).
 *    Telegram is never touched. Admins see the progress as a notice.
 *
 * @package bluebox
 */

defined( 'ABSPATH' ) || exit;

const GL_CH_MIRROR_OPT = 'gl_ch_bale_mirror_v4'; // v4: again with Bale formatting (no raw HTML tags) and the store bot now admin

/** Telegram chat → [Bale chat, name]. */
function gl_ch_bale_pairs() {
	return (array) apply_filters(
		'gl_ch_bale_pairs',
		array(
			'@gillldactionary' => array( '@gillldactionary', 'کانال بله مجله گیلدا' ),
			'@gillldastore'    => array( '@gilllda', 'کانال بله فروشگاه گیلدا' ),
		)
	);
}

/** Step 1: add the Bale rows (once). */
function gl_ch_bale_add_rows() {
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
			$s['channels'][]                       = $row;
			$have[ 'bale' . strtolower( $chat ) ] = true;
			$added++;
		}
	}
	if ( $added ) {
		gl_ch_save_settings( $s );
	}
	update_option( 'gl_ch_bale_rows_v1', array( 't' => time(), 'added' => $added ), false );
}

/** The Bale twin row of a Telegram row (active), or null. */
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

/** Telegram rows that have an active Bale twin: list of [telegram row, bale row]. */
function gl_ch_bale_couples() {
	$out = array();
	foreach ( gl_ch_settings( true )['channels'] as $tg ) {
		if ( 'telegram' === $tg['net'] && ( $b = gl_ch_bale_twin( $tg ) ) ) { // phpcs:ignore
			$out[] = array( $tg, $b );
		}
	}
	return $out;
}

/** Hand-made Telegram posts to copy: none — the store channel is re-posted in the module format (filter for later use). */
function gl_ch_bale_manual() {
	return (array) apply_filters( 'gl_ch_bale_manual', array() );
}

/* -------------------------------------------------------------------------
 * State
 * ---------------------------------------------------------------------- */

function gl_ch_mirror_state() {
	$s = get_option( GL_CH_MIRROR_OPT, array() );
	return is_array( $s ) ? $s : array();
}

function gl_ch_mirror_save( $s ) {
	update_option( GL_CH_MIRROR_OPT, $s, false );
}

function gl_ch_mirror_next_tick( $delay = 60 ) {
	if ( ! wp_next_scheduled( 'gl_ch_mirror_tick' ) ) {
		wp_schedule_single_event( time() + $delay, 'gl_ch_mirror_tick' );
	}
}

/** Start: stop the older catch-up, plan the wipe. */
function gl_ch_mirror_start() {
	foreach ( (array) _get_cron_array() as $ts => $hooks ) {
		foreach ( array( 'gl_ch_bale_one' ) as $hook ) {
			if ( isset( $hooks[ $hook ] ) ) {
				foreach ( $hooks[ $hook ] as $ev ) {
					wp_unschedule_event( $ts, $hook, $ev['args'] );
				}
			}
		}
	}
	$wipe = array();
	foreach ( gl_ch_bale_couples() as list( $tg, $b ) ) {
		$wipe[ $b['id'] ] = array( 'chat' => $b['chat'], 'mids' => gl_ch_mirror_logged_mids( $b['id'] ), 'next' => null, 'done' => 0 );
	}
	gl_ch_mirror_save(
		array(
			'phase'   => 'wipe',
			'started' => time(),
			'wipe'    => $wipe,
			'jobs'    => array(),
			'sent'    => 0,
			'failed'  => array(),
		)
	);
	gl_ch_mirror_next_tick( 30 );
}

/** Message ids the module logged for a channel (any post type). */
function gl_ch_mirror_logged_mids( $channel_id ) {
	global $wpdb;
	$mids = array();
	$rows = $wpdb->get_col( "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_gl_ch_log'" ); // phpcs:ignore WordPress.DB
	foreach ( $rows as $raw ) {
		$log = maybe_unserialize( $raw );
		if ( is_array( $log ) && ! empty( $log[ $channel_id ]['mid'] ) ) {
			$mids[] = (int) $log[ $channel_id ]['mid'];
		}
	}
	return array_values( array_unique( $mids ) );
}

/** Remove a channel's entries from every item log (so the item counts as «not sent» there). */
function gl_ch_mirror_forget( $channel_id ) {
	global $wpdb;
	$ids = $wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_gl_ch_log'" ); // phpcs:ignore WordPress.DB
	foreach ( $ids as $pid ) {
		$log = get_post_meta( $pid, '_gl_ch_log', true );
		if ( is_array( $log ) && isset( $log[ $channel_id ] ) ) {
			unset( $log[ $channel_id ] );
			$log ? update_post_meta( $pid, '_gl_ch_log', $log ) : delete_post_meta( $pid, '_gl_ch_log' );
		}
	}
}

/** The ordered job list: [date, kind, ref, bale channel id]. */
function gl_ch_mirror_jobs() {
	$jobs = array();
	foreach ( gl_ch_bale_couples() as list( $tg, $b ) ) {
		global $wpdb;
		$ids = $wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_gl_ch_log'" ); // phpcs:ignore WordPress.DB
		foreach ( $ids as $pid ) {
			$log = get_post_meta( $pid, '_gl_ch_log', true );
			if ( is_array( $log ) && ! empty( $log[ $tg['id'] ]['ok'] ) && ! gl_ch_blocked_reason( $pid ) && in_array( get_post_type( $pid ), (array) $b['types'], true ) ) {
				$jobs[] = array( (int) $log[ $tg['id'] ]['t'], 'post', (int) $pid, $b['id'] );
			}
		}
		// Store channel: every published product, even one Telegram has not logged yet.
		if ( in_array( 'product', (array) $b['types'], true ) ) {
			$have = array();
			foreach ( $jobs as $j ) {
				if ( $j[3] === $b['id'] ) {
					$have[ $j[2] ] = 1;
				}
			}
			foreach ( get_posts( array( 'post_type' => 'product', 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids', 'orderby' => 'date', 'order' => 'ASC' ) ) as $pid ) {
				if ( ! isset( $have[ $pid ] ) && ! gl_ch_blocked_reason( $pid ) ) {
					$jobs[] = array( (int) get_post_time( 'U', true, $pid ), 'post', (int) $pid, $b['id'] );
				}
			}
		}
		foreach ( gl_ch_bale_manual() as $i => $m ) {
			if ( strtolower( $m['tg'] ?? '' ) === strtolower( $tg['chat'] ) ) {
				$jobs[] = array( (int) strtotime( $m['date'] ), 'manual', (int) $i, $b['id'] );
			}
		}
	}
	usort(
		$jobs,
		static function ( $a, $c ) {
			return $a[0] - $c[0];
		}
	);
	return $jobs;
}

/** Send one hand-made post (product photos + caption) to a Bale chat. */
function gl_ch_mirror_send_manual( $m, $chat ) {
	$p = get_page_by_path( $m['product'], OBJECT, 'product' );
	if ( ! $p ) {
		return array( false, 'محصول ' . $m['product'] . ' پیدا نشد' );
	}
	$prod  = wc_get_product( $p->ID );
	$atts  = array_values( array_filter( array_merge( array( (int) $prod->get_image_id() ), array_map( 'intval', $prod->get_gallery_image_ids() ) ) ) );
	$atts  = array_slice( $atts, (int) $m['from'], (int) $m['count'] );
	$files = array();
	$temps = array();
	foreach ( $atts as $att ) {
		$f = gl_ch_photo_file( $att );
		if ( $f ) {
			$files[] = $f['path'];
			if ( $f['temp'] ) {
				$temps[] = $f['path'];
			}
		}
	}
	if ( ! $files ) {
		return array( false, 'عکسی پیدا نشد' );
	}
	$caption = (string) $m['caption'];
	if ( count( $files ) > 1 ) {
		$media  = array();
		$upload = array();
		foreach ( $files as $i => $path ) {
			$item = array( 'type' => 'photo', 'media' => 'attach://photo' . $i );
			if ( 0 === $i && '' !== $caption ) {
				$item['caption']    = $caption;
				$item['parse_mode'] = 'HTML';
			}
			$media[]                = $item;
			$upload[ 'photo' . $i ] = $path;
		}
		$r = gl_ch_multipart( 'bale', 'sendMediaGroup', array( 'chat_id' => $chat, 'media' => $media ), $upload );
		if ( ! $r[0] ) { // album refused: photos one by one
			foreach ( $files as $i => $path ) {
				$r = gl_ch_multipart( 'bale', 'sendPhoto', array( 'chat_id' => $chat, 'caption' => 0 === $i ? $caption : '', 'parse_mode' => 0 === $i && '' !== $caption ? 'HTML' : '' ), array( 'photo' => $path ) );
			}
		}
	} else {
		$r = gl_ch_multipart( 'bale', 'sendPhoto', array( 'chat_id' => $chat, 'caption' => $caption, 'parse_mode' => '' !== $caption ? 'HTML' : '' ), array( 'photo' => $files[0] ) );
		if ( ! $r[0] && preg_match( '/parse|entit|caption/i', $r[1] ) ) {
			$r = gl_ch_multipart( 'bale', 'sendPhoto', array( 'chat_id' => $chat, 'caption' => mb_substr( wp_strip_all_tags( $caption ), 0, 1000 ) ), array( 'photo' => $files[0] ) );
		}
	}
	foreach ( $temps as $t ) {
		wp_delete_file( $t );
	}
	return array( (bool) $r[0], $r[1] );
}

/* -------------------------------------------------------------------------
 * Worker (one step per minute)
 * ---------------------------------------------------------------------- */

add_action(
	'gl_ch_mirror_tick',
	static function () {
		$s = gl_ch_mirror_state();
		if ( empty( $s['phase'] ) || 'done' === $s['phase'] || ! gl_ch_bot_ready( 'bale' ) ) {
			return;
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 ); // phpcs:ignore
		}

		if ( 'wipe' === $s['phase'] ) {
			$budget = 25;
			foreach ( $s['wipe'] as $cid => &$w ) {
				if ( $w['done'] || $budget <= 0 ) {
					continue;
				}
				// a) logged ids
				while ( $w['mids'] && $budget > 0 ) {
					gl_ch_call( 'bale', 'deleteMessage', array( 'chat_id' => $w['chat'], 'message_id' => array_pop( $w['mids'] ) ) );
					$budget--;
				}
				if ( $w['mids'] ) {
					continue;
				}
				// b) probe the newest id once, then walk down
				if ( null === $w['next'] ) {
					$r = gl_ch_call( 'bale', 'sendMessage', array( 'chat_id' => $w['chat'], 'text' => '…' ) );
					$n = gl_ch_mid( $r );
					if ( $n ) {
						gl_ch_call( 'bale', 'deleteMessage', array( 'chat_id' => $w['chat'], 'message_id' => $n ) );
					}
					$w['next']  = ( $n > 1 && $n <= 5000 ) ? $n - 1 : 0; // unusual ids: only logged messages are removed
					$w['probe'] = $n;
					$w['note']  = $r[0] ? '' : $r[1];
					$budget--;
				}
				while ( $w['next'] > 0 && $budget > 0 ) {
					gl_ch_call( 'bale', 'deleteMessage', array( 'chat_id' => $w['chat'], 'message_id' => $w['next'] ) );
					$w['next']--;
					$budget--;
				}
				if ( $w['next'] <= 0 ) {
					$w['done'] = 1;
				}
			}
			unset( $w );
			$fill = get_option( 'gl_ch_store_fill_v3' );
			if ( ! array_filter( $s['wipe'], static fn( $w ) => empty( $w['done'] ) ) && empty( $fill['pending'] ) ) {
				foreach ( array_keys( $s['wipe'] ) as $cid ) {
					gl_ch_mirror_forget( $cid );
				}
				$s['phase'] = 'send';
				$s['jobs']  = gl_ch_mirror_jobs();
				$s['total'] = count( $s['jobs'] );
			}
			gl_ch_mirror_save( $s );
			gl_ch_mirror_next_tick( 60 );
			return;
		}

		// Store channel first and all at once (products are few; the owner wants the channel complete right away).
		$store = array_filter(
			$s['jobs'],
			static function ( $j ) {
				$c = gl_ch_channel( $j[3] );
				return 'post' === $j[1] && $c && in_array( 'product', (array) $c['types'], true );
			}
		);
		if ( $store ) {
			$s['jobs'] = array_values( array_diff_key( $s['jobs'], $store ) );
			gl_ch_mirror_save( $s ); // claim them before the slow sends, so a parallel tick cannot repeat them
			foreach ( $store as $job ) {
				$cid = $job[3];
				$log = gl_ch_dispatch( $job[2], $cid );
				if ( ! empty( $log[ $cid ]['ok'] ) ) {
					$s['sent']++;
				} else {
					$held          = get_post_meta( $job[2], '_gl_ch_held', true );
					$s['failed'][] = array( 'post', $job[2], get_the_title( $job[2] ) . ' — ' . ( $log[ $cid ]['msg'] ?? ( $held ? 'نگه داشته شد: ' . implode( '؛ ', (array) $held['why'] ) : 'ارسال نشد' ) ) );
				}
				sleep( 2 );
			}
			$s['last'] = time();
			if ( ! $s['jobs'] ) {
				$s['phase'] = 'done';
				$s['ended'] = time();
			}
			gl_ch_mirror_save( $s );
			if ( 'done' !== $s['phase'] ) {
				gl_ch_mirror_next_tick( 120 );
			}
			return;
		}

		// send: one job per tick, 2 minutes apart, inside the posting window
		if ( ! gl_ch_in_window( time() ) ) {
			gl_ch_mirror_next_tick( max( 60, gl_ch_window_slot( time() ) - time() ) );
			return;
		}
		$s['last'] = time();
		$job       = array_shift( $s['jobs'] );
		if ( $job ) {
			list( , $kind, $ref, $cid ) = $job;
			$c = gl_ch_channel( $cid );
			if ( $c ) {
				if ( 'post' === $kind ) {
					$log  = gl_ch_dispatch( $ref, $cid );
					$ok   = ! empty( $log[ $cid ]['ok'] );
					$held = get_post_meta( $ref, '_gl_ch_held', true );
					$msg  = $log[ $cid ]['msg'] ?? ( $held ? 'نگه داشته شد: ' . implode( '؛ ', (array) $held['why'] ) : 'ارسال نشد' );
					$msg  = get_the_title( $ref ) . ' — ' . $msg;
				} else {
					$m = gl_ch_bale_manual()[ $ref ] ?? null;
					if ( ! $m ) {
						gl_ch_mirror_save( $s );
						gl_ch_mirror_next_tick( 5 );
						return;
					}
					list( $ok, $msg ) = gl_ch_mirror_send_manual( $m, $c['chat'] );
				}
				if ( $ok ) {
					$s['sent']++;
				} else {
					$s['failed'][] = array( $kind, $ref, $msg );
				}
			}
		}
		if ( ! $s['jobs'] ) {
			$s['phase'] = 'done';
			$s['ended'] = time();
		}
		gl_ch_mirror_save( $s );
		if ( 'done' !== $s['phase'] ) {
			gl_ch_mirror_next_tick( 120 );
		}
	}
);

add_action(
	'init',
	static function () {
		if ( ! get_option( 'gl_ch_bale_rows_v1' ) ) {
			gl_ch_bale_add_rows();
		}
		$s = gl_ch_mirror_state();
		if ( empty( $s['phase'] ) ) {
			if ( gl_ch_bot_ready( 'bale' ) && gl_ch_bale_couples() ) {
				gl_ch_mirror_start();
			}
		} elseif ( 'done' !== $s['phase'] && ! wp_next_scheduled( 'gl_ch_mirror_tick' ) ) {
			gl_ch_mirror_next_tick( 60 ); // the chain broke (cron lost an event): continue
		}
	},
	30
);

/** «اجرای دوباره»: wipe and mirror again (e.g. after making the bot an admin). */
add_action(
	'admin_post_gl_ch_mirror_again',
	static function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'دسترسی ندارید.' );
		}
		check_admin_referer( 'gl_ch_mirror_again' );
		gl_ch_mirror_start();
		wp_safe_redirect( wp_get_referer() ?: admin_url() );
		exit;
	}
);

/** Is the Bale mirror still wiping/sending? */
function gl_ch_mirror_busy() {
	$p = gl_ch_mirror_state()['phase'] ?? '';
	return in_array( $p, array( 'wipe', 'send' ), true );
}

/**
 * One-time store fill: every published product (in stock or not) that the module has not posted to the Telegram
 * store channel goes out right away, oldest first (one background run, no posting window, no queue), all in the
 * module format. The Bale mirror waits for it and then copies the Telegram set in order. New products keep
 * going out automatically on publish.
 */
function gl_ch_store_missing() {
	$tg = null;
	foreach ( gl_ch_active_channels( 'product' ) as $c ) {
		if ( 'telegram' === $c['net'] ) {
			$tg = $c;
			break;
		}
	}
	if ( ! $tg ) {
		return array( null, array() );
	}
	$ids = get_posts(
		array(
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'posts_per_page' => 200,
			'orderby'        => 'date',
			'order'          => 'ASC',
			'fields'         => 'ids',
			'no_found_rows'  => true,
		)
	);
	$out = array();
	foreach ( $ids as $id ) {
		$log = get_post_meta( $id, '_gl_ch_log', true );
		if ( gl_ch_blocked_reason( $id ) ) {
			continue;
		}
		if ( ( is_array( $log ) && ! empty( $log[ $tg['id'] ]['ok'] ) ) || gl_ch_legacy_sent( $id, $tg ) ) {
			continue;
		}
		$out[] = (int) $id;
	}
	return array( $tg, $out );
}

add_action(
	'gl_ch_store_fill_run',
	static function () {
		list( $tg, $ids ) = gl_ch_store_missing();
		if ( ! $tg ) {
			return;
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore
		}
		// v3: the v2 posts had black backgrounds (transparent WebP → JPEG). Remove them (bot messages < 48 h) and post again.
		$prev = get_option( 'gl_ch_store_fill_v2' );
		foreach ( (array) ( $prev['ids'] ?? array() ) as $old ) {
			$log = get_post_meta( $old, '_gl_ch_log', true );
			if ( is_array( $log ) && ! empty( $log[ $tg['id'] ] ) ) {
				if ( ! empty( $log[ $tg['id'] ]['mid'] ) ) {
					gl_ch_call( 'telegram', 'deleteMessage', array( 'chat_id' => $tg['chat'], 'message_id' => (int) $log[ $tg['id'] ]['mid'] ) );
				}
				unset( $log[ $tg['id'] ] );
				$log ? update_post_meta( $old, '_gl_ch_log', $log ) : delete_post_meta( $old, '_gl_ch_log' );
			}
		}
		list( $tg, $ids ) = gl_ch_store_missing();
		$done = array();
		foreach ( $ids as $id ) {
			$log = gl_ch_dispatch( $id, $tg['id'] ); // Telegram store channel; the Bale mirror copies it after
			if ( ! empty( $log[ $tg['id'] ]['ok'] ) ) {
				$done[] = $id;
			}
			sleep( 2 );
		}
		update_option( 'gl_ch_store_fill_v3', array( 't' => time(), 'ids' => $done, 'left' => array_values( array_diff( $ids, $done ) ) ), false );
	}
);

add_action(
	'init',
	static function () {
		$o = get_option( 'gl_ch_store_fill_v3' );
		if ( ( $o && empty( $o['pending'] ) ) || wp_next_scheduled( 'gl_ch_store_fill_run' ) || ! gl_ch_active_channels( 'product' ) ) {
			return; // done, or already scheduled (a lost event is scheduled again)
		}
		update_option( 'gl_ch_store_fill_v3', array( 't' => time(), 'pending' => 1 ), false );
		wp_schedule_single_event( time() + 10, 'gl_ch_store_fill_run' );
	},
	40
);

/* Old one-time catch-up events (previous version): handled by the mirror now. */
add_action( 'gl_ch_bale_one', '__return_null', 10, 2 );

/** Admin notice: waiting for the token / progress / result. */
add_action(
	'admin_notices',
	static function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s   = gl_ch_mirror_state();
		$url = function_exists( 'gl_ch_settings_url' ) ? gl_ch_settings_url() : admin_url();
		$fa  = static fn( $n ) => function_exists( 'gl_fa_num' ) ? gl_fa_num( (int) $n ) : (int) $n;
		if ( empty( $s['phase'] ) ) {
			if ( ! gl_ch_bot_ready( 'bale' ) ) {
				echo '<div class="notice notice-warning"><p><strong>همسان‌سازی بله با تلگرام منتظر توکن ربات بله است.</strong> <a href="' . esc_url( $url ) . '">توکن را در «انتشار در کانال‌ها» وارد کنید</a>؛ بعد کانال‌های بله خالی و دقیقاً مثل تلگرام پر می‌شوند.</p></div>';
			}
			return;
		}
		if ( 'wipe' === $s['phase'] ) {
			echo '<div class="notice notice-info"><p><strong>همسان‌سازی بله:</strong> در حال پاک کردن پست‌های قبلی کانال‌های بله…</p></div>';
		} elseif ( 'send' === $s['phase'] ) {
			$fail = (array) ( $s['failed'] ?? array() );
			$next = wp_next_scheduled( 'gl_ch_mirror_tick' );
			$hm   = static fn( $t ) => $t ? $fa( wp_date( 'H:i', $t ) ) : '—';
			echo '<div class="notice ' . ( $fail ? 'notice-warning' : 'notice-info' ) . '"><p><strong>همسان‌سازی بله:</strong> ' . esc_html( $fa( $s['sent'] ) . ' از ' . $fa( $s['total'] ?? 0 ) ) . ' پست منتشر شد (هر ۲ دقیقه یکی، به ترتیب تلگرام، ساعت ' . esc_html( $fa( gl_ch_settings()['win_start'] ) . ' تا ' . $fa( gl_ch_settings()['win_end'] ) ) . ').'
				. ' آخرین تلاش: ' . esc_html( $hm( $s['last'] ?? 0 ) ) . ' · ارسال بعدی: ' . esc_html( $hm( $next ) )
				. ( $fail ? '<br><strong>' . esc_html( $fa( count( $fail ) ) ) . ' ارسال ناموفق.</strong> آخرین خطا: ' . esc_html( mb_substr( (string) end( $fail )[2], 0, 200 ) ) : '' )
				. '</p></div>';
		} elseif ( 'done' === $s['phase'] && ( time() - (int) ( $s['ended'] ?? 0 ) ) < 3 * DAY_IN_SECONDS ) {
			$fail = (array) ( $s['failed'] ?? array() );
			$cls  = $fail ? 'notice-warning' : 'notice-success';
			$again = wp_nonce_url( admin_url( 'admin-post.php?action=gl_ch_mirror_again' ), 'gl_ch_mirror_again' );
			echo '<div class="notice ' . esc_attr( $cls ) . ' is-dismissible"><p><strong>همسان‌سازی بله تمام شد:</strong> ' . esc_html( $fa( $s['sent'] ) ) . ' پست منتشر شد' . ( $fail ? '، ' . esc_html( $fa( count( $fail ) ) ) . ' مورد ناموفق (' . esc_html( mb_substr( (string) end( $fail )[2], 0, 160 ) ) . ')' : '' ) . '. <a href="' . esc_url( $again ) . '" onclick="return confirm(\'کانال‌های بله دوباره پاک و از نو همسان شوند؟\')">اجرای دوباره</a></p></div>';
			foreach ( (array) ( $s['wipe'] ?? array() ) as $w ) {
				if ( ! empty( $w['note'] ) || empty( $w['probe'] ) ) {
					echo '<div class="notice notice-warning"><p>کانال ' . esc_html( $w['chat'] ) . ': ربات نتوانست پیام بفرستد/پاک کند (' . esc_html( $w['note'] ?? '' ) . '). ربات باید مدیر کانال با اجازه ارسال و حذف پیام باشد.</p></div>';
				}
			}
		}
	}
);
