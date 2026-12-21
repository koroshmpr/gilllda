<?php
/**
 * Story stats: what visitors watch and tap, and which orders came after a story.
 *
 * js/stories.js batches events and sends them with navigator.sendBeacon to POST /wp-json/gilllda/v1/stories/ev:
 *   { d: 'YYYY-MM-DD', e: [ [key, ev], … ] }
 *   ev o = circle opened, d = circle watched to the end   (key = group id: mag, p12, sp …)
 *   ev v = item seen (once per page view), c = CTA tapped (key = item key: «group.id», e.g. mag.123, p12.12)
 * Only keys found in today's payload are accepted; requests are rate-limited per IP.
 *
 * A CTA tap sets cookie gl_st_src = item key (7 days). An order placed with it gets meta _gl_st_src and adds
 * n (orders) and r (revenue, order total) to that key.
 *
 * Option gl_st_stats (autoload off): [ day => [ key => [ ev => count ] ] ], kept 60 days.
 *
 * @package bluebox
 */

defined( 'ABSPATH' ) || exit;

const GL_ST_KEEP_DAYS  = 60;
const GL_ST_RANK_DAYS  = 14;
const GL_ST_RANK_VIEWS = 50;

function gl_st_stats() {
	$s = get_option( 'gl_st_stats', array() );
	return is_array( $s ) ? $s : array();
}

/** Add counts: [ key => [ ev => n ] ] to a day. */
function gl_st_stats_add( array $counts, $day = null ) {
	if ( ! $counts ) {
		return;
	}
	$day = $day ? $day : gl_st_today();
	$s   = gl_st_stats();
	if ( ! isset( $s[ $day ] ) ) {
		$s[ $day ] = array();
		// A new day: drop days past the keep window.
		$cut = ( new DateTimeImmutable( $day, wp_timezone() ) )->modify( '-' . GL_ST_KEEP_DAYS . ' day' )->format( 'Y-m-d' );
		foreach ( array_keys( $s ) as $d ) {
			if ( $d < $cut ) {
				unset( $s[ $d ] );
			}
		}
	}
	foreach ( $counts as $key => $evs ) {
		foreach ( $evs as $ev => $n ) {
			$s[ $day ][ $key ][ $ev ] = ( $s[ $day ][ $key ][ $ev ] ?? 0 ) + $n;
		}
	}
	update_option( 'gl_st_stats', $s, false );
}

/** Group ids and item keys of a payload. */
function gl_st_allowed_keys( $c ) {
	$groups = array();
	$items  = array();
	foreach ( $c['groups'] ?? array() as $g ) {
		$groups[ $g['id'] ] = 1;
		foreach ( $g['items'] as $it ) {
			$items[ $g['id'] . '.' . $it['id'] ] = 1;
		}
	}
	return array( $groups, $items );
}

function gl_st_client_ip() {
	return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : ''; // phpcs:ignore
}

/** POST /stories/ev */
function gl_st_rest_events( WP_REST_Request $req ) {
	$res = new WP_REST_Response( null, 204 );
	$res->header( 'Cache-Control', 'no-store' );

	$body = json_decode( (string) $req->get_body(), true );
	if ( ! is_array( $body ) || empty( $body['e'] ) || ! is_array( $body['e'] ) ) {
		return $res;
	}
	$c = gl_st_data();
	if ( ( $body['d'] ?? '' ) !== ( $c['d'] ?? '' ) ) {
		return $res; // yesterday's page left open: ignore
	}

	// Rate limit: 40 batches per IP per 10 minutes.
	$rl = 'gl_st_rl_' . md5( gl_st_client_ip() );
	$n  = (int) get_transient( $rl );
	if ( $n >= 40 ) {
		return new WP_REST_Response( null, 429 );
	}
	set_transient( $rl, $n + 1, 10 * MINUTE_IN_SECONDS );

	list( $groups, $items ) = gl_st_allowed_keys( $c );
	$counts = array();
	foreach ( array_slice( $body['e'], 0, 120 ) as $e ) {
		if ( ! is_array( $e ) || count( $e ) < 2 || ! is_string( $e[0] ) || ! is_string( $e[1] ) ) {
			continue;
		}
		list( $key, $ev ) = $e;
		$ok = in_array( $ev, array( 'o', 'd' ), true ) ? isset( $groups[ $key ] ) : ( in_array( $ev, array( 'v', 'c' ), true ) && isset( $items[ $key ] ) );
		// One batch cannot pump a key: at most 3 of each event.
		if ( $ok && ( $counts[ $key ][ $ev ] ?? 0 ) < 3 ) {
			$counts[ $key ][ $ev ] = ( $counts[ $key ][ $ev ] ?? 0 ) + 1;
		}
	}
	gl_st_stats_add( $counts );
	return $res;
}

add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'gilllda/v1',
			'/stories/ev',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => 'gl_st_rest_events',
			)
		);
	}
);

/* -------------------------------------------------------------------------
 * Sales: orders placed after a CTA tap (cookie gl_st_src, set by js/stories.js)
 * ---------------------------------------------------------------------- */

function gl_st_attribute_order( $order ) {
	$order = $order instanceof WC_Order ? $order : wc_get_order( $order );
	if ( ! $order || empty( $_COOKIE['gl_st_src'] ) || $order->get_meta( '_gl_st_src' ) ) {
		return;
	}
	$key = sanitize_text_field( wp_unslash( $_COOKIE['gl_st_src'] ) );
	if ( ! preg_match( '/^[a-z0-9_]{1,24}\.[a-z0-9]{1,24}$/', $key ) ) {
		return;
	}
	$order->update_meta_data( '_gl_st_src', $key );
	$order->save_meta_data();
	gl_st_stats_add( array( $key => array( 'n' => 1, 'r' => (float) $order->get_total() ) ) );
	if ( ! headers_sent() ) {
		setcookie( 'gl_st_src', '', time() - HOUR_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), false );
	}
}

