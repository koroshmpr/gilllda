<?php
/**
 * «گالری مشتریان» — buyers send photos of their bag + a few words; approved ones go to the gallery page, the
 * product page, the product reviews and the gallery channels.
 *
 *   invite.php  order completed (or processing) → N days later an invite link: SMS when the order has a mobile
 *               (Kavenegar template or plain text), otherwise e-mail (or both). Link: /r/{key}/ (stateless key =
 *               base36 order id + HMAC, valid «valid_days»).
 *   form.php    the public form at /r/{key}/ (template showcase-share.php, Alpine `glShowcase`), AJAX upload
 *               (nonce + key + honeypot + rate limit; images re-encoded, EXIF/GPS removed).
 *   admin.php   «بازاریابی ← تجربه مشتریان» (private review list, approve) and «دعوت و فرم تجربه» settings.
 *
 * Storage: CPT gl_showcase (pending = waiting for review, publish = in the gallery). Meta (no underscore, so the
 * MCP tools can read them): gls_order, gls_product, gls_rating, gls_name, gls_show_name, gls_public (consent),
 * gls_photos (attachment ids), gls_make_review, gls_to_channels, gls_review (comment id), gls_approved.
 * Order meta: _gl_sc_invite (state), _gl_sc_done (product ids already shared).
 * Docs: themes/Gilllda/CHANNELS.md.
 *
 * @package bluebox
 */

defined( 'ABSPATH' ) || exit;

if ( defined( 'GL_SC_VERSION' ) ) {
	return;
}
define( 'GL_SC_VERSION', '1.0.0' );
define( 'GL_SC_DIR', __DIR__ );
define( 'GL_SC_CPT', 'gl_showcase' );
define( 'GL_SC_PAGE', 'gl-showcase' );
/** Bump to re-flush rewrite rules (gallery archive + /r/{key}/). */
define( 'GL_SC_REWRITE_VERSION', '1' );

/* -------------------------------------------------------------------------
 * Settings
 * ---------------------------------------------------------------------- */

function gl_sc_default_settings() {
	return array(
		'invite_on'     => 1,
		'trigger'       => 'completed',
		'days'          => 2,
		'hour_start'    => 10,
		'hour_end'      => 21,
		'via'           => 'auto',
		'sms_mode'      => 'lookup',
		'sms_template'  => '',
		'sms_sender'    => '',
		'sms_text'      => "{name} عزیز، کیف گیلدا به دستتان رسید؟\nعکسش را برای ما بفرستید تا در گالری مشتریان گیلدا دیده شود:\n{link}",
		'email_subject' => 'کیف گیلدا به دستتان رسید؟',
		'email_body'    => "سلام {name} عزیز،\n\nامیدواریم «{product}» را دوست داشته باشید و حسابی به کارتان بیاید.\n\nاگر دوست دارید، چند عکس از کیفتان (در دست، کنار لباس یا هر جا که دوست دارید) و چند خط از تجربه‌تان را برای ما بفرستید. عکس‌های منتخب با اجازه خودتان در گالری مشتریان گیلدا و کانال‌های ما منتشر می‌شود.",
		'valid_days'    => 60,
		'max_photos'    => 6,
		'review'        => 1,
		'review_live'   => 1,
		'to_channels'   => 1,
		'thank_on'      => 1,
		'notify_admin'  => 1,
		'gallery_title' => 'گالری مشتریان گیلدا',
		'gallery_intro' => 'کیف‌های گیلدا در دست صاحبانشان؛ عکس‌ها و حرف‌هایی که مشتریان بعد از خرید برایمان فرستاده‌اند.',
	);
}

/** Settings merged with defaults (option gl_sc_settings; emoji-free texts, so no entity handling needed). */
function gl_sc_settings( $fresh = false ) {
	static $cache = null;
	if ( null === $cache || $fresh ) {
		$saved = get_option( 'gl_sc_settings', array() );
		$cache = array_merge( gl_sc_default_settings(), is_array( $saved ) ? $saved : array() );
	}
	return $cache;
}

