<?php
/**
 * Promo core: Jalali dates, the schedule engine (shared by campaigns and flash sales) and the campaign store.
 *
 * Schedule (array):
 *   mode  always | range | daily
 *   start / end  Unix timestamps, 0 = open (range: the window; daily: the period the daily window repeats in)
 *   from / to    minutes of the day for daily windows (to may be ≤ from: the window runs past midnight; 1440 = 24:00)
 *   days         weekdays the daily window starts on, 0 = Sunday … 6 = Saturday (PHP format('w') / JS getDay())
 *
 * @package bluebox
 */

defined( 'ABSPATH' ) || exit;

/* -------------------------------------------------------------------------
 * Digits and dates
 * ---------------------------------------------------------------------- */

/** Persian / Arabic digits → Latin. */
function gl_pr_digits( $s ) {
	return strtr( (string) $s, array( '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9', '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9' ) );
}

/** Latin digits → Persian (display). */
function gl_pr_fa( $s ) {
	return strtr( (string) $s, array( '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹' ) );
}

/** Gregorian → Jalali. */
function gl_pr_g2j( $gy, $gm, $gd ) {
	$g_d_m = array( 0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334 );
	$gy2   = ( $gm > 2 ) ? ( $gy + 1 ) : $gy;
	$days  = 355666 + ( 365 * $gy ) + (int) ( ( $gy2 + 3 ) / 4 ) - (int) ( ( $gy2 + 99 ) / 100 ) + (int) ( ( $gy2 + 399 ) / 400 ) + $gd + $g_d_m[ $gm - 1 ];
	$jy    = -1595 + ( 33 * (int) ( $days / 12053 ) );
	$days %= 12053;
	$jy   += 4 * (int) ( $days / 1461 );
	$days %= 1461;
	if ( $days > 365 ) {
		$jy  += (int) ( ( $days - 1 ) / 365 );
		$days = ( $days - 1 ) % 365;
	}
	if ( $days < 186 ) {
		$jm = 1 + (int) ( $days / 31 );
		$jd = 1 + ( $days % 31 );
	} else {
		$jm = 7 + (int) ( ( $days - 186 ) / 30 );
		$jd = 1 + ( ( $days - 186 ) % 30 );
	}
	return array( $jy, $jm, $jd );
}

/** Jalali → Gregorian. */
function gl_pr_j2g( $jy, $jm, $jd ) {
	$jy  += 1595;
	$days = -355668 + ( 365 * $jy ) + ( (int) ( $jy / 33 ) * 8 ) + (int) ( ( ( $jy % 33 ) + 3 ) / 4 ) + $jd + ( ( $jm < 7 ) ? ( $jm - 1 ) * 31 : ( ( $jm - 7 ) * 30 ) + 186 );
	$gy   = 400 * (int) ( $days / 146097 );
	$days %= 146097;
	if ( $days > 36524 ) {
		--$days;
		$gy  += 100 * (int) ( $days / 36524 );
		$days %= 36524;
		if ( $days >= 365 ) {
			++$days;
		}
	}
	$gy   += 4 * (int) ( $days / 1461 );
	$days %= 1461;
	if ( $days > 365 ) {
		$gy  += (int) ( ( $days - 1 ) / 365 );
		$days = ( $days - 1 ) % 365;
	}
	$gd   = $days + 1;
	$leap = ( 0 === $gy % 4 && 0 !== $gy % 100 ) || 0 === $gy % 400;
	$ml   = array( 0, 31, $leap ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31 );
	for ( $gm = 0; $gm < 13 && $gd > $ml[ $gm ]; $gm++ ) {
		$gd -= $ml[ $gm ];
	}
	return array( $gy, $gm, $gd );
}

function gl_pr_month_names() {
	return array( 1 => 'فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند' );
}