add_action(
	'woocommerce_checkout_order_processed',
	static function ( $order_id, $posted = null, $order = null ) {
		gl_st_attribute_order( $order ? $order : $order_id );
	},
	20,
	3
);
add_action( 'woocommerce_store_api_checkout_order_processed', 'gl_st_attribute_order', 20 );

/* -------------------------------------------------------------------------
 * Reading the numbers
 * ---------------------------------------------------------------------- */

/** Totals per key over the last $days days (today included): [ key => [ o, d, v, c, n, r ] ]. */
function gl_st_totals( $days ) {
	$from = ( new DateTimeImmutable( 'now', wp_timezone() ) )->modify( '-' . ( (int) $days - 1 ) . ' day' )->format( 'Y-m-d' );
	$out  = array();
	foreach ( gl_st_stats() as $day => $keys ) {
		if ( $day < $from || ! is_array( $keys ) ) {
			continue;
		}
		foreach ( $keys as $key => $evs ) {
			foreach ( (array) $evs as $ev => $n ) {
				$out[ $key ][ $ev ] = ( $out[ $key ][ $ev ] ?? 0 ) + $n;
			}
		}
	}
	return $out;
}

/**
 * Rows per circle: [ gid => [ o, d, v, c, n, r, items => [ id => [ v, c, n, r ] ] ] ], most opened first.
 * Product circles of the same bag over days share the id p<ID>.
 */
function gl_st_report( $days ) {
	$rows = array();
	$zero = array( 'o' => 0, 'd' => 0, 'v' => 0, 'c' => 0, 'n' => 0, 'r' => 0 );
	foreach ( gl_st_totals( $days ) as $key => $evs ) {
		$parts = explode( '.', (string) $key, 2 );
		$gid   = $parts[0];
		if ( ! isset( $rows[ $gid ] ) ) {
			$rows[ $gid ] = $zero + array( 'items' => array() );
		}
		foreach ( $evs as $ev => $n ) {
			if ( isset( $zero[ $ev ] ) ) {
				$rows[ $gid ][ $ev ] += $n;
			}
		}
		if ( isset( $parts[1] ) ) {
			$it = array_intersect_key( $evs, array_flip( array( 'v', 'c', 'n', 'r' ) ) ) + array( 'v' => 0, 'c' => 0, 'n' => 0, 'r' => 0 );
			$rows[ $gid ]['items'][ $parts[1] ] = $it;
		}
	}
	uasort(
		$rows,
		static function ( $a, $b ) {
			return ( $b['o'] + $b['v'] ) <=> ( $a['o'] + $a['v'] );
		}
	);
	return $rows;
}

/** Readable name of a circle / item id. */
function gl_st_label( $gid, $item = '' ) {
	$fixed = array( 'sp' => 'ویژه', 'flash' => 'تخفیف', 'new' => 'تازه‌ها', 'mag' => 'مجله', 'cust' => 'مشتری‌ها' );
	if ( '' === $item ) {
		if ( isset( $fixed[ $gid ] ) ) {
			return $fixed[ $gid ];
		}
		if ( preg_match( '/^p(\d+)$/', $gid, $m ) ) {
			$t = get_the_title( (int) $m[1] );
			return $t ? $t : 'محصول #' . $m[1];
		}
		return $gid;
	}
	if ( 'sp' === $gid ) {
		$c = function_exists( 'gl_pr_campaign' ) ? gl_pr_campaign( $item ) : null;
		return $c ? $c['name'] : 'کمپین ' . $item;
	}
	$t = ctype_digit( (string) $item ) ? get_the_title( (int) $item ) : '';
	return $t ? $t : '#' . $item;
}

/**
 * CTA rates for auto-ranking, from the last 14 days: [ product => [ id => rate ], post => [ id => rate ] ].
 * Only ids with at least 50 item views. A bag's views in «تخفیف» / «تازه‌ها» count for its own circle too.
 */
function gl_st_scores() {
	static $out = null;
	if ( null !== $out ) {
		return $out;
	}
	$sum = array( 'product' => array(), 'post' => array() );
	foreach ( gl_st_totals( GL_ST_RANK_DAYS ) as $key => $evs ) {
		$parts = explode( '.', (string) $key, 2 );
		if ( ! isset( $parts[1] ) || ! ctype_digit( $parts[1] ) ) {
			continue;
		}
		if ( 'mag' === $parts[0] ) {
			$type = 'post';
		} elseif ( in_array( $parts[0], array( 'flash', 'new' ), true ) || preg_match( '/^p\d+$/', $parts[0] ) ) {
			$type = 'product';
		} else {
			continue;
		}
		$id                       = (int) $parts[1];
		$sum[ $type ][ $id ]['v'] = ( $sum[ $type ][ $id ]['v'] ?? 0 ) + (int) ( $evs['v'] ?? 0 );
		$sum[ $type ][ $id ]['c'] = ( $sum[ $type ][ $id ]['c'] ?? 0 ) + (int) ( $evs['c'] ?? 0 );
	}
	$out = array( 'product' => array(), 'post' => array() );
	foreach ( $sum as $type => $ids ) {
		foreach ( $ids as $id => $t ) {
			if ( $t['v'] >= GL_ST_RANK_VIEWS ) {
				$out[ $type ][ $id ] = $t['c'] / $t['v'];
			}
		}
	}
	return $out;
}
