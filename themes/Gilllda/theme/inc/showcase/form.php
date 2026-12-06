<?php
/**
 * Customer showcase — the public form at /r/{key}/ and its AJAX upload.
 *
 * The page is per customer (never cached, noindex). Photos are resized in the browser (≤ 1600 px JPEG) and
 * re-encoded on the server (≤ 2000 px), which also drops EXIF / GPS data. A submission becomes a pending
 * gl_showcase item; the shop is told by e-mail and in the admins' Telegram / Bale preview chat.
 *
 * @package bluebox
 */

defined( 'ABSPATH' ) || exit;

add_filter(
	'query_vars',
	static function ( $vars ) {
		$vars[] = 'gl_sc_key';
		return $vars;
	}
);

/** Is this request the share form? */
function gl_sc_is_form() {
	return '' !== (string) get_query_var( 'gl_sc_key' );
}

/**
 * Everything the form needs for a key.
 *
 * @return array{state:string,order:?WC_Order,key:string,products:array,name:string}
 *   state: ok | invalid | expired | closed | done
 */
function gl_sc_form_context( $key ) {
	$ctx = array( 'state' => 'invalid', 'order' => null, 'manual' => null, 'key' => (string) $key, 'products' => array(), 'name' => '' );
	$s   = gl_sc_settings();
	$pids = array();
	$done = array();
	$mid  = gl_sc_key_manual( $key );
	if ( $mid ) {
		$rec = gl_sc_manual_get( $mid );
		if ( ! $rec ) {
			return $ctx;
		}
		$ctx['manual'] = $rec;
		$ctx['name']   = $rec['name'];
		if ( time() > (int) $rec['t'] + (int) $s['valid_days'] * DAY_IN_SECONDS ) {
			$ctx['state'] = 'expired';
			return $ctx;
		}
		foreach ( $rec['products'] as $pid ) {
			if ( 'publish' === get_post_status( $pid ) ) {
				$pids[ $pid ] = get_the_title( $pid );
			}
		}
		$done = array_map( 'intval', (array) $rec['done'] );
	} else {
		$oid = gl_sc_key_order( $key );
		$o   = $oid && function_exists( 'wc_get_order' ) ? wc_get_order( $oid ) : null;
		if ( ! $o || is_a( $o, 'WC_Order_Refund' ) ) {
			return $ctx;
		}
		$ctx['order'] = $o;
		$ctx['name']  = trim( $o->get_billing_first_name() . ' ' . $o->get_billing_last_name() );
		if ( in_array( $o->get_status(), gl_sc_dead_statuses(), true ) ) {
			$ctx['state'] = 'closed';
			return $ctx;
		}
		$state = gl_sc_invite_state( $o );
		$from  = $state['t'] ? (int) $state['t'] : ( $o->get_date_completed() ? $o->get_date_completed()->getTimestamp() : ( $o->get_date_created() ? $o->get_date_created()->getTimestamp() : time() ) );
		if ( time() > $from + ( (int) $s['valid_days'] + (int) $s['days'] ) * DAY_IN_SECONDS ) {
			$ctx['state'] = 'expired';
			return $ctx;
		}
		$pids = gl_sc_order_products( $o );
		$done = gl_sc_order_done( $o );
	}
	foreach ( $pids as $pid => $name ) {
		$ctx['products'][] = array(
			'id'    => (int) $pid,
			'name'  => $name,
			'image' => (string) get_the_post_thumbnail_url( $pid, 'woocommerce_thumbnail' ),
			'done'  => in_array( (int) $pid, $done, true ),
		);
	}
	$open         = array_filter(
		$ctx['products'],
		static function ( $p ) {
			return ! $p['done'];
		}
	);
	$ctx['state'] = $ctx['products'] ? ( $open ? 'ok' : 'done' ) : 'closed';
	return $ctx;
}

/* Routing: never 404, never cached, noindex. */
add_filter(
	'pre_handle_404',
	static function ( $pre ) {
		return gl_sc_is_form() ? true : $pre;
	}
);

