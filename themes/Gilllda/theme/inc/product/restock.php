<?php
/**
 * «خبرم کن» — back-in-stock requests (replaces the Gravity Forms page).
 *
 * - Stock helpers used by the card, single product, sticky bar and attribute list:
 *   gl_stock_rows(), gl_stock_term_states(), gl_stock_label(), gl_restock_last_price().
 * - Requests are stored as the private CPT `gl_restock` (Products → «درخواست موجودی»),
 *   meta: glr_product, glr_variation, glr_variant, glr_name, glr_mobile, glr_email,
 *   glr_qty, glr_note, glr_status (waiting | ready | notified), glr_user.
 * - Front end: template-parts/product/restock-form.php (modal on the product page,
 *   inline on /make-available/), Alpine component `glRestock` in javascript/restock.js.
 *   AJAX: gl_restock_token (GET, fresh nonce + prefill — page-cache safe) and
 *   gl_restock_submit (POST, nonce + honeypot + rate limit).
 * - When a product / variation goes back to `instock`, waiting requests get an email
 *   (if given) and an SMS (if KAVENEGAR_RESTOCK_TEMPLATE / ACF option
 *   `kavenegar_restock_template` is set; the template must use %token10% for the product name).
 *   Requests without a contact channel move to «موجود شد — تماس بگیرید».
 */

defined( 'ABSPATH' ) || exit;

const GL_RESTOCK_CPT = 'gl_restock';

/* -------------------------------------------------------------------------
 * Stock helpers
 * ---------------------------------------------------------------------- */

/** Persian digits (also defined by the magazine/landing modules). */
if ( ! function_exists( 'gl_fa_num' ) ) {
	function gl_fa_num( $value ) {
		return strtr( (string) $value, array( '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹' ) );
	}
}

/** «کم» threshold for the low-stock hint. */
function gl_stock_low_threshold() {
	return (int) apply_filters( 'gl_stock_low_threshold', 3 );
}

/**
 * Stock state of one product/variation.
 *
 * @return array{state:string,qty:int|null}  state: in | low | out | backorder
 */
function gl_stock_state( $p ) {
	if ( ! $p ) {
		return array( 'state' => 'out', 'qty' => null );
	}
	$status = $p->get_stock_status();
	if ( 'outofstock' === $status || ! $p->is_purchasable() ) {
		return array( 'state' => 'out', 'qty' => null );
	}
	if ( 'onbackorder' === $status ) {
		return array( 'state' => 'backorder', 'qty' => null );
	}
	$qty = $p->managing_stock() ? (int) $p->get_stock_quantity() : null;
	if ( null !== $qty && $qty <= 0 ) {
		return array( 'state' => $p->backorders_allowed() ? 'backorder' : 'out', 'qty' => null );
	}
	$state = ( null !== $qty && $qty <= gl_stock_low_threshold() ) ? 'low' : 'in';
	return array( 'state' => $state, 'qty' => $qty );
}

/**
 * Human label + tone for a stock state.
 *
 * @return array{text:string,tone:string} tone: green | amber | red | gray
 */
function gl_stock_label( $state, $qty = null ) {
	switch ( $state ) {
		case 'out':
			return array( 'text' => 'ناموجود', 'tone' => 'red' );
		case 'backorder':
			return array( 'text' => 'پیش‌سفارش', 'tone' => 'gray' );
		case 'low':
			return array( 'text' => 'فقط ' . gl_fa_num( (int) $qty ) . ' عدد', 'tone' => 'amber' );
		default:
			return array(
				'text' => null !== $qty ? gl_fa_num( (int) $qty ) . ' عدد موجود' : 'موجود',
				'tone' => 'green',
			);
	}
}

/**
 * Every visible variation (in and out of stock) with its stock state.
 * Simple products return one row for the product itself.
 *
 * @return array<int,array{id:int,attrs:array,label:string,color:string,state:string,qty:int|null}>
 */
