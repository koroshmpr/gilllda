<?php
/**
 * Channels — Bot API transport, dispatch + log, posting window, spacing, retries, gradual queue, checks.
 *
 * Flow: an article / product published for the first time (or a customer-gallery post approved, see
 * inc/showcase) is queued as `gl_ch_send` a few minutes later, inside the posting window and at least «gap»
 * minutes after the previous channel post. Each channel's result is kept in post meta `_gl_ch_log`
 * (ok, msg, t, mid, n); a channel that succeeded is never sent again unless an editor presses «ارسال دوباره».
 * Failed automatic sends are retried an hour later (max 3 tries per channel). The last 40 sends are kept in
 * the option `gl_ch_recent`.
 *
 * @package bluebox
 */

defined( 'ABSPATH' ) || exit;

/* -------------------------------------------------------------------------
 * Transport
 * ---------------------------------------------------------------------- */

/** Bot API base (API or relay URL) of a network. */
function gl_ch_bot_base( $net, $cfg = null ) {
	$cfg  = null === $cfg ? gl_ch_bot_cfg( $net ) : $cfg;
	$base = ! empty( $cfg['base'] ) ? $cfg['base'] : gl_ch_default_base( $net );
	return untrailingslashit( esc_url_raw( $base ) );
}

/** Relay secret header, when set. */
function gl_ch_relay_headers( $cfg ) {
	if ( empty( $cfg['relay_secret'] ) ) {
		return array();
	}
	$name = preg_replace( '/[^A-Za-z0-9-]/', '', ! empty( $cfg['relay_header'] ) ? $cfg['relay_header'] : 'X-Relay-Secret' );
	return array( $name => $cfg['relay_secret'] );
}

/**
 * One HTTP request to the Bot API. Secrets are masked in every returned message.
 *
 * @return array( ok, msg, json, http_code )
 */
