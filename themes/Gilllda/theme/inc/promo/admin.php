<?php
/**
 * Dashboard: «بازاریابی ← کمپین‌ها و پاپ‌آپ» (list + quick-start presets, editor with live preview, settings)
 * and «بازاریابی ← تخفیف زمان‌دار» (every product's timed discount on one screen).
 *
 * @package bluebox
 */

defined( 'ABSPATH' ) || exit;

define( 'GL_PR_CAP', 'manage_woocommerce' );
define( 'GL_FLASH_PAGE', 'gl-flash' );

add_action(
	'admin_menu',
	static function () {
		$parent = defined( 'GL_MARKETING_MENU' ) ? GL_MARKETING_MENU : 'woocommerce';
		$live   = 0;
		foreach ( gl_pr_campaigns() as $c ) {
			if ( 'live' === gl_pr_status( $c )[0] ) {
				++$live;
			}
		}
		$bubble = $live ? ' <span class="awaiting-mod count-' . $live . '"><span>' . esc_html( gl_pr_fa( $live ) ) . '</span></span>' : '';
		add_submenu_page( $parent, 'کمپین‌ها، بنر و پاپ‌آپ', 'کمپین‌ها و پاپ‌آپ' . $bubble, GL_PR_CAP, GL_PR_PAGE, 'gl_pr_page' );
		add_submenu_page( $parent, 'تخفیف زمان‌دار محصولات', 'تخفیف زمان‌دار', GL_PR_CAP, GL_FLASH_PAGE, 'gl_flash_page' );
	},
	15
);

function gl_pr_url( $args = array() ) {
	return add_query_arg( $args, admin_url( 'admin.php?page=' . GL_PR_PAGE ) );
}

add_action(
	'admin_enqueue_scripts',
	static function ( $hook ) {
		$screen = get_current_screen();
		$ours   = false !== strpos( (string) $hook, GL_PR_PAGE ) || false !== strpos( (string) $hook, GL_FLASH_PAGE ) || ( $screen && 'product' === $screen->id );
		if ( ! $ours ) {
			return;
		}
		$dir = get_template_directory_uri();
		if ( false !== strpos( (string) $hook, GL_PR_PAGE ) ) {
			wp_enqueue_media();
		}
		wp_enqueue_style( 'gl-promo-admin', $dir . '/css/promo-admin.css', array(), bluebox_asset_ver( 'css/promo-admin.css' ) );
		wp_enqueue_script( 'gl-promo-admin', $dir . '/js/promo-admin.js', array(), bluebox_asset_ver( 'js/promo-admin.js' ), true );
		wp_add_inline_script(
			'gl-promo-admin',
			'window.GLPA=' . wp_json_encode(
				array(
					'ajax'  => admin_url( 'admin-ajax.php' ),
					'nonce' => wp_create_nonce( 'gl_pr_preview' ),
					'tz'    => gl_pr_tz_offset(),
					'today' => gl_pr_split_date( time() )[0],
					'css'   => $dir . '/css/promo.css?v=' . bluebox_asset_ver( 'css/promo.css' ),
					'js'    => $dir . '/js/promo.js?v=' . bluebox_asset_ver( 'js/promo.js' ),
					'font'  => $dir . '/fonts/Peyda/fonts/woff2/',
					'glp'   => gl_pr_js_cfg(),
				)
			) . ';',
			'before'
		);
	}
);

/* -------------------------------------------------------------------------
 * Presets («مدل‌های بازاریابی»)
 * ---------------------------------------------------------------------- */

/** Next Yalda night (30 Azar, 23:59) as the default end of the «مناسبت» preset. */
function gl_pr_next_yalda() {
	list( $jy ) = gl_pr_g2j( (int) gmdate( 'Y' ), (int) gmdate( 'n' ), (int) gmdate( 'j' ) );
	$ts         = gl_pr_parse_date( $jy . '/09/30', '23:59' );
	if ( $ts < time() ) {
		$ts = gl_pr_parse_date( ( $jy + 1 ) . '/09/30', '23:59' );
	}
	return $ts;
}

function gl_pr_presets() {
	$week = gl_pr_parse_date( gl_pr_split_date( time() + 7 * DAY_IN_SECONDS )[0], '23:59' );
	return array(
		'flash'    => array(
			'حراج زمان‌دار',
			'نوار بالای سایت با شمارش معکوس تا پایان حراج و دکمه رفتن به فروشگاه.',
			'bolt',
			array( 'type' => 'bar', 'name' => 'حراج زمان‌دار', 'badge' => 'حراج', 'title' => 'تخفیف ویژه کیف‌های گیلدا، فقط تا پایان هفته', 'cta' => 'دیدن تخفیف‌ها', 'link_type' => 'shop', 'theme' => 'accent', 'sched' => array( 'mode' => 'range', 'end' => $week ), 'timer' => 'schedule', 'timer_label' => 'تا پایان حراج' ),
		),
		'daily'    => array(
			'تخفیف ساعتی روزانه',
			'هر روز در ساعت‌های مشخص (مثلاً ۱۲ تا ۲۰)؛ تایمر با تخفیف زمان‌دار یک محصول هماهنگ می‌شود.',
			'clock',
			array( 'type' => 'bar', 'name' => 'ساعت طلایی', 'badge' => 'ساعت طلایی', 'title' => 'تخفیف ساعت طلایی امروز', 'cta' => 'خرید با تخفیف', 'link_type' => 'product', 'theme' => 'navy', 'sched' => array( 'mode' => 'daily', 'from' => 720, 'to' => 1200 ), 'timer' => 'product', 'timer_label' => 'تا پایان امروز' ),
		),
		'welcome'  => array(
			'کد تخفیف خوش‌آمد',
			'پاپ‌آپ برای بازدیدکننده تازه با کد تخفیف اولین خرید؛ دکمه، کد را خودکار روی سبد می‌گذارد.',
			'gift',
			array( 'type' => 'popup', 'name' => 'خوش‌آمد بازدیدکننده جدید', 'badge' => 'اولین خرید', 'title' => 'اولین کیفت با تخفیف', 'text' => "به گیلدا خوش آمدی!\nبا این کد، اولین خریدت تخفیف دارد. روی دکمه بزن تا کد خودکار روی سبدت بنشیند.", 'cta' => 'شروع خرید', 'link_type' => 'shop', 'layout' => 'split', 'audience' => 'new', 'trigger' => 'delay', 'delay' => 8, 'freq' => 'once', 'theme' => 'sand' ),
		),
		'exit'     => array(
			'پیشنهاد لحظه خروج',
			'وقتی بازدیدکننده می‌خواهد سایت را ببندد، یک پیشنهاد آخر نشانش می‌دهد (هر ۳ روز یک‌بار).',
			'door',
			array( 'type' => 'popup', 'name' => 'پیشنهاد هنگام خروج', 'badge' => 'یک لحظه صبر کن', 'title' => 'قبل از رفتن، این تخفیف مال تو', 'text' => 'اگر کیفی را پسندیدی و هنوز مطمئن نیستی، این کد تا آخر امروز برایت کار می‌کند.', 'cta' => 'استفاده از تخفیف', 'link_type' => 'shop', 'layout' => 'text', 'trigger' => 'exit', 'freq' => 'days', 'freq_days' => 3, 'theme' => 'navy' ),
		),
		'event'    => array(
			'مناسبت ویژه',
			'یلدا، نوروز، روز مادر یا جمعه سیاه: پاپ‌آپ تصویری با تایمر تا پایان مناسبت.',
			'calendar',
			array( 'type' => 'popup', 'name' => 'جشنواره یلدا', 'badge' => 'یلدا', 'title' => 'جشنواره یلدای گیلدا', 'text' => 'بلندترین شب سال، با کیفی که سال‌ها همراهت می‌ماند. تخفیف‌های یلدایی را از دست نده.', 'cta' => 'دیدن پیشنهادهای یلدا', 'link_type' => 'shop', 'layout' => 'split', 'sched' => array( 'mode' => 'range', 'end' => gl_pr_next_yalda() ), 'timer' => 'schedule', 'timer_label' => 'تا پایان جشنواره', 'trigger' => 'delay', 'delay' => 4, 'freq' => 'days', 'freq_days' => 1, 'theme' => 'accent' ),
		),
		'launch'   => array(
			'معرفی محصول جدید',
			'بنر بالای فروشگاه برای محصول تازه یا کالکشن جدید (تصویری یا کارتی).',
			'spark',
			array( 'type' => 'banner', 'name' => 'معرفی محصول جدید', 'slot' => 'shop', 'layout' => 'card', 'badge' => 'تازه رسید', 'title' => 'کالکشن تازه گیلدا', 'text' => 'مدل‌های جدید با همان دوخت تمیز و یراق محکم؛ تعداد هر رنگ محدود است.', 'cta' => 'دیدن محصول', 'link_type' => 'product', 'theme' => 'sand' ),
		),
		'shipping' => array(
			'اطلاعیه / ارسال',
			'نوار ساده و قابل بستن برای اطلاعیه، شرایط ارسال یا ساعت پاسخ‌گویی.',
			'truck',
			array( 'type' => 'bar', 'name' => 'اطلاعیه ارسال', 'title' => 'ارسال به سراسر ایران · بسته‌بندی آماده هدیه', 'theme' => 'navy', 'link_type' => 'none' ),
		),
		'blank'    => array(
			'کمپین خالی',
			'همه چیز را خودت تنظیم کن.',
			'plus',
			array( 'name' => 'کمپین جدید' ),
		),
	);
}

