<?php
/**
 * Customer showcase — dashboard: review box, list columns, quick approve, settings «دعوت و فرم تجربه».
 *
 * @package bluebox
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'admin_menu',
	static function () {
		$parent = defined( 'GL_MARKETING_MENU' ) ? GL_MARKETING_MENU : 'woocommerce';
		add_submenu_page( $parent, 'دعوت و فرم تجربه مشتری', 'دعوت و فرم تجربه', 'manage_woocommerce', GL_SC_PAGE, 'gl_sc_settings_page' );
	},
	20
);

/** Pending count bubble on «تجربه مشتریان». */
add_action(
	'admin_menu',
	static function () {
		global $submenu;
		$n = (int) wp_count_posts( GL_SC_CPT )->pending;
		if ( ! $n || ! defined( 'GL_MARKETING_MENU' ) || empty( $submenu[ GL_MARKETING_MENU ] ) ) {
			return;
		}
		foreach ( $submenu[ GL_MARKETING_MENU ] as $i => $item ) {
			if ( 'edit.php?post_type=' . GL_SC_CPT === $item[2] ) {
				$submenu[ GL_MARKETING_MENU ][ $i ][0] .= ' <span class="awaiting-mod"><span class="pending-count">' . esc_html( gl_sc_fa( $n ) ) . '</span></span>'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
			}
		}
	},
	99
);

/* -------------------------------------------------------------------------
 * Review box
 * ---------------------------------------------------------------------- */

add_action(
	'add_meta_boxes_' . GL_SC_CPT,
	static function () {
		add_meta_box( 'gl-sc-box', 'تجربه مشتری', 'gl_sc_meta_box', GL_SC_CPT, 'normal', 'high' );
	}
);

function gl_sc_meta_box( $post ) {
	wp_nonce_field( 'gl_sc_box', 'gl_sc_box_nonce' );
	$s       = gl_sc_settings();
	$order   = function_exists( 'wc_get_order' ) ? wc_get_order( (int) get_post_meta( $post->ID, 'gls_order', true ) ) : null;
	$product = (int) get_post_meta( $post->ID, 'gls_product', true );
	$rating  = (int) get_post_meta( $post->ID, 'gls_rating', true );
	$public  = (int) get_post_meta( $post->ID, 'gls_public', true );
	$review  = (int) get_post_meta( $post->ID, 'gls_review', true );
	$mk_rev  = get_post_meta( $post->ID, 'gls_make_review', true );
	$to_ch   = get_post_meta( $post->ID, 'gls_to_channels', true );
	$mk_rev  = '' === $mk_rev ? (int) $s['review'] : (int) $mk_rev;
	$to_ch   = '' === $to_ch ? (int) $s['to_channels'] : (int) $to_ch;
	$photos  = gl_sc_photo_ids( $post->ID );
	echo '<style>.gl-sc-ph{display:flex;flex-wrap:wrap;gap:10px;margin:0 0 12px}.gl-sc-ph label{display:block;width:150px;text-align:center;font-size:12px}.gl-sc-ph img{width:150px;height:150px;object-fit:cover;border-radius:14px;display:block;margin-bottom:4px}.gl-sc-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:8px 24px}.gl-sc-grid p{margin:4px 0}</style>';
	if ( 'publish' !== $post->post_status ) {
		echo '<div class="notice notice-info inline"><p>برای انتشار در گالری' . ( $mk_rev ? '، ثبت به‌عنوان دیدگاه محصول' : '' ) . ( $to_ch && $public ? ' و ارسال به کانال‌های گالری' : '' ) . '، متن را اگر لازم است ویرایش کنید و دکمه <b>انتشار</b> را بزنید. برای رد کردن، «انتقال به زباله‌دان».</p></div>';
	}
	if ( $photos ) {
		echo '<div class="gl-sc-ph">';
		foreach ( $photos as $id ) {
			echo '<label><a href="' . esc_url( (string) wp_get_attachment_url( $id ) ) . '" target="_blank" rel="noopener">' . wp_get_attachment_image( $id, 'medium' ) . '</a><input type="checkbox" name="gls_remove[]" value="' . esc_attr( $id ) . '"> حذف از گالری</label>';
		}
		echo '</div>';
	} else {
		echo '<p><i>عکسی فرستاده نشده؛ فقط متن.</i></p>';
	}
	echo '<div class="gl-sc-grid"><div>';
	echo '<p><b>کیف:</b> ' . ( $product ? '<a href="' . esc_url( get_permalink( $product ) ) . '" target="_blank">' . esc_html( get_the_title( $product ) ) . '</a>' : '—' ) . '</p>';
	$manual = gl_sc_manual_get( (int) get_post_meta( $post->ID, 'gls_manual', true ) );
	if ( ! $order && $manual ) {
		echo '<p><b>لینک دستی:</b> ' . esc_html( $manual['name'] ) . ' <span dir="ltr">' . esc_html( $manual['mobile'] ) . '</span> (خرید خارج از سایت)</p>';
	} else {
		echo '<p><b>سفارش:</b> ' . ( $order ? '<a href="' . esc_url( $order->get_edit_order_url() ) . '">#' . esc_html( $order->get_order_number() ) . '</a> — ' . esc_html( trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ) ) . ' <span dir="ltr">' . esc_html( $order->get_billing_phone() ) . '</span>' : '—' ) . '</p>';
	}
	echo '<p><label><b>امتیاز:</b> <select name="gls_rating">';
	for ( $i = 5; $i >= 1; $i-- ) {
		echo '<option value="' . esc_attr( $i ) . '"' . selected( $rating, $i, false ) . '>' . esc_html( str_repeat( '★', $i ) ) . '</option>';
	}
	echo '</select></label></p>';
	echo '<p><label><b>نام:</b> <input type="text" name="gls_name" value="' . esc_attr( (string) get_post_meta( $post->ID, 'gls_name', true ) ) . '"></label></p>';
	echo '<p><label><input type="checkbox" name="gls_show_name" value="1"' . checked( (bool) get_post_meta( $post->ID, 'gls_show_name', true ), true, false ) . '> نام نمایش داده شود</label> <span class="description">(به شکل «' . esc_html( gl_sc_public_name( $post->ID ) ) . '»)</span></p>';
	echo '</div><div>';
	echo '<p><b>اجازه انتشار مشتری:</b> ' . ( $public ? '✅ دارد' : '⛔️ ندارد — فقط برای اطلاع شماست و در گالری و کانال‌ها نمی‌آید' ) . '</p>';
	if ( $public ) {
		echo '<p><label><input type="checkbox" name="gls_unpublic" value="1"> در گالری و کانال‌ها نیاید</label></p>';
	}
	echo '<p><label><input type="checkbox" name="gls_make_review" value="1"' . checked( $mk_rev, 1, false ) . '> متن به‌عنوان <b>دیدگاه خریدار</b> زیر محصول ثبت شود</label>' . ( $review && get_comment( $review ) ? ' — <a href="' . esc_url( admin_url( 'comment.php?action=editcomment&c=' . $review ) ) . '">دیدگاه ثبت‌شده</a>' : '' ) . '</p>';
	echo '<p><label><input type="checkbox" name="gls_to_channels" value="1"' . checked( $to_ch, 1, false ) . ( $public ? '' : ' disabled' ) . '> به کانال‌های «گالری مشتریان» ارسال شود</label></p>';
	echo '</div></div>';
	echo '<p class="description">متن مشتری همان «محتوای» این صفحه است (بالا)؛ اگر غلط تایپی دارد، پیش از انتشار اصلاحش کنید.</p>';
}

