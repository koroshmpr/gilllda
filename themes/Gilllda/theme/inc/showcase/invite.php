<?php
/**
 * Customer showcase — invites after delivery.
 *
 * Order reaches the trigger status (default «تکمیل‌شده» = delivered) → `gl_sc_invite` is scheduled «days» later,
 * inside the daytime window (hour_start–hour_end, Tehran). The invite carries /r/{key}/:
 *   via auto  → SMS when the order has a valid mobile, else e-mail
 *   via both  → SMS and e-mail
 *   via sms / email → only that channel
 * SMS: Kavenegar «lookup» template (token = link key, token2 = first name, token10 = product) or a plain text
 * from a dedicated line (sms/send). State in order meta _gl_sc_invite; an order note records every send.
 *
 * @package bluebox
 */

defined( 'ABSPATH' ) || exit;

/* -------------------------------------------------------------------------
 * Keys: base36(order id) + 8 hex of an HMAC — nothing stored, nothing guessable
 * ---------------------------------------------------------------------- */

function gl_sc_key( $order_id ) {
	$order_id = (int) $order_id;
	return base_convert( (string) $order_id, 10, 36 ) . substr( hash_hmac( 'sha256', 'gl_sc|' . $order_id, wp_salt( 'auth' ) ), 0, 8 );
}

/** Order id of a key, or 0. */
function gl_sc_key_order( $key ) {
	if ( ! preg_match( '/^([0-9a-z]{1,12})([0-9a-f]{8})$/', (string) $key, $m ) ) {
		return 0;
	}
	$id = (int) base_convert( $m[1], 36, 10 );
	return $id && hash_equals( gl_sc_key( $id ), (string) $key ) ? $id : 0;
}

function gl_sc_link( $order_id ) {
	return home_url( '/r/' . gl_sc_key( $order_id ) . '/' );
}

/* -------------------------------------------------------------------------
 * Manual links: buyers outside the checkout (card-to-card, in person…)
 * Records in option gl_sc_manual: id => name, mobile, email, products[], t, done[], sent.
 * Key: «m» + base36(id) + 8 hex of an HMAC.
 * ---------------------------------------------------------------------- */

function gl_sc_manual_all() {
	$m = get_option( 'gl_sc_manual', array() );
	return is_array( $m ) ? $m : array();
}

function gl_sc_manual_get( $id ) {
	$all = gl_sc_manual_all();
	return isset( $all[ (int) $id ] ) ? $all[ (int) $id ] : null;
}

function gl_sc_manual_put( $rec ) {
	$all                    = gl_sc_manual_all();
	$all[ (int) $rec['id'] ] = $rec;
	if ( count( $all ) > 300 ) {
		$all = array_slice( $all, -300, null, true );
	}
	update_option( 'gl_sc_manual', $all, false );
}

function gl_sc_manual_key( $id ) {
	$id = (int) $id;
	return 'm' . base_convert( (string) $id, 10, 36 ) . substr( hash_hmac( 'sha256', 'gl_sc_m|' . $id, wp_salt( 'auth' ) ), 0, 8 );
}

/** Manual record id of a key, or 0. */
function gl_sc_key_manual( $key ) {
	if ( ! preg_match( '/^m([0-9a-z]{1,8})([0-9a-f]{8})$/', (string) $key, $m ) ) {
		return 0;
	}
	$id = (int) base_convert( $m[1], 36, 10 );
	return $id && hash_equals( gl_sc_manual_key( $id ), (string) $key ) ? $id : 0;
}

function gl_sc_manual_link( $id ) {
	return home_url( '/r/' . gl_sc_manual_key( $id ) . '/' );
}

/**
 * Create a manual link.
 *
 * @return array The record.
 */
function gl_sc_manual_create( $name, $mobile, $email, $products ) {
	$id  = (int) get_option( 'gl_sc_manual_next', 1 );
	$rec = array(
		'id'       => $id,
		'name'     => mb_substr( sanitize_text_field( $name ), 0, 60 ),
		'mobile'   => gl_sc_mobile( $mobile ),
		'email'    => is_email( $email ) ? sanitize_email( $email ) : '',
		'products' => array_values( array_filter( array_map( 'absint', (array) $products ) ) ),
		't'        => time(),
		'done'     => array(),
		'sent'     => '',
	);
	update_option( 'gl_sc_manual_next', $id + 1, false );
	gl_sc_manual_put( $rec );
	return $rec;
}