function gl_pr_icon( $name ) {
	$p = array(
		'bolt'     => '<path d="M13 2 4 14h7l-1 8 9-12h-7z"/>',
		'clock'    => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 3"/>',
		'gift'     => '<rect x="3" y="8" width="18" height="13" rx="2"/><path d="M12 8v13M3 12h18M12 8c-2-4-6-4-6-1s6 1 6 1 6 2 6-1-4-3-6 1"/>',
		'door'     => '<path d="M14 3h5v18h-5M10 17l5-5-5-5M15 12H3"/>',
		'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4M16 3v4M3 10h18"/>',
		'spark'    => '<path d="M12 3v4M12 17v4M3 12h4M17 12h4M6 6l2.5 2.5M15.5 15.5 18 18M6 18l2.5-2.5M15.5 8.5 18 6"/>',
		'truck'    => '<path d="M3 6h11v10H3zM14 9h4l3 3v4h-7"/><circle cx="7" cy="17" r="2"/><circle cx="17" cy="17" r="2"/>',
		'plus'     => '<path d="M12 5v14M5 12h14"/>',
		'popup'    => '<rect x="3" y="4" width="18" height="16" rx="3"/><rect x="7" y="8" width="10" height="8" rx="2"/>',
		'bar'      => '<rect x="3" y="4" width="18" height="4" rx="1.5"/><rect x="3" y="11" width="18" height="9" rx="2" opacity=".35"/>',
		'banner'   => '<rect x="3" y="6" width="18" height="9" rx="2"/><path d="M7 19h10"/>',
		'eye'      => '<path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
	);
	return '<svg class="glpa-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ( $p[ $name ] ?? $p['plus'] ) . '</svg>';
}

/* -------------------------------------------------------------------------
 * Form → campaign
 * ---------------------------------------------------------------------- */

/** Schedule from form fields (Jalali dates + HH:MM). */
function gl_pr_sched_from_form( $in ) {
	$in = is_array( $in ) ? $in : array();
	return gl_pr_sched_clean(
		array(
			'mode'  => isset( $in['mode'] ) ? sanitize_key( $in['mode'] ) : 'always',
			'start' => gl_pr_parse_date( $in['start_d'] ?? '', $in['start_t'] ?? '00:00' ),
			'end'   => gl_pr_parse_date( $in['end_d'] ?? '', ( $in['end_t'] ?? '' ) !== '' ? $in['end_t'] : '23:59' ),
			'from'  => gl_pr_hm_to_min( $in['from'] ?? '', 720 ),
			'to'    => gl_pr_hm_to_min( $in['to'] ?? '', 1200 ),
			'days'  => isset( $in['days'] ) && is_array( $in['days'] ) ? array_map( 'intval', $in['days'] ) : array(),
		)
	);
}

function gl_pr_campaign_from_post( $raw ) {
	$raw          = is_array( $raw ) ? wp_unslash( $raw ) : array();
	$raw['sched'] = gl_pr_sched_from_form( $raw['sched'] ?? array() );
	foreach ( array( 'coupon_auto', 'closable', 'story' ) as $k ) {
		$raw[ $k ] = empty( $raw[ $k ] ) ? 0 : 1;
	}
	if ( isset( $raw['type'] ) && 'banner' === $raw['type'] && ! empty( $raw['blayout'] ) ) {
		$raw['layout'] = $raw['blayout'];
	}
	if ( empty( $raw['pages'] ) ) {
		$raw['pages'] = array( 'all' );
	}
	return gl_pr_sanitize_campaign( $raw );
}

/* -------------------------------------------------------------------------
 * Actions
 * ---------------------------------------------------------------------- */

add_action(
	'admin_post_gl_pr_save',
	static function () {
		if ( ! current_user_can( GL_PR_CAP ) ) {
			wp_die( 'دسترسی ندارید.' );
		}
		check_admin_referer( 'gl_pr_save' );
		$c   = gl_pr_campaign_from_post( $_POST['c'] ?? array() ); // phpcs:ignore
		$old = $c['id'] ? gl_pr_campaign( $c['id'] ) : null;
		if ( $old ) {
			$c['created'] = $old['created'];
		}
		$c  = gl_pr_save_campaign( $c );
		gl_flash_reschedule();
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : 'save';
		if ( 'view' === $do ) {
			wp_safe_redirect( add_query_arg( 'glp_preview', $c['id'], gl_pr_preview_page( $c ) ) );
			exit;
		}
		gl_ui_flash( 'promo', '«' . ( $c['name'] ? $c['name'] : 'کمپین' ) . '» ذخیره شد.' );
		wp_safe_redirect( gl_pr_url( array( 'view' => 'edit', 'id' => $c['id'] ) ) );
		exit;
	}
);

/** A page where the campaign can be seen (for «مشاهده روی سایت»). */
function gl_pr_preview_page( $c ) {
	if ( 'banner' === $c['type'] ) {
		switch ( $c['slot'] ) {
			case 'home':
				return home_url( '/' );
			case 'cart':
				return function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/' );
			case 'product':
				$ids = function_exists( 'wc_get_products' ) ? wc_get_products( array( 'limit' => 1, 'status' => 'publish', 'return' => 'ids' ) ) : array();
				return $ids ? get_permalink( $ids[0] ) : home_url( '/' );
			case 'blog':
				$p = get_posts( array( 'numberposts' => 1, 'fields' => 'ids' ) );
				return $p ? get_permalink( $p[0] ) : home_url( '/' );
			default:
				return function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' );
		}
	}
	if ( $c['products'] ) {
		return get_permalink( $c['products'][0] );
	}
	$pages = $c['pages'];
	if ( in_array( 'shop', $pages, true ) && ! in_array( 'all', $pages, true ) && function_exists( 'wc_get_page_permalink' ) ) {
		return wc_get_page_permalink( 'shop' );
	}
	return home_url( '/' );
}