/* -------------------------------------------------------------------------
 * Post type
 * ---------------------------------------------------------------------- */

add_action(
	'init',
	static function () {
		register_post_type(
			GL_SC_CPT,
			array(
				'labels'              => array(
					'name'               => 'تجربه مشتریان',
					'singular_name'      => 'تجربه مشتری',
					'menu_name'          => 'تجربه مشتریان',
					'all_items'          => 'تجربه مشتریان',
					'edit_item'          => 'بررسی تجربه مشتری',
					'add_new_item'       => 'افزودن تجربه',
					'add_new'            => 'افزودن',
					'search_items'       => 'جستجو',
					'not_found'          => 'هنوز تجربه‌ای ثبت نشده است.',
					'not_found_in_trash' => 'چیزی در زباله‌دان نیست.',
					'archives'           => 'گالری مشتریان',
				),
				'public'              => true,
				'publicly_queryable'  => true,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => defined( 'GL_MARKETING_MENU' ) ? GL_MARKETING_MENU : true,
				'show_in_rest'        => false,
				'has_archive'         => 'gallery',
				'rewrite'             => array( 'slug' => 'gallery/item', 'with_front' => false ),
				'supports'            => array( 'title', 'editor', 'thumbnail' ),
				'menu_icon'           => 'dashicons-format-gallery',
				'capability_type'     => 'post',
				'map_meta_cap'        => true,
			)
		);

		add_rewrite_rule( '^r/([0-9a-z]{9,20})/?$', 'index.php?gl_sc_key=$matches[1]', 'top' );
		if ( get_option( 'gl_sc_rewrite' ) !== GL_SC_REWRITE_VERSION ) {
			flush_rewrite_rules( false );
			update_option( 'gl_sc_rewrite', GL_SC_REWRITE_VERSION, true );
		}
	}
);

/* -------------------------------------------------------------------------
 * Helpers
 * ---------------------------------------------------------------------- */

/** Photo attachment ids of a showcase item (ordered). */
function gl_sc_photo_ids( $post_id ) {
	$ids = get_post_meta( $post_id, 'gls_photos', true );
	$ids = is_array( $ids ) ? array_map( 'intval', $ids ) : array();
	return array_values(
		array_filter(
			$ids,
			static function ( $id ) {
				return $id && 'attachment' === get_post_type( $id );
			}
		)
	);
}

/** Name shown publicly: «سارا م.» when the customer allowed it, else «مشتری گیلدا». */
function gl_sc_public_name( $post_id ) {
	$name = trim( (string) get_post_meta( $post_id, 'gls_name', true ) );
	if ( ! get_post_meta( $post_id, 'gls_show_name', true ) || '' === $name ) {
		return 'مشتری گیلدا';
	}
	$parts = preg_split( '/\s+/u', $name );
	if ( count( $parts ) > 1 ) {
		return $parts[0] . ' ' . mb_substr( end( $parts ), 0, 1 ) . '.';
	}
	return $name;
}