/** Weekdays in Persian week order (Saturday first): [js weekday => label]. */
function gl_pr_weekdays() {
	return array( 6 => 'شنبه', 0 => 'یکشنبه', 1 => 'دوشنبه', 2 => 'سه‌شنبه', 3 => 'چهارشنبه', 4 => 'پنجشنبه', 5 => 'جمعه' );
}

/** Timezone offset of the site in seconds (now). */
function gl_pr_tz_offset() {
	return (int) wp_timezone()->getOffset( new DateTimeImmutable( 'now' ) );
}

/** DateTimeImmutable in the site timezone. */
function gl_pr_dt( $ts ) {
	return ( new DateTimeImmutable( '@' . (int) $ts ) )->setTimezone( wp_timezone() );
}

/** "HH:MM" → minutes of the day (0…1440); $def when invalid. */
function gl_pr_hm_to_min( $t, $def = 0 ) {
	$t = trim( gl_pr_digits( (string) $t ) );
	if ( ! preg_match( '/^(\d{1,2})[:٫.](\d{2})$/u', $t, $m ) ) {
		return $def;
	}
	$h  = (int) $m[1];
	$mi = (int) $m[2];
	if ( 24 === $h && 0 === $mi ) {
		return 1440;
	}
	if ( $h > 23 || $mi > 59 ) {
		return $def;
	}
	return $h * 60 + $mi;
}

/** Minutes of the day → "HH:MM". */
function gl_pr_min_to_hm( $min ) {
	$min = max( 0, min( 1440, (int) $min ) );
	return sprintf( '%02d:%02d', intdiv( $min, 60 ), $min % 60 );
}

/**
 * Jalali (or Gregorian when the year is > 1700) date "1405/09/25" + time "20:00" in the site timezone → timestamp.
 * Returns 0 for an empty or invalid date.
 */
function gl_pr_parse_date( $date, $time = '00:00' ) {
	$date = trim( gl_pr_digits( (string) $date ) );
	if ( '' === $date || ! preg_match( '~^(\d{4})[/\-.](\d{1,2})[/\-.](\d{1,2})$~', $date, $m ) ) {
		return 0;
	}
	$y  = (int) $m[1];
	$mo = (int) $m[2];
	$d  = (int) $m[3];
	if ( $y < 1700 ) {
		if ( $mo < 1 || $mo > 12 || $d < 1 || $d > ( $mo <= 6 ? 31 : 30 ) ) {
			return 0;
		}
		list( $y, $mo, $d ) = gl_pr_j2g( $y, $mo, $d );
	}
	if ( ! checkdate( $mo, $d, $y ) ) {
		return 0;
	}
	$min = gl_pr_hm_to_min( $time, 0 );
	$dt  = ( new DateTimeImmutable( 'now', wp_timezone() ) )->setDate( $y, $mo, $d )->setTime( 0, 0, 0 );
	if ( 1440 === $min ) {
		return $dt->modify( '+1 day' )->getTimestamp();
	}
	return $dt->setTime( intdiv( $min, 60 ), $min % 60, 0 )->getTimestamp();
}

/** Timestamp → array( 'Y/m/d' Jalali with Latin digits, 'H:i' ) in the site timezone. Empty strings for 0. */
function gl_pr_split_date( $ts ) {
	if ( ! $ts ) {
		return array( '', '' );
	}
	$dt              = gl_pr_dt( $ts );
	list( $y, $m, $d ) = gl_pr_g2j( (int) $dt->format( 'Y' ), (int) $dt->format( 'n' ), (int) $dt->format( 'j' ) );
	return array( sprintf( '%04d/%02d/%02d', $y, $m, $d ), $dt->format( 'H:i' ) );
}