/** Send a manual link by SMS / e-mail (same rules as orders). */
function gl_sc_manual_send( $id ) {
	$rec = gl_sc_manual_get( $id );
	if ( ! $rec ) {
		return array( false, 'لینک پیدا نشد.' );
	}
	$first = $rec['name'] ? preg_split( '/\s+/u', trim( $rec['name'] ) )[0] : 'مشتری';
	$vars  = array(
		'{name}'    => $first,
		'{product}' => $rec['products'] ? get_the_title( $rec['products'][0] ) : 'کیف گیلدا',
		'{link}'    => gl_sc_manual_link( $id ),
		'{order}'   => '',
		'{key}'     => gl_sc_manual_key( $id ),
	);
	$s   = gl_sc_settings();
	$res = array();
	if ( $rec['mobile'] && 'email' !== $s['via'] ) {
		$res['sms'] = gl_sc_sms( $rec['mobile'], $vars );
	}
	$need_mail = 'email' === $s['via'] || 'both' === $s['via'] || ( 'auto' === $s['via'] && empty( $res['sms'][0] ) );
	if ( $rec['email'] && $need_mail ) {
		$res['email'] = gl_sc_invite_mail( $rec['email'], $vars );
	}
	if ( ! $res ) {
		return array( false, 'موبایل یا ایمیلی وارد نشده؛ لینک را کپی کنید و خودتان بفرستید.' );
	}
	$ok          = (bool) array_filter( wp_list_pluck( $res, 0 ) );
	$msg         = implode( '؛ ', wp_list_pluck( $res, 1 ) );
	$rec['sent'] = ( $ok ? 'ارسال شد' : 'ناموفق' ) . ' — ' . $msg . ' — ' . wp_date( 'j F H:i' );
	gl_sc_manual_put( $rec );
	if ( $ok ) {
		update_option( 'gl_sc_invites_sent', (int) get_option( 'gl_sc_invites_sent', 0 ) + 1, false );
	}
	return array( $ok, $msg );
}

/**
 * Contact of a showcase item's buyer (order or manual link).
 *
 * @return array{email:string,first:string,customer:int}
 */
function gl_sc_contact( $post_id ) {
	$order = function_exists( 'wc_get_order' ) ? wc_get_order( (int) get_post_meta( $post_id, 'gls_order', true ) ) : null;
	if ( $order && ! is_a( $order, 'WC_Order_Refund' ) ) {
		return array( 'email' => (string) $order->get_billing_email(), 'first' => (string) $order->get_billing_first_name(), 'customer' => (int) $order->get_customer_id() );
	}
	$rec = gl_sc_manual_get( (int) get_post_meta( $post_id, 'gls_manual', true ) );
	if ( $rec ) {
		return array( 'email' => $rec['email'], 'first' => $rec['name'] ? preg_split( '/\s+/u', trim( $rec['name'] ) )[0] : '', 'customer' => 0 );
	}
	return array( 'email' => '', 'first' => '', 'customer' => 0 );
}

/* -------------------------------------------------------------------------
 * Order helpers
 * ---------------------------------------------------------------------- */

/** Published parent products of an order: [id => name]. */
function gl_sc_order_products( $order ) {
	$out = array();
	foreach ( $order->get_items() as $item ) {
		if ( ! is_callable( array( $item, 'get_product_id' ) ) ) {
			continue;
		}
		$pid = (int) $item->get_product_id();
		if ( $pid && 'publish' === get_post_status( $pid ) ) {
			$out[ $pid ] = get_the_title( $pid );
		}
	}
	return $out;
}

/** Product ids already shared for this order. */
function gl_sc_order_done( $order ) {
	$d = $order->get_meta( '_gl_sc_done' );
	return is_array( $d ) ? array_map( 'intval', $d ) : array();
}