add_action(
	'template_redirect',
	static function () {
		if ( ! gl_sc_is_form() ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		status_header( 200 );
		header( 'X-Robots-Tag: noindex, nofollow', true );
		header( 'Referrer-Policy: same-origin', true );
	},
	1
);

add_filter(
	'template_include',
	static function ( $template ) {
		if ( gl_sc_is_form() ) {
			$t = locate_template( 'showcase-share.php' );
			return $t ? $t : $template;
		}
		return $template;
	},
	99
);

add_filter(
	'pre_get_document_title',
	static function ( $title ) {
		return gl_sc_is_form() ? 'عکس و نظر شما درباره کیف گیلدا' : $title;
	},
	99
);

add_filter(
	'wp_robots',
	static function ( $robots ) {
		return gl_sc_is_form() ? array( 'noindex' => true, 'nofollow' => true ) : $robots;
	},
	99
);

add_filter(
	'rank_math/frontend/robots',
	static function ( $robots ) {
		return gl_sc_is_form() ? array( 'index' => 'noindex', 'follow' => 'nofollow' ) : $robots;
	}
);

/**
 * Does an uploaded image need a server re-encode? Yes when it is larger than 2048 px, not a JPEG, heavier than
 * 1.5 MB or still carries EXIF (location). Photos resized by the form in the browser pass untouched, so they are
 * compressed once, not twice.
 */
function gl_sc_needs_reencode( $path ) {
	$info = @getimagesize( $path ); // phpcs:ignore
	if ( ! $info || max( $info[0], $info[1] ) > 2048 || IMAGETYPE_JPEG !== $info[2] || filesize( $path ) > 1.5 * MB_IN_BYTES ) {
		return true;
	}
	$head = (string) file_get_contents( $path, false, null, 0, 65536 ); // phpcs:ignore
	return false !== strpos( $head, "Exif\0\0" );
}

/* -------------------------------------------------------------------------
 * AJAX submit
 * ---------------------------------------------------------------------- */

function gl_sc_submit() {
	$fail = static function ( $msg, $field = '' ) {
		wp_send_json_error( array( 'message' => $msg, 'field' => $field ), 400 );
	};
	// phpcs:disable WordPress.Security.NonceVerification -- verified next.
	if ( ! check_ajax_referer( 'gl_sc_submit', 'nonce', false ) ) {
		$fail( 'نشست صفحه منقضی شده؛ صفحه را دوباره باز کنید.' );
	}
	if ( ! empty( $_POST['website'] ) ) { // Honeypot.
		wp_send_json_success( array( 'message' => 'ثبت شد.' ) );
	}
	$ip_key = 'gl_sc_rl_' . md5( (string) ( isset( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : '' ) );
	$hits   = (int) get_transient( $ip_key );
	if ( $hits >= 8 ) {
		$fail( 'تعداد ارسال‌ها زیاد است؛ کمی بعد دوباره امتحان کنید.' );
	}
	set_transient( $ip_key, $hits + 1, HOUR_IN_SECONDS );

	$key = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
	$ctx = gl_sc_form_context( $key );
	if ( 'ok' !== $ctx['state'] ) {
		$fail( 'done' === $ctx['state'] ? 'تجربه شما قبلاً ثبت شده است؛ ممنونیم!' : 'این لینک معتبر نیست یا منقضی شده است.' );
	}
	$order   = $ctx['order'];
	$manual  = $ctx['manual'];
	$product = isset( $_POST['product'] ) ? absint( $_POST['product'] ) : 0;
	$allowed = wp_list_pluck(
		array_filter(
			$ctx['products'],
			static function ( $p ) {
				return ! $p['done'];
			}
		),
		'id'
	);
	if ( ! in_array( $product, $allowed, true ) ) {
		$fail( 'کیفی را که عکسش را می‌فرستید انتخاب کنید.', 'product' );
	}
	$rating  = isset( $_POST['rating'] ) ? max( 1, min( 5, absint( $_POST['rating'] ) ) ) : 5;
	$text    = isset( $_POST['text'] ) ? trim( sanitize_textarea_field( wp_unslash( $_POST['text'] ) ) ) : '';
	$text    = mb_substr( $text, 0, 1500 );
	$name    = isset( $_POST['name'] ) ? mb_substr( trim( sanitize_text_field( wp_unslash( $_POST['name'] ) ) ), 0, 40 ) : '';
	$show    = ! empty( $_POST['show_name'] ) ? 1 : 0;
	$consent = ! empty( $_POST['consent'] ) ? 1 : 0;

	// Files.
	$s     = gl_sc_settings();
	$files = array();
	if ( ! empty( $_FILES['photos']['name'] ) && is_array( $_FILES['photos']['name'] ) ) {
		$raw = $_FILES['photos']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		foreach ( array_keys( $raw['name'] ) as $i ) {
			if ( UPLOAD_ERR_NO_FILE === (int) $raw['error'][ $i ] ) {
				continue;
			}
			if ( UPLOAD_ERR_OK !== (int) $raw['error'][ $i ] || ! is_uploaded_file( $raw['tmp_name'][ $i ] ) ) {
				$fail( 'بارگذاری یکی از عکس‌ها ناموفق بود؛ حجمش را کمتر کنید و دوباره امتحان کنید.', 'photos' );
			}
			if ( (int) $raw['size'][ $i ] > 12 * MB_IN_BYTES ) {
				$fail( 'هر عکس حداکثر ۱۲ مگابایت.', 'photos' );
			}
			$check = wp_check_filetype_and_ext( $raw['tmp_name'][ $i ], sanitize_file_name( $raw['name'][ $i ] ), array( 'jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp' ) );
			$info  = @getimagesize( $raw['tmp_name'][ $i ] ); // phpcs:ignore
			if ( ! $check['type'] || ! $info || $info[0] < 200 || $info[1] < 200 ) {
				$fail( 'فقط عکس JPG، PNG یا WebP (دست‌کم ۲۰۰ پیکسل) پذیرفته می‌شود.', 'photos' );
			}
			$files[] = array( $raw['tmp_name'][ $i ], $check['ext'] );
		}
	}
	if ( count( $files ) > (int) $s['max_photos'] ) {
		$fail( 'حداکثر ' . gl_sc_fa( (int) $s['max_photos'] ) . ' عکس.', 'photos' );
	}
	if ( ! $files && mb_strlen( $text ) < 10 ) {
		$fail( 'دست‌کم یک عکس یا چند خط درباره تجربه‌تان بنویسید.', 'text' );
	}
	// phpcs:enable

	$post_id = wp_insert_post(
		array(
			'post_type'    => GL_SC_CPT,
			'post_status'  => 'pending',
			'post_title'   => 'تجربه ' . ( $name ? $name : 'مشتری' ) . ' از ' . get_the_title( $product ),
			'post_content' => $text,
			'post_author'  => 0,
		),
		true
	);
	if ( is_wp_error( $post_id ) ) {
		$fail( 'ثبت انجام نشد؛ دوباره امتحان کنید.' );
	}
	update_post_meta( $post_id, 'gls_order', $order ? $order->get_id() : 0 );
	update_post_meta( $post_id, 'gls_manual', $manual ? (int) $manual['id'] : 0 );
	update_post_meta( $post_id, 'gls_product', $product );
	update_post_meta( $post_id, 'gls_rating', $rating );
	update_post_meta( $post_id, 'gls_name', $name );
	update_post_meta( $post_id, 'gls_show_name', $show );
	update_post_meta( $post_id, 'gls_public', $consent );

	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$ids = array();
	// Stored photo + display copies as WebP when the server can write it: ~30% lighter than JPEG, same look.
	$webp = wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) );
	$fmt  = static function ( $formats ) {
		$formats['image/jpeg'] = 'image/webp';
		$formats['image/png']  = 'image/webp';
		return $formats;
	};
	if ( $webp ) {
		add_filter( 'image_editor_output_format', $fmt );
	}
	foreach ( $files as $n => $f ) {
		list( $tmp, $ext ) = $f;
		$out               = trailingslashit( get_temp_dir() ) . 'gl-sc-' . $post_id . '-' . $n . '-' . wp_generate_password( 6, false, false ) . '.jpg';
		$file              = array(
			'name'     => 'gilllda-customer-' . $post_id . '-' . ( $n + 1 ) . '.' . $ext,
			'tmp_name' => $out,
		);
		if ( gl_sc_needs_reencode( $tmp ) ) {
			// Too large, not JPEG, or carrying EXIF (GPS): one re-encode at high quality.
			$ed = wp_get_image_editor( $tmp );
			if ( ! is_wp_error( $ed ) ) {
				if ( method_exists( $ed, 'maybe_exif_rotate' ) ) {
					$ed->maybe_exif_rotate();
				}
				$ed->resize( 2048, 2048, false );
				$ed->set_quality( 86 );
				$saved = $ed->save( $out, 'image/jpeg' );
				if ( ! is_wp_error( $saved ) && ! empty( $saved['path'] ) ) {
					$file = array( 'name' => 'gilllda-customer-' . $post_id . '-' . ( $n + 1 ) . '.jpg', 'tmp_name' => $saved['path'] );
				}
			}
		}
		if ( $file['tmp_name'] === $out && ! file_exists( $out ) ) {
			// Already a clean, phone-resized JPEG (or no image editor): keep the bytes as they are.
			copy( $tmp, $out );
		}
		$att = media_handle_sideload( $file, $post_id, 'عکس مشتری از ' . get_the_title( $product ) );
		if ( file_exists( $file['tmp_name'] ) ) {
			wp_delete_file( $file['tmp_name'] );
		}
		if ( ! is_wp_error( $att ) ) {
			update_post_meta( $att, '_wp_attachment_image_alt', 'عکس مشتری گیلدا با ' . get_the_title( $product ) );
			$ids[] = (int) $att;
		}
	}
	if ( $webp ) {
		remove_filter( 'image_editor_output_format', $fmt );
	}
	update_post_meta( $post_id, 'gls_photos', $ids );
	if ( $ids ) {
		set_post_thumbnail( $post_id, $ids[0] );
	}

	if ( $order ) {
		$done   = gl_sc_order_done( $order );
		$done[] = $product;
		$order->update_meta_data( '_gl_sc_done', array_values( array_unique( $done ) ) );
		$order->save_meta_data();
		$order->add_order_note( 'مشتری تجربه‌اش را ثبت کرد (' . gl_sc_fa( count( $ids ) ) . ' عکس، ' . gl_sc_fa( $rating ) . ' ستاره) — در انتظار بررسی.' );
	} elseif ( $manual ) {
		$rec           = gl_sc_manual_get( $manual['id'] );
		$rec['done'][] = $product;
		$rec['done']   = array_values( array_unique( array_map( 'intval', $rec['done'] ) ) );
		gl_sc_manual_put( $rec );
	}

	// Tell the shop.
	if ( $s['notify_admin'] ) {
		$edit = admin_url( 'post.php?post=' . $post_id . '&action=edit' );
		$line = '📸 تجربه تازه مشتری: ' . ( $name ? $name : 'مشتری' ) . ' — ' . get_the_title( $product ) . ' — ' . str_repeat( '⭐', $rating ) . ' — ' . count( $ids ) . ' عکس' . ( $consent ? '' : ' (بدون اجازه انتشار)' );
		wp_mail( get_option( 'admin_email' ), 'تجربه تازه مشتری برای بررسی — گیلدا', $line . "\n\n" . $text . "\n\nبررسی و انتشار: " . $edit );
		if ( function_exists( 'gl_ch_notify_admins' ) ) {
			gl_ch_notify_admins( $line . ( $text ? "\n\n«" . mb_substr( $text, 0, 600 ) . '»' : '' ), array( array( array( 'text' => 'بررسی و انتشار', 'url' => $edit ) ) ) );
		}
	}
	do_action( 'gl_sc_submitted', $post_id, $order, $manual );

	$left = count( $allowed ) - 1;
	wp_send_json_success(
		array(
			'message' => 'ممنونیم! تجربه شما ثبت شد و پس از بررسی' . ( $consent ? ' در گالری مشتریان گیلدا منتشر می‌شود.' : ' به دست ما می‌رسد.' ),
			'left'    => $left,
		)
	);
}
add_action( 'wp_ajax_gl_sc_submit', 'gl_sc_submit' );
add_action( 'wp_ajax_nopriv_gl_sc_submit', 'gl_sc_submit' );