/** "پنجشنبه ۲۵ آذر ۱۴۰۵، ساعت ۲۰:۰۰" */
function gl_pr_human( $ts, $time = true, $year = true ) {
	if ( ! $ts ) {
		return '';
	}
	$dt              = gl_pr_dt( $ts );
	list( $y, $m, $d ) = gl_pr_g2j( (int) $dt->format( 'Y' ), (int) $dt->format( 'n' ), (int) $dt->format( 'j' ) );
	$wd              = gl_pr_weekdays();
	$months          = gl_pr_month_names();
	$out             = $wd[ (int) $dt->format( 'w' ) ] . ' ' . $d . ' ' . $months[ $m ] . ( $year ? ' ' . $y : '' );
	if ( $time ) {
		$out .= '، ساعت ' . $dt->format( 'H:i' );
	}
	return gl_pr_fa( $out );
}

/** «۳ روز و ۴ ساعت دیگر» / «۲۰ دقیقه پیش». */
function gl_pr_relative( $ts, $now = null ) {
	$now  = null === $now ? time() : $now;
	$diff = $ts - $now;
	$abs  = abs( $diff );
	if ( $abs < 60 ) {
		return 'همین حالا';
	}
	$d = intdiv( $abs, 86400 );
	$h = intdiv( $abs % 86400, 3600 );
	$m = intdiv( $abs % 3600, 60 );
	if ( $d ) {
		$txt = $d . ' روز' . ( $h ? ' و ' . $h . ' ساعت' : '' );
	} elseif ( $h ) {
		$txt = $h . ' ساعت' . ( $m ? ' و ' . $m . ' دقیقه' : '' );
	} else {
		$txt = $m . ' دقیقه';
	}
	return gl_pr_fa( $txt . ( $diff > 0 ? ' دیگر' : ' پیش' ) );
}

/* -------------------------------------------------------------------------
 * Schedule engine
 * ---------------------------------------------------------------------- */

function gl_pr_sched_defaults() {
	return array(
		'mode'  => 'always',
		'start' => 0,
		'end'   => 0,
		'from'  => 720,
		'to'    => 1200,
		'days'  => array( 0, 1, 2, 3, 4, 5, 6 ),
	);
}

function gl_pr_sched_clean( $s ) {
	$s   = is_array( $s ) ? $s : array();
	$out = array_merge( gl_pr_sched_defaults(), array_intersect_key( $s, gl_pr_sched_defaults() ) );

	$out['mode']  = in_array( $out['mode'], array( 'always', 'range', 'daily' ), true ) ? $out['mode'] : 'always';
	$out['start'] = max( 0, (int) $out['start'] );
	$out['end']   = max( 0, (int) $out['end'] );
	$out['from']  = max( 0, min( 1439, (int) $out['from'] ) );
	$out['to']    = max( 1, min( 1440, (int) $out['to'] ) );
	$days         = is_array( $out['days'] ) ? $out['days'] : array();
	$out['days']  = array_values( array_unique( array_filter( array_map( 'intval', $days ), static function ( $d ) {
		return $d >= 0 && $d <= 6;
	} ) ) );
	sort( $out['days'] );
	if ( $out['end'] && $out['start'] && $out['end'] <= $out['start'] ) {
		$out['end'] = 0;
	}
	return $out;
}

/** Daily window of one calendar day: array( start, end ) timestamps. */
function gl_pr_day_window( DateTimeImmutable $day, $from, $to ) {
	$ws = $day->setTime( intdiv( $from, 60 ), $from % 60 )->getTimestamp();
	$t  = $to > $from ? $to : $to + 1440;
	$we = $day->modify( '+' . intdiv( $t, 1440 ) . ' day' )->setTime( intdiv( $t % 1440, 60 ), ( $t % 1440 ) % 60 )->getTimestamp();
	return array( $ws, $we );
}

/**
 * State of a schedule.
 *
 * @return array on (bool), end (current window end, 0 = open), next (next start, 0 = none), over (no future window).
 */