function gl_ch_http( $net, $method, $args ) {
	$cfg  = gl_ch_bot_cfg( $net );
	$url  = gl_ch_bot_base( $net, $cfg ) . '/bot' . $cfg['token'] . '/' . $method;
	$args = array_merge(
		array(
			'method'      => 'POST',
			'timeout'     => 20,
			'redirection' => 0,
			'user-agent'  => 'Gilllda-Channels/' . GL_CH_VERSION . '; ' . wp_parse_url( home_url(), PHP_URL_HOST ),
		),
		$args
	);
	$args['headers'] = array_merge( isset( $args['headers'] ) ? $args['headers'] : array(), gl_ch_relay_headers( $cfg ) );
	$res             = wp_remote_request( $url, $args );
	$mask            = static function ( $s ) use ( $cfg ) {
		foreach ( array_filter( array( $cfg['token'], isset( $cfg['relay_secret'] ) ? $cfg['relay_secret'] : '' ) ) as $secret ) {
			$s = str_replace( $secret, '***', $s );
		}
		return $s;
	};
	if ( is_wp_error( $res ) ) {
		return array( false, $mask( 'خطای اتصال: ' . $res->get_error_message() ), null, 0 );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	$body = (string) wp_remote_retrieve_body( $res );
	$json = json_decode( $body, true );
	$ok   = $code >= 200 && $code < 300 && ( ! is_array( $json ) || ! array_key_exists( 'ok', $json ) || $json['ok'] );
	if ( $ok ) {
		return array( true, 'HTTP ' . $code, $json, $code );
	}
	$desc = is_array( $json ) && isset( $json['description'] ) ? (string) $json['description'] : mb_substr( trim( wp_strip_all_tags( $body ) ), 0, 300 );
	return array( false, $mask( 'HTTP ' . $code . ( $desc ? ': ' . $desc : '' ) ), $json, $code );
}

/** JSON Bot API call. */
function gl_ch_call( $net, $method, $params ) {
	return gl_ch_http(
		$net,
		$method,
		array(
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode( $params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
		)
	);
}

/**
 * Multipart Bot API call (file upload works even when the bot servers cannot reach the site).
 *
 * @param array $fields Plain fields (arrays are JSON-encoded).
 * @param array $files  field name => file path (sent as JPEG).
 */
function gl_ch_multipart( $net, $method, $fields, $files ) {
	$boundary = 'glch' . wp_generate_password( 24, false, false );
	$eol      = "\r\n";
	$body     = '';
	foreach ( $fields as $k => $v ) {
		if ( null === $v || '' === $v ) {
			continue;
		}
		$v     = is_array( $v ) ? wp_json_encode( $v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) : (string) $v;
		$body .= '--' . $boundary . $eol . 'Content-Disposition: form-data; name="' . $k . '"' . $eol . $eol . $v . $eol;
	}
	foreach ( $files as $name => $path ) {
		$body .= '--' . $boundary . $eol . 'Content-Disposition: form-data; name="' . $name . '"; filename="' . $name . '.jpg"' . $eol . 'Content-Type: image/jpeg' . $eol . $eol;
		$body .= (string) file_get_contents( $path ) . $eol; // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
	$body .= '--' . $boundary . '--' . $eol;
	return gl_ch_http(
		$net,
		$method,
		array(
			'timeout' => 45,
			'headers' => array( 'Content-Type' => 'multipart/form-data; boundary=' . $boundary ),
			'body'    => $body,
		)
	);
}

/** Message id from a Bot API result (sendMediaGroup returns a list). */
function gl_ch_mid( $r ) {
	if ( isset( $r[2]['result']['message_id'] ) ) {
		return (int) $r[2]['result']['message_id'];
	}
	return isset( $r[2]['result'][0]['message_id'] ) ? (int) $r[2]['result'][0]['message_id'] : 0;
}

/**
 * Send one item to one chat: several photos → media group (caption on the first photo, link in the text),
 * one photo → photo + buttons, no photo → text + buttons. HTML or keyboard refused → retried without them.
 *
 * @return array( ok, msg, mid )
 */
function gl_ch_send_to( $post_id, $net, $chat ) {
	if ( ! gl_ch_bot_ready( $net ) ) {
		return array( false, 'توکن ربات ' . gl_ch_networks()[ $net ] . ' وارد نشده است.', 0 );
	}
	$m     = gl_ch_compose( $post_id, $net );
	$bale  = 'bale' === $net;
	if ( $bale ) {
		$m['html'] = gl_ch_bale_markup( $m['html'] ); // Bale shows HTML tags as text; it formats *bold* and [text](url) itself
	}
	$notes = array();
	$r     = null;
	$temps = array();
	$files = array();
	foreach ( $m['photos'] as $att ) {
		$f = gl_ch_photo_file( $att );
		if ( $f ) {
			$files[] = $f['path'];
			if ( $f['temp'] ) {
				$temps[] = $f['path'];
			}
		}
	}

	if ( count( $files ) > 1 ) {
		$media  = array();
		$upload = array();
		foreach ( $files as $i => $path ) {
			$item = array( 'type' => 'photo', 'media' => 'attach://photo' . $i );
			if ( 0 === $i ) {
				$item['caption'] = $m['html'];
				if ( ! $bale ) {
					$item['parse_mode'] = 'HTML';
				}
			}
			$media[]                   = $item;
			$upload[ 'photo' . $i ] = $path;
		}
		$r = gl_ch_multipart( $net, 'sendMediaGroup', array( 'chat_id' => $chat, 'media' => $media ), $upload );
		if ( ! $r[0] && preg_match( '/parse|entit/i', $r[1] ) ) {
			unset( $media[0]['parse_mode'] );
			$media[0]['caption'] = mb_substr( $m['plain'], 0, GL_CH_CAPTION_MAX );
			$r                   = gl_ch_multipart( $net, 'sendMediaGroup', array( 'chat_id' => $chat, 'media' => $media ), $upload );
		}
		if ( ! $r[0] ) {
			$notes[] = 'آلبوم عکس پذیرفته نشد (' . $r[1] . ')؛ فقط عکس اول ارسال شد';
			$files   = array( $files[0] );
			$r       = null;
		}
	}

	if ( null === $r && 1 === count( $files ) ) {
		$fields = array(
			'chat_id'      => $chat,
			'caption'      => $m['html'],
			'parse_mode'   => 'HTML',
			'reply_markup' => $m['buttons'] ? array( 'inline_keyboard' => $m['buttons'] ) : '',
		);
		if ( $bale ) {
			unset( $fields['parse_mode'] );
		}
		$r = gl_ch_multipart( $net, 'sendPhoto', $fields, array( 'photo' => $files[0] ) );
		if ( ! $r[0] && preg_match( '/button|url|markup|keyboard/i', $r[1] ) ) {
			unset( $fields['reply_markup'] );
			$r = gl_ch_multipart( $net, 'sendPhoto', $fields, array( 'photo' => $files[0] ) );
			if ( $r[0] ) {
				$notes[] = 'دکمه‌ها پذیرفته نشد؛ پیوند در متن هست';
			}
		}
		if ( ! $r[0] && preg_match( '/parse|entit/i', $r[1] ) ) {
			unset( $fields['parse_mode'] );
			$fields['caption'] = mb_substr( $m['plain'], 0, GL_CH_CAPTION_MAX );
			$r                 = gl_ch_multipart( $net, 'sendPhoto', $fields, array( 'photo' => $files[0] ) );
		}
		if ( ! $r[0] && ! preg_match( '/not found|chat|forbidden|rights|admin/i', $r[1] ) ) {
			sleep( 3 ); // one more try: an upload can time out once
			$r = gl_ch_multipart( $net, 'sendPhoto', $fields, array( 'photo' => $files[0] ) );
		}
	}
	// A post that should have a photo is never sent as bare text: fail now, the queue retries later.
	if ( $m['photos'] && ( ! $files || ( null !== $r && ! $r[0] ) ) ) {
		foreach ( $temps as $t ) {
			wp_delete_file( $t );
		}
		return array( false, 'عکس ارسال نشد' . ( $r ? ' (' . $r[1] . ')' : ' (فایل عکس آماده نشد)' ) . '؛ بدون عکس منتشر نشد و دوباره تلاش می‌شود', 0 );
	}
	foreach ( $temps as $t ) {
		wp_delete_file( $t );
	}

	if ( null === $r ) {
		$params = array(
			'chat_id'                  => $chat,
			'text'                     => mb_substr( $m['html'], 0, 4000 ),
			'parse_mode'               => 'HTML',
			'disable_web_page_preview' => false,
		);
		if ( $bale ) {
			unset( $params['parse_mode'] );
		}
		if ( $m['buttons'] ) {
			$params['reply_markup'] = array( 'inline_keyboard' => $m['buttons'] );
		}
		$r = gl_ch_call( $net, 'sendMessage', $params );
		if ( ! $r[0] && preg_match( '/button|url|markup|keyboard/i', $r[1] ) ) {
			unset( $params['reply_markup'] );
			$r = gl_ch_call( $net, 'sendMessage', $params );
			if ( $r[0] ) {
				$notes[] = 'دکمه‌ها پذیرفته نشد؛ پیوند در متن هست';
			}
		}
		if ( ! $r[0] && preg_match( '/parse|entit/i', $r[1] ) ) {
			unset( $params['parse_mode'] );
			$params['text'] = mb_substr( $m['plain'], 0, 4000 );
			$r              = gl_ch_call( $net, 'sendMessage', $params );
		}
	}

	$msg = $r[0] ? 'ارسال شد' : $r[1];
	if ( $notes ) {
		$msg .= ' — ' . implode( '؛ ', $notes );
	}
	return array( (bool) $r[0], $msg, gl_ch_mid( $r ) );
}

/** Telegram HTML caption → Bale text: <b>x</b> → *x*, <a href="u">t</a> → [t](u), other tags dropped, entities decoded. */
function gl_ch_bale_markup( $html ) {
	$t = preg_replace_callback(
		'#<a href="([^"]+)">(.*?)</a>#s',
		function ( $m ) {
			return '[' . str_replace( array( '[', ']' ), '', wp_strip_all_tags( $m[2] ) ) . '](' . html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ) . ')';
		},
		$html
	);
	$t = preg_replace( '#</?(?:b|strong)>#', '*', $t );
	return trim( html_entity_decode( wp_strip_all_tags( $t ), ENT_QUOTES, 'UTF-8' ) );
}

/** Plain text message to a chat (admin notifications, tests). */
function gl_ch_send_text( $net, $chat, $text, $buttons = array() ) {
	$params = array(
		'chat_id'                  => $chat,
		'text'                     => mb_substr( $text, 0, 4000 ),
		'disable_web_page_preview' => true,
	);
	if ( $buttons ) {
		$params['reply_markup'] = array( 'inline_keyboard' => $buttons );
	}
	return gl_ch_call( $net, 'sendMessage', $params );
}

/** Notify the admins' preview chats (set in the settings) — used for new customer-gallery submissions. */
function gl_ch_notify_admins( $text, $buttons = array() ) {
	$sent = 0;
	foreach ( gl_ch_settings()['preview'] as $net => $chat ) {
		if ( $chat && gl_ch_bot_ready( $net ) ) {
			$r     = gl_ch_send_text( $net, $chat, $text, $buttons );
			$sent += $r[0] ? 1 : 0;
		}
	}
	return $sent;
}

/* -------------------------------------------------------------------------
 * Dispatch + log
 * ---------------------------------------------------------------------- */

/** Can this item be sent at all? '' or the reason. */
function gl_ch_blocked_reason( $post ) {
	$post = get_post( $post );
	if ( ! $post ) {
		return 'مورد پیدا نشد.';
	}
	if ( 'publish' !== $post->post_status ) {
		return 'فقط موارد منتشرشده ارسال می‌شوند.';
	}
	if ( '' !== $post->post_password ) {
		return 'نوشته رمزدار است.';
	}
	if ( ! isset( gl_ch_types()[ $post->post_type ] ) ) {
		return 'این نوع محتوا به کانال‌ها ارسال نمی‌شود.';
	}
	if ( 'gl_showcase' === $post->post_type && ! get_post_meta( $post->ID, 'gls_public', true ) ) {
		return 'مشتری اجازه انتشار نداده است.';
	}
	return '';
}

/**
 * Was this item already posted by the old Telegram module to this channel? (meta gl_tg_sent: id, chat, time)
 */
function gl_ch_legacy_sent( $post_id, $c ) {
	if ( 'telegram' !== $c['net'] ) {
		return false;
	}
	$old = get_post_meta( $post_id, 'gl_tg_sent', true );
	return is_array( $old ) && ! empty( $old['chat'] ) && strtolower( (string) $old['chat'] ) === strtolower( $c['chat'] );
}

/**
 * Send an item to its channels and log per channel.
 *
 * @param int         $post_id Item.
 * @param string|null $only    Channel id (manual send to one channel).
 * @param bool        $force   Send again even to channels that already succeeded.
 * @return array Log of this item.
 */
function gl_ch_dispatch( $post_id, $only = null, $force = false ) {
	$post_id = (int) $post_id;
	$log     = get_post_meta( $post_id, '_gl_ch_log', true );
	$log     = is_array( $log ) ? $log : array();
	if ( gl_ch_blocked_reason( $post_id ) ) {
		return $log;
	}
	// Pre-send check (qa.php): fixable things are fixed; anything else holds the item until it is saved again.
	if ( function_exists( 'gl_ch_preflight' ) ) {
		$problems = gl_ch_preflight( $post_id );
		if ( $problems ) {
			gl_ch_hold( $post_id, $problems );
			return $log;
		}
		delete_post_meta( $post_id, '_gl_ch_held' );
	}
	$lock = 'gl_ch_lock_' . $post_id;
	if ( get_transient( $lock ) ) {
		return $log;
	}
	set_transient( $lock, 1, 180 );
	ignore_user_abort( true );
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 240 ); // phpcs:ignore
	}
	$type     = get_post_type( $post_id );
	$channels = $only ? array_filter( array( gl_ch_channel( $only ) ) ) : gl_ch_active_channels( $type );
	foreach ( $channels as $c ) {
		if ( ! $force && ( ! empty( $log[ $c['id'] ]['ok'] ) || gl_ch_legacy_sent( $post_id, $c ) ) ) {
			continue;
		}
		try {
			$r = gl_ch_send_to( $post_id, $c['net'], $c['chat'] );
		} catch ( Throwable $e ) {
			$r = array( false, 'خطای داخلی: ' . $e->getMessage(), 0 );
		}
		$log[ $c['id'] ] = array(
			'ok'   => (bool) $r[0],
			'msg'  => (string) $r[1],
			't'    => time(),
			'mid'  => (int) $r[2],
			'n'    => isset( $log[ $c['id'] ]['n'] ) ? (int) $log[ $c['id'] ]['n'] + 1 : 1,
			'name' => $c['name'],
			'net'  => $c['net'],
			'url'  => gl_ch_message_url( $c, $r[2] ),
		);
		gl_ch_recent_add( $post_id, $c, $r );
		if ( $r[0] ) {
			update_option( 'gl_ch_last_sent', time(), false );
		}
		update_post_meta( $post_id, '_gl_ch_log', $log );
	}
	delete_transient( $lock );
	if ( ! $force && ! $only ) {
		foreach ( $channels as $c ) {
			$l = isset( $log[ $c['id'] ] ) ? $log[ $c['id'] ] : null;
			if ( $l && ! $l['ok'] && (int) $l['n'] < 3 && ! wp_next_scheduled( 'gl_ch_send', array( $post_id ) ) ) {
				wp_schedule_single_event( gl_ch_window_slot( time() + HOUR_IN_SECONDS ), 'gl_ch_send', array( $post_id ) );
				break;
			}
		}
	}
	do_action( 'gl_ch_dispatched', $post_id, $log );
	return $log;
}
add_action( 'gl_ch_send', 'gl_ch_dispatch', 10, 1 );

