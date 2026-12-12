<?php
/**
 * Channels — settings (option gl_ch_settings, no secrets), bots (gl_ch_bots) and channel helpers.
 *
 * @package bluebox
 */

defined( 'ABSPATH' ) || exit;

/** Networks. */
function gl_ch_networks() {
	return array(
		'telegram' => 'تلگرام',
		'bale'     => 'بله',
	);
}

/** Content types a channel can receive. */
function gl_ch_types() {
	return array(
		'post'        => 'مقاله‌های مجله',
		'product'     => 'محصولات تازه',
		'gl_showcase' => 'گالری مشتریان',
	);
}

/** Default Bot API base per network. */
function gl_ch_default_base( $net ) {
	return 'bale' === $net ? 'https://tapi.bale.ai' : 'https://api.telegram.org';
}

/** Default settings. */
function gl_ch_default_settings() {
	return array(
		'auto'         => 1,
		'channels'     => array(),
		'photo'        => 1,
		'utm'          => 1,
		'delay'        => 2,
		'win_start'    => 9,
		'win_end'      => 22,
		'gap'          => 20,
		'btn_post'     => '📖 مطالعه کامل مقاله',
		'btn_product'  => '🛍 مشاهده و خرید',
		'btn_showcase' => '👜 دیدن همین کیف',
		'btn_gallery'  => '📸 گالری مشتریان',
		'footer'       => '👜 گیلدا | کیف زنانه با ارسال به سراسر ایران',
		'ship_line'    => '🚚 ارسال به سراسر ایران · ۷ روز ضمانت تعویض',
		'preview'      => array( 'telegram' => '', 'bale' => '' ),
		'since'        => 0,
		'drip_on'      => 0,
		'drip_day'     => 3,
	);
}

/** Text settings that may hold emoji (stored as HTML entities so a utf8mb3 database cannot turn them into «????»). */
function gl_ch_emoji_keys() {
	return array( 'btn_post', 'btn_product', 'btn_showcase', 'btn_gallery', 'footer', 'ship_line' );
}

function gl_ch_emoji_store( $s ) {
	foreach ( gl_ch_emoji_keys() as $k ) {
		if ( isset( $s[ $k ] ) && is_string( $s[ $k ] ) ) {
			$s[ $k ] = wp_encode_emoji( $s[ $k ] );
		}
	}
	return $s;
}

function gl_ch_emoji_load( $s ) {
	$def = gl_ch_default_settings();
	foreach ( gl_ch_emoji_keys() as $k ) {
		if ( ! isset( $s[ $k ] ) || ! is_string( $s[ $k ] ) ) {
			continue;
		}
		$v = preg_replace_callback(
			'/&#x([0-9a-f]{4,6});/i',
			static function ( $m ) {
				return mb_chr( hexdec( $m[1] ), 'UTF-8' );
			},
			$s[ $k ]
		);
		// A default whose emoji were already lost («????») is repaired.
		if ( false !== strpos( $v, '?' ) && preg_replace( '/[\x{10000}-\x{10FFFF}]/u', '????', $def[ $k ] ) === $v ) {
			$v = $def[ $k ];
		}
		$s[ $k ] = $v;
	}
	return $s;
}

/**
 * Settings merged with defaults. On the first run the channels are seeded from the old Telegram settings
 * (see legacy.php) and saved once, so automatic sending starts from now (no flood of old posts).
 *
 * @param bool $fresh Skip the static cache.
 */
function gl_ch_settings( $fresh = false ) {
	static $cache = null;
	if ( null === $cache || $fresh ) {
		$saved = get_option( 'gl_ch_settings', null );
		$cache = array_merge( gl_ch_default_settings(), is_array( $saved ) ? $saved : array() );
		if ( null === $saved ) {
			$cache['channels'] = gl_ch_seed_channels();
			$cache['since']    = time();
			update_option( 'gl_ch_settings', gl_ch_emoji_store( $cache ), false );
		}
		$cache = gl_ch_emoji_load( $cache );
		if ( ! is_array( $cache['channels'] ) ) {
			$cache['channels'] = array();
		}
		$cache['preview'] = array_merge( array( 'telegram' => '', 'bale' => '' ), is_array( $cache['preview'] ) ? $cache['preview'] : array() );
	}
	return $cache;
}

/** Save settings. */
function gl_ch_save_settings( $s ) {
	update_option( 'gl_ch_settings', gl_ch_emoji_store( $s ), false );
	gl_ch_settings( true );
}

/**
 * Normalise a chat: «@name», «https://t.me/name», «ble.ir/name» → «@name»; numeric IDs (-100…) stay as they are.
 *
 * @return string '' when invalid.
 */