function gl_pr_sched_state( $s, $now = null ) {
	$now = null === $now ? time() : (int) $now;
	$s   = gl_pr_sched_clean( $s );

	if ( 'always' === $s['mode'] ) {
		return array( 'on' => true, 'end' => 0, 'next' => 0, 'over' => false );
	}
	if ( $s['end'] && $now >= $s['end'] ) {
		return array( 'on' => false, 'end' => 0, 'next' => 0, 'over' => true );
	}
	if ( 'range' === $s['mode'] ) {
		if ( $s['start'] && $now < $s['start'] ) {
			return array( 'on' => false, 'end' => 0, 'next' => $s['start'], 'over' => false );
		}
		return array( 'on' => true, 'end' => $s['end'], 'next' => 0, 'over' => false );
	}

	// Daily: look at windows starting yesterday … in 8 days.
	if ( ! $s['days'] ) {
		return array( 'on' => false, 'end' => 0, 'next' => 0, 'over' => true );
	}
	$day0 = gl_pr_dt( $now )->setTime( 0, 0 );
	$next = 0;
	for ( $k = -1; $k <= 8; $k++ ) {
		$d = $day0->modify( ( $k < 0 ? '' : '+' ) . $k . ' day' );
		if ( ! in_array( (int) $d->format( 'w' ), $s['days'], true ) ) {
			continue;
		}
		list( $ws, $we ) = gl_pr_day_window( $d, $s['from'], $s['to'] );
		if ( $s['start'] ) {
			if ( $we <= $s['start'] ) {
				continue;
			}
			$ws = max( $ws, $s['start'] );
		}
		if ( $s['end'] ) {
			if ( $ws >= $s['end'] ) {
				continue;
			}
			$we = min( $we, $s['end'] );
		}
		if ( $now >= $ws && $now < $we ) {
			return array( 'on' => true, 'end' => $we, 'next' => 0, 'over' => false );
		}
		if ( $ws > $now && ( ! $next || $ws < $next ) ) {
			$next = $ws;
		}
	}
	return array( 'on' => false, 'end' => 0, 'next' => $next, 'over' => ! $next && (bool) $s['end'] );
}

/** Next moment the schedule switches (on→off or off→on), 0 = never. */
function gl_pr_sched_boundary( $s, $now = null ) {
	$st = gl_pr_sched_state( $s, $now );
	return $st['on'] ? (int) $st['end'] : (int) $st['next'];
}

/** Plain-language summary: «هر روز ۱۲:۰۰ تا ۲۰:۰۰ · تا ۲۵ آذر». */
function gl_pr_sched_summary( $s ) {
	$s = gl_pr_sched_clean( $s );
	if ( 'always' === $s['mode'] ) {
		return 'همیشه';
	}
	if ( 'range' === $s['mode'] ) {
		$a = $s['start'] ? 'از ' . gl_pr_human( $s['start'], true, false ) : 'از همین حالا';
		$b = $s['end'] ? ' تا ' . gl_pr_human( $s['end'], true, false ) : ' (بدون پایان)';
		return $a . $b;
	}
	$days = $s['days'];
	if ( 7 === count( $days ) ) {
		$dtxt = 'هر روز';
	} else {
		$names = array();
		foreach ( gl_pr_weekdays() as $k => $label ) {
			if ( in_array( $k, $days, true ) ) {
				$names[] = $label;
			}
		}
		$dtxt = $names ? implode( '، ', $names ) : 'هیچ روزی';
	}
	$out = $dtxt . ' ' . gl_pr_fa( gl_pr_min_to_hm( $s['from'] ) ) . ' تا ' . gl_pr_fa( gl_pr_min_to_hm( $s['to'] ) );
	if ( $s['start'] && $s['start'] > time() ) {
		$out .= ' · از ' . gl_pr_human( $s['start'], false, false );
	}
	if ( $s['end'] ) {
		$out .= ' · تا ' . gl_pr_human( $s['end'], false, false );
	}
	return $out;
}

/** Compact schedule for the browser (keys kept short). */
function gl_pr_sched_js( $s ) {
	$s = gl_pr_sched_clean( $s );
	return array(
		'm' => $s['mode'],
		's' => $s['start'],
		'e' => $s['end'],
		'f' => $s['from'],
		't' => $s['to'],
		'd' => $s['days'],
	);
}

