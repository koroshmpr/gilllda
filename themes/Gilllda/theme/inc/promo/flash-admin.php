<?php
/**
 * Product edit box «تخفیف زمان‌دار» + the shared fields (also used on «بازاریابی ← تخفیف زمان‌دار»).
 *
 * @package bluebox
 */

defined( 'ABSPATH' ) || exit;

/** Form array → flash settings. */
function gl_flash_from_post( $raw ) {
	$raw = is_array( $raw ) ? wp_unslash( $raw ) : array();
	return gl_flash_clean(
		array(
			'on'      => ! empty( $raw['on'] ),
			'pct'     => (int) ( $raw['pct'] ?? 20 ),
			'sched'   => gl_pr_sched_from_form( $raw['sched'] ?? array() ),
			'label'   => $raw['label'] ?? '',
			'card'    => ! empty( $raw['card'] ),
			'single'  => ! empty( $raw['single'] ),
			'landing' => ! empty( $raw['landing'] ),
			'round'   => (int) ( $raw['round'] ?? 1000 ),
		)
	);
}

/** Lowest regular price of a product (for the live example). */
function gl_flash_regular_min( $product ) {
	if ( ! $product ) {
		return 0;
	}
	if ( $product->is_type( 'variable' ) ) {
		$min = 0;
		foreach ( $product->get_children() as $cid ) {
			$v = wc_get_product( $cid );
			$r = $v ? (float) $v->get_regular_price( 'edit' ) : 0;
			if ( $r > 0 && ( ! $min || $r < $min ) ) {
				$min = $r;
			}
		}
		return $min;
	}
	return (float) $product->get_regular_price( 'edit' );
}

/** Current lowest selling price without the flash discount. */
function gl_flash_current_min( $product ) {
	if ( ! $product ) {
		return 0;
	}
	if ( $product->is_type( 'variable' ) ) {
		$min = 0;
		foreach ( $product->get_children() as $cid ) {
			$v = wc_get_product( $cid );
			if ( ! $v ) {
				continue;
			}
			$sale = (float) $v->get_sale_price( 'edit' );
			$r    = $sale > 0 ? $sale : (float) $v->get_regular_price( 'edit' );
			if ( $r > 0 && ( ! $min || $r < $min ) ) {
				$min = $r;
			}
		}
		return $min;
	}
	$sale = (float) $product->get_sale_price( 'edit' );
	return $sale > 0 ? $sale : (float) $product->get_regular_price( 'edit' );
}

/** The fields (inside a .gl-ui wrapper). $name = form array name. */
function gl_flash_fields_html( $f, $name, $product = null ) {
	$f       = gl_flash_clean( $f );
	$reg     = gl_flash_regular_min( $product );
	$cur     = gl_flash_current_min( $product );
	$cur_pct = $reg > 0 && $cur < $reg ? (int) round( ( 1 - $cur / $reg ) * 100 ) : 0;
	ob_start();
	echo '<div class="glpa-flash" data-flash data-regular="' . esc_attr( $reg ) . '" data-current="' . esc_attr( $cur ) . '">';
	gl_ui_field(
		'درصد تخفیف',
		'<div class="gl-ui-inline"><input type="number" min="1" max="90" name="' . esc_attr( $name ) . '[pct]" value="' . esc_attr( $f['pct'] ) . '" data-flash-pct> ٪ از قیمت اصلی <span class="glpa-flash-ex" data-flash-ex></span></div>',
		$cur_pct ? 'الان محصول ' . gl_pr_fa( $cur_pct ) . '٪ حراج معمولی دارد؛ تخفیف زمان‌دار فقط اگر بیشتر از این باشد قیمت را پایین‌تر می‌آورد.' : ''
	);
	echo gl_pr_sched_fields( $name . '[sched]', $f['sched'], array( 'range' => 'تا یک تاریخ (یک‌باره)', 'daily' => 'هر روز، ساعت مشخص' ) ); // phpcs:ignore
	gl_ui_field( 'برچسب تایمر', '<input type="text" class="regular-text" name="' . esc_attr( $name ) . '[label]" value="' . esc_attr( $f['label'] ) . '" placeholder="پیشنهاد ویژه">', 'مثلاً «پیشنهاد ساعتی»، «حراج یلدا» یا «فقط امروز».' );
	gl_ui_field(
		'تایمر کجا دیده شود',
		'<div class="glpa-checks"><label><input type="checkbox" name="' . esc_attr( $name ) . '[card]" value="1"' . checked( $f['card'], 1, false ) . '> کارت محصول (فروشگاه، خانه، اسلایدرها)</label><label><input type="checkbox" name="' . esc_attr( $name ) . '[single]" value="1"' . checked( $f['single'], 1, false ) . '> صفحه محصول (همراه «شروع بعدی» در حالت روزانه)</label><label><input type="checkbox" name="' . esc_attr( $name ) . '[landing]" value="1"' . checked( $f['landing'], 1, false ) . '> لندینگ محصول</label></div>',
		'قیمت تخفیف‌خورده همیشه همه‌جا اعمال می‌شود؛ این‌ها فقط نمایش شمارش معکوس است.'
	);
	gl_ui_field( 'گرد کردن قیمت', gl_pr_select( $name . '[round]', array( 1000 => 'به ۱٬۰۰۰ تومان', 10000 => 'به ۱۰٬۰۰۰ تومان', 100 => 'به ۱۰۰ تومان', 1 => 'بدون گرد کردن' ), $f['round'], 'data-flash-round' ) );
	echo '</div>';
	return ob_get_clean();
}