function gl_stock_rows( $product ) {
	static $cache = array();
	if ( ! $product ) {
		return array();
	}
	$pid = $product->get_id();
	if ( isset( $cache[ $pid ] ) ) {
		return $cache[ $pid ];
	}

	$rows = array();
	if ( $product->is_type( 'variable' ) ) {
		foreach ( $product->get_children() as $child_id ) {
			$v = wc_get_product( $child_id );
			if ( ! $v || ! $v->exists() || 'publish' !== $v->get_status() ) {
				continue;
			}
			$attrs  = $v->get_variation_attributes(); // attribute_pa_color => slug
			$labels = array();
			$color  = '';
			foreach ( $attrs as $key => $slug ) {
				if ( '' === $slug ) {
					continue;
				}
				$tax  = substr( $key, 10 ); // strip "attribute_".
				$term = taxonomy_exists( $tax ) ? get_term_by( 'slug', $slug, $tax ) : false;
				$labels[] = $term ? $term->name : $slug;
				if ( $term && ! $color && function_exists( 'get_field' ) ) {
					$color = (string) get_field( 'color', $tax . '_' . $term->term_id );
				}
			}
			$st     = gl_stock_state( $v );
			$rows[] = array(
				'id'    => (int) $child_id,
				'attrs' => $attrs,
				'label' => $labels ? implode( ' / ', $labels ) : $v->get_name(),
				'color' => $color,
				'state' => $st['state'],
				'qty'   => $st['qty'],
			);
		}
	} else {
		$st     = gl_stock_state( $product );
		$rows[] = array(
			'id'    => $pid,
			'attrs' => array(),
			'label' => $product->get_name(),
			'color' => '',
			'state' => $st['state'],
			'qty'   => $st['qty'],
		);
	}
	$cache[ $pid ] = $rows;
	return $rows;
}

/**
 * Aggregated stock state per term of one attribute (e.g. every colour).
 * A term is in stock when any variation using it (or "any") is; quantities are
 * summed when every matching variation manages stock.
 *
 * @return array<string,array{state:string,qty:int|null}> keyed by term slug
 */
function gl_stock_term_states( $product, $taxonomy, $terms ) {
	$key  = 'attribute_' . sanitize_title( $taxonomy );
	$rows = gl_stock_rows( $product );
	$out  = array();
	$rank = array( 'out' => 0, 'backorder' => 1, 'low' => 2, 'in' => 3 );

	foreach ( $terms as $term ) {
		$best    = 'out';
		$sum     = 0;
		$managed = true;
		$matched = false;
		foreach ( $rows as $row ) {
			$val = $row['attrs'][ $key ] ?? null;
			if ( null === $val || ( '' !== $val && $val !== $term->slug ) ) {
				continue;
			}
			$matched = true;
			if ( $rank[ $row['state'] ] > $rank[ $best ] ) {
				$best = $row['state'];
			}
			if ( in_array( $row['state'], array( 'in', 'low' ), true ) ) {
				if ( null === $row['qty'] ) {
					$managed = false;
				} else {
					$sum += $row['qty'];
				}
			}
		}
		if ( ! $matched ) {
			// Not a variation attribute: follows the product itself.
			$st                  = gl_stock_state( $product );
			$out[ $term->slug ] = $st;
			continue;
		}
		$qty = ( in_array( $best, array( 'in', 'low' ), true ) && $managed ) ? $sum : null;
		if ( null !== $qty ) {
			$best = $qty <= gl_stock_low_threshold() ? 'low' : 'in';
		}
		$out[ $term->slug ] = array( 'state' => $best, 'qty' => $qty );
	}
	return $out;
}

/** Out-of-stock variations (or the simple product) a visitor can ask for. */
function gl_restock_targets( $product ) {
	return array_values(
		array_filter(
			gl_stock_rows( $product ),
			function ( $row ) {
				return 'out' === $row['state'];
			}
		)
	);
}

/** Last selling price to show while the product is out of stock. */
function gl_restock_last_price( $product ) {
	if ( $product->is_type( 'variable' ) ) {
		return (float) $product->get_variation_price( 'min', true );
	}
	return (float) wc_get_price_to_display( $product );
}

/** Waiting requests for a product (cached for 10 minutes). */
function gl_restock_waiting_count( $product_id ) {
	$key = 'gl_restock_count_' . (int) $product_id;
	$n   = get_transient( $key );
	if ( false === $n ) {
		$q = new WP_Query(
			array(
				'post_type'      => GL_RESTOCK_CPT,
				'post_status'    => 'private',
				'fields'         => 'ids',
				'posts_per_page' => 1,
				'no_found_rows'  => false,
				'meta_query'     => array(
					array( 'key' => 'glr_product', 'value' => (int) $product_id ),
					array( 'key' => 'glr_status', 'value' => 'waiting' ),
				),
			)
		);
		$n = (int) $q->found_posts;
		set_transient( $key, $n, 10 * MINUTE_IN_SECONDS );
	}
	return (int) $n;
}