/** Invite state: [st => none|scheduled|sent|failed|skipped, at, t, via, msg]. */
function gl_sc_invite_state( $order ) {
	$s = $order->get_meta( '_gl_sc_invite' );
	return array_merge( array( 'st' => 'none', 'at' => 0, 't' => 0, 'via' => '', 'msg' => '' ), is_array( $s ) ? $s : array() );
}

function gl_sc_invite_labels() {
	return array(
		'none'      => 'ارسال نشده',
		'scheduled' => 'زمان‌بندی شده',
		'sent'      => 'ارسال شد',
		'failed'    => 'ناموفق',
		'skipped'   => 'رد شد',
	);
}

/** Statuses after which no invite goes out. */
function gl_sc_dead_statuses() {
	return array( 'cancelled', 'refunded', 'failed', 'pending', 'checkout-draft', 'trash' );
}

/** Local time inside the invite window. */
function gl_sc_invite_slot( $ts ) {
	$s     = gl_sc_settings();
	$local = ( new DateTimeImmutable( '@' . (int) $ts ) )->setTimezone( wp_timezone() );
	$h     = (int) $local->format( 'G' );
	if ( $h >= (int) $s['hour_start'] && $h < (int) $s['hour_end'] ) {
		return (int) $ts;
	}
	$start = $local->setTime( (int) $s['hour_start'], 0 );
	if ( $h >= (int) $s['hour_end'] ) {
		$start = $start->modify( '+1 day' );
	}
	return $start->getTimestamp() + wp_rand( 1, 40 ) * 60;
}

/** Schedule an invite (no-op when one is already scheduled / sent). */
function gl_sc_schedule_invite( $order, $at = null ) {
	$state = gl_sc_invite_state( $order );
	if ( in_array( $state['st'], array( 'scheduled', 'sent' ), true ) ) {
		return false;
	}
	$s  = gl_sc_settings();
	$at = gl_sc_invite_slot( null === $at ? time() + (int) $s['days'] * DAY_IN_SECONDS : $at );
	wp_clear_scheduled_hook( 'gl_sc_invite', array( (int) $order->get_id() ) );
	wp_schedule_single_event( $at, 'gl_sc_invite', array( (int) $order->get_id() ) );
	$order->update_meta_data( '_gl_sc_invite', array( 'st' => 'scheduled', 'at' => $at ) );
	$order->save_meta_data();
	return $at;
}

add_action(
	'woocommerce_order_status_changed',
	static function ( $order_id, $from, $to, $order ) {
		$s = gl_sc_settings();
		if ( ! $s['invite_on'] || $to !== $s['trigger'] || ! $order ) {
			return;
		}
		if ( ! gl_sc_order_products( $order ) ) {
			return;
		}
		gl_sc_schedule_invite( $order );
	},
	20,
	4
);

/* -------------------------------------------------------------------------
 * Sending
 * ---------------------------------------------------------------------- */

/** Placeholder values for an order. */
function gl_sc_vars( $order ) {
	$products = gl_sc_order_products( $order );
	$name     = trim( (string) $order->get_billing_first_name() );
	return array(
		'{name}'    => '' !== $name ? $name : 'مشتری',
		'{product}' => $products ? reset( $products ) : 'کیف گیلدا',
		'{link}'    => gl_sc_link( $order->get_id() ),
		'{order}'   => $order->get_order_number(),
		'{key}'     => gl_sc_key( $order->get_id() ),
	);
}

/**
 * SMS through Kavenegar.
 *
 * @return array( ok, msg )
 */