/* -------------------------------------------------------------------------
 * Campaigns
 * ---------------------------------------------------------------------- */

function gl_pr_types() {
	return array(
		'popup'  => array( 'پاپ‌آپ', 'پنجره‌ای که روی صفحه باز می‌شود؛ برای کد تخفیف، معرفی محصول و مناسبت‌ها.' ),
		'bar'    => array( 'نوار بالای سایت', 'نوار باریک بالای هدر با متن، تایمر و لینک؛ برای حراج، ارسال رایگان و اطلاعیه.' ),
		'banner' => array( 'بنر', 'بنر تصویری یا کارتی در جایگاه‌های ثابت صفحه‌ها (فروشگاه، خانه، محصول، سبد، مقاله).' ),
	);
}

/** Colour themes: [label, background, text, CTA background, CTA text]. */
function gl_pr_themes() {
	return array(
		'navy'   => array( 'سرمه‌ای', '#102542', '#ffffff', '#9d0617', '#ffffff' ),
		'accent' => array( 'زرشکی', '#9d0617', '#ffffff', '#ffffff', '#9d0617' ),
		'sand'   => array( 'کرم', '#f5efe6', '#102542', '#102542', '#ffffff' ),
		'light'  => array( 'سفید', '#ffffff', '#102542', '#9d0617', '#ffffff' ),
		'black'  => array( 'مشکی', '#0b0b0f', '#ffffff', '#ffffff', '#0b0b0f' ),
	);
}

function gl_pr_slots() {
	return array(
		'shop'    => array( 'بالای فروشگاه و دسته‌ها', 'جای اسلایدر فروشگاه؛ چند بنر = اسلایدر' ),
		'home'    => array( 'صفحه اصلی (زیر اسلایدر اول)', 'بعد از بخش ویژگی‌ها' ),
		'product' => array( 'صفحه محصول (زیر توضیحات خرید)', 'کنار دکمه خرید' ),
		'cart'    => array( 'سبد خرید', 'بالای فهرست سبد' ),
		'blog'    => array( 'انتهای مقاله‌ها', 'بعد از متن مقاله' ),
	);
}

function gl_pr_page_targets() {
	return array(
		'all'     => 'همه صفحه‌ها',
		'home'    => 'صفحه اصلی',
		'shop'    => 'فروشگاه و دسته‌ها',
		'product' => 'صفحه محصولات',
		'blog'    => 'مجله و مقاله‌ها',
		'cart'    => 'سبد خرید',
		'pages'   => 'سایر برگه‌ها (درباره، تماس…)',
		'landing' => 'لندینگ محصولات',
	);
}

function gl_pr_campaign_defaults() {
	return array(
		'id'          => '',
		'name'        => '',
		'status'      => 'on',      // on | off | test (only admins see it)
		'type'        => 'popup',   // popup | bar | banner
		'preset'      => '',
		// Content.
		'badge'       => '',
		'title'       => '',
		'text'        => '',
		'image'       => 0,
		'image_m'     => 0,
		'cta'         => '',
		'link_type'   => 'url',     // url | product | landing | shop | none
		'link'        => '',
		'link_id'     => 0,
		'coupon'      => '',
		'coupon_auto' => 1,         // the CTA link applies the coupon to the cart
		'dismiss'     => 'نه، ممنون',
		// Look.
		'theme'       => 'navy',
		'layout'      => 'split',   // popup: split | image | text — banner: image | card
		'position'    => 'center',  // popup: center | bottom | corner
		'closable'    => 1,         // bar
		// Schedule & timer.
		'sched'       => gl_pr_sched_defaults(),
		'timer'       => 'none',    // none | schedule | product
		'timer_id'    => 0,
		'timer_label' => 'تا پایان پیشنهاد',
		// Targeting.
		'pages'       => array( 'all' ),
		'products'    => array(),
		'device'      => 'all',     // all | mobile | desktop
		'audience'    => 'all',     // all | new | returning | guest | user
		// Popup behaviour.
		'trigger'     => 'delay',   // delay | scroll | exit
		'delay'       => 6,
		'scroll'      => 40,
		'freq'        => 'session', // always | session | days | once
		'freq_days'   => 3,
		// Banner.
		'slot'        => 'shop',
		'priority'    => 10,
		// Story rail (inc/stories): also show it as a «ویژه» circle while it runs.
		'story'       => 0,
		'created'     => 0,
		'updated'     => 0,
	);
}