add_action(
	'add_meta_boxes_product',
	static function () {
		add_meta_box( 'gl-flash', 'تخفیف زمان‌دار (تا تاریخ یا روزانه ساعتی)', 'gl_flash_meta_box', 'product', 'normal', 'high' );
	}
);

function gl_flash_meta_box( $post ) {
	$f       = gl_flash_get( $post->ID );
	$product = wc_get_product( $post->ID );
	wp_nonce_field( 'gl_flash_box', 'gl_flash_nonce' );
	if ( function_exists( 'gl_ui_css' ) ) {
		echo gl_ui_css(); // phpcs:ignore
	}
	echo '<div class="gl-ui glpa-box" dir="rtl" id="gl-flash-box">';
	$st = $f['on'] ? gl_pr_sched_state( $f['sched'] ) : null;
	echo '<div class="gl-ui-inline" style="justify-content:space-between;margin-bottom:8px">' . gl_ui_switch( 'gl_flash[on]', $f['on'], 'تخفیف زمان‌دار روشن باشد', true ); // phpcs:ignore
	if ( $st ) {
		echo $st['on'] ? gl_ui_pill( 'فعال الان' . ( $st['end'] ? ' · ' . gl_pr_relative( $st['end'] ) . ' مانده' : '' ), 'ok' ) : ( $st['over'] ? gl_ui_pill( 'تمام شده' ) : gl_ui_pill( 'شروع ' . gl_pr_relative( $st['next'] ), 'warn' ) ); // phpcs:ignore
	}
	echo '</div><div class="gl-ui-panel' . ( $f['on'] ? '' : ' is-off' ) . '">';
	echo gl_flash_fields_html( $f, 'gl_flash', $product ); // phpcs:ignore
	echo '</div></div>';
	echo gl_ui_js(); // phpcs:ignore
}

add_action(
	'save_post_product',
	static function ( $post_id ) {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! isset( $_POST['gl_flash_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['gl_flash_nonce'] ) ), 'gl_flash_box' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		gl_flash_save( $post_id, gl_flash_from_post( $_POST['gl_flash'] ?? array() ) ); // phpcs:ignore
	},
	30
);

/** «کمپین/تخفیف» column hint in the products list. */
add_filter(
	'manage_edit-product_columns',
	static function ( $cols ) {
		$out = array();
		foreach ( $cols as $k => $v ) {
			$out[ $k ] = $v;
			if ( 'price' === $k ) {
				$out['gl_flash'] = 'تخفیف زمان‌دار';
			}
		}
		return $out;
	},
	30
);
add_action(
	'manage_product_posts_custom_column',
	static function ( $col, $post_id ) {
		if ( 'gl_flash' !== $col ) {
			return;
		}
		$f = gl_flash_get( $post_id );
		if ( ! $f['on'] ) {
			echo '<span style="color:#9aa3af">—</span>';
			return;
		}
		$st = gl_pr_sched_state( $f['sched'] );
		echo '<b>' . esc_html( gl_pr_fa( $f['pct'] ) ) . '٪</b> ';
		echo $st['on'] ? '<span style="color:#15803d">● فعال</span>' : ( $st['over'] ? '<span style="color:#9aa3af">تمام شده</span>' : '<span style="color:#b45309">منتظر</span>' );
		echo '<br><small>' . esc_html( gl_pr_sched_summary( $f['sched'] ) ) . '</small>';
	},
	10,
	2
);