function gl_sc_sms( $mobile, $vars ) {
	$s   = gl_sc_settings();
	$key = gl_sc_kavenegar_key();
	if ( ! $key ) {
		return array( false, 'کلید API کاوه‌نگار تنظیم نشده است.' );
	}
	if ( 'text' === $s['sms_mode'] ) {
		if ( ! $s['sms_sender'] ) {
			return array( false, 'شماره خط ارسال پیامک وارد نشده است.' );
		}
		$url  = 'https://api.kavenegar.com/v1/' . rawurlencode( $key ) . '/sms/send.json';
		$body = array(
			'receptor' => $mobile,
			'sender'   => $s['sms_sender'],
			'message'  => strtr( $s['sms_text'], $vars ),
		);
	} else {
		$tpl = defined( 'KAVENEGAR_REVIEW_TEMPLATE' ) ? KAVENEGAR_REVIEW_TEMPLATE : $s['sms_template'];
		if ( ! $tpl ) {
			return array( false, 'نام قالب پیامک (Verify Lookup) کاوه‌نگار وارد نشده است.' );
		}
		$nospace = static function ( $v, $max ) {
			return mb_substr( preg_replace( '/\s+/u', "\u{200C}", trim( (string) $v ) ), 0, $max );
		};
		$url  = 'https://api.kavenegar.com/v1/' . rawurlencode( $key ) . '/verify/lookup.json';
		$body = array(
			'receptor' => $mobile,
			'template' => $tpl,
			'token'    => $vars['{key}'],
			'token2'   => $nospace( $vars['{name}'], 30 ),
			'token10'  => mb_substr( implode( ' ', array_slice( preg_split( '/\s+/u', $vars['{product}'] ), 0, 5 ) ), 0, 60 ),
		);
	}
	$res  = wp_remote_post( $url, array( 'timeout' => 15, 'body' => $body ) );
	$data = is_wp_error( $res ) ? null : json_decode( wp_remote_retrieve_body( $res ), true );
	$ok   = isset( $data['return']['status'] ) && 200 === (int) $data['return']['status'];
	$msg  = is_wp_error( $res ) ? $res->get_error_message() : ( isset( $data['return']['message'] ) ? $data['return']['message'] : 'پاسخ نامعتبر' );
	return array( $ok, $ok ? 'پیامک ارسال شد' : 'پیامک: ' . str_replace( $key, '***', (string) $msg ) );
}

/** Invite e-mail. */
function gl_sc_invite_mail( $email, $vars ) {
	$s     = gl_sc_settings();
	$paras = preg_split( '/\n\s*\n/', strtr( $s['email_body'], $vars ) );
	$ok    = gl_sc_mail( $email, strtr( $s['email_subject'], $vars ), 'تجربه‌تان را با ما به اشتراک بگذارید', $paras, $vars['{link}'], 'ارسال عکس و نظر' );
	return array( $ok, $ok ? 'ایمیل ارسال شد' : 'ایمیل ارسال نشد' );
}

/**
 * Send the invite of an order.
 *
 * @param int  $order_id Order.
 * @param bool $force    Send even if already sent / turned off (manual action).
 * @return array( ok, msg )
 */
function gl_sc_send_invite( $order_id, $force = false ) {
	$order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
	if ( ! $order ) {
		return array( false, 'سفارش پیدا نشد.' );
	}
	$s     = gl_sc_settings();
	$state = gl_sc_invite_state( $order );
	$skip  = '';
	if ( ! $force && ! $s['invite_on'] ) {
		$skip = 'دعوت خاموش است';
	} elseif ( ! $force && 'sent' === $state['st'] ) {
		return array( true, 'قبلاً ارسال شده است.' );
	} elseif ( in_array( $order->get_status(), gl_sc_dead_statuses(), true ) ) {
		$skip = 'وضعیت سفارش «' . wc_get_order_status_name( $order->get_status() ) . '» است';
	} elseif ( ! array_diff( array_keys( gl_sc_order_products( $order ) ), gl_sc_order_done( $order ) ) ) {
		$skip = 'مشتری قبلاً تجربه‌اش را ثبت کرده است';
	}
	if ( $skip ) {
		$order->update_meta_data( '_gl_sc_invite', array( 'st' => 'skipped', 't' => time(), 'msg' => $skip ) );
		$order->save_meta_data();
		return array( false, $skip );
	}

	$vars   = gl_sc_vars( $order );
	$mobile = gl_sc_mobile( $order->get_billing_phone() );
	if ( ! $mobile && $order->get_customer_id() ) {
		$mobile = gl_sc_mobile( get_userdata( $order->get_customer_id() ) ? get_userdata( $order->get_customer_id() )->user_login : '' );
	}
	$email = is_email( $order->get_billing_email() ) ? $order->get_billing_email() : '';
	$via   = $s['via'];
	$res   = array();
	if ( in_array( $via, array( 'auto', 'both', 'sms' ), true ) && $mobile ) {
		$res['sms'] = gl_sc_sms( $mobile, $vars );
	}
	$need_mail = 'email' === $via || 'both' === $via || ( 'auto' === $via && ( ! $mobile || empty( $res['sms'][0] ) ) );
	if ( $need_mail && $email ) {
		$res['email'] = gl_sc_invite_mail( $email, $vars );
	}
	if ( ! $res ) {
		$res['none'] = array( false, 'شماره موبایل / ایمیل معتبری برای ' . ( 'sms' === $via ? 'پیامک' : ( 'email' === $via ? 'ایمیل' : 'ارسال' ) ) . ' در سفارش نیست' );
	}
	$ok   = (bool) array_filter( wp_list_pluck( $res, 0 ) );
	$msg  = implode( '؛ ', wp_list_pluck( $res, 1 ) );
	$used = array_keys( array_filter( $res, static function ( $r ) {
		return $r[0];
	} ) );
	$order->update_meta_data(
		'_gl_sc_invite',
		array(
			'st'  => $ok ? 'sent' : 'failed',
			't'   => time(),
			'via' => implode( '+', $used ),
			'msg' => $msg,
		)
	);
	$order->save_meta_data();
	$order->add_order_note( 'دعوت به ارسال عکس و نظر: ' . $msg . "\n" . $vars['{link}'] );
	gl_sc_log_add( $order, $ok, $msg );
	if ( $ok ) {
		update_option( 'gl_sc_invites_sent', (int) get_option( 'gl_sc_invites_sent', 0 ) + 1, false );
	}
	return array( $ok, $msg );
}