/** Clean one campaign from form input (or stored data). */
function gl_pr_sanitize_campaign( $in ) {
	$in  = is_array( $in ) ? $in : array();
	$d   = gl_pr_campaign_defaults();
	$c   = array_merge( $d, array_intersect_key( $in, $d ) );
	$one = static function ( $v, $allowed, $def ) {
		return in_array( $v, $allowed, true ) ? $v : $def;
	};

	$c['id']          = preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $c['id'] ) );
	$c['name']        = sanitize_text_field( $c['name'] );
	$c['status']      = $one( $c['status'], array( 'on', 'off', 'test' ), 'off' );
	$c['type']        = $one( $c['type'], array_keys( gl_pr_types() ), 'popup' );
	$c['preset']      = sanitize_key( $c['preset'] );
	$c['badge']       = sanitize_text_field( $c['badge'] );
	$c['title']       = sanitize_text_field( $c['title'] );
	$c['text']        = sanitize_textarea_field( $c['text'] );
	$c['image']       = absint( $c['image'] );
	$c['image_m']     = absint( $c['image_m'] );
	$c['cta']         = sanitize_text_field( $c['cta'] );
	$c['link_type']   = $one( $c['link_type'], array( 'url', 'product', 'landing', 'shop', 'none' ), 'url' );
	$c['link']        = esc_url_raw( trim( (string) $c['link'] ) );
	$c['link_id']     = absint( $c['link_id'] );
	$c['coupon']      = strtoupper( preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $c['coupon'] ) );
	$c['coupon_auto'] = empty( $c['coupon_auto'] ) ? 0 : 1;
	$c['dismiss']     = sanitize_text_field( $c['dismiss'] );
	$c['theme']       = $one( $c['theme'], array_keys( gl_pr_themes() ), 'navy' );
	$c['layout']      = $one( $c['layout'], array( 'split', 'image', 'text', 'card' ), 'split' );
	$c['position']    = $one( $c['position'], array( 'center', 'bottom', 'corner' ), 'center' );
	$c['closable']    = empty( $c['closable'] ) ? 0 : 1;
	$c['sched']       = gl_pr_sched_clean( $c['sched'] );
	$c['timer']       = $one( $c['timer'], array( 'none', 'schedule', 'product' ), 'none' );
	$c['timer_id']    = absint( $c['timer_id'] );
	$c['timer_label'] = sanitize_text_field( $c['timer_label'] );
	$pages            = is_array( $c['pages'] ) ? array_values( array_intersect( array_map( 'strval', $c['pages'] ), array_keys( gl_pr_page_targets() ) ) ) : array();
	$c['pages']       = $pages ? $pages : array( 'all' );
	$c['products']    = is_array( $c['products'] ) ? array_values( array_filter( array_map( 'absint', $c['products'] ) ) ) : array_values( array_filter( array_map( 'absint', explode( ',', (string) $c['products'] ) ) ) );
	$c['device']      = $one( $c['device'], array( 'all', 'mobile', 'desktop' ), 'all' );
	$c['audience']    = $one( $c['audience'], array( 'all', 'new', 'returning', 'guest', 'user' ), 'all' );
	$c['trigger']     = $one( $c['trigger'], array( 'delay', 'scroll', 'exit' ), 'delay' );
	$c['delay']       = max( 0, min( 600, (int) $c['delay'] ) );
	$c['scroll']      = max( 5, min( 100, (int) $c['scroll'] ) );
	$c['freq']        = $one( $c['freq'], array( 'always', 'session', 'days', 'once' ), 'session' );
	$c['freq_days']   = max( 1, min( 365, (int) $c['freq_days'] ) );
	$c['slot']        = $one( $c['slot'], array_keys( gl_pr_slots() ), 'shop' );
	$c['priority']    = max( 0, min( 100, (int) $c['priority'] ) );
	$c['story']       = empty( $c['story'] ) ? 0 : 1;
	$c['created']     = (int) $c['created'];
	$c['updated']     = (int) $c['updated'];

	if ( 'banner' === $c['type'] && ! in_array( $c['layout'], array( 'image', 'card' ), true ) ) {
		$c['layout'] = $c['image'] ? 'image' : 'card';
	}
	if ( 'popup' === $c['type'] && 'card' === $c['layout'] ) {
		$c['layout'] = 'split';
	}
	if ( 'product' === $c['timer'] && ! $c['timer_id'] && in_array( $c['link_type'], array( 'product', 'landing' ), true ) ) {
		$c['timer_id'] = $c['link_id'];
	}
	return $c;
}

