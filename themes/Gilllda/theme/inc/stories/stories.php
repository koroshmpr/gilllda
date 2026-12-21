<?php
/**
 * «استوری‌ها» — Instagram-style story rail on the home page and the shop, built from content that already exists.
 *
 * Nothing is set up by hand: every day (site timezone) the module builds a fresh set of circles from
 *   - flash sales (inc/promo/flash.php)          → «تخفیف»
 *   - products published in the last 30 days      → «تازه‌ها»
 *   - magazine posts (cover, gl_tldr, gl_takeaways) → «مجله», 3 posts a day, least recently shown first
 *   - approved customer-gallery items (gl_showcase) → «مشتری‌ها»
 *   - one circle per in-stock product: colour set, angle shots (file names …-front/-3_4/-side/-back/-top/-inside,
 *     see gl_lp_angle_of()), size-compare shot, colours, customer photos — which of them, the headline and the
 *     look change every day.
 *
 * Data: option gl_st_cache (today's payload, rebuilt on the first request of a day, after a publish and at every
 * flash-sale boundary), gl_st_post_shown (post id → last day shown, for the magazine rotation).
 * Cron gl_st_midnight rebuilds just after local midnight and purges the cached home + shop pages.
 *
 * Front end: gl_stories_rail() prints the circles + a small JSON (today, frame keys, API URL). css/stories.css +
 * js/stories.js (no Alpine / Tailwind) keep «seen today» in localStorage per frame (reset at local midnight), sort
 * unseen circles first and load the frames from GET /wp-json/gilllda/v1/stories on the first tap.
 *
 * @package bluebox
 */

defined( 'ABSPATH' ) || exit;

const GL_ST_VERSION = 1;

/* -------------------------------------------------------------------------
 * Small helpers
 * ---------------------------------------------------------------------- */

/** Gregorian site day (not wp_date(): the Persian-date plugin turns it into a Jalali date; js/stories.js counts Gregorian). */
function gl_st_today() {
	return ( new DateTimeImmutable( 'now', wp_timezone() ) )->format( 'Y-m-d' );
}

/** Stable pseudo-random number for (day, key): same all day for every visitor, different tomorrow. */
function gl_st_hash( $key, $day = null ) {
	return (int) sprintf( '%u', crc32( ( $day ? $day : gl_st_today() ) . '|' . $key ) );
}

/** Pick from a list by (day, key). */
function gl_st_pick( array $list, $key ) {
	return $list ? $list[ gl_st_hash( $key ) % count( $list ) ] : null;
}

function gl_st_fa( $n ) {
	return function_exists( 'gl_fa_num' ) ? gl_fa_num( $n ) : (string) $n;
}

function gl_st_money( $amount ) {
	return gl_st_fa( number_format( (float) $amount ) ) . ' تومان';
}

function gl_st_img( $id, $size = 'large' ) {
	$url = $id ? wp_get_attachment_image_url( (int) $id, $size ) : '';
	return $url ? $url : '';
}

function gl_st_clip( $text, $chars = 220 ) {
	$text = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( strip_shortcodes( (string) $text ) ) ) );
	if ( mb_strlen( $text ) > $chars ) {
		$text = rtrim( mb_substr( $text, 0, $chars - 1 ) ) . '…';
	}
	return $text;
}

/** Frame looks, chosen per item and day. */
function gl_st_looks() {
	return array( 'navy', 'cream', 'rose' );
}

/* -------------------------------------------------------------------------
 * Products
 * ---------------------------------------------------------------------- */

/** Published, visible, in-stock products with an image (newest first). */
function gl_st_product_ids() {
	if ( ! function_exists( 'wc_get_products' ) ) {
		return array();
	}
	$ids = wc_get_products(
		array(
			'status'       => 'publish',
			'visibility'   => 'catalog',
			'stock_status' => 'instock',
			'limit'        => 40,
			'orderby'      => 'date',
			'order'        => 'DESC',
			'return'       => 'ids',
		)
	);
	return array_values( array_filter( array_map( 'intval', $ids ), 'has_post_thumbnail' ) );
}

/**
 * Product photos sorted into colour sets by file name:
 * array( 'sets' => array( prefix => array( angle => attachment id ) ), 'size' => id|0, 'other' => ids ).
 */