/** Published, public showcase ids (optionally for one product). */
function gl_sc_items( $args = array() ) {
	$q = array(
		'post_type'      => GL_SC_CPT,
		'post_status'    => 'publish',
		'posts_per_page' => isset( $args['limit'] ) ? (int) $args['limit'] : 12,
		'fields'         => 'ids',
		'no_found_rows'  => true,
		'meta_query'     => array( array( 'key' => 'gls_public', 'value' => '1' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
	);
	if ( ! empty( $args['product'] ) ) {
		$q['meta_query'][] = array( 'key' => 'gls_product', 'value' => (int) $args['product'] );
	}
	return get_posts( $q );
}

/** Gallery page URL. */
function gl_sc_gallery_url() {
	$u = get_post_type_archive_link( GL_SC_CPT );
	return $u ? $u : home_url( '/gallery/' );
}

/** Persian digits. */
function gl_sc_fa( $n ) {
	return function_exists( 'gl_fa_num' ) ? gl_fa_num( $n ) : (string) $n;
}

/** Normalise an Iranian mobile number to 09xxxxxxxxx, or ''. */
function gl_sc_mobile( $raw ) {
	if ( function_exists( 'gl_restock_mobile' ) ) {
		return gl_restock_mobile( $raw );
	}
	$raw = preg_replace( '/\D+/', '', strtr( (string) $raw, array( '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9' ) ) );
	return preg_match( '/^(?:0098|98|0)?(9\d{9})$/', $raw, $m ) ? '0' . $m[1] : '';
}

/** Kavenegar API key (wp-config constant or the ACF option used by OTP / restock). */
function gl_sc_kavenegar_key() {
	if ( defined( 'KAVENEGAR_API_KEY' ) && KAVENEGAR_API_KEY ) {
		return KAVENEGAR_API_KEY;
	}
	$k = function_exists( 'get_field' ) ? (string) get_field( 'kavenegar_api_key', 'option' ) : '';
	return 'YOUR_KAVENEGAR_API_KEY' === $k ? '' : $k;
}

require GL_SC_DIR . '/invite.php';
require GL_SC_DIR . '/form.php';
if ( is_admin() ) {
	require GL_SC_DIR . '/admin.php';
}

/* -------------------------------------------------------------------------
 * Approval: product review + channels + thank-you e-mail
 * ---------------------------------------------------------------------- */

/** Items that became published in this request (handled after their meta is saved). */
function gl_sc_approved_queue( $id = 0 ) {
	static $ids = array();
	if ( $id ) {
		$ids[ $id ] = true;
	}
	return $ids;
}

add_action(
	'transition_post_status',
	static function ( $new, $old, $post ) {
		if ( GL_SC_CPT !== $post->post_type ) {
			return;
		}
		if ( 'publish' === $new && 'publish' !== $old ) {
			gl_sc_approved_queue( $post->ID );
		}
		// Unpublished / trashed → its product review is held back too.
		if ( 'publish' === $old && 'publish' !== $new ) {
			$cid = (int) get_post_meta( $post->ID, 'gls_review', true );
			if ( $cid && get_comment( $cid ) ) {
				wp_set_comment_status( $cid, 'hold' );
			}
		}
	},
	10,
	3
);

add_action(
	'wp_after_insert_post',
	static function ( $post_id, $post ) {
		if ( GL_SC_CPT === $post->post_type && isset( gl_sc_approved_queue()[ $post_id ] ) && 'publish' === $post->post_status ) {
			gl_sc_approve( $post_id );
		}
	},
	20,
	2
);

/**
 * Run once per approval.
 */
function gl_sc_approve( $post_id ) {
	$s        = gl_sc_settings();
	$post     = get_post( $post_id );
	$product  = (int) get_post_meta( $post_id, 'gls_product', true );
	$who      = gl_sc_contact( $post_id );
	$text     = trim( wp_strip_all_tags( (string) $post->post_content ) );
	$first    = ! get_post_meta( $post_id, 'gls_approved', true );
	$make_rev = '' === get_post_meta( $post_id, 'gls_make_review', true ) ? (int) $s['review'] : (int) get_post_meta( $post_id, 'gls_make_review', true );
	$to_ch    = '' === get_post_meta( $post_id, 'gls_to_channels', true ) ? (int) $s['to_channels'] : (int) get_post_meta( $post_id, 'gls_to_channels', true );
	update_post_meta( $post_id, 'gls_approved', time() );

	// Product review (once). Re-approving re-approves the existing review.
	$cid = (int) get_post_meta( $post_id, 'gls_review', true );
	if ( $cid && get_comment( $cid ) ) {
		if ( $make_rev && $s['review_live'] ) {
			wp_set_comment_status( $cid, 'approve' );
		}
	} elseif ( $make_rev && $product && mb_strlen( $text ) >= 3 && 'product' === get_post_type( $product ) ) {
		$cid = wp_insert_comment(
			array(
				'comment_post_ID'      => $product,
				'comment_author'       => gl_sc_public_name( $post_id ),
				'comment_author_email' => $who['email'],
				'comment_content'      => $text,
				'comment_type'         => 'review',
				'comment_approved'     => $s['review_live'] ? 1 : 0,
				'user_id'              => $who['customer'],
				'comment_meta'         => array(
					'rating'       => max( 1, min( 5, (int) get_post_meta( $post_id, 'gls_rating', true ) ) ),
					'verified'     => 1,
					'gls_showcase' => $post_id,
				),
			)
		);
		if ( $cid ) {
			update_post_meta( $post_id, 'gls_review', (int) $cid );
			if ( class_exists( 'WC_Comments' ) ) {
				WC_Comments::clear_transients( $product );
			}
		}
	}

	// Channels (only with the customer's consent).
	if ( $to_ch && get_post_meta( $post_id, 'gls_public', true ) && function_exists( 'gl_ch_queue' ) && gl_ch_active_channels( GL_SC_CPT ) && ! get_post_meta( $post_id, '_gl_ch_log', true ) ) {
		gl_ch_queue( $post_id );
	}

	// Thank-you e-mail with the gallery link (first approval only).
	if ( $first && $s['thank_on'] && is_email( $who['email'] ) && get_post_meta( $post_id, 'gls_public', true ) ) {
		gl_sc_mail(
			$who['email'],
			'عکس شما در گالری مشتریان گیلدا منتشر شد',
			'ممنون که تجربه‌تان را با ما به اشتراک گذاشتید',
			array(
				'سلام' . ( $who['first'] ? ' ' . $who['first'] . ' عزیز' : '' ) . '،',
				'عکس و نظر شما درباره «' . ( $product ? get_the_title( $product ) : 'کیف گیلدا' ) . '» در گالری مشتریان گیلدا منتشر شد. ممنون که وقت گذاشتید!',
			),
			gl_sc_gallery_url() . '#sc-' . $post_id,
			'دیدن در گالری'
		);
	}
	do_action( 'gl_sc_approved', $post_id );
}

/* -------------------------------------------------------------------------
 * Front end: gallery archive, product strip, photos under the review
 * ---------------------------------------------------------------------- */

/** Single items redirect to their card in the gallery. */
add_action(
	'template_redirect',
	static function () {
		if ( is_singular( GL_SC_CPT ) ) {
			wp_safe_redirect( gl_sc_gallery_url() . '#sc-' . get_queried_object_id(), 301 );
			exit;
		}
	}
);

/** Gallery: only items with consent, 24 per page. */
add_action(
	'pre_get_posts',
	static function ( $q ) {
		if ( is_admin() || ! $q->is_main_query() || ! $q->is_post_type_archive( GL_SC_CPT ) ) {
			return;
		}
		$q->set( 'posts_per_page', 24 );
		$q->set( 'meta_query', array( array( 'key' => 'gls_public', 'value' => '1' ) ) );
	}
);

/** Title of the gallery page. */
add_filter(
	'get_the_archive_title',
	static function ( $title ) {
		return is_post_type_archive( GL_SC_CPT ) ? gl_sc_settings()['gallery_title'] : $title;
	}
);

/** Rank Math: no sitemap for the single items (they redirect). */
add_filter(
	'rank_math/sitemap/exclude_post_type',
	static function ( $exclude, $type ) {
		return GL_SC_CPT === $type ? true : $exclude;
	},
	10,
	2
);

/**
 * Customer photos of one product, for the product page: approved, public «تجربه مشتریان» items
 * (gl_showcase, meta gls_product) first, then legacy «نمونه کار» posts (portfolio + ACF related_product).
 * Used by the product gallery (slides after the product images, tab «عکس‌های خریداران») and the
 * «عکس‌های مشتریان» section in the product tabs (template-parts/product/single/product-*.php).
 *
 * @return array{items:int[], photos:int[], legacy:int[]} showcase ids, all photo attachment ids, legacy portfolio ids.
 */
function gl_product_customer_photos( $product_id ) {
	static $cache = array();
	$product_id = (int) $product_id;
	if ( isset( $cache[ $product_id ] ) ) {
		return $cache[ $product_id ];
	}
	$items  = array();
	$photos = array();
	foreach ( gl_sc_items( array( 'product' => $product_id, 'limit' => 12 ) ) as $sid ) {
		$ids = gl_sc_photo_ids( $sid );
		if ( $ids ) {
			$items[] = $sid;
			foreach ( $ids as $aid ) {
				$photos[ $aid ] = $aid;
			}
		}
	}
	$legacy = post_type_exists( 'portfolio' ) ? get_posts(
		array(
			'post_type'      => 'portfolio',
			'posts_per_page' => 10,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_query'     => array( array( 'key' => 'related_product', 'value' => $product_id, 'compare' => 'LIKE' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
		)
	) : array();
	$legacy = array_values( array_filter( $legacy, 'has_post_thumbnail' ) );
	foreach ( $legacy as $pid ) {
		$aid            = (int) get_post_thumbnail_id( $pid );
		$photos[ $aid ] = $aid;
	}
	return $cache[ $product_id ] = array(
		'items'  => $items,
		'photos' => array_values( $photos ),
		'legacy' => $legacy,
	);
}

/** Photos the customer sent, under their product review (theme comment callback + WooCommerce review template). */
function gl_sc_review_photos( $comment ) {
	$sid = (int) get_comment_meta( $comment->comment_ID, 'gls_showcase', true );
	if ( ! $sid || 'publish' !== get_post_status( $sid ) || ! get_post_meta( $sid, 'gls_public', true ) ) {
		return;
	}
	$ids = array_slice( gl_sc_photo_ids( $sid ), 0, 4 );
	if ( ! $ids ) {
		return;
	}
	echo '<div class="mt-3 flex flex-wrap gap-2">';
	foreach ( $ids as $id ) {
		echo '<a href="' . esc_url( gl_sc_gallery_url() . '#sc-' . $sid ) . '" class="block size-20 overflow-hidden rounded-2xl border border-white/15">' . wp_get_attachment_image( $id, 'thumbnail', false, array( 'class' => 'size-full object-cover', 'loading' => 'lazy', 'alt' => 'عکس مشتری' ) ) . '</a>';
	}
	echo '</div>';
}
add_action( 'gl_comment_after_text', 'gl_sc_review_photos' );
add_action( 'woocommerce_review_after_comment_text', 'gl_sc_review_photos' );

/* -------------------------------------------------------------------------
 * Mail (WooCommerce template when available)
 * ---------------------------------------------------------------------- */

/**
 * HTML e-mail with one button.
 *
 * @param string   $to      Address.
 * @param string   $subject Subject.
 * @param string   $heading Heading inside the template.
 * @param string[] $paras   Plain paragraphs.
 * @param string   $url     Button URL.
 * @param string   $label   Button label.
 */
function gl_sc_mail( $to, $subject, $heading, $paras, $url = '', $label = '' ) {
	$html = '<div dir="rtl" style="text-align:right;font-size:15px;line-height:2">';
	foreach ( $paras as $p ) {
		$html .= '<p>' . nl2br( esc_html( $p ) ) . '</p>';
	}
	if ( $url ) {
		$html .= '<p style="margin:24px 0"><a href="' . esc_url( $url ) . '" style="display:inline-block;background:#9d0617;color:#ffffff;text-decoration:none;font-weight:bold;padding:12px 28px;border-radius:999px">' . esc_html( $label ) . '</a></p>';
		$html .= '<p style="font-size:12px;color:#6b7280">اگر دکمه باز نشد، این نشانی را در مرورگر باز کنید:<br><span dir="ltr">' . esc_html( $url ) . '</span></p>';
	}
	$html   .= '</div>';
	$headers = array( 'Content-Type: text/html; charset=UTF-8' );
	if ( function_exists( 'WC' ) && WC()->mailer() ) {
		$mailer = WC()->mailer();
		return (bool) $mailer->send( $to, $subject, $mailer->wrap_message( $heading, $html ), $headers );
	}
	return wp_mail( $to, $subject, '<h2>' . esc_html( $heading ) . '</h2>' . $html, $headers );
}