function gl_ch_normalize_chat( $chat ) {
	$chat = trim( (string) $chat );
	$chat = preg_replace( '#^(?:https?://)?(?:www\.)?(?:t\.me|telegram\.me|ble\.ir|web\.bale\.ai)/(?:s/)?#i', '@', $chat );
	$chat = preg_replace( '#[/?].*$#', '', $chat );
	if ( preg_match( '/^-?\d{5,20}$/', $chat ) ) {
		return $chat;
	}
	$chat = '@' . ltrim( $chat, '@' );
	return preg_match( '/^@[A-Za-z][A-Za-z0-9_]{3,63}$/', $chat ) ? $chat : '';
}

/**
 * Sanitize one channel row.
 *
 * @return array|null
 */
function gl_ch_sanitize_channel( $row ) {
	if ( ! is_array( $row ) ) {
		return null;
	}
	$net  = isset( $row['net'] ) ? sanitize_key( $row['net'] ) : '';
	$chat = gl_ch_normalize_chat( isset( $row['chat'] ) ? $row['chat'] : '' );
	if ( ! isset( gl_ch_networks()[ $net ] ) || '' === $chat ) {
		return null;
	}
	$id    = isset( $row['id'] ) ? preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $row['id'] ) ) : '';
	$types = isset( $row['types'] ) ? array_map( 'sanitize_key', (array) $row['types'] ) : array();
	return array(
		'id'    => $id ? substr( $id, 0, 12 ) : strtolower( wp_generate_password( 8, false, false ) ),
		'net'   => $net,
		'chat'  => $chat,
		'name'  => sanitize_text_field( isset( $row['name'] ) && '' !== trim( (string) $row['name'] ) ? $row['name'] : gl_ch_networks()[ $net ] . ' ' . $chat ),
		'types' => array_values( array_intersect( $types, array_keys( gl_ch_types() ) ) ),
		'on'    => empty( $row['on'] ) ? 0 : 1,
	);
}

/**
 * Sanitize the whole settings array (keys the form does not send keep their value).
 *
 * @param array $in Raw input.
 */
function gl_ch_sanitize_settings( $in ) {
	$old = gl_ch_settings( true );
	$def = gl_ch_default_settings();
	$out = $old;
	foreach ( array( 'auto', 'photo', 'utm' ) as $k ) {
		if ( array_key_exists( $k, $in ) || isset( $in['_form'] ) ) {
			$out[ $k ] = empty( $in[ $k ] ) ? 0 : 1;
		}
	}
	if ( isset( $in['win_start'], $in['win_end'] ) ) {
		$a = max( 0, min( 23, absint( $in['win_start'] ) ) );
		$b = max( 1, min( 24, absint( $in['win_end'] ) ) );
		if ( $b > $a ) {
			$out['win_start'] = $a;
			$out['win_end']   = $b;
		}
	}
	if ( isset( $in['gap'] ) ) {
		$out['gap'] = max( 5, min( 600, absint( $in['gap'] ) ) );
	}
	if ( isset( $in['delay'] ) ) {
		$out['delay'] = max( 0, min( 240, absint( $in['delay'] ) ) );
	}
	if ( isset( $in['drip_day'] ) ) {
		$out['drip_day'] = max( 1, min( 12, absint( $in['drip_day'] ) ) );
	}
	foreach ( array( 'btn_post', 'btn_product', 'btn_showcase', 'btn_gallery' ) as $k ) {
		if ( isset( $in[ $k ] ) ) {
			$v         = sanitize_text_field( $in[ $k ] );
			$out[ $k ] = '' !== $v ? mb_substr( $v, 0, 60 ) : $def[ $k ];
		}
	}
	foreach ( array( 'footer', 'ship_line' ) as $k ) {
		if ( isset( $in[ $k ] ) ) {
			$out[ $k ] = mb_substr( sanitize_textarea_field( $in[ $k ] ), 0, 300 );
		}
	}
	if ( isset( $in['preview'] ) && is_array( $in['preview'] ) ) {
		foreach ( array_keys( gl_ch_networks() ) as $net ) {
			$v                     = isset( $in['preview'][ $net ] ) ? trim( sanitize_text_field( $in['preview'][ $net ] ) ) : '';
			$out['preview'][ $net ] = ( '' === $v || preg_match( '/^-?\d{3,20}$/', $v ) ) ? $v : gl_ch_normalize_chat( $v );
		}
	}
	if ( isset( $in['channels'] ) ) {
		$rows = array();
		$seen = array();
		foreach ( (array) $in['channels'] as $row ) {
			$c = gl_ch_sanitize_channel( $row );
			if ( ! $c || isset( $seen[ $c['net'] . $c['chat'] ] ) ) {
				continue;
			}
			while ( isset( $rows[ $c['id'] ] ) ) {
				$c['id'] = strtolower( wp_generate_password( 8, false, false ) );
			}
			$seen[ $c['net'] . $c['chat'] ] = 1;
			$rows[ $c['id'] ]               = $c;
			if ( count( $rows ) >= 20 ) {
				break;
			}
		}
		$out['channels'] = array_values( $rows );
	}
	if ( empty( $out['since'] ) ) {
		$out['since'] = time();
	}
	return $out;
}