function gl_st_product_shots( WC_Product $p ) {
	$ids   = array_values( array_unique( array_filter( array_merge( array( (int) $p->get_image_id() ), array_map( 'intval', $p->get_gallery_image_ids() ) ) ) ) );
	$sets  = array();
	$size  = 0;
	$other = array();
	foreach ( $ids as $id ) {
		$file = strtolower( (string) pathinfo( (string) get_attached_file( $id ), PATHINFO_FILENAME ) );
		if ( ! $size && preg_match( '/size[-_]?(compare|guide)|abaad|اندازه/u', $file ) ) {
			$size = $id;
			continue;
		}
		$a = function_exists( 'gl_lp_angle_of' ) ? gl_lp_angle_of( $id ) : null;
		if ( $a && '' !== $a[1] ) {
			if ( ! isset( $sets[ $a[1] ][ $a[0] ] ) ) {
				$sets[ $a[1] ][ $a[0] ] = $id;
			}
		} else {
			$other[] = $id;
		}
	}
	// Only sets with a front shot can open a story.
	$sets = array_filter(
		$sets,
		static function ( $s ) {
			return isset( $s[0] );
		}
	);
	return array( 'sets' => $sets, 'size' => $size, 'other' => $other );
}

/** Price line of a product (flash filters already applied by WooCommerce getters). */
function gl_st_price( WC_Product $p ) {
	if ( $p->is_type( 'variable' ) ) {
		$price = (float) $p->get_variation_price( 'min' );
		$reg   = (float) $p->get_variation_regular_price( 'min' );
	} else {
		$price = (float) $p->get_price();
		$reg   = (float) $p->get_regular_price();
	}
	if ( $price <= 0 ) {
		return array( 'price' => '', 'reg' => '' );
	}
	return array(
		'price' => ( $p->is_type( 'variable' ) && $p->get_variation_price( 'min' ) !== $p->get_variation_price( 'max' ) ? 'از ' : '' ) . gl_st_money( $price ),
		'reg'   => $reg > $price ? gl_st_money( $reg ) : '',
	);
}

/** Flash-sale info of a product: array( pct, end, label ) or null. */
function gl_st_flash( $id ) {
	if ( ! function_exists( 'gl_flash_active' ) || ! isset( gl_flash_index()[ $id ] ) || ! gl_flash_active( $id ) ) {
		return null;
	}
	$f  = gl_flash_get( $id );
	$st = gl_flash_state( $id );
	return array(
		'pct'   => (int) $f['pct'],
		'end'   => (int) $st['end'],
		'label' => $f['label'] ? $f['label'] : 'پیشنهاد ویژه',
	);
}

/** Short tag for a product hero: flash > new > low stock > best seller > a rotating headline. */
function gl_st_product_tag( WC_Product $p, $context ) {
	$id    = $p->get_id();
	$flash = gl_st_flash( $id );
	if ( $flash ) {
		return gl_st_fa( $flash['pct'] ) . '٪ تخفیف';
	}
	if ( 'new' === $context || ( time() - (int) get_post_time( 'U', true, $id ) ) < 30 * DAY_IN_SECONDS ) {
		return 'تازه رسید';
	}
	if ( $p->managing_stock() && null !== $p->get_stock_quantity() && $p->get_stock_quantity() > 0 && $p->get_stock_quantity() <= 3 ) {
		return 'فقط ' . gl_st_fa( $p->get_stock_quantity() ) . ' عدد مانده';
	}
	if ( gl_st_best_seller() === $id ) {
		return 'پرفروش‌ترین گیلدا';
	}
	return gl_st_pick( array( 'کیف امروز', 'انتخاب امروز گیلدا', 'از کلکسیون گیلدا', 'دیدنیِ امروز', 'همراه هر روزت' ), 'tag' . $id );
}

function gl_st_best_seller() {
	static $best = null;
	if ( null === $best ) {
		$ids  = function_exists( 'wc_get_products' ) ? wc_get_products( array( 'status' => 'publish', 'limit' => 1, 'orderby' => 'meta_value_num', 'meta_key' => 'total_sales', 'order' => 'DESC', 'return' => 'ids' ) ) : array(); // phpcs:ignore WordPress.DB.SlowDBQuery
		$best = $ids && (int) get_post_meta( $ids[0], 'total_sales', true ) > 0 ? (int) $ids[0] : 0;
	}
	return $best;
}

