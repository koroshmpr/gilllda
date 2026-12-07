<?php
/**
 * «تخفیف زمان‌دار» — a product discount that runs in a window (until a date, or every day between two hours).
 *
 * Product meta _gl_flash: on, pct (percent off the regular price), sched (see core.php), label, places
 * (card / single / landing timers). While the window is open every price of the product and its variations
 * becomes min(current price, regular × (1 − pct)), rounded to `round` Toman; outside it the product's own
 * prices apply. Cart and checkout use the same filters, so the customer pays what the page showed.
 *
 * Caches: variation price hashes and the card variation transient include the window state; at every window
 * boundary a cron event clears product transients and purges page caches (gl_pr_purge_cache).
 *
 * @package bluebox
 */

defined( 'ABSPATH' ) || exit;

function gl_flash_defaults() {
	return array(
		'on'     => 0,
		'pct'    => 20,
		'sched'  => array_merge( gl_pr_sched_defaults(), array( 'mode' => 'range' ) ),
		'label'  => 'پیشنهاد ویژه',
		'card'   => 1,
		'single' => 1,
		'landing' => 1,
		'round'  => 1000,
	);
}

function gl_flash_clean( $in ) {
	$in = is_array( $in ) ? $in : array();
	$d  = gl_flash_defaults();
	$f  = array_merge( $d, array_intersect_key( $in, $d ) );

	$f['on']      = empty( $f['on'] ) ? 0 : 1;
	$f['pct']     = max( 1, min( 90, (int) $f['pct'] ) );
	$f['sched']   = gl_pr_sched_clean( $f['sched'] );
	if ( 'always' === $f['sched']['mode'] ) {
		$f['sched']['mode'] = 'range';
	}
	$f['label']   = sanitize_text_field( $f['label'] );
	$f['card']    = empty( $f['card'] ) ? 0 : 1;
	$f['single']  = empty( $f['single'] ) ? 0 : 1;
	$f['landing'] = empty( $f['landing'] ) ? 0 : 1;
	$f['round']   = in_array( (int) $f['round'], array( 1, 100, 1000, 10000 ), true ) ? (int) $f['round'] : 1000;
	return $f;
}

/** Flash settings of a product (a variation id resolves to its parent). Cached per request. */
function gl_flash_get( $product_id ) {
	static $cache = array();
	$product_id = (int) $product_id;
	if ( isset( $cache[ $product_id ] ) ) {
		return $cache[ $product_id ];
	}
	$pid = $product_id;
	if ( 'product_variation' === get_post_type( $product_id ) ) {
		$pid = (int) wp_get_post_parent_id( $product_id );
	}
	$raw                  = $pid ? get_post_meta( $pid, '_gl_flash', true ) : array();
	$cache[ $product_id ] = gl_flash_clean( $raw );
	return $cache[ $product_id ];
}

/** Window state of a product's flash sale (on / end / next / over). */
function gl_flash_state( $product_id, $now = null ) {
	$f = gl_flash_get( $product_id );
	if ( ! $f['on'] ) {
		return array( 'on' => false, 'end' => 0, 'next' => 0, 'over' => true );
	}
	return gl_pr_sched_state( $f['sched'], $now );
}

function gl_flash_active( $product_id ) {
	static $cache = array();
	$product_id = (int) $product_id;
	if ( ! isset( $cache[ $product_id ] ) ) {
		$st                   = gl_flash_state( $product_id );
		$cache[ $product_id ] = (bool) $st['on'];
	}
	return $cache[ $product_id ];
}

/** Products with a flash sale switched on: [id => 1] (index kept in an option). */
function gl_flash_index() {
	$i = get_option( 'gl_flash_index', array() );
	return is_array( $i ) ? $i : array();
}

/** Ids of products whose flash window is open now. */
function gl_flash_active_ids() {
	$ids = array();
	foreach ( array_keys( gl_flash_index() ) as $id ) {
		if ( gl_flash_active( $id ) ) {
			$ids[] = (int) $id;
		}
	}
	return $ids;
}

/** Flash price for a product / variation object from its own regular price; null when not applicable. */
function gl_flash_price( $product ) {
	if ( ! $product instanceof WC_Product ) {
		return null;
	}
	$id = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
	if ( ! isset( gl_flash_index()[ $id ] ) || ! gl_flash_active( $id ) ) {
		return null;
	}
	$reg = (float) $product->get_regular_price( 'edit' );
	if ( $reg <= 0 ) {
		return null;
	}
	$f     = gl_flash_get( $id );
	$price = $reg * ( 100 - $f['pct'] ) / 100;
	$step  = max( 1, (int) $f['round'] );
	$price = round( $price / $step ) * $step;
	return $price < $reg ? (float) $price : null;
}