add_action(
	'gl_sc_invite',
	static function ( $order_id ) {
		gl_sc_send_invite( (int) $order_id );
	}
);

/** Recent invites (newest first, 50). */
function gl_sc_log() {
	$l = get_option( 'gl_sc_log', array() );
	return is_array( $l ) ? $l : array();
}

function gl_sc_log_add( $order, $ok, $msg ) {
	$l = gl_sc_log();
	array_unshift(
		$l,
		array(
			't'     => time(),
			'order' => (int) $order->get_id(),
			'num'   => (string) $order->get_order_number(),
			'name'  => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
			'ok'    => (bool) $ok,
			'msg'   => mb_substr( (string) $msg, 0, 200 ),
		)
	);
	update_option( 'gl_sc_log', array_slice( $l, 0, 50 ), false );
}

/**
 * Past orders (trigger status, last $days days) without an invite: schedule them, spaced 3 minutes apart,
 * inside the daytime window.
 *
 * @return int Number scheduled.
 */
function gl_sc_backfill( $days ) {
	$s   = gl_sc_settings();
	$ids = wc_get_orders(
		array(
			'status'       => array( $s['trigger'] ),
			'date_created' => '>' . ( time() - (int) $days * DAY_IN_SECONDS ),
			'limit'        => 300,
			'return'       => 'ids',
		)
	);
	$n  = 0;
	$at = time() + 5 * MINUTE_IN_SECONDS;
	foreach ( $ids as $id ) {
		$order = wc_get_order( $id );
		if ( ! $order || 'none' !== gl_sc_invite_state( $order )['st'] || ! gl_sc_order_products( $order ) ) {
			continue;
		}
		$at = gl_sc_invite_slot( $at );
		if ( gl_sc_schedule_invite( $order, $at ) ) {
			$n++;
			$at += 3 * MINUTE_IN_SECONDS;
		}
	}
	return $n;
}

/* -------------------------------------------------------------------------
 * Order screen: «ارسال دعوت ثبت تجربه» in the order actions
 * ---------------------------------------------------------------------- */

add_filter(
	'woocommerce_order_actions',
	static function ( $actions ) {
		$actions['gl_sc_invite_now'] = 'ارسال دعوت «عکس و نظر» به مشتری';
		return $actions;
	}
);

add_action(
	'woocommerce_order_action_gl_sc_invite_now',
	static function ( $order ) {
		wp_clear_scheduled_hook( 'gl_sc_invite', array( (int) $order->get_id() ) );
		gl_sc_send_invite( $order->get_id(), true );
	}
);