/** Base fields of a product frame. */
function gl_st_product_base( WC_Product $p ) {
	$price = gl_st_price( $p );
	$id    = $p->get_id();
	$url   = get_permalink( $id );
	if ( function_exists( 'gl_lp_enabled' ) && gl_lp_enabled( $id ) ) {
		$url = gl_lp_url( $id );
	}
	return array(
		'url'   => $url,
		'cta'   => 'دیدن و خرید',
		'title' => $p->get_name(),
		'price' => $price['price'],
		'reg'   => $price['reg'],
	);
}

/**
 * One product as a story item. $mode: 'full' (its own circle: up to 4 frames) or 'hero' (a single frame inside
 * the flash / new circles).
 */
function gl_st_product_item( $id, $gid, $mode = 'full', $context = '' ) {
	$p = wc_get_product( $id );
	if ( ! $p ) {
		return null;
	}
	$shots = gl_st_product_shots( $p );
	$base  = gl_st_product_base( $p );
	$look  = gl_st_pick( gl_st_looks(), 'look' . $id );
	$sets  = $shots['sets'];
	$keys  = array_keys( $sets );
	$set   = $keys ? $sets[ gl_st_pick( $keys, 'set' . $id ) ] : array( 0 => (int) $p->get_image_id() );
	$flash = gl_st_flash( $id );
	$k     = $gid . '.' . $id;

	$frames   = array();
	$frames[] = array(
		'k'    => $k . '.h',
		'type' => 'product',
		'look' => $look,
		'img'  => gl_st_img( $set[0] ),
		'tag'  => gl_st_product_tag( $p, $context ),
		'end'  => $flash ? $flash['end'] : 0,
		'note' => $flash ? 'تا پایان تخفیف' : '',
	);
	if ( 'hero' === $mode ) {
		return array( 'id' => $id, 'base' => $base, 'frames' => $frames );
	}

	// Candidate extra frames; three of them are shown, which three changes daily.
	$angle_names = array(
		45       => 'نمای سه‌رخ',
		90       => 'از کنار',
		180      => 'از پشت',
		'top'    => 'از بالا',
		'inside' => 'داخل کیف',
	);
	$extra = array();
	foreach ( $angle_names as $angle => $label ) {
		if ( isset( $set[ $angle ] ) ) {
			$extra[ 'a' . $angle ] = array( 'type' => 'product', 'img' => gl_st_img( $set[ $angle ] ), 'tag' => $label );
		}
	}
	if ( ! $sets ) {
		foreach ( array_slice( $shots['other'], 1, 3 ) as $i => $aid ) {
			$extra[ 'o' . $i ] = array( 'type' => 'product', 'img' => gl_st_img( $aid ), 'tag' => $base['title'] );
		}
	}
	if ( $shots['size'] ) {
		$extra['size'] = array( 'type' => 'product', 'img' => gl_st_img( $shots['size'] ), 'tag' => 'اندازه‌ی واقعی' );
	}
	if ( count( $sets ) > 1 ) {
		$grid = array();
		foreach ( $sets as $s ) {
			$grid[] = gl_st_img( $s[0], 'medium_large' );
		}
		$extra['colors'] = array( 'type' => 'colors', 'grid' => array_slice( $grid, 0, 4 ), 'tag' => 'در ' . gl_st_fa( count( $sets ) ) . ' رنگ' );
	}
	if ( function_exists( 'gl_product_customer_photos' ) ) {
		$cp = gl_product_customer_photos( $id );
		if ( ! empty( $cp['photos'] ) ) {
			$extra['cust'] = array( 'type' => 'photo', 'img' => gl_st_img( gl_st_pick( $cp['photos'], 'cp' . $id ) ), 'tag' => 'عکس مشتری‌ها', 'text' => 'این کیف در دست مشتری‌های گیلدا' );
		}
	}

	// Keep three: customer photos and colours win when they exist, the rest by today's draw; original order kept.
	$names = array_keys( $extra );
	usort(
		$names,
		static function ( $a, $b ) use ( $id ) {
			$pa = in_array( $a, array( 'cust', 'colors' ), true ) ? 0 : 1;
			$pb = in_array( $b, array( 'cust', 'colors' ), true ) ? 0 : 1;
			return $pa !== $pb ? $pa - $pb : gl_st_hash( $a . $id ) <=> gl_st_hash( $b . $id );
		}
	);
	$keep = array_slice( $names, 0, 3 );
	foreach ( $extra as $name => $f ) {
		if ( in_array( $name, $keep, true ) && ( ! empty( $f['img'] ) || ! empty( $f['grid'] ) ) ) {
			$frames[] = array_merge( array( 'k' => $k . '.' . $name, 'look' => $look ), $f );
		}
	}
	return array( 'id' => $id, 'base' => $base, 'frames' => $frames );
}