/** Recent sends (newest first). */
function gl_ch_recent() {
	$r = get_option( 'gl_ch_recent', array() );
	return is_array( $r ) ? $r : array();
}

function gl_ch_recent_add( $post_id, $c, $r ) {
	$list = gl_ch_recent();
	array_unshift(
		$list,
		array(
			't'     => time(),
			'post'  => (int) $post_id,
			'title' => html_entity_decode( get_the_title( $post_id ), ENT_QUOTES, 'UTF-8' ),
			'ch'    => $c['id'],
			'name'  => $c['name'],
			'net'   => $c['net'],
			'ok'    => (bool) $r[0],
			'msg'   => mb_substr( (string) $r[1], 0, 300 ),
			'url'   => gl_ch_message_url( $c, $r[2] ),
		)
	);
	update_option( 'gl_ch_recent', array_slice( $list, 0, 40 ), false );
}

/** Short status of an item: sent / partial / failed / queued / skip / none. */
function gl_ch_post_status( $post_id ) {
	$log = get_post_meta( $post_id, '_gl_ch_log', true );
	if ( get_post_meta( $post_id, '_gl_ch_held', true ) && ! gl_ch_missing_channels_ok( $log ) ) {
		return 'held';
	}
	if ( ! is_array( $log ) || ! $log ) {
		if ( get_post_meta( $post_id, '_gl_ch_skip', true ) ) {
			return 'skip';
		}
		if ( wp_next_scheduled( 'gl_ch_send', array( (int) $post_id ) ) ) {
			return 'queued';
		}
		return get_post_meta( $post_id, 'gl_tg_sent', true ) ? 'legacy' : 'none';
	}
	$ok = count( array_filter( wp_list_pluck( $log, 'ok' ) ) );
	if ( $ok && $ok === count( $log ) && gl_ch_missing_channels( $post_id, $log ) ) {
		return 'partial'; // e.g. a Bale channel added after the item went to Telegram
	}
	return $ok === count( $log ) ? 'sent' : ( $ok ? 'partial' : 'failed' );
}

