<?php
/**
 * Channels — pre-send check («بررسی پیش از انتشار»).
 *
 * Every dispatch runs gl_ch_preflight() first. What can be fixed is fixed silently (transparent cut-outs are put on
 * white in compose.php, a product without a featured image uses its first gallery photo). What cannot be fixed holds
 * the item: nothing is sent, the reason is stored in _gl_ch_held, admins get a notice (and a message in the preview
 * chats), and the item is queued again automatically as soon as it is saved — no back-and-forth.
 *
 * Checks: photo present and readable, ≥ 350 px on the short side, not blank; title present; product price > 0;
 * caption tags balanced. (Transparent cut-outs are flattened onto white, so the «black background» bug cannot recur.)
 *
 * @package bluebox
 */

defined( 'ABSPATH' ) || exit;

const GL_CH_MIN_PHOTO = 350; // the current product cut-outs are ~390–610 px; below this a channel photo looks broken

/**
 * Analyse a JPEG: [width, height, dark border share 0..1, overall spread].
 *
 * @return array|null
 */
function gl_ch_photo_stats( $path ) {
	if ( ! function_exists( 'imagecreatefromjpeg' ) || ! is_readable( $path ) ) {
		return null;
	}
	$im = @imagecreatefromjpeg( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	if ( ! $im ) {
		return null;
	}
	$w    = imagesx( $im );
	$h    = imagesy( $im );
	$lum  = static function ( $x, $y ) use ( $im ) {
		$c = imagecolorat( $im, $x, $y );
		return 0.299 * ( ( $c >> 16 ) & 255 ) + 0.587 * ( ( $c >> 8 ) & 255 ) + 0.114 * ( $c & 255 );
	};
	$dark = 0;
	$edge = 0;
	$all  = array();
	$n    = 24;
	for ( $i = 0; $i <= $n; $i++ ) {
		$x = (int) round( ( $w - 1 ) * $i / $n );
		$y = (int) round( ( $h - 1 ) * $i / $n );
		foreach ( array( array( $x, 0 ), array( $x, $h - 1 ), array( 0, $y ), array( $w - 1, $y ) ) as $p ) {
			$edge++;
			$dark += $lum( $p[0], $p[1] ) < 30 ? 1 : 0;
		}
		for ( $j = 0; $j <= $n; $j++ ) {
			$all[] = $lum( $x, (int) round( ( $h - 1 ) * $j / $n ) );
		}
	}
	imagedestroy( $im );
	$mean   = array_sum( $all ) / count( $all );
	$spread = sqrt( array_sum( array_map( static fn( $v ) => ( $v - $mean ) ** 2, $all ) ) / count( $all ) );
	return array( $w, $h, $dark / max( 1, $edge ), $spread );
}

/**
 * Check an item before it is sent.
 *
 * @return string[] Problems that block sending (empty = OK).
 */
function gl_ch_preflight( $post_id ) {
	$post = get_post( $post_id );
	if ( ! $post ) {
		return array( 'مورد پیدا نشد.' );
	}
	$errors = array();
	$edit   = 'gl_showcase' === $post->post_type ? 'عکس‌های تجربه' : 'تصویر شاخص';

	if ( '' === trim( wp_strip_all_tags( get_the_title( $post ) ) ) && 'gl_showcase' !== $post->post_type ) {
		$errors[] = 'عنوان خالی است.';
	}

	if ( 'product' === $post->post_type && function_exists( 'wc_get_product' ) ) {
		$p = wc_get_product( $post->ID );
		$price = $p ? (float) ( $p->is_type( 'variable' ) ? $p->get_variation_price( 'min', true ) : $p->get_price() ) : 0;
		if ( $p && $price <= 0 ) {
			$price = (float) $p->get_price(); // variable products: cached price as a second source
		}
		if ( $price <= 0 ) {
			$errors[] = 'قیمت محصول ثبت نشده است.';
		}
	}

	if ( gl_ch_settings()['photo'] ) {
		$ids = array_values( array_filter( gl_ch_photo_ids( $post ), 'gl_ch_photo_source' ) );
		if ( ! $ids ) {
			$errors[] = $edit . ' ندارد (یا فرمتش قابل استفاده نیست).';
		}
		foreach ( array_slice( $ids, 0, 3 ) as $att ) {
			$f = gl_ch_photo_file( $att );
			if ( ! $f ) {
				$errors[] = 'عکس «' . get_the_title( $att ) . '» خوانده نشد.';
				continue;
			}
			$st = gl_ch_photo_stats( $f['path'] );
			if ( $f['temp'] ) {
				wp_delete_file( $f['path'] );
			}
			if ( ! $st ) {
				continue; // no GD: the size/colour checks are skipped
			}
			list( $w, $h, $dark, $spread ) = $st;
			$name = '«' . get_the_title( $att ) . '»';
			if ( min( $w, $h ) < GL_CH_MIN_PHOTO ) {
				$errors[] = 'عکس ' . $name . ' کوچک است (' . $w . '×' . $h . '؛ حداقل ' . GL_CH_MIN_PHOTO . ' پیکسل).';
			}
			if ( $spread < 4 ) {
				$errors[] = 'عکس ' . $name . ' خالی/یک‌رنگ است.';
			}
			// A dark frame is not blocking: real photos (night scenes) can have dark edges, and transparent
			// cut-outs are always flattened onto white in gl_ch_photo_file(), so the old black-background bug cannot recur.
		}
	}

	$m = gl_ch_compose( $post->ID, 'telegram' );
	foreach ( array( 'b', 'i', 's', 'a' ) as $tag ) {
		if ( substr_count( $m['html'], '<' . $tag . ( 'a' === $tag ? ' ' : '>' ) ) !== substr_count( $m['html'], '</' . $tag . '>' ) ) {
			$errors[] = 'متن پیام قالب‌بندی ناقص دارد (<' . $tag . '>).';
		}
	}
	if ( mb_strlen( trim( $m['plain'] ) ) < 10 ) {
		$errors[] = 'متن پیام خالی است.';
	}
	return array_values( array_unique( $errors ) );
}

/** Product without a featured image → first gallery photo (auto-fix). */
add_filter(
	'gl_ch_photo_ids',
	static function ( $ids, $post ) {
		if ( ! $ids && 'product' === $post->post_type && function_exists( 'wc_get_product' ) ) {
			$p   = wc_get_product( $post->ID );
			$g   = $p ? array_map( 'intval', $p->get_gallery_image_ids() ) : array();
			$ids = $g ? array( $g[0] ) : array();
		}
		return $ids;
	},
	10,
	2
);

/** Hold an item: store the reasons once and tell the admins. */
function gl_ch_hold( $post_id, $errors ) {
	$prev = get_post_meta( $post_id, '_gl_ch_held', true );
	update_post_meta( $post_id, '_gl_ch_held', array( 't' => time(), 'why' => $errors ) );
	if ( is_array( $prev ) && $prev['why'] === $errors ) {
		return; // same problem: already reported
	}
	$title = html_entity_decode( get_the_title( $post_id ), ENT_QUOTES, 'UTF-8' );
	$text  = "⚠️ <b>ارسال به کانال نگه داشته شد</b>\n" . gl_ch_e( $title ) . "\n\n• " . implode( "\n• ", array_map( 'gl_ch_e', $errors ) ) . "\n\nبعد از اصلاح و «به‌روزرسانی»، خودکار منتشر می‌شود.";
	$link  = get_edit_post_link( $post_id, 'raw' );
	gl_ch_notify_admins( $text, $link ? array( array( array( 'text' => '✏️ اصلاح', 'url' => $link ) ) ) : array() );
}

/** Saved after a hold → check again and queue. */
add_action(
	'save_post',
	static function ( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || 'publish' !== $post->post_status || ! get_post_meta( $post_id, '_gl_ch_held', true ) ) {
			return;
		}
		delete_post_meta( $post_id, '_gl_ch_held' );
		if ( function_exists( 'gl_ch_queue' ) ) {
			gl_ch_queue( $post_id, 1 );
		}
	},
	30,
	2
);

/** Admin notice: items on hold. */
add_action(
	'admin_notices',
	static function () {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$held   = get_posts(
			array(
				'post_type'      => array_keys( gl_ch_types() ),
				'post_status'    => 'publish',
				'posts_per_page' => 10,
				'meta_key'       => '_gl_ch_held', // phpcs:ignore WordPress.DB.SlowDBQuery
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		if ( $screen && 'post' === $screen->base && isset( $_GET['post'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$held = array_intersect( $held, array( absint( $_GET['post'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
		}
		foreach ( $held as $id ) {
			$h = get_post_meta( $id, '_gl_ch_held', true );
			echo '<div class="notice notice-warning"><p><strong>ارسال به کانال نگه داشته شد:</strong> <a href="' . esc_url( get_edit_post_link( $id ) ) . '">' . esc_html( get_the_title( $id ) ) . '</a> — ' . esc_html( implode( '؛ ', (array) ( $h['why'] ?? array() ) ) ) . ' بعد از اصلاح و ذخیره، خودکار منتشر می‌شود.</p></div>';
		}
	}
);