/* -------------------------------------------------------------------------
 * Posts
 * ---------------------------------------------------------------------- */

/** Today's three magazine posts: published in the last 7 days first, then the least recently shown. */
function gl_st_post_ids( $n = 3 ) {
	$ids = get_posts(
		array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => 80,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_query'     => array( array( 'key' => '_thumbnail_id', 'compare' => 'EXISTS' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
		)
	);
	if ( ! $ids ) {
		return array();
	}
	$today = gl_st_today();
	$shown = get_option( 'gl_st_post_shown', array() );
	$shown = is_array( $shown ) ? $shown : array();
	$fresh = time() - 7 * DAY_IN_SECONDS;

	usort(
		$ids,
		static function ( $a, $b ) use ( $shown, $today, $fresh ) {
			$ra = gl_st_post_rank( $a, $shown, $today, $fresh );
			$rb = gl_st_post_rank( $b, $shown, $today, $fresh );
			return $ra <=> $rb;
		}
	);
	$pick = array_slice( $ids, 0, $n );

	// Remember the day each post was shown (a rebuild later today keeps the same three: rank 0).
	foreach ( $pick as $id ) {
		$shown[ $id ] = $today;
	}
	$shown = array_intersect_key( $shown, array_flip( $ids ) );
	update_option( 'gl_st_post_shown', $shown, false );
	return $pick;
}

/** Sort key: [already today's, fresh, last shown day, daily draw]. */
function gl_st_post_rank( $id, $shown, $today, $fresh ) {
	$last = isset( $shown[ $id ] ) ? $shown[ $id ] : '0000-00-00';
	return array(
		$last === $today ? 0 : 1,
		'0000-00-00' === $last && (int) get_post_time( 'U', true, $id ) > $fresh ? 0 : 1, // new and never shown
		$last,
		gl_st_hash( 'post' . $id ),
	);
}

function gl_st_post_item( $id, $gid ) {
	$k      = $gid . '.' . $id;
	$look   = gl_st_pick( array( 'navy', 'rose' ), 'look' . $id );
	$title  = get_the_title( $id );
	$frames = array(
		array(
			'k'     => $k . '.c',
			'type'  => 'cover',
			'img'   => gl_st_img( get_post_thumbnail_id( $id ) ),
			'tag'   => 'مجله گیلدا',
			'title' => $title,
			'note'  => function_exists( 'gl_reading_minutes' ) ? gl_st_fa( gl_reading_minutes( $id ) ) . ' دقیقه مطالعه' : '',
		),
	);
	$tldr = gl_st_clip( get_post_meta( $id, 'gl_tldr', true ), 260 );
	if ( '' === $tldr ) {
		$tldr = gl_st_clip( get_the_excerpt( $id ), 220 );
	}
	if ( '' !== $tldr ) {
		$frames[] = array( 'k' => $k . '.t', 'type' => 'text', 'look' => $look, 'tag' => 'خلاصه در یک نگاه', 'title' => $title, 'text' => $tldr );
	}
	$lines = function_exists( 'gl_meta_lines' ) ? array_slice( gl_meta_lines( $id, 'gl_takeaways' ), 0, 2 ) : array();
	foreach ( $lines as $i => $line ) {
		$frames[] = array(
			'k'     => $k . '.n' . $i,
			'type'  => 'text',
			'look'  => $look,
			'tag'   => 'نکته ' . gl_st_fa( $i + 1 ),
			'title' => $title,
			'text'  => gl_st_clip( $line, 240 ),
		);
	}
	return array(
		'id'     => $id,
		'base'   => array( 'url' => get_permalink( $id ), 'cta' => 'خواندن مقاله' ),
		'frames' => $frames,
	);
}

/* -------------------------------------------------------------------------
 * Customer gallery
 * ---------------------------------------------------------------------- */