/* -------------------------------------------------------------------------
 * Bots (option gl_ch_bots, autoload off; tokens are never printed in full)
 * ---------------------------------------------------------------------- */

/** Bot config per network: token, base (API or relay URL), relay_header, relay_secret. Constants override. */
function gl_ch_bots() {
	$b   = get_option( 'gl_ch_bots', array() );
	$b   = is_array( $b ) ? $b : array();
	$out = array();
	foreach ( array_keys( gl_ch_networks() ) as $net ) {
		$out[ $net ] = array_merge(
			array(
				'token'        => '',
				'base'         => '',
				'relay_header' => 'X-Relay-Secret',
				'relay_secret' => '',
			),
			isset( $b[ $net ] ) && is_array( $b[ $net ] ) ? $b[ $net ] : array()
		);
	}
	if ( defined( 'GL_TELEGRAM_TOKEN' ) && GL_TELEGRAM_TOKEN ) {
		$out['telegram']['token'] = GL_TELEGRAM_TOKEN;
	}
	if ( defined( 'GL_BALE_TOKEN' ) && GL_BALE_TOKEN ) {
		$out['bale']['token'] = GL_BALE_TOKEN;
	}
	return $out;
}

/** Bot config of one network. */
function gl_ch_bot_cfg( $net ) {
	$b = gl_ch_bots();
	return isset( $b[ $net ] ) ? $b[ $net ] : array( 'token' => '' );
}

/** Has this network's bot got a token? */
function gl_ch_bot_ready( $net ) {
	$cfg = gl_ch_bot_cfg( $net );
	return ! empty( $cfg['token'] );
}

/** Masked token for display. */
function gl_ch_mask( $token ) {
	return '' === (string) $token ? '' : '••••' . substr( (string) $token, -4 );
}

/* -------------------------------------------------------------------------
 * Channels
 * ---------------------------------------------------------------------- */

/** Channels that are switched on, whose bot has a token, optionally only those receiving $type. */
function gl_ch_active_channels( $type = '' ) {
	return array_values(
		array_filter(
			gl_ch_settings()['channels'],
			static function ( $c ) use ( $type ) {
				return ! empty( $c['on'] ) && gl_ch_bot_ready( $c['net'] ) && ( '' === $type || in_array( $type, (array) $c['types'], true ) );
			}
		)
	);
}

/** Channel by id. */
function gl_ch_channel( $id ) {
	foreach ( gl_ch_settings()['channels'] as $c ) {
		if ( $c['id'] === $id ) {
			return $c;
		}
	}
	return null;
}

/** Public link of a channel (only for @usernames). */
function gl_ch_channel_url( $c ) {
	if ( 0 !== strpos( $c['chat'], '@' ) ) {
		return '';
	}
	return ( 'bale' === $c['net'] ? 'https://ble.ir/' : 'https://t.me/' ) . substr( $c['chat'], 1 );
}

/** Link to a sent message (public Telegram channels only). */
function gl_ch_message_url( $c, $mid ) {
	if ( ! $mid || 'telegram' !== $c['net'] || 0 !== strpos( $c['chat'], '@' ) ) {
		return '';
	}
	return 'https://t.me/' . substr( $c['chat'], 1 ) . '/' . (int) $mid;
}

/** Public URL of the first active channel that receives $type (header button, gallery page). */
function gl_ch_public_url( $type ) {
	foreach ( gl_ch_settings()['channels'] as $c ) {
		if ( ! empty( $c['on'] ) && in_array( $type, (array) $c['types'], true ) ) {
			$u = gl_ch_channel_url( $c );
			if ( $u ) {
				return $u;
			}
		}
	}
	return '';
}

/** Admin URL of the settings screen. */
function gl_ch_settings_url() {
	return admin_url( 'admin.php?page=' . GL_CH_PAGE );
}

/** Persian number. */
function gl_ch_n( $n ) {
	return function_exists( 'gl_fa_num' ) ? gl_fa_num( number_format_i18n( (int) $n ) ) : number_format_i18n( (int) $n );
}