add_action(
	'save_post_' . GL_SC_CPT,
	static function ( $post_id ) {
		if ( ! isset( $_POST['gl_sc_box_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['gl_sc_box_nonce'] ) ), 'gl_sc_box' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		update_post_meta( $post_id, 'gls_rating', isset( $_POST['gls_rating'] ) ? max( 1, min( 5, absint( $_POST['gls_rating'] ) ) ) : 5 );
		update_post_meta( $post_id, 'gls_name', isset( $_POST['gls_name'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['gls_name'] ) ), 0, 40 ) : '' );
		update_post_meta( $post_id, 'gls_show_name', empty( $_POST['gls_show_name'] ) ? 0 : 1 );
		update_post_meta( $post_id, 'gls_make_review', empty( $_POST['gls_make_review'] ) ? 0 : 1 );
		update_post_meta( $post_id, 'gls_to_channels', empty( $_POST['gls_to_channels'] ) ? 0 : 1 );
		if ( ! empty( $_POST['gls_unpublic'] ) ) {
			update_post_meta( $post_id, 'gls_public', 0 );
		}
		if ( ! empty( $_POST['gls_remove'] ) ) {
			$remove = array_map( 'absint', (array) $_POST['gls_remove'] );
			$keep   = array_values( array_diff( gl_sc_photo_ids( $post_id ), $remove ) );
			update_post_meta( $post_id, 'gls_photos', $keep );
			if ( in_array( (int) get_post_thumbnail_id( $post_id ), $remove, true ) ) {
				$keep ? set_post_thumbnail( $post_id, $keep[0] ) : delete_post_thumbnail( $post_id );
			}
		}
	},
	10
);

/* -------------------------------------------------------------------------
 * List: columns + «تایید و انتشار» row action
 * ---------------------------------------------------------------------- */

add_filter(
	'manage_' . GL_SC_CPT . '_posts_columns',
	static function ( $cols ) {
		return array(
			'cb'         => $cols['cb'],
			'gls_photo'  => 'عکس',
			'title'      => 'تجربه',
			'gls_rating' => 'امتیاز',
			'gls_public' => 'اجازه انتشار',
			'date'       => $cols['date'],
		);
	}
);

add_action(
	'manage_' . GL_SC_CPT . '_posts_custom_column',
	static function ( $col, $post_id ) {
		if ( 'gls_photo' === $col ) {
			$ids = gl_sc_photo_ids( $post_id );
			echo $ids ? wp_get_attachment_image( $ids[0], array( 64, 64 ), false, array( 'style' => 'width:64px;height:64px;object-fit:cover;border-radius:10px' ) ) . ( count( $ids ) > 1 ? '<br><small>+' . esc_html( gl_sc_fa( count( $ids ) - 1 ) ) . '</small>' : '' ) : '—'; // phpcs:ignore
		} elseif ( 'gls_rating' === $col ) {
			echo esc_html( str_repeat( '★', (int) get_post_meta( $post_id, 'gls_rating', true ) ) );
		} elseif ( 'gls_public' === $col ) {
			echo get_post_meta( $post_id, 'gls_public', true ) ? '✅' : '⛔️';
		}
	},
	10,
	2
);

add_filter(
	'post_row_actions',
	static function ( $actions, $post ) {
		if ( GL_SC_CPT === $post->post_type && 'pending' === $post->post_status && current_user_can( 'publish_post', $post->ID ) ) {
			$actions = array( 'gl_sc_ok' => '<a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=gl_sc_approve&post=' . $post->ID ), 'gl_sc_approve_' . $post->ID ) ) . '"><b>تایید و انتشار</b></a>' ) + $actions;
		}
		return $actions;
	},
	10,
	2
);