/** min(current, flash) for the price / sale price getters. */
function gl_flash_filter_price( $price, $product ) {
	if ( is_admin() && ! wp_doing_ajax() ) {
		return $price;
	}
	$flash = gl_flash_price( $product );
	if ( null === $flash ) {
		return $price;
	}
	return ( '' === $price || null === $price || (float) $price > $flash ) ? $flash : $price;
}
foreach ( array( 'woocommerce_product_get_price', 'woocommerce_product_get_sale_price', 'woocommerce_product_variation_get_price', 'woocommerce_product_variation_get_sale_price' ) as $gl_flash_hook ) {
	add_filter( $gl_flash_hook, 'gl_flash_filter_price', 50, 2 );
}
unset( $gl_flash_hook );

// Variable products: the cached price arrays.
add_filter(
	'woocommerce_variation_prices_price',
	static function ( $price, $variation ) {
		return gl_flash_filter_price( $price, $variation );
	},
	50,
	2
);
add_filter(
	'woocommerce_variation_prices_sale_price',
	static function ( $price, $variation ) {
		return gl_flash_filter_price( $price, $variation );
	},
	50,
	2
);
add_filter(
	'woocommerce_get_variation_prices_hash',
	static function ( $hash, $product ) {
		$hash['gl_flash'] = gl_flash_cache_key( $product->get_id() );
		return $hash;
	},
	50,
	2
);
add_filter(
	'woocommerce_product_is_on_sale',
	static function ( $on, $product ) {
		if ( $on || is_admin() && ! wp_doing_ajax() ) {
			return $on;
		}
		if ( $product->is_type( 'variable' ) ) {
			return gl_flash_active( $product->get_id() ) && $product->get_children() ? true : $on;
		}
		return null !== gl_flash_price( $product ) ? true : $on;
	},
	50,
	2
);

/** Cache-key part that changes when the window opens / closes (and when the percent changes). */
function gl_flash_cache_key( $product_id ) {
	if ( ! isset( gl_flash_index()[ (int) $product_id ] ) ) {
		return '';
	}
	$f = gl_flash_get( $product_id );
	return gl_flash_active( $product_id ) ? 'f' . $f['pct'] . '-' . $f['round'] : 'f0';
}

/* -------------------------------------------------------------------------
 * Boundaries: clear product caches + purge pages when a window opens or closes
 * ---------------------------------------------------------------------- */

/** Clear everything that holds a product's price. */
function gl_flash_flush_product( $id ) {
	if ( function_exists( 'wc_delete_product_transients' ) ) {
		wc_delete_product_transients( $id );
	}
	if ( function_exists( 'gl_card_variations_flush' ) ) {
		gl_card_variations_flush( $id );
	}
	delete_transient( 'wc_products_onsale' );
}

/** Schedule the next boundary of any flash sale or campaign. */
function gl_flash_reschedule() {
	wp_clear_scheduled_hook( 'gl_flash_boundary' );
	$now  = time();
	$next = 0;
	foreach ( array_keys( gl_flash_index() ) as $id ) {
		$f = gl_flash_get( $id );
		if ( ! $f['on'] ) {
			continue;
		}
		$b = gl_pr_sched_boundary( $f['sched'], $now );
		if ( $b > $now && ( ! $next || $b < $next ) ) {
			$next = $b;
		}
	}
	foreach ( gl_pr_campaigns() as $c ) {
		if ( 'off' === $c['status'] ) {
			continue;
		}
		$b = gl_pr_sched_boundary( $c['sched'], $now );
		if ( $b > $now && ( ! $next || $b < $next ) ) {
			$next = $b;
		}
	}
	if ( $next ) {
		wp_schedule_single_event( $next + 2, 'gl_flash_boundary' );
	}
}

add_action(
	'gl_flash_boundary',
	static function () {
		foreach ( array_keys( gl_flash_index() ) as $id ) {
			gl_flash_flush_product( (int) $id );
		}
		gl_pr_purge_cache();
		gl_flash_reschedule();
	}
);

// Safety net: a lost cron event is recreated.
add_action(
	'init',
	static function () {
		if ( ( gl_flash_index() || get_option( 'gl_pr_campaigns' ) ) && ! wp_next_scheduled( 'gl_flash_boundary' ) && ! get_transient( 'gl_flash_resched' ) ) {
			set_transient( 'gl_flash_resched', 1, 10 * MINUTE_IN_SECONDS );
			gl_flash_reschedule();
		}
	}
);