add_action(
	'admin_post_gl_pr_do',
	static function () {
		if ( ! current_user_can( GL_PR_CAP ) ) {
			wp_die( 'دسترسی ندارید.' );
		}
		$id = isset( $_GET['id'] ) ? preg_replace( '/[^a-z0-9]/', '', strtolower( wp_unslash( $_GET['id'] ) ) ) : ''; // phpcs:ignore
		$op = isset( $_GET['op'] ) ? sanitize_key( wp_unslash( $_GET['op'] ) ) : ''; // phpcs:ignore
		check_admin_referer( 'gl_pr_do_' . $op . '_' . $id );
		$c = gl_pr_campaign( $id );
		if ( ! $c ) {
			wp_safe_redirect( gl_pr_url() );
			exit;
		}
		switch ( $op ) {
			case 'toggle':
				$c['status'] = 'off' === $c['status'] ? 'on' : 'off';
				gl_pr_save_campaign( $c );
				gl_ui_flash( 'promo', '«' . $c['name'] . '» ' . ( 'on' === $c['status'] ? 'روشن شد.' : 'خاموش شد.' ) );
				break;
			case 'copy':
				$c['id']     = '';
				$c['name']  .= ' (کپی)';
				$c['status'] = 'off';
				$c           = gl_pr_save_campaign( $c );
				gl_ui_flash( 'promo', 'یک کپی خاموش ساخته شد؛ ویرایشش کنید و روشنش کنید.' );
				wp_safe_redirect( gl_pr_url( array( 'view' => 'edit', 'id' => $c['id'] ) ) );
				exit;
			case 'delete':
				gl_pr_delete_campaign( $id );
				gl_ui_flash( 'promo', '«' . $c['name'] . '» حذف شد.' );
				break;
			case 'reset':
				$s = gl_pr_stats();
				unset( $s[ $id ] );
				update_option( 'gl_pr_stats', $s, false );
				gl_ui_flash( 'promo', 'آمار «' . $c['name'] . '» صفر شد.' );
				wp_safe_redirect( gl_pr_url( array( 'view' => 'edit', 'id' => $id ) ) . '#glpa-stats' );
				exit;
		}
		gl_flash_reschedule();
		wp_safe_redirect( gl_pr_url() );
		exit;
	}
);

function gl_pr_do_url( $op, $id ) {
	return wp_nonce_url( admin_url( 'admin-post.php?action=gl_pr_do&op=' . $op . '&id=' . $id ), 'gl_pr_do_' . $op . '_' . $id );
}

add_action(
	'admin_post_gl_pr_settings',
	static function () {
		if ( ! current_user_can( GL_PR_CAP ) ) {
			wp_die( 'دسترسی ندارید.' );
		}
		check_admin_referer( 'gl_pr_settings' );
		update_option(
			'gl_pr_settings',
			array(
				'on'         => empty( $_POST['on'] ) ? 0 : 1,
				'max_popups' => max( 1, min( 3, (int) ( $_POST['max_popups'] ?? 1 ) ) ),
				'gap'        => max( 0, min( 120, (int) ( $_POST['gap'] ?? 3 ) ) ),
			),
			true
		);
		gl_pr_purge_cache();
		gl_ui_flash( 'promo', 'تنظیمات ذخیره شد.' );
		wp_safe_redirect( gl_pr_url() );
		exit;
	}
);

// Live preview in the editor.
add_action(
	'wp_ajax_gl_pr_preview',
	static function () {
		if ( ! current_user_can( GL_PR_CAP ) || ! check_ajax_referer( 'gl_pr_preview', 'nonce', false ) ) {
			wp_send_json_error();
		}
		$c       = gl_pr_campaign_from_post( $_POST['c'] ?? array() ); // phpcs:ignore
		$c['id'] = $c['id'] ? $c['id'] : 'preview';
		if ( 'bar' === $c['type'] ) {
			$html = gl_pr_render_bar( $c, true );
		} elseif ( 'banner' === $c['type'] ) {
			$html = gl_pr_render_banner( $c, true, true );
		} else {
			$html = gl_pr_render_popup( $c, true );
		}
		$coupon = '';
		if ( $c['coupon'] && function_exists( 'wc_get_coupon_id_by_code' ) && ! wc_get_coupon_id_by_code( $c['coupon'] ) ) {
			$coupon = 'کد «' . $c['coupon'] . '» در ووکامرس نیست؛ از «بازاریابی ووکامرس ← کدهای تخفیف» بسازیدش.';
		}
		$st = gl_pr_campaign_state( $c );
		wp_send_json_success(
			array(
				'html'    => $html,
				'summary' => 'product' === $c['timer'] && $c['timer_id'] ? 'همزمان با تخفیف زمان‌دار محصول: ' . gl_pr_sched_summary( gl_pr_campaign_sched( $c ) ) : gl_pr_sched_summary( $c['sched'] ),
				'state'   => $st['on'] ? 'الان در بازه نمایش است' . ( $st['end'] ? ' — پایان ' . gl_pr_relative( $st['end'] ) : '' ) : ( $st['next'] ? 'شروع ' . gl_pr_relative( $st['next'] ) . ' (' . gl_pr_human( $st['next'] ) . ')' : ( $st['over'] ? 'بازه تمام شده است' : '' ) ),
				'on'      => $st['on'] ? 1 : 0,
				'coupon'  => $coupon,
			)
		);
	}
);

/* -------------------------------------------------------------------------
 * Field helpers
 * ---------------------------------------------------------------------- */

/** Products for selects: [id => name]. */
function gl_pr_product_options() {
	static $opts = null;
	if ( null === $opts ) {
		$opts = array();
		if ( function_exists( 'wc_get_products' ) ) {
			foreach ( wc_get_products( array( 'limit' => 300, 'status' => 'publish', 'orderby' => 'title', 'order' => 'ASC' ) ) as $p ) {
				$opts[ $p->get_id() ] = $p->get_name();
			}
		}
	}
	return $opts;
}

function gl_pr_select( $name, $options, $value, $attr = '' ) {
	$h = '<select name="' . esc_attr( $name ) . '" ' . $attr . '>';
	foreach ( $options as $k => $label ) {
		$h .= '<option value="' . esc_attr( $k ) . '"' . selected( (string) $value, (string) $k, false ) . '>' . esc_html( $label ) . '</option>';
	}
	return $h . '</select>';
}

/** Segmented radio control. $options = [value => label]. */
function gl_pr_seg( $name, $options, $value, $attr = '' ) {
	$h = '<div class="glpa-seg" ' . $attr . '>';
	foreach ( $options as $k => $label ) {
		$h .= '<label><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $k ) . '"' . checked( (string) $value, (string) $k, false ) . '><span>' . esc_html( $label ) . '</span></label>';
	}
	return $h . '</div>';
}

/** Jalali date + time inputs with quick picks. $prefix is an open key, e.g. c[sched][start → c[sched][start_d] / [start_t]. */
function gl_pr_date_field( $prefix, $ts, $def_time = '00:00', $quick = false ) {
	list( $d, $t ) = gl_pr_split_date( $ts );
	$h             = '<div class="glpa-dt">';
	$h            .= '<input type="text" class="glpa-jdate" name="' . esc_attr( $prefix ) . '_d]" value="' . esc_attr( $d ) . '" placeholder="مثلاً ۱۴۰۵/۰۹/۲۵" autocomplete="off" dir="ltr" inputmode="numeric">';
	$h            .= '<input type="time" name="' . esc_attr( $prefix ) . '_t]" value="' . esc_attr( $t ? $t : $def_time ) . '" step="300" dir="ltr">';
	if ( $quick ) {
		$h .= '<span class="glpa-quick" data-for="' . esc_attr( $prefix ) . '_d]"><button type="button" data-days="0">امروز</button><button type="button" data-days="1">فردا</button><button type="button" data-days="3">۳ روز</button><button type="button" data-days="7">۱ هفته</button><button type="button" data-days="30">۱ ماه</button></span>';
	}
	$h .= '<span class="glpa-dt-out" aria-live="polite"></span></div>';
	return $h;
}

/** Weekday chips. */
function gl_pr_days_field( $name, $days ) {
	$h = '<div class="glpa-days">';
	foreach ( gl_pr_weekdays() as $k => $label ) {
		$h .= '<label><input type="checkbox" name="' . esc_attr( $name ) . '[]" value="' . esc_attr( $k ) . '"' . checked( in_array( $k, (array) $days, true ), true, false ) . '><span>' . esc_html( $label ) . '</span></label>';
	}
	return $h . '<button type="button" class="glpa-days-all">همه روزها</button></div>';
}