add_action(
	'admin_post_gl_sc_approve',
	static function () {
		$pid = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! $pid || ! current_user_can( 'publish_post', $pid ) ) {
			wp_die( 'دسترسی ندارید.' );
		}
		check_admin_referer( 'gl_sc_approve_' . $pid );
		wp_publish_post( $pid );
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . GL_SC_CPT . '&gl_sc_ok=1' ) );
		exit;
	}
);

add_action(
	'admin_notices',
	static function () {
		if ( ! empty( $_GET['gl_sc_ok'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="notice notice-success is-dismissible"><p>منتشر شد: در گالری آمد و (طبق تنظیمات) دیدگاه محصول ثبت و ارسال به کانال‌ها زمان‌بندی شد.</p></div>';
		}
	}
);

/* -------------------------------------------------------------------------
 * Settings page «دعوت و فرم تجربه»
 * ---------------------------------------------------------------------- */

add_action(
	'admin_post_gl_sc_save',
	static function () {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'دسترسی ندارید.' );
		}
		check_admin_referer( 'gl_sc_save' );
		$in  = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification -- verified above.
		$def = gl_sc_default_settings();
		$s   = gl_sc_settings( true );
		foreach ( array( 'invite_on', 'review', 'review_live', 'to_channels', 'thank_on', 'notify_admin' ) as $k ) {
			$s[ $k ] = empty( $in[ $k ] ) ? 0 : 1;
		}
		$s['trigger']    = isset( $in['trigger'] ) && in_array( $in['trigger'], array( 'completed', 'processing' ), true ) ? $in['trigger'] : 'completed';
		$s['days']       = isset( $in['days'] ) ? max( 0, min( 30, absint( $in['days'] ) ) ) : 2;
		$a               = isset( $in['hour_start'] ) ? max( 0, min( 23, absint( $in['hour_start'] ) ) ) : 10;
		$b               = isset( $in['hour_end'] ) ? max( 1, min( 24, absint( $in['hour_end'] ) ) ) : 21;
		$s['hour_start'] = $b > $a ? $a : $def['hour_start'];
		$s['hour_end']   = $b > $a ? $b : $def['hour_end'];
		$s['via']        = isset( $in['via'] ) && in_array( $in['via'], array( 'auto', 'both', 'sms', 'email' ), true ) ? $in['via'] : 'auto';
		$s['sms_mode']   = isset( $in['sms_mode'] ) && 'text' === $in['sms_mode'] ? 'text' : 'lookup';
		$s['sms_template'] = isset( $in['sms_template'] ) ? preg_replace( '/[^A-Za-z0-9_-]/', '', $in['sms_template'] ) : '';
		$s['sms_sender']   = isset( $in['sms_sender'] ) ? preg_replace( '/\D/', '', $in['sms_sender'] ) : '';
		foreach ( array( 'sms_text', 'email_body', 'gallery_intro' ) as $k ) {
			if ( isset( $in[ $k ] ) ) {
				$v       = trim( sanitize_textarea_field( $in[ $k ] ) );
				$s[ $k ] = '' !== $v ? mb_substr( $v, 0, 'email_body' === $k ? 3000 : 600 ) : $def[ $k ];
			}
		}
		foreach ( array( 'email_subject', 'gallery_title' ) as $k ) {
			if ( isset( $in[ $k ] ) ) {
				$v       = trim( sanitize_text_field( $in[ $k ] ) );
				$s[ $k ] = '' !== $v ? mb_substr( $v, 0, 120 ) : $def[ $k ];
			}
		}
		$s['valid_days'] = isset( $in['valid_days'] ) ? max( 7, min( 365, absint( $in['valid_days'] ) ) ) : 60;
		$s['max_photos'] = isset( $in['max_photos'] ) ? max( 1, min( 10, absint( $in['max_photos'] ) ) ) : 6;
		update_option( 'gl_sc_settings', $s, false );
		gl_sc_settings( true );

		$do  = isset( $in['do'] ) ? sanitize_text_field( $in['do'] ) : 'save';
		$arg = 0;
		if ( false !== strpos( $do, ':' ) ) {
			list( $do, $arg ) = explode( ':', $do, 2 );
			$arg              = absint( $arg );
		}
		$msg  = array( true, 'تنظیمات ذخیره شد.' );
		$hash = '';
		if ( 'manual' === $do ) {
			$prods = isset( $in['m_products'] ) ? array_map( 'absint', (array) $in['m_products'] ) : array();
			$name  = isset( $in['m_name'] ) ? $in['m_name'] : '';
			if ( ! $prods ) {
				$msg = array( false, 'دست‌کم یک کیف را برای لینک دستی انتخاب کنید.' );
			} else {
				$rec  = gl_sc_manual_create( $name, isset( $in['m_mobile'] ) ? $in['m_mobile'] : '', isset( $in['m_email'] ) ? $in['m_email'] : '', $prods );
				$msg  = array( true, 'لینک «' . ( $rec['name'] ? $rec['name'] : 'مشتری' ) . '» ساخته شد: ' . gl_sc_manual_link( $rec['id'] ) );
				if ( ! empty( $in['m_send'] ) ) {
					$r   = gl_sc_manual_send( $rec['id'] );
					$msg = array( $r[0], $msg[1] . ' — ' . $r[1] );
				}
			}
			$hash = '#sc-manual';
		} elseif ( 'msend' === $do ) {
			$r    = gl_sc_manual_send( $arg );
			$msg  = array( $r[0], 'لینک دستی: ' . $r[1] );
			$hash = '#sc-manual';
		} elseif ( 'mdel' === $do ) {
			$all = gl_sc_manual_all();
			unset( $all[ $arg ] );
			update_option( 'gl_sc_manual', $all, false );
			$msg  = array( true, 'لینک دستی حذف شد (دیگر باز نمی‌شود).' );
			$hash = '#sc-manual';
		} elseif ( 'test' === $do ) {
			$to   = isset( $in['test_to'] ) ? trim( sanitize_text_field( $in['test_to'] ) ) : '';
			$vars = array(
				'{name}'    => 'سارا',
				'{product}' => 'کیف نمونه گیلدا',
				'{link}'    => home_url( '/r/test0000000/' ),
				'{order}'   => '1000',
				'{key}'     => 'test0000000',
			);
			$mob  = gl_sc_mobile( $to );
			if ( $mob ) {
				$r = gl_sc_sms( $mob, $vars );
			} elseif ( is_email( $to ) ) {
				$r = gl_sc_invite_mail( $to, $vars );
			} else {
				$r = array( false, 'یک شماره موبایل یا ایمیل برای آزمایش وارد کنید.' );
			}
			$msg = array( $r[0], 'آزمایش: ' . $r[1] );
		} elseif ( 'order' === $do ) {
			$oid = isset( $in['test_order'] ) ? absint( $in['test_order'] ) : 0;
			$r   = $oid ? gl_sc_send_invite( $oid, true ) : array( false, 'شماره سفارش را وارد کنید.' );
			$msg = array( $r[0], 'سفارش #' . gl_sc_fa( $oid ) . ': ' . $r[1] );
		} elseif ( 'backfill' === $do ) {
			$n   = gl_sc_backfill( isset( $in['backfill_days'] ) ? max( 1, min( 180, absint( $in['backfill_days'] ) ) ) : 30 );
			$msg = array( true, gl_sc_fa( $n ) . ' دعوت برای سفارش‌های قبلی زمان‌بندی شد (هر ۳ دقیقه یکی، داخل ساعت مجاز).' );
		}
		gl_ui_flash( 'sc', $msg[1], $msg[0] );
		wp_safe_redirect( admin_url( 'admin.php?page=' . GL_SC_PAGE ) . $hash );
		exit;
	}
);