/** All campaigns, highest priority first. */
function gl_pr_campaigns() {
	$all = get_option( 'gl_pr_campaigns', array() );
	$all = is_array( $all ) ? $all : array();
	$out = array();
	foreach ( $all as $c ) {
		$c = gl_pr_sanitize_campaign( $c );
		if ( $c['id'] ) {
			$out[ $c['id'] ] = $c;
		}
	}
	uasort(
		$out,
		static function ( $a, $b ) {
			return $b['priority'] <=> $a['priority'] ?: $b['updated'] <=> $a['updated'];
		}
	);
	return $out;
}

function gl_pr_campaign( $id ) {
	$all = gl_pr_campaigns();
	return isset( $all[ $id ] ) ? $all[ $id ] : null;
}

/** Insert or update; returns the saved campaign. */
function gl_pr_save_campaign( $c ) {
	$c   = gl_pr_sanitize_campaign( $c );
	$all = gl_pr_campaigns();
	if ( ! $c['id'] || ! isset( $all[ $c['id'] ] ) ) {
		$n          = (int) get_option( 'gl_pr_next', 1 );
		$c['id']    = 'c' . base_convert( (string) $n, 10, 36 );
		$c['created'] = time();
		update_option( 'gl_pr_next', $n + 1, false );
	}
	$c['updated']      = time();
	$all[ $c['id'] ]   = $c;
	update_option( 'gl_pr_campaigns', array_values( $all ), true );
	gl_pr_purge_cache();
	return $c;
}

function gl_pr_delete_campaign( $id ) {
	$all = gl_pr_campaigns();
	unset( $all[ $id ] );
	update_option( 'gl_pr_campaigns', array_values( $all ), true );
	$stats = gl_pr_stats();
	unset( $stats[ $id ] );
	update_option( 'gl_pr_stats', $stats, false );
	gl_pr_purge_cache();
}

/** Destination of the campaign's CTA (coupon hand-over parameter added). '' = no link. */
function gl_pr_link( $c ) {
	switch ( $c['link_type'] ) {
		case 'product':
			$url = $c['link_id'] ? get_permalink( $c['link_id'] ) : '';
			break;
		case 'landing':
			$url = $c['link_id'] && function_exists( 'gl_lp_url' ) && function_exists( 'gl_lp_enabled' ) && gl_lp_enabled( $c['link_id'] ) ? gl_lp_url( $c['link_id'] ) : ( $c['link_id'] ? get_permalink( $c['link_id'] ) : '' );
			break;
		case 'shop':
			$url = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' );
			break;
		case 'none':
			$url = '';
			break;
		default:
			$url = $c['link'];
	}
	if ( $url && $c['coupon'] && $c['coupon_auto'] ) {
		$url = add_query_arg( 'glc', rawurlencode( $c['coupon'] ), $url );
	}
	return $url ? (string) $url : '';
}