/** Schedule block (mode + range + daily). $name = form array name, e.g. c[sched]. */
function gl_pr_sched_fields( $name, $s, $modes = null ) {
	$s     = gl_pr_sched_clean( $s );
	$modes = $modes ? $modes : array( 'always' => 'همیشه', 'range' => 'بازه تاریخ', 'daily' => 'هر روز، ساعت مشخص' );
	$dated = $s['start'] || $s['end'];
	$lab   = static function ( $range, $daily ) {
		return '<span class="gl-ui-lab"><span data-sched-show="range">' . esc_html( $range ) . '</span><span data-sched-show="daily">' . esc_html( $daily ) . '</span></span>';
	};
	ob_start();
	?>
	<div class="glpa-sched" data-sched data-mode="<?php echo esc_attr( $s['mode'] ); ?>">
		<?php gl_ui_field( 'زمان نمایش', gl_pr_seg( $name . '[mode]', $modes, $s['mode'], 'data-sched-mode' ) ); ?>
		<div class="glpa-sched-sum" data-sched-sum><?php echo esc_html( gl_pr_sched_summary( $s ) ); ?></div>
		<div data-sched-show="daily">
			<?php
			gl_ui_field(
				'ساعت هر روز',
				'<div class="gl-ui-inline glpa-hours"><span>از</span><input type="time" name="' . esc_attr( $name ) . '[from]" value="' . esc_attr( gl_pr_min_to_hm( $s['from'] ) ) . '" step="300" dir="ltr"><span>تا</span><input type="time" name="' . esc_attr( $name ) . '[to]" value="' . esc_attr( 1440 === $s['to'] ? '23:59' : gl_pr_min_to_hm( $s['to'] ) ) . '" step="300" dir="ltr"></div><span class="gl-ui-help">اگر ساعت پایان کوچک‌تر از شروع باشد، تا بامداد روز بعد ادامه دارد (مثلاً ۲۲:۰۰ تا ۰۲:۰۰).</span>'
			);
			gl_ui_field( 'روزهای هفته', gl_pr_days_field( $name . '[days]', $s['days'] ) );
			?>
		</div>
		<div class="glpa-dates<?php echo $dated ? ' is-open' : ''; ?>" data-sched-show="range daily" data-dates>
			<button type="button" class="glpa-dates-tog" data-sched-show="daily" data-dates-tog>
				<span class="glpa-dates-add">＋ محدود کردن به یک بازهٔ تاریخ (اختیاری)</span>
				<span class="glpa-dates-del">× بدون محدودیت تاریخ (پاک کردن تاریخ‌ها)</span>
			</button>
			<div class="glpa-dates-body">
				<div class="gl-ui-field"><?php echo $lab( 'شروع', 'از تاریخ' ); // phpcs:ignore ?><div><?php echo gl_pr_date_field( $name . '[start', $s['start'], '00:00' ); // phpcs:ignore ?><span class="gl-ui-help">خالی = از همین حالا. تاریخ شمسی؛ مثلاً ۱۴۰۵/۰۹/۲۰</span></div></div>
				<div class="gl-ui-field"><?php echo $lab( 'پایان', 'تا تاریخ' ); // phpcs:ignore ?><div><?php echo gl_pr_date_field( $name . '[end', $s['end'], '23:59', true ); // phpcs:ignore ?><span class="gl-ui-help" data-sched-show="range">خالی = بدون پایان (همیشه فعال). بعد از این لحظه، پیشنهاد و تایمرش همه‌جا خاموش می‌شود.</span><span class="gl-ui-help" data-sched-show="daily">آخرین روزی که تکرار می‌شود.</span></div></div>
			</div>
		</div>
	</div>
	<?php
	return ob_get_clean();
}

/** Media picker (attachment id). */
function gl_pr_media_field( $name, $id, $label = 'انتخاب تصویر' ) {
	$src = $id ? wp_get_attachment_image_url( $id, 'medium' ) : '';
	return '<div class="glpa-media" data-media><input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $id ? $id : '' ) . '"><div class="glpa-media-thumb"' . ( $src ? '' : ' hidden' ) . '><img src="' . esc_url( $src ) . '" alt=""></div><div class="gl-ui-inline"><button type="button" class="button" data-media-pick>' . esc_html( $label ) . '</button><button type="button" class="button-link button-link-delete" data-media-clear' . ( $id ? '' : ' hidden' ) . '>حذف</button></div></div>';
}

/* -------------------------------------------------------------------------
 * Screens
 * ---------------------------------------------------------------------- */

function gl_pr_page() {
	if ( ! current_user_can( GL_PR_CAP ) ) {
		return;
	}
	$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'list'; // phpcs:ignore
	if ( 'edit' === $view ) {
		gl_pr_edit_screen();
		return;
	}
	gl_pr_list_screen();
}