function gl_sc_settings_page() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}
	$s       = gl_sc_settings( true );
	$counts  = wp_count_posts( GL_SC_CPT );
	$key     = gl_sc_kavenegar_key();
	$sms_ok  = $key && ( 'text' === $s['sms_mode'] ? $s['sms_sender'] : ( defined( 'KAVENEGAR_REVIEW_TEMPLATE' ) || $s['sms_template'] ) );
	$gal_chs = function_exists( 'gl_ch_active_channels' ) ? gl_ch_active_channels( GL_SC_CPT ) : array();
	$log     = gl_sc_log();
	$sent    = (int) get_option( 'gl_sc_invites_sent', 0 );
	$total   = (int) $counts->pending + (int) $counts->publish;
	$f       = static function ( $name, $val, $attrs = '' ) {
		return '<input type="number" name="' . esc_attr( $name ) . '" value="' . esc_attr( $val ) . '" ' . $attrs . '>';
	};

	gl_ui_open(
		'دعوت مشتریان به ارسال عکس و نظر',
		'چند روز بعد از رسیدن سفارش، برای مشتری لینکی فرستاده می‌شود (پیامک، و اگر موبایل نداشت ایمیل). لینک فرمی در سایت باز می‌کند که عکس کیف، امتیاز و چند خط تجربه‌اش را بفرستد. بعد از تایید شما: <b>گالری مشتریان</b>، <b>دیدگاه خریدار زیر محصول</b> و <b>کانال گالری</b> در تلگرام / بله.',
		'<a class="button" href="' . esc_url( admin_url( 'edit.php?post_type=' . GL_SC_CPT ) ) . '">تجربه‌ها</a><a class="button" target="_blank" href="' . esc_url( gl_sc_gallery_url() ) . '">دیدن گالری</a>'
	);
	gl_ui_flash_print( 'sc' );
	gl_ui_tiles(
		array(
			array( 'دعوت خودکار', $s['invite_on'] ? 'روشن' : 'خاموش', $s['invite_on'] ? 'ok' : 'warn', gl_sc_fa( $s['days'] ) . ' روز پس از «' . ( 'completed' === $s['trigger'] ? 'تکمیل' : 'در حال انجام' ) . '»' ),
			array( 'پیامک', $sms_ok ? 'آماده' : 'تنظیم نشده', $sms_ok ? 'ok' : 'warn', $sms_ok ? ( 'text' === $s['sms_mode'] ? 'متن آزاد از خط اختصاصی' : 'قالب کاوه‌نگار' ) : 'تا آن موقع فقط ایمیل' ),
			array( 'دعوت‌های ارسال‌شده', gl_sc_fa( $sent ), null, '' ),
			array( 'در انتظار بررسی', gl_sc_fa( (int) $counts->pending ), $counts->pending ? 'warn' : null, 'تجربه تازه', admin_url( 'edit.php?post_status=pending&post_type=' . GL_SC_CPT ) ),
			array( 'منتشرشده در گالری', gl_sc_fa( (int) $counts->publish ), $counts->publish ? 'ok' : null, $sent ? 'نرخ پاسخ ' . gl_sc_fa( round( 100 * $total / max( 1, $sent ) ) ) . '٪' : '' ),
			array( 'کانال گالری', $gal_chs ? gl_sc_fa( count( $gal_chs ) ) . ' کانال' : 'ندارد', $gal_chs ? 'ok' : 'warn', 'بازاریابی ← انتشار در کانال‌ها', function_exists( 'gl_ch_settings_url' ) ? gl_ch_settings_url() . '#ch-channels' : '' ),
		)
	);
	gl_ui_steps(
		array(
			array( 'سفارش می‌رسد', 'وقتی وضعیت سفارش «تکمیل‌شده» شود (یعنی تحویل شده)، دعوت زمان‌بندی می‌شود.' ),
			array( 'لینک می‌رود', 'چند روز بعد، در ساعت روز: پیامک اگر موبایل دارد، وگرنه ایمیل.' ),
			array( 'مشتری می‌فرستد', 'عکس (تا ' . gl_sc_fa( $s['max_photos'] ) . ' تا)، امتیاز، چند خط تجربه و اجازه انتشار.' ),
			array( 'شما تایید می‌کنید', 'در «تجربه مشتریان» انتشار را بزنید: گالری + دیدگاه محصول + کانال گالری.' ),
		)
	);

	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'gl_sc_save' );
	echo '<button type="submit" name="do" value="save" tabindex="-1" aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden"></button>';
	echo '<input type="hidden" name="action" value="gl_sc_save"><div class="gl-ui-layout"><div class="gl-ui-main">';

	/* 1 */
	gl_ui_card_open( 1, 'زمان و راه ارسال دعوت', 'پیش‌فرض: دو روز پس از «تکمیل‌شده» شدن سفارش، بین ساعت ۱۰ تا ۲۱. اگر وضعیت سفارش‌ها را بعد از تحویل «تکمیل‌شده» نمی‌کنید، «در حال انجام» را انتخاب کنید و روزها را بیشتر کنید (مثلاً ۵ روز).', 'sc-when', gl_ui_switch( 'invite_on', $s['invite_on'], 'دعوت خودکار', true ), ! $s['invite_on'] );
	gl_ui_field( 'شروع شمارش از', '<select name="trigger"><option value="completed"' . selected( $s['trigger'], 'completed', false ) . '>وقتی سفارش «تکمیل‌شده» (تحویل) شد</option><option value="processing"' . selected( $s['trigger'], 'processing', false ) . '>وقتی سفارش «در حال انجام» (پرداخت) شد</option></select>' );
	gl_ui_field( 'فاصله', $f( 'days', $s['days'], 'min="0" max="30"' ) . ' روز بعد', '۰ یعنی همان روز (داخل ساعت مجاز).' );
	gl_ui_field( 'ساعت ارسال', '<span class="gl-ui-inline">از ' . $f( 'hour_start', $s['hour_start'], 'min="0" max="23"' ) . ' تا ' . $f( 'hour_end', $s['hour_end'], 'min="1" max="24"' ) . '</span>', 'پیامک شب‌هنگام نمی‌رود.' );
	$via = array(
		'auto'  => 'پیامک اگر موبایل دارد، وگرنه ایمیل (پیشنهادی)',
		'both'  => 'هم پیامک و هم ایمیل',
		'sms'   => 'فقط پیامک',
		'email' => 'فقط ایمیل',
	);
	$h   = '';
	foreach ( $via as $k => $l ) {
		$h .= '<label><input type="radio" name="via" value="' . esc_attr( $k ) . '"' . checked( $s['via'], $k, false ) . '> ' . esc_html( $l ) . '</label>';
	}
	gl_ui_field( 'راه ارسال', '<div class="gl-ui-checks">' . $h . '</div>', 'اگر پیامک ناموفق باشد، در حالت پیشنهادی ایمیل جایش می‌رود.' );
	gl_ui_field( 'اعتبار لینک', $f( 'valid_days', $s['valid_days'], 'min="7" max="365"' ) . ' روز' );
	gl_ui_card_close();

	/* 2 */
	gl_ui_card_open( 2, 'پیامک (کاوه‌نگار)', 'از همان کلید API کاوه‌نگار سایت استفاده می‌شود' . ( $key ? ' ' . gl_ui_pill( 'کلید پیدا شد', 'ok' ) : ' ' . gl_ui_pill( 'کلید API کاوه‌نگار تنظیم نشده', 'bad' ) ) . '. ارسال با «قالب» (Verify Lookup) نیاز به خط اختصاصی ندارد و سریع‌تر تایید می‌شود.', 'sc-sms' );
	gl_ui_field( 'روش', '<div class="gl-ui-checks"><label><input type="radio" name="sms_mode" value="lookup"' . checked( $s['sms_mode'], 'lookup', false ) . '> قالب کاوه‌نگار (Verify Lookup) <small>پیشنهادی</small></label><label><input type="radio" name="sms_mode" value="text"' . checked( $s['sms_mode'], 'text', false ) . '> متن آزاد از خط اختصاصی</label></div>' );
	gl_ui_field(
		'نام قالب',
		'<input type="text" class="regular-text ltr" name="sms_template" value="' . esc_attr( $s['sms_template'] ) . '" placeholder="gilllda-review">',
		'در پنل کاوه‌نگار ← «اعتبارسنجی» یک قالب بسازید، مثلاً:<br><code>%token2% عزیز، کیف گیلدا به دستتان رسید؟ عکسش را برای ما بفرستید تا در گالری مشتریان دیده شود: ' . esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ) . '/r/%token%</code><br>%token% = کد لینک، %token2% = نام کوچک، %token10% = نام کیف.'
	);
	gl_ui_field( 'شماره خط', '<input type="text" class="regular-text ltr" name="sms_sender" value="' . esc_attr( $s['sms_sender'] ) . '" placeholder="10008663">', 'فقط برای روش «متن آزاد».' );
	gl_ui_field( 'متن آزاد', '<textarea name="sms_text" rows="3">' . esc_textarea( $s['sms_text'] ) . '</textarea>', 'جای‌گزین‌ها: <code>{name}</code> <code>{product}</code> <code>{link}</code> <code>{order}</code>' );
	gl_ui_card_close();

	/* 3 */
	gl_ui_card_open( 3, 'ایمیل', 'با قالب ایمیل‌های ووکامرس و یک دکمه «ارسال عکس و نظر» ارسال می‌شود.', 'sc-mail' );
	gl_ui_field( 'موضوع', '<input type="text" class="large-text" name="email_subject" value="' . esc_attr( $s['email_subject'] ) . '">' );
	gl_ui_field( 'متن', '<textarea name="email_body" rows="7">' . esc_textarea( $s['email_body'] ) . '</textarea>', 'پاراگراف‌ها را با یک خط خالی جدا کنید. جای‌گزین‌ها: <code>{name}</code> <code>{product}</code> <code>{order}</code> — دکمه لینک خودکار اضافه می‌شود.' );
	gl_ui_field( 'آزمایش', '<span class="gl-ui-inline"><input type="text" class="regular-text ltr" name="test_to" placeholder="09121234567 یا name@example.com"><button class="button" name="do" value="test">ارسال آزمایشی</button></span>', 'با داده نمونه؛ موبایل → پیامک، ایمیل → ایمیل.' );
	gl_ui_card_close();

	/* 4 */
	gl_ui_card_open( 4, 'فرم و تایید', 'فرم ارسال در نشانی <code>' . esc_html( home_url( '/r/…/' ) ) . '</code> باز می‌شود (فقط با لینک شخصی مشتری).', 'sc-form' );
	gl_ui_field( 'حداکثر عکس', $f( 'max_photos', $s['max_photos'], 'min="1" max="10"' ), 'عکس‌ها در گوشی کوچک می‌شوند و اطلاعات مکان (GPS) از آن‌ها پاک می‌شود.' );
	gl_ui_field(
		'پس از انتشار',
		'<div class="gl-ui-checks">'
		. '<label><input type="checkbox" name="review" value="1"' . checked( $s['review'], 1, false ) . '> متن به‌عنوان «دیدگاه خریدار» زیر محصول ثبت شود <small>با امتیاز ستاره‌ای و نشان «خریدار»؛ عکس‌ها زیر دیدگاه هم نمایش داده می‌شوند</small></label>'
		. '<label><input type="checkbox" name="review_live" value="1"' . checked( $s['review_live'], 1, false ) . '> دیدگاه بلافاصله تایید شود <small>خاموش = در «دیدگاه‌ها» منتظر تایید جداگانه می‌ماند</small></label>'
		. '<label><input type="checkbox" name="to_channels" value="1"' . checked( $s['to_channels'], 1, false ) . '> به کانال‌های «گالری مشتریان» ارسال شود <small>فقط وقتی مشتری اجازه انتشار داده باشد</small></label>'
		. '<label><input type="checkbox" name="thank_on" value="1"' . checked( $s['thank_on'], 1, false ) . '> ایمیل تشکر با لینک گالری برای مشتری</label>'
		. '<label><input type="checkbox" name="notify_admin" value="1"' . checked( $s['notify_admin'], 1, false ) . '> خبر تجربه تازه به ایمیل مدیر و چت پیش‌نمایش ربات</label>'
		. '</div>',
		'هر کدام را می‌توانید هنگام بررسی هر تجربه جداگانه هم تغییر دهید.'
	);
	gl_ui_card_close();

	/* 5 */
	gl_ui_card_open( 5, 'صفحه گالری مشتریان', 'نشانی: <a target="_blank" href="' . esc_url( gl_sc_gallery_url() ) . '">' . esc_html( urldecode( gl_sc_gallery_url() ) ) . '</a> — آن را به فهرست سایت (نمایش ← فهرست‌ها) اضافه کنید. عکس‌های هر محصول زیر خلاصه همان محصول هم نمایش داده می‌شود.', 'sc-gallery' );
	gl_ui_field( 'عنوان', '<input type="text" class="large-text" name="gallery_title" value="' . esc_attr( $s['gallery_title'] ) . '">' );
	gl_ui_field( 'معرفی', '<textarea name="gallery_intro" rows="2">' . esc_textarea( $s['gallery_intro'] ) . '</textarea>' );
	gl_ui_card_close();

	/* 6 */
	gl_ui_card_open( 6, 'دعوت مشتریان قبلی و ارسال دستی', 'برای سفارش‌های تکمیل‌شده‌ای که هنوز دعوتی نگرفته‌اند، یک‌جا دعوت زمان‌بندی کنید (هر ۳ دقیقه یکی، در ساعت مجاز). در صفحه هر سفارش هم «کارهای سفارش ← ارسال دعوت عکس و نظر» هست.', 'sc-back' );
	gl_ui_field( 'سفارش‌های', '<span class="gl-ui-inline">' . $f( 'backfill_days', 30, 'min="1" max="180"' ) . ' روز گذشته <button class="button" name="do" value="backfill" onclick="return confirm(\'برای همه این سفارش‌ها دعوت زمان‌بندی شود؟\')">زمان‌بندی دعوت</button></span>' );
	gl_ui_field( 'یک سفارش', '<span class="gl-ui-inline"><input type="number" name="test_order" placeholder="شناسه سفارش" style="width:140px"><button class="button" name="do" value="order">ارسال همین حالا</button></span>' );
	gl_ui_card_close();

	/* 6b — manual links */
	gl_ui_card_open( 7, 'لینک دستی (خرید خارج از سایت)', 'برای کسی که بدون درگاه خریده (کارت‌به‌کارت، حضوری، همکار…) یک لینک شخصی بسازید. لینک را کپی کنید و در پیام‌رسان بفرستید، یا اگر موبایل/ایمیل وارد کنید، همین‌جا با پیامک/ایمیل ارسال می‌شود. عکس و نظرش مثل بقیه در «تجربه مشتریان» برای تایید می‌آید.', 'sc-manual' );
	$prods = get_posts( array( 'post_type' => 'product', 'post_status' => 'publish', 'posts_per_page' => 60, 'orderby' => 'title', 'order' => 'ASC', 'fields' => 'ids', 'no_found_rows' => true ) );
	$pick  = '<div class="gl-ui-checks" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:4px 12px">';
	foreach ( $prods as $pid ) {
		$pick .= '<label><input type="checkbox" name="m_products[]" value="' . esc_attr( $pid ) . '"> ' . esc_html( get_the_title( $pid ) ) . '</label>';
	}
	$pick .= '</div>';
	gl_ui_field( 'نام مشتری', '<input type="text" class="regular-text" name="m_name" placeholder="مثلاً مریم احمدی">' );
	gl_ui_field( 'موبایل / ایمیل', '<span class="gl-ui-inline"><input type="tel" class="ltr" name="m_mobile" placeholder="09121234567"><input type="email" class="ltr" name="m_email" placeholder="name@example.com"></span>', 'اختیاری؛ اگر خالی بماند، فقط لینک ساخته می‌شود.' );
	gl_ui_field( 'کیف(های) خریداری‌شده', $pick );
	gl_ui_field( '', '<span class="gl-ui-inline"><label><input type="checkbox" name="m_send" value="1" checked> همین حالا با پیامک/ایمیل ارسال شود</label><button class="button button-primary" name="do" value="manual">ساخت لینک</button></span>' );
	$manual = array_reverse( gl_sc_manual_all(), true );
	if ( $manual ) {
		echo '<table class="gl-ui-tbl" style="margin-top:12px"><thead><tr><th>مشتری</th><th>لینک</th><th>وضعیت</th><th></th></tr></thead><tbody>';
		foreach ( array_slice( $manual, 0, 30, true ) as $rec ) {
			$link  = gl_sc_manual_link( $rec['id'] );
			$names = array_map( 'get_the_title', $rec['products'] );
			$done  = count( array_intersect( $rec['products'], (array) $rec['done'] ) );
			echo '<tr><td><b>' . esc_html( $rec['name'] ? $rec['name'] : 'بی‌نام' ) . '</b><br><small class="muted">' . esc_html( implode( '، ', $names ) ) . '</small>' . ( $rec['mobile'] ? '<br><small dir="ltr">' . esc_html( $rec['mobile'] ) . '</small>' : '' ) . '</td>';
			echo '<td><input type="text" readonly class="ltr" style="width:100%;min-width:220px" value="' . esc_attr( $link ) . '" onclick="this.select()"> <button type="button" class="button button-small" onclick="navigator.clipboard&&navigator.clipboard.writeText(\'' . esc_js( $link ) . '\');this.textContent=\'کپی شد ✓\'">کپی</button></td>';
			echo '<td>' . ( $done ? gl_ui_pill( 'ثبت کرد (' . gl_sc_fa( $done ) . ')', 'ok' ) : gl_ui_pill( 'منتظر' ) ) . ( $rec['sent'] ? '<br><small class="muted">' . esc_html( $rec['sent'] ) . '</small>' : '' ) . '</td>'; // phpcs:ignore
			echo '<td><span class="gl-ui-inline">' . ( $rec['mobile'] || $rec['email'] ? '<button class="button button-small" name="do" value="msend:' . esc_attr( $rec['id'] ) . '">ارسال دوباره</button>' : '' ) . '<button class="button button-small button-link-delete" name="do" value="mdel:' . esc_attr( $rec['id'] ) . '" onclick="return confirm(\'این لینک باطل شود؟\')">حذف</button></span></td></tr>';
		}
		echo '</tbody></table>';
	}
	gl_ui_card_close();

	/* 8 */
	gl_ui_card_open( 8, 'دعوت‌های اخیر', '', 'sc-log' );
	if ( $log ) {
		echo '<table class="gl-ui-tbl"><thead><tr><th>زمان</th><th>سفارش</th><th>نتیجه</th></tr></thead><tbody>';
		foreach ( array_slice( $log, 0, 25 ) as $l ) {
			$o = wc_get_order( $l['order'] );
			echo '<tr><td class="muted">' . esc_html( wp_date( 'j F H:i', $l['t'] ) ) . '</td><td>' . ( $o ? '<a href="' . esc_url( $o->get_edit_order_url() ) . '">#' . esc_html( $l['num'] ) . '</a>' : '#' . esc_html( $l['num'] ) ) . ' ' . esc_html( $l['name'] ) . '</td><td>' . ( $l['ok'] ? gl_ui_pill( 'ارسال شد', 'ok' ) : gl_ui_pill( 'ناموفق', 'bad' ) ) . ' <span class="muted">' . esc_html( $l['msg'] ) . '</span></td></tr>'; // phpcs:ignore
		}
		echo '</tbody></table>';
	} else {
		echo '<p class="muted">هنوز دعوتی ارسال نشده است.</p>';
	}
	gl_ui_card_close();

	echo '</div><aside class="gl-ui-side"><div class="gl-ui-box gl-ui-save"><button class="button button-primary" name="do" value="save">ذخیره تنظیمات</button></div>';
	gl_ui_nav(
		array(
			array( 'sc-when', 'زمان و راه ارسال', $s['invite_on'] ? 'ok' : 'warn' ),
			array( 'sc-sms', 'پیامک', $sms_ok ? 'ok' : 'warn' ),
			array( 'sc-mail', 'ایمیل', 'ok' ),
			array( 'sc-form', 'فرم و تایید', null ),
			array( 'sc-gallery', 'صفحه گالری', null ),
			array( 'sc-back', 'مشتریان قبلی', null ),
			array( 'sc-manual', 'لینک دستی', null ),
			array( 'sc-log', 'گزارش', null ),
		)
	);
	echo '<div class="gl-ui-box"><h2>پیش‌نمایش پیامک</h2><div class="gl-ui-preview">' . esc_html(
		'text' === $s['sms_mode'] ? strtr(
			$s['sms_text'],
			array(
				'{name}'    => 'سارا',
				'{product}' => 'کیف نمونه',
				'{link}'    => home_url( '/r/2n9a1b2c3d4/' ),
				'{order}'   => '1000',
			)
		) : 'متن همان قالبی است که در کاوه‌نگار ساخته‌اید.'
	) . '</div></div>';
	echo '</aside></div></form>';
	gl_ui_close();
}