/** Active channels for the item's type that have not received it yet (not in the log, not sent by the old module). */
function gl_ch_missing_channels( $post_id, $log = null ) {
	if ( null === $log ) {
		$log = get_post_meta( $post_id, '_gl_ch_log', true );
		$log = is_array( $log ) ? $log : array();
	}
	return array_values(
		array_filter(
			gl_ch_active_channels( get_post_type( $post_id ) ),
			static function ( $c ) use ( $post_id, $log ) {
				return empty( $log[ $c['id'] ]['ok'] ) && ! gl_ch_legacy_sent( $post_id, $c );
			}
		)
	);
}

/** Has the item reached at least one channel? */
function gl_ch_missing_channels_ok( $log ) {
	return is_array( $log ) && array_filter( wp_list_pluck( $log, 'ok' ) );
}

function gl_ch_status_labels() {
	return array(
		'held'    => 'نگه داشته شد (ایراد پیش از ارسال)',
		'sent'    => 'ارسال شد',
		'partial' => 'ارسال ناقص',
		'failed'  => 'ناموفق',
		'queued'  => 'در صف ارسال',
		'skip'    => 'ارسال نمی‌شود',
		'legacy'  => 'ارسال‌شده (ماژول قبلی تلگرام)',
		'none'    => 'ارسال نشده',
	);
}