function gl_pr_list_screen() {
	$all   = gl_pr_campaigns();
	$stats = gl_pr_stats();
	$set   = gl_pr_settings();
	$now   = time();
	$live  = 0;
	$wait  = 0;
	$v     = 0;
	$cl    = 0;
	foreach ( $all as $c ) {
		$st = gl_pr_status( $c, $now )[0];
		$live += 'live' === $st ? 1 : 0;
		$wait += 'wait' === $st ? 1 : 0;
		$v    += (int) ( $stats[ $c['id'] ]['v'] ?? 0 );
		$cl   += (int) ( $stats[ $c['id'] ]['c'] ?? 0 );
	}
	$flash_on = 0;
	foreach ( array_keys( gl_flash_index() ) as $pid ) {
		$flash_on += gl_flash_active( $pid ) ? 1 : 0;
	}

	gl_ui_open(
		'کمپین‌ها، بنر و پاپ‌آپ',
		'پیشنهادها و رویدادهای فروشگاه را از یک جا بسازید: <b>پاپ‌آپ</b>، <b>نوار بالای سایت</b> با شمارش معکوس و <b>بنر</b> در صفحه‌ها؛ با زمان‌بندی (بازه تاریخ یا هر روز ساعت مشخص)، هدف‌گیری صفحه و مخاطب و آمار بازدید و کلیک.',
		'<a class="button button-primary" href="' . esc_url( gl_pr_url( array( 'view' => 'edit', 'preset' => 'blank' ) ) ) . '">+ کمپین جدید</a><a class="button" href="' . esc_url( admin_url( 'admin.php?page=' . GL_FLASH_PAGE ) ) . '">تخفیف زمان‌دار محصولات</a>'
	);
	gl_ui_flash_print( 'promo' );
	if ( ! $set['on'] ) {
		echo gl_ui_note( 'نمایش همه کمپین‌ها با کلید اصلی (ستون کنار) <b>خاموش</b> است؛ فقط پیش‌نمایش مدیر کار می‌کند.', 'warn', 'warn' ); // phpcs:ignore
	}
	gl_ui_tiles(
		array(
			array( 'در حال نمایش', gl_pr_fa( $live ), $live ? 'ok' : '', 'کمپین روشن و در بازه زمانی' ),
			array( 'زمان‌بندی‌شده', gl_pr_fa( $wait ), $wait ? 'warn' : '', 'منتظر شروع' ),
			array( 'بازدید', gl_pr_fa( number_format( $v ) ), null, 'یک‌بار در هر نشست' ),
			array( 'کلیک', gl_pr_fa( number_format( $cl ) ), null, $v ? 'نرخ کلیک ' . gl_pr_fa( round( $cl / max( 1, $v ) * 100, 1 ) ) . '٪' : '—' ),
			array( 'تخفیف زمان‌دار فعال', gl_pr_fa( $flash_on ), $flash_on ? 'ok' : '', 'محصول', admin_url( 'admin.php?page=' . GL_FLASH_PAGE ) ),
		)
	);

	echo '<div class="gl-ui-layout"><div>';

	gl_ui_card_open( '', 'شروع سریع: یک مدل بازاریابی انتخاب کنید', 'هر مدل یک کمپین آماده با متن و تنظیمات پیشنهادی می‌سازد؛ بعد فقط متن، تصویر و تاریخ را عوض کنید.', 'glpa-presets' );
	echo '<div class="glpa-presets">';
	foreach ( gl_pr_presets() as $key => $p ) {
		$type = $p[3]['type'] ?? 'popup';
		echo '<a class="glpa-preset" href="' . esc_url( gl_pr_url( array( 'view' => 'edit', 'preset' => $key ) ) ) . '"><span class="glpa-preset-ic">' . gl_pr_icon( $p[2] ) . '</span><b>' . esc_html( $p[0] ) . '</b><small>' . esc_html( $p[1] ) . '</small>' . ( 'blank' !== $key ? '<em>' . esc_html( gl_pr_types()[ $type ][0] ) . '</em>' : '' ) . '</a>'; // phpcs:ignore
	}
	echo '</div>';
	gl_ui_card_close();

	gl_ui_card_open( '', 'کمپین‌ها', $all ? 'ترتیب = اولویت (بالاتر اول). در هر صفحه حداکثر یک پاپ‌آپ نشان داده می‌شود.' : '', 'glpa-list' );
	if ( ! $all ) {
		echo '<div class="glpa-empty">' . gl_pr_icon( 'spark' ) . '<p>هنوز کمپینی نساخته‌اید. از «شروع سریع» یکی را انتخاب کنید.</p></div>'; // phpcs:ignore
	} else {
		echo '<table class="gl-ui-tbl glpa-tbl"><thead><tr><th>کمپین</th><th>وضعیت</th><th>زمان</th><th>آمار</th><th></th></tr></thead><tbody>';
		foreach ( $all as $c ) {
			$st   = gl_pr_status( $c, $now );
			$s    = $stats[ $c['id'] ] ?? array( 'v' => 0, 'c' => 0 );
			$ctr  = $s['v'] ? round( $s['c'] / $s['v'] * 100, 1 ) : 0;
			$edit = gl_pr_url( array( 'view' => 'edit', 'id' => $c['id'] ) );
			$where = 'banner' === $c['type'] ? gl_pr_slots()[ $c['slot'] ][0] : implode( '، ', array_map( static function ( $k ) {
				return gl_pr_page_targets()[ $k ];
			}, $c['pages'] ) );
			echo '<tr class="is-' . esc_attr( $st[0] ) . '">';
			echo '<td><div class="glpa-row-name"><span class="glpa-type glpa-type--' . esc_attr( $c['type'] ) . '" title="' . esc_attr( gl_pr_types()[ $c['type'] ][0] ) . '">' . gl_pr_icon( $c['type'] ) . '</span><div><a href="' . esc_url( $edit ) . '"><b>' . esc_html( $c['name'] ? $c['name'] : '(بدون نام)' ) . '</b></a><small>' . esc_html( gl_pr_types()[ $c['type'] ][0] . ' · ' . $where ) . '</small></div></div></td>'; // phpcs:ignore
			echo '<td>' . gl_ui_pill( $st[1], $st[2] ) . '</td>'; // phpcs:ignore
			echo '<td class="glpa-when">' . esc_html( 'product' === $c['timer'] && $c['timer_id'] ? 'همراه تخفیف «' . get_the_title( $c['timer_id'] ) . '»' : gl_pr_sched_summary( $c['sched'] ) ) . '</td>';
			echo '<td class="glpa-num"><span title="بازدید">' . gl_pr_icon( 'eye' ) . esc_html( gl_pr_fa( number_format( (int) $s['v'] ) ) ) . '</span> <span title="کلیک">' . esc_html( gl_pr_fa( number_format( (int) $s['c'] ) ) ) . ' کلیک</span>' . ( $s['v'] ? ' <small>(' . esc_html( gl_pr_fa( $ctr ) ) . '٪)</small>' : '' ) . '</td>'; // phpcs:ignore
			echo '<td class="glpa-acts"><a class="button" href="' . esc_url( $edit ) . '">ویرایش</a>';
			echo '<a class="button" target="_blank" href="' . esc_url( add_query_arg( 'glp_preview', $c['id'], gl_pr_preview_page( $c ) ) ) . '" title="نمایش روی سایت (فقط برای شما)">' . gl_pr_icon( 'eye' ) . '</a>'; // phpcs:ignore
			echo '<details class="glpa-more"><summary class="button">…</summary><div>';
			echo '<a href="' . esc_url( gl_pr_do_url( 'toggle', $c['id'] ) ) . '">' . ( 'off' === $c['status'] ? 'روشن کردن' : 'خاموش کردن' ) . '</a>';
			echo '<a href="' . esc_url( gl_pr_do_url( 'copy', $c['id'] ) ) . '">ساخت کپی</a>';
			echo '<a class="is-del" href="' . esc_url( gl_pr_do_url( 'delete', $c['id'] ) ) . '" onclick="return confirm(\'این کمپین و آمارش حذف شود؟\')">حذف</a>';
			echo '</div></details></td></tr>';
		}
		echo '</tbody></table>';
	}
	gl_ui_card_close();

	echo '</div><aside class="gl-ui-side">';
	echo '<form class="gl-ui-box" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="gl_pr_settings">';
	wp_nonce_field( 'gl_pr_settings' );
	echo '<h2>تنظیمات کلی</h2><p>کلید اصلی همه کمپین‌ها (تخفیف زمان‌دار محصولات جداست).</p>';
	echo '<p>' . gl_ui_switch( 'on', $set['on'], 'نمایش کمپین‌ها در سایت' ) . '</p>'; // phpcs:ignore
	echo '<p class="gl-ui-inline"><label>پاپ‌آپ در هر صفحه</label>' . gl_pr_select( 'max_popups', array( 1 => '۱', 2 => '۲', 3 => '۳' ), $set['max_popups'] ) . '</p>'; // phpcs:ignore
	echo '<p class="gl-ui-inline"><label>فاصله دو پاپ‌آپ</label><input type="number" min="0" max="120" name="gap" value="' . esc_attr( $set['gap'] ) . '"> دقیقه</p>';
	echo '<p class="gl-ui-save"><button class="button button-primary">ذخیره تنظیمات</button></p></form>';
	echo '<div class="gl-ui-box"><h2>راهنمای کوتاه</h2><ul class="glpa-tips">';
	echo '<li><b>وضعیت «فقط مدیر»</b>: کمپین فقط برای شما (مدیر) دیده می‌شود؛ برای آزمایش روی سایت اصلی.</li>';
	echo '<li>دکمه ' . gl_pr_icon( 'eye' ) . ' کمپین را فوراً و بدون زمان‌بندی روی سایت نشانتان می‌دهد.</li>'; // phpcs:ignore
	echo '<li>کد تخفیف را اول در <a href="' . esc_url( admin_url( 'edit.php?post_type=shop_coupon' ) ) . '">کدهای تخفیف ووکامرس</a> بسازید؛ دکمه کمپین آن را خودکار روی سبد می‌گذارد.</li>';
	echo '<li>برای تخفیف ساعتی یک محصول، در «تخفیف زمان‌دار» تنظیمش کنید و در کمپین «تایمر = همراه تخفیف محصول» را بزنید.</li>';
	echo '</ul></div>';
	echo '</aside></div>';
	gl_ui_close();
}