/** Local DateTime of a timestamp. */
function gl_ch_local( $ts ) {
	return ( new DateTimeImmutable( '@' . (int) $ts ) )->setTimezone( wp_timezone() );
}

/** Readable date + time (wp_date is filtered to Jalali by Persian WooCommerce). */
function gl_ch_when( $ts ) {
	return wp_date( 'l j F، ساعت H:i', (int) $ts );
}

/** Which channel button the header shows on the current page: 'blog', 'shop' or ''. */
function gl_header_channel() {
	if ( is_singular( 'post' ) || is_home() || is_category() || is_tag() || is_author() ) {
		return 'blog';
	}
	if ( function_exists( 'is_woocommerce' ) && ( is_woocommerce() || is_front_page() ) ) {
		return 'shop';
	}
	return '';
}

/**
 * Public channels for visitors (header modal, contact page).
 * $kind: 'blog' → channels receiving articles, 'shop' → products / customer gallery, '' → all.
 * Source: «انتشار در کانال‌ها» rows with a public @username, plus the legacy ACF option `channels`
 * (Telegram links per blog/shop) so a link set only there still shows. Deduplicated by URL.
 *
 * @return array<int, array{net:string, name:string, handle:string, url:string, kind:string}>
 */
function gl_public_channels( $kind = '' ) {
	$want = array(
		'blog' => array( 'post' ),
		'shop' => array( 'product', 'gl_showcase' ),
	);
	$out  = array();
	$add  = static function ( $net, $url, $name, $k ) use ( &$out ) {
		$url = esc_url_raw( (string) $url );
		if ( '' === $url || isset( $out[ $url ] ) ) {
			return;
		}
		$handle = preg_match( '#(?:t\.me|ble\.ir|bale\.ai)/(?:s/)?([A-Za-z0-9_]+)#', $url, $m ) ? '@' . $m[1] : '';
		if ( '' === $name ) {
			$name = 'blog' === $k ? 'مجله گیلدا' : ( 'shop' === $k ? 'فروشگاه گیلدا' : 'گیلدا' );
		}
		$out[ $url ] = array( 'net' => $net, 'name' => $name, 'handle' => $handle, 'url' => $url, 'kind' => $k );
	};

	foreach ( gl_ch_settings()['channels'] as $c ) {
		if ( empty( $c['on'] ) ) {
			continue;
		}
		$types = (array) $c['types'];
		$k     = array_intersect( $types, $want['blog'] ) ? 'blog' : ( array_intersect( $types, $want['shop'] ) ? 'shop' : '' );
		if ( '' !== $kind && ! array_intersect( $types, $want[ $kind ] ?? array() ) ) {
			continue;
		}
		$add( $c['net'], gl_ch_channel_url( $c ), trim( (string) ( $c['name'] ?? '' ) ), $k );
	}

	if ( function_exists( 'get_field' ) ) {
		$acf = (array) get_field( 'channels', 'option' );
		foreach ( array( 'blog', 'shop' ) as $k ) {
			if ( '' !== $kind && $k !== $kind ) {
				continue;
			}
			$l   = $acf[ $k ] ?? null;
			$url = is_array( $l ) ? ( $l['url'] ?? ( $l['link'] ?? '' ) ) : (string) $l;
			$add( false !== strpos( $url, 'ble.ir' ) ? 'bale' : 'telegram', $url, '', $k );
		}
	}

	// Bale channels exist even before they are added to «انتشار در کانال‌ها» (no bot token needed to link them).
	// A row saved in the settings for the same handle wins (deduplicated by URL above).
	$known = apply_filters(
		'gl_public_channels_known',
		array(
			array( 'net' => 'bale', 'url' => 'https://ble.ir/gillldactionary', 'name' => 'کانال بله مجله گیلدا', 'kind' => 'blog' ),
			array( 'net' => 'bale', 'url' => 'https://ble.ir/gilllda', 'name' => 'کانال بله فروشگاه گیلدا', 'kind' => 'shop' ),
		)
	);
	foreach ( (array) $known as $k ) {
		if ( '' === $kind || $k['kind'] === $kind ) {
			$add( $k['net'], $k['url'], $k['name'], $k['kind'] );
		}
	}

	// Articles first, then store; Telegram before Bale inside each group.
	$out = array_values( $out );
	usort(
		$out,
		static function ( $a, $b ) {
			return array( 'shop' === $a['kind'], 'bale' === $a['net'] ) <=> array( 'shop' === $b['kind'], 'bale' === $b['net'] );
		}
	);
	return $out;
}