/** Save a product's flash settings (used by the product box and the overview page). */
function gl_flash_save( $product_id, $data ) {
	$product_id = (int) $product_id;
	$f          = gl_flash_clean( $data );
	update_post_meta( $product_id, '_gl_flash', $f );
	$index = gl_flash_index();
	if ( $f['on'] ) {
		$index[ $product_id ] = 1;
	} else {
		unset( $index[ $product_id ] );
	}
	update_option( 'gl_flash_index', $index, true );
	gl_flash_flush_product( $product_id );
	gl_pr_purge_cache( $product_id );
	gl_flash_reschedule();
	return $f;
}

/* -------------------------------------------------------------------------
 * Display helpers
 * ---------------------------------------------------------------------- */

/**
 * Timer of a product's flash sale for a place: card | single | landing.
 * The card shows it only while the window is open; the product page also says when the next window starts.
 */
function gl_flash_timer( $product, $place = 'single' ) {
	$product = $product instanceof WC_Product ? $product : wc_get_product( $product );
	if ( ! $product ) {
		return '';
	}
	$id = $product->get_id();
	if ( ! isset( gl_flash_index()[ $id ] ) ) {
		return '';
	}
	$f = gl_flash_get( $id );
	if ( ! $f['on'] || empty( $f[ $place ] ) ) {
		return '';
	}
	$st = gl_pr_sched_state( $f['sched'] );
	// Product page and cards also count down to the next start ("soon"); the landing only shows an open window.
	$soon_ok = in_array( $place, array( 'single', 'card' ), true );
	if ( $st['over'] || ( ! $st['on'] && ! ( $soon_ok && ( 'single' === $place || $st['next'] ) ) ) ) {
		return '';
	}
	$label = $f['label'] ? $f['label'] : 'پیشنهاد ویژه';
	$info  = '';
	if ( 'single' === $place ) {
		$info = 'daily' === $f['sched']['mode']
			? gl_pr_fa( $f['pct'] ) . '٪ تخفیف ' . gl_pr_sched_summary( $f['sched'] )
			: gl_pr_fa( $f['pct'] ) . '٪ تخفیف' . ( $f['sched']['end'] ? ' تا ' . gl_pr_human( $f['sched']['end'], true, false ) : '' );
	}
	return gl_pr_timer_html(
		$f['sched'],
		array(
			'variant' => $place,
			'label'   => $label,
			'soon'    => 'single' === $place ? 'شروع ' . $label : ( 'card' === $place ? 'شروع تخفیف' : '' ),
			'info'    => $info,
			'reload'  => 'single' === $place,
			'pct'     => $f['pct'],
		)
	);
}

/** Nearest window end among the given products with an open flash window: array( sched, end ) or null. */
function gl_flash_nearest( $ids ) {
	$best = null;
	foreach ( (array) $ids as $id ) {
		$id = (int) $id;
		if ( ! isset( gl_flash_index()[ $id ] ) ) {
			continue;
		}
		$st = gl_flash_state( $id );
		if ( ! $st['on'] || ! $st['end'] ) {
			continue;
		}
		if ( ! $best || $st['end'] < $best[1] ) {
			$best = array( gl_flash_get( $id )['sched'], $st['end'], gl_flash_get( $id ) );
		}
	}
	return $best;
}

/*
 * One-time repair (2026-12-07): until then the schedule form posted malformed field names, so a save kept
 * only the daily hours — mode, dates and weekdays were lost and a flash sale fell back to "range, no end"
 * (always on). A sale with that signature whose hours were changed from the defaults was meant to be
 * daily: it becomes daily on every weekday. Others are left alone (re-save them in the product box).
 */
add_action(
	'init',
	static function () {
		if ( get_option( 'gl_flash_fixed_form' ) ) {
			return;
		}
		update_option( 'gl_flash_fixed_form', 1, true );
		$def = gl_pr_sched_defaults();
		foreach ( array_keys( gl_flash_index() ) as $id ) {
			$raw = get_post_meta( (int) $id, '_gl_flash', true );
			$s   = is_array( $raw ) && isset( $raw['sched'] ) && is_array( $raw['sched'] ) ? $raw['sched'] : null;
			if ( ! $s || 'range' !== ( $s['mode'] ?? '' ) || ! empty( $s['start'] ) || ! empty( $s['end'] ) || ! empty( $s['days'] ) ) {
				continue;
			}
			if ( (int) ( $s['from'] ?? $def['from'] ) === $def['from'] && (int) ( $s['to'] ?? $def['to'] ) === $def['to'] ) {
				continue;
			}
			$raw['sched']['mode'] = 'daily';
			$raw['sched']['days'] = $def['days'];
			gl_flash_save( (int) $id, $raw );
		}
	},
	1 // before anything reads (and statically caches) the flash settings in this request
);