function gl_pr_edit_screen() {
	$id     = isset( $_GET['id'] ) ? preg_replace( '/[^a-z0-9]/', '', strtolower( wp_unslash( $_GET['id'] ) ) ) : ''; // phpcs:ignore
	$preset = isset( $_GET['preset'] ) ? sanitize_key( wp_unslash( $_GET['preset'] ) ) : ''; // phpcs:ignore
	$c      = $id ? gl_pr_campaign( $id ) : null;
	$is_new = ! $c;
	if ( ! $c ) {
		$presets = gl_pr_presets();
		$base    = isset( $presets[ $preset ] ) ? $presets[ $preset ][3] : array();
		$c       = gl_pr_sanitize_campaign( array_merge( array( 'preset' => $preset, 'status' => 'test' ), $base ) );
	}
	$stats    = gl_pr_stats()[ $c['id'] ] ?? array( 'v' => 0, 'c' => 0, 'x' => 0 );
	$products = gl_pr_product_options();
	$st       = gl_pr_status( $c );

	gl_ui_open(
		$is_new ? 'کمپین جدید' : 'ویرایش کمپین',
		$is_new ? 'تنظیمات پیشنهادی پر شده است؛ متن، تصویر و زمان را عوض کنید. وضعیت پیش‌فرض «فقط مدیر» است تا اول خودتان روی سایت ببینید.' : '',
		'<a class="button" href="' . esc_url( gl_pr_url() ) . '">→ همه کمپین‌ها</a>'
	);
	gl_ui_flash_print( 'promo' );
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="glpa-form" class="glpa-form" data-type="<?php echo esc_attr( $c['type'] ); ?>">
		<input type="hidden" name="action" value="gl_pr_save">
		<input type="hidden" name="c[id]" value="<?php echo esc_attr( $c['id'] ); ?>">
		<input type="hidden" name="c[preset]" value="<?php echo esc_attr( $c['preset'] ); ?>">
		<?php wp_nonce_field( 'gl_pr_save' ); ?>
		<button type="submit" name="do" value="save" hidden tabindex="-1"></button>
		<div class="gl-ui-layout"><div>

		<?php
		/* 1. Type */
		gl_ui_card_open( 1, 'نوع کمپین و نام', 'نام فقط برای شماست و در سایت دیده نمی‌شود.', 'glpa-type' );
		gl_ui_field( 'نام', '<input type="text" class="regular-text" name="c[name]" value="' . esc_attr( $c['name'] ) . '" required placeholder="مثلاً حراج یلدا ۱۴۰۵">' );
		$types = '<div class="glpa-types">';
		foreach ( gl_pr_types() as $k => $t ) {
			$types .= '<label><input type="radio" name="c[type]" value="' . esc_attr( $k ) . '"' . checked( $c['type'], $k, false ) . ' data-type-pick><span>' . gl_pr_icon( $k ) . '<b>' . esc_html( $t[0] ) . '</b><small>' . esc_html( $t[1] ) . '</small></span></label>';
		}
		$types .= '</div>';
		gl_ui_field( 'نوع', $types );
		gl_ui_field( 'وضعیت', gl_pr_seg( 'c[status]', array( 'on' => 'روشن', 'test' => 'فقط مدیر (آزمایش)', 'off' => 'خاموش' ), $c['status'] ), 'در «فقط مدیر» کمپین فقط وقتی با حساب مدیر وارد شده‌اید روی سایت دیده می‌شود.' );
		gl_ui_field( 'اولویت', '<input type="number" min="0" max="100" name="c[priority]" value="' . esc_attr( $c['priority'] ) . '">', 'عدد بزرگ‌تر جلوتر: اگر چند پاپ‌آپ یا نوار هم‌زمان باشند، اول این نشان داده می‌شود.' );
		gl_ui_card_close();

		/* 2. Content */
		gl_ui_card_open( 2, 'محتوا', 'هر چه کوتاه‌تر، بهتر: یک عنوان روشن، یک جمله توضیح و یک دکمه.', 'glpa-content' );
		gl_ui_field( 'برچسب کوچک', '<input type="text" class="regular-text" name="c[badge]" value="' . esc_attr( $c['badge'] ) . '" placeholder="مثلاً حراج، یلدا، تازه رسید">', 'اختیاری؛ بالای عنوان یا اول نوار.' );
		gl_ui_field( 'عنوان', '<input type="text" class="large-text" name="c[title]" value="' . esc_attr( $c['title'] ) . '" maxlength="120">', '<span data-show-type="bar">در نوار، همین عنوان متن اصلی است.</span>' );
		echo '<div data-show-type="popup banner">';
		gl_ui_field( 'توضیح', '<textarea name="c[text]" rows="3" maxlength="400">' . esc_textarea( $c['text'] ) . '</textarea>' );
		echo '</div><div data-show-type="popup banner">';
		gl_ui_field( 'تصویر', '<div class="glpa-media-pair"><div><span class="glpa-mini">دسکتاپ</span>' . gl_pr_media_field( 'c[image]', $c['image'] ) . '</div><div><span class="glpa-mini">موبایل (اختیاری)</span>' . gl_pr_media_field( 'c[image_m]', $c['image_m'] ) . '</div></div>', '<span data-show-type="banner">بنر تصویری فروشگاه/خانه: دسکتاپ ۴ به ۱ (مثلاً ۲۵۶۰×۶۴۰) و موبایل ۲ به ۱ (۱۲۰۰×۶۰۰).</span><span data-show-type="popup">پاپ‌آپ دوستونه: تصویر عمودی یا مربع؛ پاپ‌آپ تصویری: کل طرح در خود تصویر.</span>' );
		echo '</div>';
		gl_ui_field( 'متن دکمه', '<input type="text" class="regular-text" name="c[cta]" value="' . esc_attr( $c['cta'] ) . '" placeholder="مثلاً دیدن تخفیف‌ها">' );
		$link  = gl_pr_seg( 'c[link_type]', array( 'shop' => 'فروشگاه', 'product' => 'یک محصول', 'landing' => 'لندینگ محصول', 'url' => 'آدرس دلخواه', 'none' => 'بدون لینک' ), $c['link_type'], 'data-link-type' );
		$link .= '<div class="glpa-sub" data-link-show="product landing">' . gl_pr_select( 'c[link_id]', array( 0 => '— انتخاب محصول —' ) + $products, $c['link_id'] ) . '</div>';
		$link .= '<div class="glpa-sub" data-link-show="url"><input type="url" class="large-text" name="c[link]" value="' . esc_attr( $c['link'] ) . '" placeholder="https://gilllda.ir/…" dir="ltr"></div>';
		gl_ui_field( 'لینک دکمه', $link, 'لندینگ: اگر برای محصول لندینگ روشن نباشد، به صفحه خود محصول می‌رود.' );
		gl_ui_field( 'کد تخفیف', '<div class="gl-ui-inline"><input type="text" name="c[coupon]" value="' . esc_attr( $c['coupon'] ) . '" placeholder="WELCOME10" dir="ltr" style="width:180px;text-transform:uppercase"><label class="gl-ui-inline"><input type="checkbox" name="c[coupon_auto]" value="1"' . checked( $c['coupon_auto'], 1, false ) . '> دکمه، کد را خودکار روی سبد بگذارد</label></div><div class="glpa-warn" data-coupon-warn hidden></div>', 'کد را با دکمه «کپی» نشان می‌دهد. اول آن را در کدهای تخفیف ووکامرس بسازید.' );
		echo '<div data-show-type="popup">';
		gl_ui_field( 'متن «نه، ممنون»', '<input type="text" class="regular-text" name="c[dismiss]" value="' . esc_attr( $c['dismiss'] ) . '">', 'خالی = فقط دکمه ضربدر.' );
		echo '</div>';
		gl_ui_card_close();

		/* 3. Look */
		gl_ui_card_open( 3, 'ظاهر', 'رنگ‌ها از برند گیلدا هستند؛ پیش‌نمایش کنار صفحه فوراً عوض می‌شود.', 'glpa-look' );
		$themes = '<div class="glpa-themes">';
		foreach ( gl_pr_themes() as $k => $t ) {
			$themes .= '<label title="' . esc_attr( $t[0] ) . '"><input type="radio" name="c[theme]" value="' . esc_attr( $k ) . '"' . checked( $c['theme'], $k, false ) . '><span style="--a:' . esc_attr( $t[1] ) . ';--b:' . esc_attr( $t[3] ) . '"><i></i>' . esc_html( $t[0] ) . '</span></label>';
		}
		$themes .= '</div>';
		gl_ui_field( 'رنگ', $themes );
		echo '<div data-show-type="popup">';
		gl_ui_field( 'چیدمان', gl_pr_seg( 'c[layout]', array( 'split' => 'تصویر + متن', 'text' => 'فقط متن', 'image' => 'فقط تصویر (طرح آماده)' ), 'card' === $c['layout'] ? 'split' : $c['layout'], 'data-popup-layout' ) );
		gl_ui_field( 'جای باز شدن', gl_pr_seg( 'c[position]', array( 'center' => 'وسط صفحه', 'bottom' => 'پایین صفحه', 'corner' => 'گوشه (بدون پس‌زمینه تیره)' ), $c['position'] ), 'در موبایل «وسط» و «پایین» به شکل برگه‌ای از پایین باز می‌شوند.' );
		echo '</div><div data-show-type="banner">';
		gl_ui_field( 'نوع بنر', gl_pr_seg( 'c[blayout]', array( 'image' => 'تصویری (طرح آماده)', 'card' => 'کارتی (متن + تصویر محصول)' ), in_array( $c['layout'], array( 'image', 'card' ), true ) ? $c['layout'] : 'card', 'data-banner-layout' ) );
		$slots = array();
		foreach ( gl_pr_slots() as $k => $s ) {
			$slots[ $k ] = $s[0];
		}
		gl_ui_field( 'جایگاه', gl_pr_select( 'c[slot]', $slots, $c['slot'] ), 'چند بنر روشن در یک جایگاه = اسلایدر. بنر «بالای فروشگاه» جای اسلایدر قبلی فروشگاه را می‌گیرد.' );
		echo '</div><div data-show-type="bar">';
		gl_ui_field( 'دکمه بستن', gl_ui_switch( 'c[closable]', $c['closable'], 'بازدیدکننده بتواند نوار را ببندد' ) );
		echo '</div>';
		if ( function_exists( 'gl_stories_rail' ) ) {
			gl_ui_field( 'استوری', gl_ui_switch( 'c[story]', $c['story'], 'نمایش در استوری' ), 'تا وقتی کمپین در حال نمایش است، اولین دایره‌ی استوری‌ها («ویژه») در صفحه اصلی و فروشگاه می‌شود؛ با تصویر موبایل (عمودی) بهتر دیده می‌شود. لینک و کد تخفیف همین کمپین. در حالت «فقط مدیر» در استوری نمی‌آید.' );
		}
		gl_ui_card_close();

		/* 4. Schedule */
		gl_ui_card_open( 4, 'زمان‌بندی و شمارش معکوس', 'تاریخ‌ها شمسی و به وقت تهران هستند. در پایان بازه، کمپین و تایمرش خودکار خاموش می‌شوند (حتی روی صفحه‌های ذخیره‌شده در کش).', 'glpa-when' );
		echo gl_pr_sched_fields( 'c[sched]', $c['sched'] ); // phpcs:ignore
		$timer  = gl_pr_seg( 'c[timer]', array( 'none' => 'بدون تایمر', 'schedule' => 'تا پایان همین زمان‌بندی', 'product' => 'همراه تخفیف زمان‌دار یک محصول' ), $c['timer'], 'data-timer' );
		$timer .= '<div class="glpa-sub" data-timer-show="product">' . gl_pr_select( 'c[timer_id]', array( 0 => '— همان محصول لینک —' ) + $products, $c['timer_id'] ) . '<span class="gl-ui-help">کمپین فقط وقتی دیده می‌شود که تخفیف زمان‌دار آن محصول در جریان است و تایمرش با همان تنظیم می‌شمارد.</span></div>';
		$timer .= '<div class="glpa-sub" data-timer-show="schedule product"><input type="text" class="regular-text" name="c[timer_label]" value="' . esc_attr( $c['timer_label'] ) . '" placeholder="تا پایان پیشنهاد"></div>';
		gl_ui_field( 'شمارش معکوس', $timer, '<span data-timer-show="schedule">در حالت «همیشه» تایمر معنا ندارد؛ بازه یا ساعت روزانه بدهید.</span>' );
		gl_ui_card_close();

		/* 5. Targeting */
		gl_ui_card_open( 5, 'کجا و برای چه کسی', 'صفحه پرداخت، حساب کاربری و ورود همیشه بدون تبلیغ می‌مانند.', 'glpa-target' );
		echo '<div data-show-type="popup bar">';
		$pages = '<div class="glpa-checks">';
		foreach ( gl_pr_page_targets() as $k => $label ) {
			$pages .= '<label><input type="checkbox" name="c[pages][]" value="' . esc_attr( $k ) . '"' . checked( in_array( $k, $c['pages'], true ), true, false ) . ( 'all' === $k ? ' data-pages-all' : '' ) . '> ' . esc_html( $label ) . '</label>';
		}
		$pages .= '</div>';
		gl_ui_field( 'صفحه‌ها', $pages );
		echo '</div>';
		$prod = '<select name="c[products][]" multiple size="5" class="glpa-multi">';
		foreach ( $products as $pid => $pname ) {
			$prod .= '<option value="' . esc_attr( $pid ) . '"' . selected( in_array( (int) $pid, $c['products'], true ), true, false ) . '>' . esc_html( $pname ) . '</option>';
		}
		$prod .= '</select>';
		gl_ui_field( 'فقط این محصولات', $prod, 'اختیاری: در صفحه محصولات فقط روی این‌ها نشان داده شود (Ctrl/⌘ برای چند انتخاب).' );
		gl_ui_field( 'دستگاه', gl_pr_seg( 'c[device]', array( 'all' => 'همه', 'mobile' => 'فقط موبایل و تبلت', 'desktop' => 'فقط دسکتاپ' ), $c['device'] ) );
		gl_ui_field( 'مخاطب', gl_pr_select( 'c[audience]', array( 'all' => 'همه بازدیدکننده‌ها', 'new' => 'فقط بازدید اول (تازه‌واردها)', 'returning' => 'فقط کسانی که قبلاً آمده‌اند', 'guest' => 'فقط مهمان‌ها (وارد نشده)', 'user' => 'فقط مشتری‌های واردشده' ), $c['audience'] ) );
		gl_ui_card_close();

		/* 6. Popup behaviour */
		echo '<div data-show-type="popup">';
		gl_ui_card_open( 6, 'کی باز شود و هر چند وقت', 'پاپ‌آپی که زود و زیاد باز شود آزاردهنده است؛ پیش‌فرض‌ها محتاطانه‌اند.', 'glpa-behave' );
		$trg  = gl_pr_seg( 'c[trigger]', array( 'delay' => 'بعد از چند ثانیه', 'scroll' => 'بعد از اسکرول', 'exit' => 'هنگام خروج' ), $c['trigger'], 'data-trigger' );
		$trg .= '<div class="glpa-sub gl-ui-inline" data-trigger-show="delay"><input type="number" min="0" max="600" name="c[delay]" value="' . esc_attr( $c['delay'] ) . '"> ثانیه بعد از باز شدن صفحه</div>';
		$trg .= '<div class="glpa-sub gl-ui-inline" data-trigger-show="scroll"><input type="number" min="5" max="100" name="c[scroll]" value="' . esc_attr( $c['scroll'] ) . '"> درصد از صفحه پایین رفت</div>';
		$trg .= '<div class="glpa-sub" data-trigger-show="exit"><span class="gl-ui-help">دسکتاپ: وقتی موس به سمت بستن تب می‌رود. موبایل: اسکرول سریع به بالا بعد از مدتی خواندن. اگر هیچ‌کدام نشد، بعد از ۴۵ ثانیه.</span></div>';
		gl_ui_field( 'باز شدن', $trg );
		$fq  = gl_pr_select( 'c[freq]', array( 'session' => 'یک‌بار در هر بازدید (نشست)', 'days' => 'هر چند روز یک‌بار', 'once' => 'فقط یک‌بار برای هر نفر', 'always' => 'در هر صفحه (توصیه نمی‌شود)' ), $c['freq'], 'data-freq' );
		$fq .= '<span class="glpa-sub gl-ui-inline" data-freq-show="days"><input type="number" min="1" max="365" name="c[freq_days]" value="' . esc_attr( $c['freq_days'] ) . '"> روز</span>';
		gl_ui_field( 'تکرار', $fq, 'کسی که روی دکمه پاپ‌آپ بزند، دیگر آن را نمی‌بیند.' );
		gl_ui_card_close();
		echo '</div>';

		/* 7. Stats */
		if ( ! $is_new ) {
			$ctr = $stats['v'] ? round( $stats['c'] / $stats['v'] * 100, 1 ) : 0;
			gl_ui_card_open( 7, 'آمار', 'بازدید: یک‌بار در هر نشست برای هر نفر. کلیک: زدن دکمه یا خود بنر. بستن: زدن ضربدر یا «نه، ممنون».', 'glpa-stats' );
			echo '<div class="glpa-stats"><div><b>' . esc_html( gl_pr_fa( number_format( (int) $stats['v'] ) ) ) . '</b><span>بازدید</span></div><div><b>' . esc_html( gl_pr_fa( number_format( (int) $stats['c'] ) ) ) . '</b><span>کلیک</span></div><div><b>' . esc_html( gl_pr_fa( $ctr ) ) . '٪</b><span>نرخ کلیک</span></div><div><b>' . esc_html( gl_pr_fa( number_format( (int) ( $stats['x'] ?? 0 ) ) ) ) . '</b><span>بستن</span></div></div>';
			echo '<p><a class="button-link button-link-delete" href="' . esc_url( gl_pr_do_url( 'reset', $c['id'] ) ) . '" onclick="return confirm(\'آمار این کمپین صفر شود؟\')">صفر کردن آمار</a></p>';
			gl_ui_card_close();
		}
		?>
		</div>
		<aside class="gl-ui-side">
			<div class="gl-ui-box gl-ui-save">
				<h2>ذخیره</h2>
				<p><?php echo $is_new ? 'بعد از ذخیره می‌توانید آن را روی سایت ببینید.' : wp_kses_post( 'وضعیت: ' . gl_ui_pill( $st[1], $st[2] ) ); ?></p>
				<p><button class="button button-primary" name="do" value="save">ذخیره کمپین</button></p>
				<p><button class="button" name="do" value="view" style="width:100%;justify-content:center"><?php echo gl_pr_icon( 'eye' ); // phpcs:ignore ?> ذخیره و دیدن روی سایت</button></p>
			</div>
			<div class="gl-ui-box glpa-prev-box">
				<h2 class="gl-ui-inline" style="justify-content:space-between">پیش‌نمایش <span class="glpa-dev"><button type="button" data-dev="desktop" class="is-on">دسکتاپ</button><button type="button" data-dev="mobile">موبایل</button></span></h2>
				<div class="glpa-prev" data-prev data-dev-view="desktop"><div class="glpa-prev-page"><i></i><i></i><i></i></div><div class="glpa-prev-stage" data-prev-stage></div></div>
				<p class="glpa-prev-state" data-prev-state></p>
			</div>
		</aside>
		</div>
	</form>
	<?php
	gl_ui_close();
}