/* -------------------------------------------------------------------------
 * Posting window (Tehran time), spacing and the queue
 * ---------------------------------------------------------------------- */

function gl_ch_in_window( $ts ) {
	$s = gl_ch_settings();
	$h = (int) gl_ch_local( $ts )->format( 'G' );
	return $h >= (int) $s['win_start'] && $h < (int) $s['win_end'];
}

/** The timestamp itself inside the window, otherwise the next window start (+ a few random minutes). */
function gl_ch_window_slot( $ts ) {
	if ( gl_ch_in_window( $ts ) ) {
		return (int) $ts;
	}
	$s     = gl_ch_settings();
	$local = gl_ch_local( $ts );
	$start = $local->setTime( (int) $s['win_start'], 0 );
	if ( (int) $local->format( 'G' ) >= (int) $s['win_end'] ) {
		$start = $start->modify( '+1 day' );
	}
	return $start->getTimestamp() + wp_rand( 3, 20 ) * 60;
}

/**
 * Queue an item: after the delay, inside the window, at least «gap» minutes after the previous queued or sent
 * item (channel posts never come back to back).
 */
function gl_ch_queue( $post_id, $delay = null ) {
	$post_id = (int) $post_id;
	if ( wp_next_scheduled( 'gl_ch_send', array( $post_id ) ) ) {
		return wp_next_scheduled( 'gl_ch_send', array( $post_id ) );
	}
	$s    = gl_ch_settings();
	$gap  = 60 * (int) $s['gap'];
	$at   = time() + 60 * ( null === $delay ? (int) $s['delay'] : (int) $delay );
	$last = max( (int) get_option( 'gl_ch_last_slot', 0 ), (int) get_option( 'gl_ch_last_sent', 0 ) );
	if ( $last && $at < $last + $gap ) {
		$at = $last + $gap;
	}
	$at = gl_ch_window_slot( $at );
	update_option( 'gl_ch_last_slot', $at, false );
	wp_schedule_single_event( $at, 'gl_ch_send', array( $post_id ) );
	return $at;
}