function gl_st_customer_items( $gid, $n = 4 ) {
	if ( ! function_exists( 'gl_sc_items' ) ) {
		return array();
	}
	$ids = gl_sc_items( array( 'limit' => 24 ) );
	if ( ! $ids ) {
		return array();
	}
	// Two newest always, the rest a daily draw.
	$head = array_slice( $ids, 0, 2 );
	$rest = array_slice( $ids, 2 );
	usort(
		$rest,
		static function ( $a, $b ) {
			return gl_st_hash( 'sc' . $a ) <=> gl_st_hash( 'sc' . $b );
		}
	);
	$items = array();
	foreach ( array_slice( array_merge( $head, $rest ), 0, $n ) as $sid ) {
		$photos = gl_sc_photo_ids( $sid );
		if ( ! $photos ) {
			continue;
		}
		$pid    = (int) get_post_meta( $sid, 'gls_product', true );
		$review = gl_st_clip( get_post_field( 'post_content', $sid ), 160 );
		$frames = array();
		foreach ( array_slice( $photos, 0, 2 ) as $i => $aid ) {
			$frames[] = array(
				'k'     => $gid . '.' . $sid . '.' . $i,
				'type'  => 'photo',
				'img'   => gl_st_img( $aid ),
				'tag'   => gl_sc_public_name( $sid ),
				'title' => $pid ? get_the_title( $pid ) : '',
				'text'  => 0 === $i ? $review : '',
			);
		}
		$items[] = array(
			'id'     => $sid,
			'base'   => $pid && 'publish' === get_post_status( $pid )
				? array( 'url' => get_permalink( $pid ), 'cta' => 'دیدن همین کیف' )
				: array( 'url' => gl_sc_gallery_url(), 'cta' => 'گالری مشتری‌ها' ),
			'frames' => $frames,
		);
	}
	return $items;
}

/* -------------------------------------------------------------------------
 * Today's payload
 * ---------------------------------------------------------------------- */

/** Builds today's groups. */
function gl_st_build() {
	$groups   = array();
	$products = gl_st_product_ids();

	// «تخفیف»
	$flash = function_exists( 'gl_flash_active_ids' ) ? array_values( array_intersect( $products, gl_flash_active_ids() ) ) : array();
	if ( $flash ) {
		$items = array_filter( array_map( static fn( $id ) => gl_st_product_item( $id, 'flash', 'hero' ), array_slice( $flash, 0, 6 ) ) );
		$groups[] = array( 'id' => 'flash', 'title' => 'تخفیف', 'badge' => '٪', 'items' => array_values( $items ) );
	}

	// «تازه‌ها» (published in the last 30 days)
	$new = array_values(
		array_filter(
			$products,
			static fn( $id ) => ( time() - (int) get_post_time( 'U', true, $id ) ) < 30 * DAY_IN_SECONDS
		)
	);
	if ( $new ) {
		$items = array_filter( array_map( static fn( $id ) => gl_st_product_item( $id, 'new', 'hero', 'new' ), array_slice( $new, 0, 6 ) ) );
		$groups[] = array( 'id' => 'new', 'title' => 'تازه‌ها', 'badge' => 'جدید', 'items' => array_values( $items ) );
	}

	// «مجله»
	$posts = gl_st_post_ids( 3 );
	if ( $posts ) {
		$groups[] = array( 'id' => 'mag', 'title' => 'مجله', 'items' => array_map( static fn( $id ) => gl_st_post_item( $id, 'mag' ), $posts ) );
	}

	// «مشتری‌ها»
	$cust = gl_st_customer_items( 'cust' );
	if ( $cust ) {
		$groups[] = array( 'id' => 'cust', 'title' => 'مشتری‌ها', 'items' => $cust );
	}

	// One circle per product; the order rotates daily so a different bag leads each day.
	if ( $products ) {
		$n     = count( $products );
		$shift = (int) floor( strtotime( gl_st_today() . ' 00:00:00 UTC' ) / DAY_IN_SECONDS ) % $n;
		$order = array_merge( array_slice( $products, $shift ), array_slice( $products, 0, $shift ) );
		foreach ( array_slice( $order, 0, 10 ) as $id ) {
			$item = gl_st_product_item( $id, 'p' . $id );
			if ( $item ) {
				$groups[] = array( 'id' => 'p' . $id, 'title' => $item['base']['title'], 'items' => array( $item ) );
			}
		}
	}

	// Circle picture: the first frame image of the group (small size); drop empty groups.
	$out = array();
	foreach ( $groups as $g ) {
		$g['items'] = array_values( array_filter( $g['items'], static fn( $it ) => ! empty( $it['frames'] ) ) );
		if ( ! $g['items'] ) {
			continue;
		}
		$g['thumb'] = gl_st_group_thumb( $g );
		$out[]      = $g;
	}

	return array(
		'v'      => GL_ST_VERSION,
		'd'      => gl_st_today(),
		'built'  => time(),
		'groups' => apply_filters( 'gl_stories_groups', $out ),
	);
}