/* -------------------------------------------------------------------------
 * «تخفیف زمان‌دار» overview
 * ---------------------------------------------------------------------- */

function gl_flash_page() {
	if ( ! current_user_can( GL_PR_CAP ) ) {
		return;
	}
	$edit = isset( $_GET['product'] ) ? absint( $_GET['product'] ) : 0; // phpcs:ignore
	gl_ui_open(
		'تخفیف زمان‌دار محصولات',
		'برای هر محصول یک تخفیف درصدی بگذارید که <b>تا یک تاریخ</b> (مثلاً تا ۲۵ آذر) یا <b>هر روز در ساعت مشخص</b> (مثلاً ۱۲ تا ۲۰) فعال باشد. قیمت در کارت محصول، صفحه محصول، لندینگ، سبد و پرداخت خودکار عوض می‌شود و شمارش معکوس همه‌جا هماهنگ است؛ بعد از پایان، تایمر و تخفیف خودشان خاموش می‌شوند.',
		'<a class="button" href="' . esc_url( gl_pr_url() ) . '">کمپین‌ها و پاپ‌آپ</a>'
	);
	gl_ui_flash_print( 'flash' );
	gl_ui_steps(
		array(
			array( 'درصد و بازه', 'درصد تخفیف از قیمت اصلی و زمان (تا تاریخ یا روزانه) را بدهید.' ),
			array( 'قیمت و تایمر', 'در بازه، قیمت همه رنگ‌ها کم می‌شود و تایمر روی کارت، صفحه محصول و لندینگ می‌شمارد.' ),
			array( 'پایان خودکار', 'سر ساعت، قیمت برمی‌گردد، تایمرها خاموش و کش صفحه‌ها پاک می‌شود.' ),
		)
	);
	$products = gl_pr_product_options();
	$index    = gl_flash_index();

	echo '<div class="gl-ui-layout"><div>';
	if ( $edit && isset( $products[ $edit ] ) ) {
		$f       = gl_flash_get( $edit );
		$product = wc_get_product( $edit );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="gl_flash_save"><input type="hidden" name="product" value="' . esc_attr( $edit ) . '">';
		wp_nonce_field( 'gl_flash_save_' . $edit );
		gl_ui_card_open( '', 'تخفیف زمان‌دار «' . $products[ $edit ] . '»', '', 'glpa-flash-edit', gl_ui_switch( 'gl_flash[on]', $f['on'], 'روشن', true ), ! $f['on'] );
		echo gl_flash_fields_html( $f, 'gl_flash', $product ); // phpcs:ignore
		echo '<p class="gl-ui-inline"><button class="button button-primary">ذخیره</button><a class="button" href="' . esc_url( admin_url( 'admin.php?page=' . GL_FLASH_PAGE ) ) . '">بازگشت</a><a class="button" target="_blank" href="' . esc_url( get_permalink( $edit ) ) . '">دیدن محصول</a></p>';
		gl_ui_card_close();
		echo '</form>';
	}

	gl_ui_card_open( '', 'محصولات', 'روی «تنظیم» بزنید؛ همین تنظیم در صفحه ویرایش هر محصول (جعبه «تخفیف زمان‌دار») هم هست.', 'glpa-flash-list' );
	echo '<table class="gl-ui-tbl glpa-tbl"><thead><tr><th>محصول</th><th>وضعیت</th><th>تخفیف</th><th>زمان</th><th></th></tr></thead><tbody>';
	foreach ( $products as $pid => $name ) {
		$f  = gl_flash_get( $pid );
		$on = $f['on'] && isset( $index[ $pid ] );
		if ( $on ) {
			$s    = gl_pr_sched_state( $f['sched'] );
			$pill = $s['on'] ? gl_ui_pill( 'فعال الان' . ( $s['end'] ? ' · ' . gl_pr_relative( $s['end'] ) . ' مانده' : '' ), 'ok' ) : ( $s['over'] ? gl_ui_pill( 'تمام شده' ) : gl_ui_pill( 'شروع ' . gl_pr_relative( $s['next'] ), 'warn' ) );
		} else {
			$pill = gl_ui_pill( 'ندارد' );
		}
		$thumb = get_the_post_thumbnail( $pid, array( 40, 40 ), array( 'class' => 'glpa-thumb' ) );
		echo '<tr><td><div class="glpa-row-name">' . $thumb . '<div><b>' . esc_html( $name ) . '</b></div></div></td><td>' . $pill . '</td><td>' . ( $on ? esc_html( gl_pr_fa( $f['pct'] ) . '٪' ) : '—' ) . '</td><td class="glpa-when">' . ( $on ? esc_html( gl_pr_sched_summary( $f['sched'] ) ) : '' ) . '</td><td class="glpa-acts"><a class="button" href="' . esc_url( admin_url( 'admin.php?page=' . GL_FLASH_PAGE . '&product=' . $pid ) ) . '#glpa-flash-edit">تنظیم</a></td></tr>'; // phpcs:ignore
	}
	echo '</tbody></table>';
	gl_ui_card_close();
	echo '</div><aside class="gl-ui-side"><div class="gl-ui-box"><h2>نکته‌ها</h2><ul class="glpa-tips">';
	echo '<li>تخفیف از <b>قیمت اصلی</b> حساب می‌شود و فقط وقتی اعمال می‌شود که از قیمت فعلی (حراج معمولی) ارزان‌تر باشد.</li>';
	echo '<li>قیمت‌ها به نزدیک‌ترین ۱٬۰۰۰ تومان گرد می‌شوند (قابل تغییر).</li>';
	echo '<li>برای اطلاع‌رسانی، یک کمپین «تخفیف ساعتی روزانه» بسازید و تایمرش را «همراه تخفیف محصول» بگذارید.</li>';
	echo '<li>کسی که در بازه کالا را در سبد گذاشته ولی بعد از پایان پرداخت کند، قیمت عادی را می‌پردازد (مثل حراج‌های ووکامرس).</li>';
	echo '</ul></div></aside></div>';
	gl_ui_close();
}

add_action(
	'admin_post_gl_flash_save',
	static function () {
		$pid = isset( $_POST['product'] ) ? absint( $_POST['product'] ) : 0;
		if ( ! $pid || ! current_user_can( 'edit_post', $pid ) ) {
			wp_die( 'دسترسی ندارید.' );
		}
		check_admin_referer( 'gl_flash_save_' . $pid );
		$f = gl_flash_save( $pid, gl_flash_from_post( $_POST['gl_flash'] ?? array() ) ); // phpcs:ignore
		gl_ui_flash( 'flash', $f['on'] ? 'تخفیف زمان‌دار «' . get_the_title( $pid ) . '» ذخیره شد: ' . gl_pr_sched_summary( $f['sched'] ) : 'تخفیف زمان‌دار «' . get_the_title( $pid ) . '» خاموش شد.' );
		wp_safe_redirect( admin_url( 'admin.php?page=' . GL_FLASH_PAGE . '&product=' . $pid ) . '#glpa-flash-edit' );
		exit;
	}
);