/* Articles and products: queue on first publish. Customer-gallery posts are queued by inc/showcase on approval. */
add_action(
	'transition_post_status',
	static function ( $new, $old, $post ) {
		if ( 'publish' !== $new || 'publish' === $old || ! in_array( $post->post_type, array( 'post', 'product' ), true ) ) {
			return;
		}
		if ( wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) ) {
			return;
		}
		$s = gl_ch_settings();
		if ( ! $s['auto'] || ! gl_ch_active_channels( $post->post_type ) ) {
			return;
		}
		if ( empty( $s['since'] ) || strtotime( $post->post_date_gmt . ' UTC' ) < (int) $s['since'] - HOUR_IN_SECONDS ) {
			return; // Old items that are re-published are not sent automatically.
		}
		if ( '' !== $post->post_password || get_post_meta( $post->ID, '_gl_ch_skip', true ) || get_post_meta( $post->ID, '_gl_ch_log', true ) || get_post_meta( $post->ID, 'gl_tg_sent', true ) ) {
			return;
		}
		gl_ch_queue( $post->ID );
	},
	20,
	3
);

/* -------------------------------------------------------------------------
 * Gradual queue of older articles / products (off until an admin starts it)
 * ---------------------------------------------------------------------- */

function gl_ch_backlog() {
	$q = get_option( 'gl_ch_backlog', array() );
	return is_array( $q ) ? array_values( array_map( 'intval', $q ) ) : array();
}

/** Published articles / products that some active channel has not received yet (oldest first). */
function gl_ch_backlog_candidates( $types ) {
	$types = array_values( array_intersect( (array) $types, array( 'post', 'product' ) ) );
	if ( ! $types ) {
		return array();
	}
	$ids = get_posts(
		array(
			'post_type'        => $types,
			'post_status'      => 'publish',
			'has_password'     => false,
			'posts_per_page'   => 500,
			'orderby'          => 'date',
			'order'            => 'ASC',
			'fields'           => 'ids',
			'no_found_rows'    => true,
			'suppress_filters' => true,
		)
	);
	return array_values(
		array_filter(
			$ids,
			static function ( $id ) {
				return ! get_post_meta( $id, '_gl_ch_skip', true ) && in_array( gl_ch_post_status( $id ), array( 'none', 'failed', 'legacy', 'partial' ), true ) && gl_ch_missing_channels( $id );
			}
		)
	);
}