function gl_st_group_thumb( $g ) {
	$first = $g['items'][0];
	$id    = (int) $first['id'];
	if ( 'cust' === $g['id'] ) {
		$photos = function_exists( 'gl_sc_photo_ids' ) ? gl_sc_photo_ids( $id ) : array();
		return $photos ? gl_st_img( $photos[0], 'thumbnail' ) : '';
	}
	if ( 'mag' === $g['id'] ) {
		return gl_st_img( get_post_thumbnail_id( $id ), 'thumbnail' );
	}
	$p = function_exists( 'wc_get_product' ) ? wc_get_product( $id ) : null;
	if ( $p ) {
		$shots = gl_st_product_shots( $p );
		$keys  = array_keys( $shots['sets'] );
		if ( $keys ) {
			return gl_st_img( $shots['sets'][ gl_st_pick( $keys, 'set' . $id ) ][0], 'thumbnail' );
		}
		return gl_st_img( $p->get_image_id(), 'thumbnail' );
	}
	return '';
}

/** Today's payload (cached; rebuilt on the first request of a new day or after a flush). */
function gl_st_data() {
	static $mem = null;
	if ( null !== $mem ) {
		return $mem;
	}
	$c = get_option( 'gl_st_cache' );
	if ( is_array( $c ) && ( $c['d'] ?? '' ) === gl_st_today() && (int) ( $c['v'] ?? 0 ) === GL_ST_VERSION ) {
		return $mem = $c;
	}
	// Another request is building: serve the old payload meanwhile (if any).
	if ( get_transient( 'gl_st_lock' ) && is_array( $c ) && ! empty( $c['groups'] ) ) {
		return $mem = $c;
	}
	set_transient( 'gl_st_lock', 1, 60 );
	$c = gl_st_build();
	update_option( 'gl_st_cache', $c, false );
	delete_transient( 'gl_st_lock' );
	return $mem = $c;
}

function gl_st_flush() {
	delete_option( 'gl_st_cache' );
}

/** Public payload for the browser. */
function gl_st_public( $c ) {
	$groups = array();
	foreach ( $c['groups'] as $g ) {
		$frames = array();
		foreach ( $g['items'] as $it ) {
			foreach ( $it['frames'] as $f ) {
				$frames[] = array_merge( $it['base'], array_filter( $f, static fn( $v ) => '' !== $v && 0 !== $v && array() !== $v ) );
			}
		}
		$groups[] = array(
			'id'     => $g['id'],
			'title'  => $g['title'],
			'thumb'  => $g['thumb'],
			'badge'  => $g['badge'] ?? '',
			'frames' => $frames,
		);
	}
	return array( 'd' => $c['d'], 'groups' => $groups );
}

/* -------------------------------------------------------------------------
 * Freshness: content changes, flash boundaries, midnight
 * ---------------------------------------------------------------------- */

add_action(
	'transition_post_status',
	static function ( $new, $old, $post ) {
		if ( ( 'publish' === $new || 'publish' === $old ) && in_array( $post->post_type, array( 'product', 'post', 'gl_showcase' ), true ) ) {
			gl_st_flush();
		}
	},
	10,
	3
);
add_action( 'woocommerce_product_set_stock_status', 'gl_st_flush' );
// A flash sale switched on / edited in the dashboard (the boundary cron only fires at window edges).
foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $gl_st_hook ) {
	add_action(
		$gl_st_hook,
		static function ( $mid, $obj, $key ) {
			if ( in_array( $key, array( '_gl_flash', 'gl_tldr', 'gl_takeaways' ), true ) ) {
				gl_st_flush();
			}
		},
		10,
		3
	);
}
unset( $gl_st_hook );
add_action( 'gl_flash_boundary', 'gl_st_flush', 1 );

/** Unix time of the next local midnight (+30 s). */
function gl_st_next_midnight() {
	$tomorrow = new DateTimeImmutable( 'tomorrow', wp_timezone() );
	return $tomorrow->getTimestamp() + 30;
}