/** Normalise an Iranian mobile number to 09xxxxxxxxx, or '' if invalid. */
function gl_restock_mobile( $raw ) {
	$raw = strtr( (string) $raw, array( '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9', '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9' ) );
	$raw = preg_replace( '/\D+/', '', $raw );
	if ( preg_match( '/^(?:0098|98|0)?(9\d{9})$/', $raw, $m ) ) {
		return '0' . $m[1];
	}
	return '';
}

/** Public URL of the standalone request page for a product. */
function gl_restock_page_url( $product_id = 0 ) {
	$page = get_page_by_path( 'make-available' );
	$base = $page ? get_permalink( $page ) : home_url( '/make-available/' );
	return $product_id ? add_query_arg( 'product', (int) $product_id, $base ) : $base;
}

/* -------------------------------------------------------------------------
 * Storage: private CPT + admin list
 * ---------------------------------------------------------------------- */

add_action(
	'init',
	function () {
		register_post_type(
			GL_RESTOCK_CPT,
			array(
				'labels'          => array(
					'name'          => 'درخواست‌های موجودی',
					'singular_name' => 'درخواست موجودی',
					'menu_name'     => 'درخواست موجودی',
					'all_items'     => 'درخواست موجودی',
					'edit_item'     => 'درخواست موجودی',
					'search_items'  => 'جستجوی درخواست',
					'not_found'     => 'درخواستی ثبت نشده است.',
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => 'edit.php?post_type=product',
				'show_in_rest'    => false,
				'supports'        => array( 'title' ),
				'map_meta_cap'    => true,
				'capability_type' => 'product',
				'capabilities'    => array( 'create_posts' => 'do_not_allow' ),
			)
		);
	}
);

function gl_restock_status_labels() {
	return array(
		'waiting'  => array( 'منتظر', 'bg:#fef3c7;color:#92400e' ),
		'ready'    => array( 'موجود شد — تماس بگیرید', 'bg:#dbeafe;color:#1e40af' ),
		'notified' => array( 'اطلاع داده شد', 'bg:#dcfce7;color:#166534' ),
	);
}

add_filter(
	'manage_' . GL_RESTOCK_CPT . '_posts_columns',
	function () {
		return array(
			'cb'          => '<input type="checkbox" />',
			'glr_product' => 'محصول',
			'glr_contact' => 'مشتری',
			'glr_qty'     => 'تعداد',
			'glr_status'  => 'وضعیت',
			'date'        => 'تاریخ',
		);
	}
);

add_action(
	'manage_' . GL_RESTOCK_CPT . '_posts_custom_column',
	function ( $col, $post_id ) {
		$pid = (int) get_post_meta( $post_id, 'glr_product', true );
		switch ( $col ) {
			case 'glr_product':
				$p = wc_get_product( $pid );
				if ( ! $p ) {
					echo '—';
					break;
				}
				echo '<div style="display:flex;gap:8px;align-items:center">';
				echo wp_get_attachment_image( $p->get_image_id(), array( 40, 40 ), false, array( 'style' => 'border-radius:8px;width:40px;height:40px;object-fit:cover' ) );
				echo '<div><a href="' . esc_url( get_edit_post_link( $pid ) ) . '"><strong>' . esc_html( $p->get_name() ) . '</strong></a>';
				$variant = get_post_meta( $post_id, 'glr_variant', true );
				echo '<br><span style="color:#646970">' . esc_html( $variant ? $variant : 'هر رنگی' ) . '</span>';
				echo ' · <a href="' . esc_url( add_query_arg( array( 'post_type' => GL_RESTOCK_CPT, 'glr_product' => $pid ), admin_url( 'edit.php' ) ) ) . '">همه درخواست‌های این محصول</a>';
				echo '</div></div>';
				break;
			case 'glr_contact':
				$mobile = get_post_meta( $post_id, 'glr_mobile', true );
				$email  = get_post_meta( $post_id, 'glr_email', true );
				$name   = get_post_meta( $post_id, 'glr_name', true );
				$note   = get_post_meta( $post_id, 'glr_note', true );
				echo '<strong>' . esc_html( $name ? $name : 'بدون نام' ) . '</strong><br>';
				echo '<a dir="ltr" href="tel:' . esc_attr( $mobile ) . '">' . esc_html( $mobile ) . '</a>';
				if ( $email ) {
					echo '<br><a href="mailto:' . esc_attr( $email ) . '">' . esc_html( $email ) . '</a>';
				}
				if ( $note ) {
					echo '<br><em style="color:#646970">' . esc_html( $note ) . '</em>';
				}
				break;
			case 'glr_qty':
				echo esc_html( gl_fa_num( max( 1, (int) get_post_meta( $post_id, 'glr_qty', true ) ) ) );
				break;
			case 'glr_status':
				$labels = gl_restock_status_labels();
				$status = get_post_meta( $post_id, 'glr_status', true );
				$status = isset( $labels[ $status ] ) ? $status : 'waiting';
				list( $text, $style ) = $labels[ $status ];
				$style = str_replace( 'bg:', 'background:', $style );
				echo '<span style="' . esc_attr( $style ) . ';padding:3px 10px;border-radius:99px;font-size:12px;white-space:nowrap">' . esc_html( $text ) . '</span>';
				$sent = get_post_meta( $post_id, 'glr_notified_via', true );
				if ( $sent ) {
					echo '<br><small style="color:#646970">' . esc_html( $sent ) . '</small>';
				}
				break;
		}
	},
	10,
	2
);

/** Filter by status / product. */
add_filter(
	'views_edit-' . GL_RESTOCK_CPT,
	function ( $views ) {
		$base    = admin_url( 'edit.php?post_type=' . GL_RESTOCK_CPT );
		$current = isset( $_GET['glr_status'] ) ? sanitize_key( wp_unslash( $_GET['glr_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$out     = array();
		$out['all'] = '<a href="' . esc_url( $base ) . '"' . ( '' === $current ? ' class="current"' : '' ) . '>همه</a>';
		foreach ( gl_restock_status_labels() as $key => $label ) {
			$out[ $key ] = '<a href="' . esc_url( add_query_arg( 'glr_status', $key, $base ) ) . '"' . ( $current === $key ? ' class="current"' : '' ) . '>' . esc_html( $label[0] ) . '</a>';
		}
		return $out;
	}
);

add_action(
	'pre_get_posts',
	function ( $q ) {
		if ( ! is_admin() || ! $q->is_main_query() || GL_RESTOCK_CPT !== $q->get( 'post_type' ) ) {
			return;
		}
		$q->set( 'post_status', 'private' );
		$meta = array();
		// phpcs:disable WordPress.Security.NonceVerification
		if ( ! empty( $_GET['glr_status'] ) ) {
			$meta[] = array( 'key' => 'glr_status', 'value' => sanitize_key( wp_unslash( $_GET['glr_status'] ) ) );
		}
		if ( ! empty( $_GET['glr_product'] ) ) {
			$meta[] = array( 'key' => 'glr_product', 'value' => absint( $_GET['glr_product'] ) );
		}
		// phpcs:enable
		if ( $meta ) {
			$q->set( 'meta_query', $meta );
		}
	}
);

/** Row actions: mark notified / back to waiting. */
add_filter(
	'post_row_actions',
	function ( $actions, $post ) {
		if ( GL_RESTOCK_CPT !== $post->post_type ) {
			return $actions;
		}
		unset( $actions['inline hide-if-no-js'], $actions['edit'] );
		$status = get_post_meta( $post->ID, 'glr_status', true );
		$to     = 'notified' === $status ? 'waiting' : 'notified';
		$url    = wp_nonce_url( admin_url( 'admin-post.php?action=gl_restock_mark&id=' . $post->ID . '&to=' . $to ), 'gl_restock_mark_' . $post->ID );
		$actions['glr_mark'] = '<a href="' . esc_url( $url ) . '">' . ( 'notified' === $to ? 'علامت: اطلاع داده شد' : 'برگرداندن به منتظر' ) . '</a>';
		return $actions;
	},
	10,
	2
);

add_action(
	'admin_post_gl_restock_mark',
	function () {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'gl_restock_mark_' . $id );
		if ( ! $id || ! current_user_can( 'edit_post', $id ) || GL_RESTOCK_CPT !== get_post_type( $id ) ) {
			wp_die( 'دسترسی ندارید.' );
		}
		$to = isset( $_GET['to'] ) && 'waiting' === $_GET['to'] ? 'waiting' : 'notified';
		update_post_meta( $id, 'glr_status', $to );
		if ( 'notified' === $to ) {
			update_post_meta( $id, 'glr_notified_via', 'دستی — ' . wp_date( 'Y/m/d H:i' ) );
		}
		delete_transient( 'gl_restock_count_' . (int) get_post_meta( $id, 'glr_product', true ) );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'edit.php?post_type=' . GL_RESTOCK_CPT ) );
		exit;
	}
);

/** The edit screen has nothing useful: send it back to the list. */
add_action(
	'load-post.php',
	function () {
		$id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		if ( $id && GL_RESTOCK_CPT === get_post_type( $id ) ) {
			wp_safe_redirect( admin_url( 'edit.php?post_type=' . GL_RESTOCK_CPT ) );
			exit;
		}
	}
);

/** Waiting-count bubble on the menu item. */
add_action(
	'admin_menu',
	function () {
		global $submenu;
		$parent = 'edit.php?post_type=product';
		if ( empty( $submenu[ $parent ] ) ) {
			return;
		}
		$n = get_transient( 'gl_restock_admin_count' );
		if ( false === $n ) {
			$q = new WP_Query(
				array(
					'post_type'      => GL_RESTOCK_CPT,
					'post_status'    => 'private',
					'fields'         => 'ids',
					'posts_per_page' => 1,
					'meta_query'     => array( array( 'key' => 'glr_status', 'value' => array( 'waiting', 'ready' ), 'compare' => 'IN' ) ),
				)
			);
			$n = (int) $q->found_posts;
			set_transient( 'gl_restock_admin_count', $n, 10 * MINUTE_IN_SECONDS );
		}
		$n = (int) $n;
		if ( ! $n ) {
			return;
		}
		foreach ( $submenu[ $parent ] as &$item ) {
			if ( 'edit.php?post_type=' . GL_RESTOCK_CPT === $item[2] ) {
				$item[0] .= ' <span class="awaiting-mod"><span class="pending-count">' . esc_html( number_format_i18n( $n ) ) . '</span></span>';
			}
		}
	},
	99
);

/** Product edit screen: how many people are waiting. */
add_action(
	'admin_notices',
	function () {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'product' !== $screen->id || empty( $_GET['post'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$pid = absint( $_GET['post'] ); // phpcs:ignore WordPress.Security.NonceVerification
		$n   = gl_restock_waiting_count( $pid );
		if ( ! $n ) {
			return;
		}
		$url = add_query_arg( array( 'post_type' => GL_RESTOCK_CPT, 'glr_product' => $pid ), admin_url( 'edit.php' ) );
		echo '<div class="notice notice-info"><p>' . esc_html( gl_fa_num( $n ) . ' نفر منتظر موجود شدن این محصول هستند.' ) . ' <a href="' . esc_url( $url ) . '">مشاهده درخواست‌ها</a> — با موجود کردن محصول، به کسانی که ایمیل/پیامک دارند خودکار خبر داده می‌شود.</p></div>';
	}
);

function gl_restock_flush_counts( $product_id ) {
	delete_transient( 'gl_restock_count_' . (int) $product_id );
	delete_transient( 'gl_restock_admin_count' );
}

/* -------------------------------------------------------------------------
 * AJAX
 * ---------------------------------------------------------------------- */

/** Fresh nonce + prefill (pages are full-page cached, so nothing user-specific is rendered). */
function gl_restock_token() {
	nocache_headers();
	$data = array( 'nonce' => wp_create_nonce( 'gl_restock' ) );
	if ( is_user_logged_in() ) {
		$u              = wp_get_current_user();
		$data['name']   = trim( $u->first_name . ' ' . $u->last_name ) ? trim( $u->first_name . ' ' . $u->last_name ) : $u->display_name;
		$data['email']  = $u->user_email;
		$data['mobile'] = gl_restock_mobile( get_user_meta( $u->ID, 'billing_phone', true ) );
		if ( ! $data['mobile'] ) {
			$data['mobile'] = gl_restock_mobile( $u->user_login );
		}
	}
	wp_send_json_success( $data );
}
add_action( 'wp_ajax_gl_restock_token', 'gl_restock_token' );
add_action( 'wp_ajax_nopriv_gl_restock_token', 'gl_restock_token' );

function gl_restock_submit() {
	$fail = function ( $msg, $field = '' ) {
		wp_send_json_error( array( 'message' => $msg, 'field' => $field ), 400 );
	};

	if ( ! check_ajax_referer( 'gl_restock', 'nonce', false ) ) {
		$fail( 'نشست شما منقضی شده؛ لطفاً دوباره تلاش کنید.', 'nonce' );
	}
	// phpcs:disable WordPress.Security.NonceVerification -- verified above.
	if ( ! empty( $_POST['website'] ) ) { // honeypot
		wp_send_json_success( array( 'message' => 'ثبت شد.' ) );
	}

	$ip_key = 'gl_restock_rl_' . md5( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) );
	$hits   = (int) get_transient( $ip_key );
	if ( $hits >= 6 ) {
		$fail( 'تعداد درخواست‌ها زیاد است؛ چند دقیقه دیگر تلاش کنید.' );
	}

	$product_id   = isset( $_POST['product'] ) ? absint( $_POST['product'] ) : 0;
	$variation_id = isset( $_POST['variation'] ) ? absint( $_POST['variation'] ) : 0;
	$product      = $product_id ? wc_get_product( $product_id ) : null;
	if ( ! $product || 'publish' !== $product->get_status() || $product->is_type( 'variation' ) ) {
		$fail( 'محصول پیدا نشد.' );
	}

	$targets    = gl_restock_targets( $product );
	$target_ids = wp_list_pluck( $targets, 'id' );
	$variant    = '';
	if ( $product->is_type( 'variable' ) ) {
		if ( $variation_id ) {
			if ( ! in_array( $variation_id, $target_ids, true ) ) {
				$fail( 'این رنگ در حال حاضر موجود است؛ می‌توانید همین حالا سفارش دهید.', 'variation' );
			}
			foreach ( $targets as $t ) {
				if ( $t['id'] === $variation_id ) {
					$variant = $t['label'];
				}
			}
		} elseif ( $product->is_in_stock() && count( $targets ) !== 1 ) {
			$fail( 'لطفاً رنگ مورد نظر را انتخاب کنید.', 'variation' );
		} elseif ( 1 === count( $targets ) ) {
			$variation_id = $targets[0]['id'];
			$variant      = $targets[0]['label'];
		}
	} else {
		$variation_id = 0;
		if ( ! $targets ) {
			$fail( 'این محصول هم‌اکنون موجود است؛ می‌توانید سفارش دهید.' );
		}
	}

	$name   = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
	$mobile = gl_restock_mobile( isset( $_POST['mobile'] ) ? wp_unslash( $_POST['mobile'] ) : '' );
	$email  = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
	$qty    = isset( $_POST['qty'] ) ? max( 1, min( 20, absint( $_POST['qty'] ) ) ) : 1;
	$note   = isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '';
	// phpcs:enable

	if ( ! $mobile ) {
		$fail( 'شماره موبایل معتبر نیست (مثل ۰۹۱۲۳۴۵۶۷۸۹).', 'mobile' );
	}
	if ( isset( $_POST['email'] ) && '' !== trim( (string) $_POST['email'] ) && ! is_email( $email ) ) { // phpcs:ignore
		$fail( 'ایمیل معتبر نیست.', 'email' );
	}
	$name = mb_substr( $name, 0, 80 );
	$note = mb_substr( $note, 0, 500 );

	set_transient( $ip_key, $hits + 1, 10 * MINUTE_IN_SECONDS );

	// Same mobile + same product/colour still waiting → update instead of duplicating.
	$existing = get_posts(
		array(
			'post_type'      => GL_RESTOCK_CPT,
			'post_status'    => 'private',
			'fields'         => 'ids',
			'posts_per_page' => 1,
			'meta_query'     => array(
				array( 'key' => 'glr_product', 'value' => $product_id ),
				array( 'key' => 'glr_variation', 'value' => $variation_id ),
				array( 'key' => 'glr_mobile', 'value' => $mobile ),
				array( 'key' => 'glr_status', 'value' => 'waiting' ),
			),
		)
	);

	$title = $product->get_name() . ( $variant ? ' — ' . $variant : '' ) . ' / ' . $mobile;
	if ( $existing ) {
		$req_id = (int) $existing[0];
		$again  = true;
	} else {
		$req_id = wp_insert_post(
			array(
				'post_type'   => GL_RESTOCK_CPT,
				'post_status' => 'private',
				'post_title'  => $title,
				'post_author' => get_current_user_id(),
			),
			true
		);
		if ( is_wp_error( $req_id ) ) {
			$fail( 'ثبت درخواست ممکن نشد؛ دوباره تلاش کنید.' );
		}
		$again = false;
	}

	$meta = array(
		'glr_product'   => $product_id,
		'glr_variation' => $variation_id,
		'glr_variant'   => $variant,
		'glr_name'      => $name,
		'glr_mobile'    => $mobile,
		'glr_email'     => $email,
		'glr_qty'       => $qty,
		'glr_note'      => $note,
		'glr_status'    => 'waiting',
		'glr_user'      => get_current_user_id(),
	);
	foreach ( $meta as $k => $v ) {
		update_post_meta( $req_id, $k, $v );
	}
	gl_restock_flush_counts( $product_id );

	if ( ! $again ) {
		$admin_msg  = "درخواست موجودی جدید\n\n";
		$admin_msg .= 'محصول: ' . $product->get_name() . ( $variant ? ' — ' . $variant : '' ) . "\n";
		$admin_msg .= 'تعداد: ' . $qty . "\n";
		$admin_msg .= 'نام: ' . ( $name ? $name : '-' ) . "\nموبایل: " . $mobile . "\n";
		$admin_msg .= $email ? 'ایمیل: ' . $email . "\n" : '';
		$admin_msg .= $note ? 'توضیحات: ' . $note . "\n" : '';
		$admin_msg .= "\nهمه درخواست‌ها: " . admin_url( 'edit.php?post_type=' . GL_RESTOCK_CPT );
		wp_mail( get_option( 'admin_email' ), 'درخواست موجودی: ' . $product->get_name(), $admin_msg );
		do_action( 'gl_restock_requested', $req_id, $product, $variation_id );
	}

	$waiting = max( 0, gl_restock_waiting_count( $product_id ) - 1 );
	wp_send_json_success(
		array(
			'again'   => $again,
			'mobile'  => $mobile,
			'others'  => $waiting,
			'message' => $again ? 'درخواست قبلی شما به‌روز شد.' : 'درخواست شما ثبت شد.',
		)
	);
}
add_action( 'wp_ajax_gl_restock_submit', 'gl_restock_submit' );
add_action( 'wp_ajax_nopriv_gl_restock_submit', 'gl_restock_submit' );

/* -------------------------------------------------------------------------
 * Back in stock → notify
 * ---------------------------------------------------------------------- */

function gl_restock_queue( $id, $status ) {
	if ( 'instock' !== $status && 'onbackorder' !== $status ) {
		return;
	}
	if ( ! wp_next_scheduled( 'gl_restock_notify', array( (int) $id ) ) ) {
		wp_schedule_single_event( time() + 30, 'gl_restock_notify', array( (int) $id ) );
	}
}
add_action(
	'woocommerce_product_set_stock_status',
	function ( $id, $status, $product = null ) {
		$product = $product ? $product : wc_get_product( $id );
		if ( $product && ! $product->is_type( 'variable' ) ) {
			gl_restock_queue( $id, $status );
		}
	},
	10,
	3
);
add_action(
	'woocommerce_variation_set_stock_status',
	function ( $id, $status ) {
		gl_restock_queue( $id, $status );
	},
	10,
	2
);

/** Send the «موجود شد» messages for one simple product or one variation. */
function gl_restock_notify( $id ) {
	$item = wc_get_product( $id );
	if ( ! $item || ! $item->is_in_stock() ) {
		return;
	}
	$is_var     = $item->is_type( 'variation' );
	$product_id = $is_var ? $item->get_parent_id() : $item->get_id();
	$product    = $is_var ? wc_get_product( $product_id ) : $item;
	if ( ! $product ) {
		return;
	}

	// Requests for this exact variation, plus "any colour" requests of the parent.
	$meta = array(
		array( 'key' => 'glr_product', 'value' => $product_id ),
		array( 'key' => 'glr_status', 'value' => 'waiting' ),
	);
	if ( $is_var ) {
		$meta[] = array( 'key' => 'glr_variation', 'value' => array( (int) $id, 0 ), 'compare' => 'IN' );
	}
	$ids = get_posts(
		array(
			'post_type'      => GL_RESTOCK_CPT,
			'post_status'    => 'private',
			'fields'         => 'ids',
			'posts_per_page' => 200,
			'meta_query'     => $meta,
		)
	);
	if ( ! $ids ) {
		return;
	}

	$url  = $product->get_permalink();
	if ( $is_var ) {
		$url = add_query_arg( $item->get_variation_attributes(), $url );
	}
	$name = $product->get_name();

	foreach ( $ids as $req_id ) {
		$via     = array();
		$email   = get_post_meta( $req_id, 'glr_email', true );
		$mobile  = get_post_meta( $req_id, 'glr_mobile', true );
		$variant = get_post_meta( $req_id, 'glr_variant', true );
		$person  = get_post_meta( $req_id, 'glr_name', true );

		if ( $email && is_email( $email ) ) {
			$body  = ( $person ? $person . ' عزیز، سلام' : 'سلام' ) . "\n\n";
			$body .= '«' . $name . '»' . ( $variant ? ' (' . $variant . ')' : '' ) . " که منتظرش بودید دوباره در گیلدا موجود شد.\n";
			$body .= "موجودی محدود است؛ برای خرید از این لینک وارد شوید:\n" . $url . "\n\nگیلدا";
			if ( wp_mail( $email, '«' . $name . '» دوباره موجود شد — گیلدا', $body ) ) {
				$via[] = 'ایمیل';
			}
		}
		if ( $mobile && gl_restock_sms( $mobile, $name ) ) {
			$via[] = 'پیامک';
		}

		if ( $via ) {
			update_post_meta( $req_id, 'glr_status', 'notified' );
			update_post_meta( $req_id, 'glr_notified_via', implode( ' + ', $via ) . ' — ' . wp_date( 'Y/m/d H:i' ) );
		} else {
			update_post_meta( $req_id, 'glr_status', 'ready' );
		}
	}
	gl_restock_flush_counts( $product_id );
}
add_action( 'gl_restock_notify', 'gl_restock_notify' );

/** Kavenegar lookup SMS (only when a restock template is configured). */
function gl_restock_sms( $mobile, $product_name ) {
	$opt      = function ( $key ) {
		return function_exists( 'get_field' ) ? (string) get_field( $key, 'option' ) : '';
	};
	$api_key  = defined( 'KAVENEGAR_API_KEY' ) ? KAVENEGAR_API_KEY : $opt( 'kavenegar_api_key' );
	$template = defined( 'KAVENEGAR_RESTOCK_TEMPLATE' ) ? KAVENEGAR_RESTOCK_TEMPLATE : $opt( 'kavenegar_restock_template' );
	if ( ! $api_key || ! $template || 'YOUR_KAVENEGAR_API_KEY' === $api_key ) {
		return false;
	}
	$res = wp_remote_post(
		'https://api.kavenegar.com/v1/' . rawurlencode( $api_key ) . '/verify/lookup.json',
		array(
			'timeout' => 15,
			'body'    => array(
				'receptor' => $mobile,
				'template' => $template,
				'token'    => 'gilllda',
				'token10'  => mb_substr( $product_name, 0, 40 ),
			),
		)
	);
	$data = is_wp_error( $res ) ? null : json_decode( wp_remote_retrieve_body( $res ), true );
	return isset( $data['return']['status'] ) && 200 === (int) $data['return']['status'];
}

/* -------------------------------------------------------------------------
 * Standalone page /make-available/ (old links: /make-available/?{id})
 * ---------------------------------------------------------------------- */

/** Product id from ?product=ID or the legacy bare ?ID query. */
function gl_restock_request_product_id() {
	// phpcs:disable WordPress.Security.NonceVerification
	if ( ! empty( $_GET['product'] ) ) {
		return absint( $_GET['product'] );
	}
	$qs = isset( $_SERVER['QUERY_STRING'] ) ? (string) wp_unslash( $_SERVER['QUERY_STRING'] ) : '';
	// phpcs:enable
	return preg_match( '/^(\d+)(?:&|$)/', $qs, $m ) ? absint( $m[1] ) : 0;
}

add_filter(
	'template_include',
	function ( $template ) {
		if ( is_page( 'make-available' ) ) {
			$custom = locate_template( 'page-restock.php' );
			if ( $custom ) {
				return $custom;
			}
		}
		return $template;
	},
	20
);

/** [gl_restock] — list of sold-out products with a «خبرم کن» link each. */
add_shortcode(
	'gl_restock',
	function () {
		ob_start();
		get_template_part( 'template-parts/product/restock', 'picker' );
		return ob_get_clean();
	}
);