/** Schedule state of a campaign, following the product's flash sale when the timer is tied to it. */
function gl_pr_campaign_state( $c, $now = null ) {
	if ( 'product' === $c['timer'] && $c['timer_id'] && function_exists( 'gl_flash_get' ) ) {
		$f = gl_flash_get( $c['timer_id'] );
		if ( $f['on'] ) {
			return gl_pr_sched_state( $f['sched'], $now );
		}
		return array( 'on' => false, 'end' => 0, 'next' => 0, 'over' => true );
	}
	return gl_pr_sched_state( $c['sched'], $now );
}

/** The schedule the browser evaluates (product timer → the product's flash schedule). */
function gl_pr_campaign_sched( $c ) {
	if ( 'product' === $c['timer'] && $c['timer_id'] && function_exists( 'gl_flash_get' ) ) {
		$f = gl_flash_get( $c['timer_id'] );
		if ( $f['on'] ) {
			return $f['sched'];
		}
	}
	return $c['sched'];
}

/** Status for lists: array( key, label, pill-state ). */
function gl_pr_status( $c, $now = null ) {
	$now = null === $now ? time() : $now;
	if ( 'off' === $c['status'] ) {
		return array( 'off', 'خاموش', '' );
	}
	$st = gl_pr_campaign_state( $c, $now );
	if ( $st['over'] ) {
		return array( 'ended', 'تمام شده', '' );
	}
	$test = 'test' === $c['status'];
	if ( $st['on'] ) {
		return array( 'live', $test ? 'فعال (فقط مدیر)' : 'در حال نمایش', $test ? 'warn' : 'ok' );
	}
	if ( $st['next'] ) {
		return array( 'wait', 'شروع ' . gl_pr_relative( $st['next'], $now ), 'warn' );
	}
	return array( 'idle', 'منتظر', '' );
}

/* -------------------------------------------------------------------------
 * Stats (approximate: views once per session, clicks, closes)
 * ---------------------------------------------------------------------- */

function gl_pr_stats() {
	$s = get_option( 'gl_pr_stats', array() );
	return is_array( $s ) ? $s : array();
}

function gl_pr_stat_add( $id, $ev ) {
	if ( ! in_array( $ev, array( 'v', 'c', 'x' ), true ) || ! gl_pr_campaign( $id ) ) {
		return;
	}
	$s = gl_pr_stats();
	if ( ! isset( $s[ $id ] ) ) {
		$s[ $id ] = array( 'v' => 0, 'c' => 0, 'x' => 0 );
	}
	$s[ $id ][ $ev ] = (int) ( $s[ $id ][ $ev ] ?? 0 ) + 1;
	update_option( 'gl_pr_stats', $s, false );
}

/* -------------------------------------------------------------------------
 * Settings + cache purge
 * ---------------------------------------------------------------------- */

function gl_pr_settings() {
	$s = get_option( 'gl_pr_settings', array() );
	return array_merge(
		array(
			'on'         => 1, // master switch for campaigns
			'max_popups' => 1, // popups per page view
			'gap'        => 3, // minutes between two popups in the same session
		),
		is_array( $s ) ? $s : array()
	);
}

/** Purge page caches after a change that alters what visitors see (LiteSpeed, WP Rocket, W3TC, WP Super Cache). */
function gl_pr_purge_cache( $post_id = 0 ) {
	if ( $post_id ) {
		do_action( 'litespeed_purge_post', $post_id );
	}
	do_action( 'litespeed_purge_all' );
	if ( function_exists( 'rocket_clean_domain' ) ) {
		rocket_clean_domain();
	}
	if ( function_exists( 'w3tc_flush_all' ) ) {
		w3tc_flush_all();
	}
	if ( function_exists( 'wp_cache_clear_cache' ) ) {
		wp_cache_clear_cache();
	}
}