add_action(
	'init',
	static function () {
		if ( ! wp_next_scheduled( 'gl_st_midnight' ) ) {
			wp_schedule_single_event( gl_st_next_midnight(), 'gl_st_midnight' );
		}
	}
);

add_action(
	'gl_st_midnight',
	static function () {
		gl_st_flush();
		gl_st_data();
		// The rail is printed into cached HTML: purge the two pages that carry it.
		$pages = array_filter( array( (int) get_option( 'page_on_front' ), function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'shop' ) : 0 ) );
		foreach ( $pages as $pid ) {
			do_action( 'litespeed_purge_post', $pid );
			if ( function_exists( 'rocket_clean_post' ) ) {
				rocket_clean_post( $pid );
			}
		}
		if ( ! $pages ) {
			do_action( 'litespeed_purge_all' );
		}
		wp_schedule_single_event( gl_st_next_midnight(), 'gl_st_midnight' );
	}
);

/* -------------------------------------------------------------------------
 * REST: GET /wp-json/gilllda/v1/stories
 * ---------------------------------------------------------------------- */

add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'gilllda/v1',
			'/stories',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => static function () {
					$res = rest_ensure_response( gl_st_public( gl_st_data() ) );
					$res->header( 'Cache-Control', 'public, max-age=300' );
					return $res;
				},
			)
		);
	}
);

/* -------------------------------------------------------------------------
 * Front end
 * ---------------------------------------------------------------------- */

/** Pages that carry the rail. */
function gl_st_on_page() {
	if ( is_admin() || is_paged() ) {
		return false;
	}
	return is_front_page() || is_page_template( 'homepage.php' ) || ( function_exists( 'is_shop' ) && is_shop() );
}

add_action(
	'wp_enqueue_scripts',
	static function () {
		if ( ! gl_st_on_page() ) {
			return;
		}
		$dir = get_template_directory_uri();
		wp_enqueue_style( 'gl-stories', $dir . '/css/stories.css', array(), bluebox_asset_ver( 'css/stories.css' ) );
		wp_enqueue_script( 'gl-stories', $dir . '/js/stories.js', array(), bluebox_asset_ver( 'js/stories.js' ), array( 'in_footer' => true, 'strategy' => 'defer' ) );
	},
	30
);

/**
 * Prints the story rail.
 *
 * @param string $context home | shop (only a CSS modifier for now).
 */
function gl_stories_rail( $context = 'shop' ) {
	$c = gl_st_data();
	if ( empty( $c['groups'] ) ) {
		return;
	}
	$pub  = gl_st_public( $c );
	$keys = array();
	foreach ( $pub['groups'] as $g ) {
		$keys[ $g['id'] ] = wp_list_pluck( $g['frames'], 'k' );
	}
	$cfg = array(
		'd'    => $pub['d'],
		'tz'   => (int) wp_timezone()->getOffset( new DateTimeImmutable( 'now' ) ),
		'api'  => rest_url( 'gilllda/v1/stories' ),
		'keys' => $keys,
	);
	?>
	<section class="gl-st gl-st--<?php echo esc_attr( $context ); ?>" data-gl-st aria-label="استوری‌های گیلدا">
		<ul class="gl-st__rail">
			<?php foreach ( $pub['groups'] as $i => $g ) : ?>
				<li class="gl-st__item">
					<button type="button" class="gl-st__c" data-g="<?php echo esc_attr( $g['id'] ); ?>" aria-label="<?php echo esc_attr( 'استوری ' . $g['title'] ); ?>">
						<span class="gl-st__ring">
							<?php if ( $g['thumb'] ) : ?>
								<img src="<?php echo esc_url( $g['thumb'] ); ?>" alt="" width="150" height="150" <?php echo $i < 6 ? 'fetchpriority="low"' : 'loading="lazy"'; ?> decoding="async">
							<?php endif; ?>
						</span>
						<?php if ( $g['badge'] ) : ?>
							<span class="gl-st__badge"><?php echo esc_html( $g['badge'] ); ?></span>
						<?php endif; ?>
						<span class="gl-st__t"><?php echo esc_html( $g['title'] ); ?></span>
					</button>
				</li>
			<?php endforeach; ?>
		</ul>
		<script type="application/json" class="gl-st__cfg"><?php echo wp_json_encode( $cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP ); ?></script>
	</section>
	<?php
}