function gl_ch_backlog_build( $types ) {
	$ids = gl_ch_backlog_candidates( $types );
	update_option( 'gl_ch_backlog', $ids, false );
	return count( $ids );
}

function gl_ch_drip_set( $on ) {
	$s            = gl_ch_settings( true );
	$s['drip_on'] = $on ? 1 : 0;
	gl_ch_save_settings( $s );
}

/** Minutes between two queue posts: the window split by «posts per day», never below «gap». */
function gl_ch_drip_gap() {
	$s = gl_ch_settings();
	return max( (int) $s['gap'], (int) floor( ( (int) $s['win_end'] - (int) $s['win_start'] ) * 60 / max( 1, (int) $s['drip_day'] ) ) );
}

function gl_ch_drip_today() {
	$d = get_option( 'gl_ch_drip_count', array() );
	return is_array( $d ) && ( isset( $d['day'] ) ? $d['day'] : '' ) === gl_ch_local( time() )->format( 'Y-m-d' ) ? (int) $d['n'] : 0;
}

/** Earliest time the next queue post may go out. */
function gl_ch_drip_next() {
	$s = gl_ch_settings();
	if ( ! $s['drip_on'] || ! gl_ch_backlog() ) {
		return 0;
	}
	$at = max( time(), (int) get_option( 'gl_ch_last_sent', 0 ) + 60 * gl_ch_drip_gap() );
	if ( gl_ch_drip_today() >= (int) $s['drip_day'] ) {
		$at = max( $at, gl_ch_local( time() )->setTime( 0, 0 )->modify( '+1 day' )->getTimestamp() );
	}
	return gl_ch_window_slot( $at );
}

/** Every 15 minutes: send one queued item when the window, the spacing and the daily cap allow it. */
function gl_ch_drip_tick() {
	if ( function_exists( 'gl_ch_mirror_busy' ) && gl_ch_mirror_busy() ) {
		return; // the Bale mirror sends first, so both channels keep Telegram's order
	}
	$s = gl_ch_settings( true );
	if ( ! $s['drip_on'] || ! gl_ch_active_channels() || ! gl_ch_in_window( time() ) ) {
		return;
	}
	if ( time() < (int) get_option( 'gl_ch_last_sent', 0 ) + 60 * gl_ch_drip_gap() || gl_ch_drip_today() >= (int) $s['drip_day'] ) {
		return;
	}
	$next_new = (int) get_option( 'gl_ch_last_slot', 0 );
	if ( $next_new > time() && $next_new < time() + 60 * (int) $s['gap'] ) {
		return; // A new item waiting in its own slot goes first.
	}
	$queue = gl_ch_backlog();
	while ( $queue ) {
		$id = array_shift( $queue );
		update_option( 'gl_ch_backlog', $queue, false );
		if ( gl_ch_blocked_reason( $id ) || get_post_meta( $id, '_gl_ch_skip', true ) || ! gl_ch_missing_channels( $id ) ) { // already in every active channel
			continue;
		}
		gl_ch_dispatch( $id );
		update_option( 'gl_ch_drip_count', array( 'day' => gl_ch_local( time() )->format( 'Y-m-d' ), 'n' => gl_ch_drip_today() + 1 ), false );
		break;
	}
	if ( ! $queue ) {
		gl_ch_drip_set( false );
	}
}
add_action( 'gl_ch_drip', 'gl_ch_drip_tick' );

add_filter(
	'cron_schedules',
	static function ( $s ) {
		$s['gl_15min'] = array( 'interval' => 900, 'display' => 'Every 15 minutes (Gilllda)' );
		return $s;
	}
);
add_action(
	'init',
	static function () {
		if ( ! wp_next_scheduled( 'gl_ch_drip' ) ) {
			wp_schedule_event( time() + 300, 'gl_15min', 'gl_ch_drip' );
		}
	}
);

/* -------------------------------------------------------------------------
 * Checks, previews, chat-id finder
 * ---------------------------------------------------------------------- */

/**
 * Check a channel without posting: bot token, chat reachable, bot is an admin that may post.
 *
 * @return array( ok, msg )
 */
function gl_ch_check_channel( $c ) {
	if ( ! gl_ch_bot_ready( $c['net'] ) ) {
		return array( false, 'توکن ربات ' . gl_ch_networks()[ $c['net'] ] . ' وارد نشده است.' );
	}
	$me = gl_ch_call( $c['net'], 'getMe', new stdClass() );
	if ( ! $me[0] ) {
		return array( false, 'ربات پاسخ نداد: ' . $me[1] );
	}
	$bot  = isset( $me[2]['result']['username'] ) ? '@' . $me[2]['result']['username'] : 'ربات';
	$chat = gl_ch_call( $c['net'], 'getChat', array( 'chat_id' => $c['chat'] ) );
	if ( ! $chat[0] ) {
		return array( false, 'کانال ' . $c['chat'] . ' برای ' . $bot . ' در دسترس نیست: ' . $chat[1] . ' — ربات را مدیر (ادمین) کانال با اجازه ارسال پیام کنید.' );
	}
	$title = isset( $chat[2]['result']['title'] ) ? $chat[2]['result']['title'] : $c['chat'];
	if ( isset( $me[2]['result']['id'] ) ) {
		$mem = gl_ch_call( $c['net'], 'getChatMember', array( 'chat_id' => $c['chat'], 'user_id' => $me[2]['result']['id'] ) );
		if ( $mem[0] && isset( $mem[2]['result']['status'] ) ) {
			$st = $mem[2]['result']['status'];
			if ( ! in_array( $st, array( 'administrator', 'creator' ), true ) ) {
				return array( false, '«' . $title . '» پیدا شد اما ' . $bot . ' مدیر کانال نیست (وضعیت: ' . $st . ').' );
			}
			if ( isset( $mem[2]['result']['can_post_messages'] ) && ! $mem[2]['result']['can_post_messages'] ) {
				return array( false, $bot . ' در «' . $title . '» مدیر است اما اجازه ارسال پیام ندارد.' );
			}
		}
	}
	return array( true, 'اتصال برقرار است: ' . $bot . ' به «' . $title . '» دسترسی دارد.' );
}

/** Send an item to the admins' preview chat of a network (not to the public channels). */
function gl_ch_preview( $post_id, $net ) {
	$chat = gl_ch_settings()['preview'][ $net ];
	if ( ! $chat ) {
		return array( false, 'برای پیش‌نمایش، «Chat ID پیش‌نمایش» ' . gl_ch_networks()[ $net ] . ' را در بخش ربات‌ها وارد کنید.' );
	}
	$r = gl_ch_send_to( $post_id, $net, $chat );
	return array( $r[0], ( $r[0] ? 'پیش‌نمایش به ' . $chat . ' ارسال شد' : 'پیش‌نمایش ارسال نشد' ) . ' — ' . $r[1] );
}

/**
 * Chats that recently wrote to the bot (getUpdates) — to find a private chat / group id for previews.
 *
 * @return array( ok, msg, chats[] )
 */
function gl_ch_find_chats( $net ) {
	if ( ! gl_ch_bot_ready( $net ) ) {
		return array( false, 'ابتدا توکن ربات را ذخیره کنید.', array() );
	}
	$r = gl_ch_call( $net, 'getUpdates', array( 'limit' => 50 ) );
	if ( ! $r[0] ) {
		return array( false, $r[1], array() );
	}
	$chats = array();
	foreach ( (array) ( isset( $r[2]['result'] ) ? $r[2]['result'] : array() ) as $u ) {
		foreach ( array( 'message', 'channel_post', 'my_chat_member' ) as $k ) {
			if ( isset( $u[ $k ]['chat']['id'] ) ) {
				$ch                         = $u[ $k ]['chat'];
				$chats[ (string) $ch['id'] ] = trim( ( isset( $ch['title'] ) ? $ch['title'] : '' ) . ' ' . ( isset( $ch['first_name'] ) ? $ch['first_name'] : '' ) . ( isset( $ch['username'] ) ? ' @' . $ch['username'] : '' ) ) . ' (' . ( isset( $ch['type'] ) ? $ch['type'] : '' ) . ')';
			}
		}
	}
	return array( true, $chats ? 'پیدا شد' : 'پیامی پیدا نشد: به ربات «سلام» بدهید و دوباره امتحان کنید.', $chats );
}
