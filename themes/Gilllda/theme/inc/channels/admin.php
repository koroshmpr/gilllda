<?php
/**
 * Channels — dashboard «بازاریابی ← انتشار در کانال‌ها», the per-item box and the list column.
 *
 * One form: every button saves the settings first, then runs its action (check a channel, send, preview,
 * find chat ids, start / stop the gradual queue).
 *
 * @package bluebox
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'admin_menu',
	static function () {
		add_menu_page( 'بازاریابی گیلدا', 'بازاریابی گیلدا', 'manage_options', GL_MARKETING_MENU, 'gl_ch_settings_page', 'dashicons-megaphone', 56 );
		add_submenu_page( GL_MARKETING_MENU, 'انتشار در کانال‌های تلگرام و بله', 'انتشار در کانال‌ها', 'manage_options', GL_CH_PAGE, 'gl_ch_settings_page' );
	},
	9
);

/* -------------------------------------------------------------------------
 * Actions
 * ---------------------------------------------------------------------- */

add_action(
	'admin_post_gl_ch_save',
	static function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'دسترسی ندارید.' );
		}
		check_admin_referer( 'gl_ch_save' );
		$in = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification -- verified above.

		// Settings.
		$in['_form'] = 1;
		gl_ch_save_settings( gl_ch_sanitize_settings( $in ) );

		// Bots: a blank token keeps the stored one; «حذف» clears it.
		$bots = get_option( 'gl_ch_bots', array() );
		$bots = is_array( $bots ) ? $bots : array();
		foreach ( array_keys( gl_ch_networks() ) as $net ) {
			$row = isset( $in['bots'][ $net ] ) && is_array( $in['bots'][ $net ] ) ? $in['bots'][ $net ] : array();
			$cur = array_merge( array( 'token' => '', 'base' => '', 'relay_header' => 'X-Relay-Secret', 'relay_secret' => '' ), isset( $bots[ $net ] ) && is_array( $bots[ $net ] ) ? $bots[ $net ] : array() );
			$tok = isset( $row['token'] ) ? trim( sanitize_text_field( $row['token'] ) ) : '';
			if ( '' !== $tok ) {
				$cur['token'] = $tok;
			}
			if ( ! empty( $row['clear'] ) ) {
				$cur['token'] = '';
			}
			if ( isset( $row['base'] ) ) {
				$b           = esc_url_raw( trim( $row['base'] ), array( 'https', 'http' ) );
				$cur['base'] = untrailingslashit( $b ) === gl_ch_default_base( $net ) ? '' : untrailingslashit( $b );
			}
			if ( isset( $row['relay_header'] ) ) {
				$cur['relay_header'] = preg_replace( '/[^A-Za-z0-9-]/', '', $row['relay_header'] ) ? preg_replace( '/[^A-Za-z0-9-]/', '', $row['relay_header'] ) : 'X-Relay-Secret';
			}
			$sec = isset( $row['relay_secret'] ) ? trim( sanitize_text_field( $row['relay_secret'] ) ) : '';
			if ( '' !== $sec ) {
				$cur['relay_secret'] = $sec;
			}
			if ( ! empty( $row['relay_clear'] ) ) {
				$cur['relay_secret'] = '';
			}
			$bots[ $net ] = $cur;
		}
		update_option( 'gl_ch_bots', $bots, false );

		// Action.
		$do  = isset( $in['do'] ) ? sanitize_text_field( $in['do'] ) : 'save';
		$msg = array( true, 'تنظیمات ذخیره شد.' );
		$arg = '';
		if ( false !== strpos( $do, ':' ) ) {
			list( $do, $arg ) = explode( ':', $do, 2 );
		}
		switch ( $do ) {
			case 'check':
				$c   = gl_ch_channel( $arg );
				$r   = $c ? gl_ch_check_channel( $c ) : array( false, 'کانال پیدا نشد (اول ذخیره کنید).' );
				$msg = array( $r[0], ( $c ? $c['name'] . ': ' : '' ) . $r[1] );
				break;
			case 'chats':
				$r = gl_ch_find_chats( $arg );
				$t = $r[1];
				foreach ( $r[2] as $id => $label ) {
					$t .= ' | ' . $id . ' = ' . $label;
				}
				$msg = array( $r[0], gl_ch_networks()[ $arg ] . ': ' . $t );
				break;
			case 'send':
			case 'preview':
				$pid = isset( $in['manual_post'] ) ? absint( $in['manual_post'] ) : 0;
				if ( ! $pid || gl_ch_blocked_reason( $pid ) ) {
					$msg = array( false, $pid ? gl_ch_blocked_reason( $pid ) : 'یک مورد برای ارسال انتخاب کنید.' );
					break;
				}
				if ( 'preview' === $do ) {
					$msg = gl_ch_preview( $pid, $arg );
					break;
				}
				$only = isset( $in['manual_channel'] ) && '' !== $in['manual_channel'] ? sanitize_key( $in['manual_channel'] ) : null;
				$log  = gl_ch_dispatch( $pid, $only, true );
				$ok   = array_filter( wp_list_pluck( $log, 'ok' ) );
				$msg  = array(
					(bool) $ok,
					'«' . get_the_title( $pid ) . '»: ' . ( $log ? implode(
						' | ',
						array_map(
							static function ( $l ) {
								return $l['name'] . ' — ' . $l['msg'];
							},
							$log
						)
					) : 'هیچ کانال فعالی برای این نوع محتوا نیست.' ),
				);
				break;
			case 'backlog':
				$types = isset( $in['drip_types'] ) ? array_map( 'sanitize_key', (array) $in['drip_types'] ) : array( 'post' );
				$n     = gl_ch_backlog_build( $types );
				$msg   = array( true, 'صف ساخته شد: ' . gl_ch_n( $n ) . ' مورد.' );
				break;
			case 'drip_on':
				if ( ! gl_ch_backlog() ) {
					gl_ch_backlog_build( isset( $in['drip_types'] ) ? array_map( 'sanitize_key', (array) $in['drip_types'] ) : array( 'post' ) );
				}
				gl_ch_drip_set( true );
				$msg = array( true, 'ارسال تدریجی شروع شد (' . gl_ch_n( count( gl_ch_backlog() ) ) . ' مورد در صف).' );
				break;
			case 'drip_off':
				gl_ch_drip_set( false );
				$msg = array( true, 'ارسال تدریجی متوقف شد.' );
				break;
		}
		gl_ui_flash( 'ch', $msg[1], $msg[0] );
		wp_safe_redirect( gl_ch_settings_url() . ( 'save' !== $do ? '#ch-' . $do : '' ) );
		exit;
	}
);

/** «ارسال دوباره» from the item box / list (all active channels, forced). */
add_action(
	'admin_post_gl_ch_resend',
	static function () {
		$pid = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! $pid || ! current_user_can( 'edit_post', $pid ) ) {
			wp_die( 'دسترسی ندارید.' );
		}
		check_admin_referer( 'gl_ch_resend_' . $pid );
		$reason = gl_ch_blocked_reason( $pid );
		if ( ! $reason ) {
			gl_ch_dispatch( $pid, null, true );
		}
		wp_safe_redirect( add_query_arg( 'gl_ch_done', $reason ? 'blocked' : 'sent', get_edit_post_link( $pid, 'raw' ) ) );
		exit;
	}
);

/* -------------------------------------------------------------------------
 * Settings page
 * ---------------------------------------------------------------------- */

/** Recent items that can be sent manually. */
function gl_ch_manual_choices() {
	$out = array();
	foreach ( array_keys( gl_ch_types() ) as $type ) {
		$ids = get_posts(
			array(
				'post_type'      => $type,
				'post_status'    => 'publish',
				'posts_per_page' => 'gl_showcase' === $type ? 15 : 20,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		foreach ( $ids as $id ) {
			$out[ gl_ch_types()[ $type ] ][ $id ] = html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ) . ' — ' . gl_ch_status_labels()[ gl_ch_post_status( $id ) ];
		}
	}
	return $out;
}

/** Scheduled sends (soonest first). */
function gl_ch_upcoming( $n = 8 ) {
	$out = array();
	foreach ( (array) _get_cron_array() as $ts => $hooks ) {
		if ( isset( $hooks['gl_ch_send'] ) ) {
			foreach ( $hooks['gl_ch_send'] as $ev ) {
				$out[] = array( (int) $ts, (int) ( isset( $ev['args'][0] ) ? $ev['args'][0] : 0 ) );
			}
		}
	}
	usort(
		$out,
		static function ( $a, $b ) {
			return $a[0] - $b[0];
		}
	);
	return array_slice( $out, 0, $n );
}

/** Rendered message for the side preview (Telegram look). */
function gl_ch_preview_html( $post_id ) {
	$m   = gl_ch_compose( $post_id, 'telegram' );
	$img = $m['photos'] ? wp_get_attachment_image_url( $m['photos'][0], 'medium' ) : '';
	$out = '<div class="gl-ui-preview">';
	if ( $img ) {
		$out .= '<img src="' . esc_url( $img ) . '" alt="">' . ( count( $m['photos'] ) > 1 ? '<small class="muted">+ ' . esc_html( gl_ui_n( count( $m['photos'] ) - 1 ) ) . ' عکس دیگر (آلبوم)</small>' : '' );
	}
	$out .= wp_kses( $m['html'], array( 'b' => array(), 's' => array(), 'a' => array( 'href' => array() ) ) );
	if ( $m['buttons'] ) {
		$out .= '<div class="btns">';
		foreach ( $m['buttons'] as $row ) {
			foreach ( $row as $b ) {
				$out .= '<span>' . esc_html( $b['text'] ) . '</span>';
			}
		}
		$out .= '</div>';
	}
	return $out . '</div><p class="muted" style="font-size:12px;margin:6px 0 0">' . esc_html( gl_ui_n( $m['length'] ) ) . ' نویسه' . ( $m['photos'] ? ' · با عکس' : ' · بدون عکس' ) . '</p>';
}

function gl_ch_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$s       = gl_ch_settings( true );
	$bots    = gl_ch_bots();
	$nets    = gl_ch_networks();
	$types   = gl_ch_types();
	$active  = gl_ch_active_channels();
	$recent  = gl_ch_recent();
	$up      = gl_ch_upcoming();
	$legacy  = get_option( 'gl_ch_legacy_done' );
	$ready   = array_filter( array_map( 'gl_ch_bot_ready', array_combine( array_keys( $nets ), array_keys( $nets ) ) ) );
	$h       = static function ( $hour ) {
		return gl_ui_n( sprintf( '%02d:00', $hour ) );
	};
	$covered = array();
	foreach ( $active as $c ) {
		foreach ( (array) $c['types'] as $t ) {
			$covered[ $t ] = true;
		}
	}

	gl_ui_open(
		'انتشار در کانال‌های تلگرام و بله',
		'هر <b>مقاله</b> و <b>محصول تازه</b> و هر <b>تجربه تأییدشده مشتری</b> با عکس، متن کوتاه و دکمه لینک به سایت، خودکار در کانال‌هایی که اینجا تعریف می‌کنید منتشر می‌شود. هر کانال مشخص می‌کند چه محتوایی بگیرد.',
		'<a class="button" href="' . esc_url( admin_url( 'edit.php?post_type=gl_showcase' ) ) . '">تجربه‌های مشتریان</a>'
	);

	gl_ui_flash_print( 'ch' );
	if ( is_array( $legacy ) && ! empty( $legacy['msg'] ) && empty( $legacy['seen'] ) ) {
		echo gl_ui_note( esc_html( $legacy['msg'] ) . ' تنظیمات قبلی (توکن و کانال‌ها) به این صفحه منتقل شد.', $legacy['deleted'] ? 'ok' : 'warn', 'check' ); // phpcs:ignore
		$legacy['seen'] = 1;
		update_option( 'gl_ch_legacy_done', $legacy, false );
	}

	$next = $up ? $up[0][0] : 0;
	gl_ui_tiles(
		array(
			array( 'ارسال خودکار', $s['auto'] ? 'روشن' : 'خاموش', $s['auto'] ? 'ok' : 'warn', 'مقاله و محصول تازه' ),
			array( 'ربات‌های آماده', $ready ? implode( '، ', array_intersect_key( $nets, $ready ) ) : 'هیچ‌کدام', $ready ? 'ok' : 'bad', 'تلگرام / بله' ),
			array( 'کانال‌های فعال', gl_ch_n( count( $active ) ) . ' کانال', $active ? 'ok' : 'bad', implode( '، ', array_intersect_key( $types, $covered ) ) ),
			array( 'ساعت مجاز ارسال', $h( $s['win_start'] ) . ' تا ' . $h( $s['win_end'] ), null, 'فاصله ' . gl_ch_n( $s['gap'] ) . ' دقیقه' ),
			array( 'ارسال بعدی', $next ? wp_date( 'H:i', $next ) : '—', $next ? 'ok' : null, $next ? get_the_title( $up[0][1] ) : 'چیزی در صف نیست' ),
		)
	);
	gl_ui_steps(
		array(
			array( 'ربات بسازید', 'در تلگرام از @BotFather و در بله از @botfather یک ربات بسازید و توکن را در بخش ۱ وارد کنید.' ),
			array( 'ربات را ادمین کنید', 'ربات را در هر کانال <b>مدیر</b> با اجازه «ارسال پیام» کنید و کانال را در بخش ۲ اضافه کنید.' ),
			array( 'محتوا را انتخاب کنید', 'برای هر کانال تیک بزنید: مقاله، محصول یا گالری مشتریان.' ),
			array( 'خودکار منتشر می‌شود', 'هر مورد تازه چند دقیقه بعد، داخل ساعت مجاز و با فاصله از پست قبلی ارسال می‌شود.' ),
		)
	);

	$sample = get_posts( array( 'post_type' => array_keys( $types ), 'post_status' => 'publish', 'posts_per_page' => 1, 'fields' => 'ids', 'no_found_rows' => true ) );

	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'gl_ch_save' );
	// Default button for the Enter key (the first submit button in the form wins).
	echo '<button type="submit" name="do" value="save" tabindex="-1" aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden"></button>';
	echo '<input type="hidden" name="action" value="gl_ch_save"><div class="gl-ui-layout"><div class="gl-ui-main">';

	/* 1. Bots */
	gl_ui_card_open( 1, 'ربات‌ها', 'یک ربات برای هر پیام‌رسان کافی است؛ همان ربات در همه کانال‌های آن پیام‌رسان پست می‌گذارد. توکن هیچ‌جا کامل نمایش داده نمی‌شود؛ خالی گذاشتن فیلد یعنی همان توکن قبلی بماند.', 'ch-bots' );
	echo '<div class="gl-ui-grid2">';
	foreach ( $nets as $net => $label ) {
		$b = $bots[ $net ];
		echo '<div class="gl-ui-panel"><h3>ربات ' . esc_html( $label ) . ' ' . gl_ui_pill( $b['token'] ? 'توکن ' . gl_ch_mask( $b['token'] ) : 'توکن وارد نشده', $b['token'] ? 'ok' : 'bad' ) . '</h3>'; // phpcs:ignore
		echo '<p><label>توکن ربات<br><input type="password" class="w-full ltr" autocomplete="new-password" name="bots[' . esc_attr( $net ) . '][token]" placeholder="' . esc_attr( $b['token'] ? 'ذخیره شده — برای تغییر، توکن تازه را وارد کنید' : '123456789:AA…' ) . '"></label>';
		if ( $b['token'] ) {
			echo '<br><label><input type="checkbox" name="bots[' . esc_attr( $net ) . '][clear]" value="1"> حذف توکن</label>';
		}
		echo '</p><p><label>Chat ID پیش‌نمایش (شما یا گروه مدیران)<br><input type="text" class="w-full ltr" name="preview[' . esc_attr( $net ) . ']" value="' . esc_attr( $s['preview'][ $net ] ) . '" placeholder="123456789"></label><span class="gl-ui-help">پیش‌نمایش پیام‌ها و خبر «تجربه تازه مشتری» به این چت می‌رود. به ربات «سلام» بدهید و <button class="button button-small" name="do" value="chats:' . esc_attr( $net ) . '">پیدا کردن Chat ID</button> را بزنید.</span></p>';
		echo '<details class="gl-ui-how"><summary>آدرس API / رله' . ( 'telegram' === $net ? ' (برای سرور ایران)' : '' ) . '</summary>';
		echo '<p><label>آدرس API<br><input type="url" class="w-full ltr" name="bots[' . esc_attr( $net ) . '][base]" value="' . esc_attr( $b['base'] ? $b['base'] : gl_ch_default_base( $net ) ) . '"></label></p>';
		if ( 'telegram' === $net ) {
			echo '<p><label>نام هدر رمز رله<br><input type="text" class="regular-text ltr" name="bots[telegram][relay_header]" value="' . esc_attr( $b['relay_header'] ) . '"></label></p>';
			echo '<p><label>رمز مشترک رله ' . ( $b['relay_secret'] ? gl_ui_pill( 'ذخیره شده', 'ok' ) : '' ) . '<br><input type="password" class="regular-text ltr" autocomplete="new-password" name="bots[telegram][relay_secret]"></label>' . ( $b['relay_secret'] ? ' <label><input type="checkbox" name="bots[telegram][relay_clear]" value="1"> حذف</label>' : '' ) . '</p>'; // phpcs:ignore
			echo '<span class="gl-ui-help">اگر سرور سایت به api.telegram.org دسترسی ندارد، آدرس یک رله (مثلاً Cloudflare Worker که درخواست <code>/bot&lt;token&gt;/&lt;method&gt;</code> را به تلگرام می‌رساند) را وارد کنید. همان Worker پارس سوئیچ بورد هم قابل استفاده است. راهنما: CHANNELS.md.</span>';
		} else {
			echo '<span class="gl-ui-help">بله از سرورهای ایران در دسترس است و معمولاً تغییر این آدرس لازم نیست.</span>';
		}
		echo '</details></div>';
	}
	echo '</div>';
	gl_ui_card_close();

	/* 2. Channels */
	gl_ui_card_open( 2, 'کانال‌ها', 'شناسه کانال را به یکی از این شکل‌ها وارد کنید: <code>@username</code>، <code>t.me/username</code>، <code>ble.ir/username</code> یا شناسه عددی <code>-100…</code>. برای هر کانال مشخص کنید چه محتوایی بگیرد. «بررسی اتصال» چیزی منتشر نمی‌کند.', 'ch-channels' );
	echo '<div class="gl-ui-grid2" id="gl-ch-rows">';
	$rows   = $s['channels'];
	$rows[] = array( 'id' => '', 'net' => 'bale', 'chat' => '', 'name' => '', 'types' => array( 'gl_showcase' ), 'on' => 1, '_new' => 1 );
	foreach ( $rows as $i => $c ) {
		$new  = ! empty( $c['_new'] );
		$log  = null;
		foreach ( $recent as $r ) {
			if ( ! $new && $r['ch'] === $c['id'] ) {
				$log = $r;
				break;
			}
		}
		$base = 'channels[' . $i . ']';
		echo '<div class="gl-ui-panel' . ( ! $new && empty( $c['on'] ) ? ' is-off' : '' ) . '"' . ( $new ? ' style="border-style:dashed"' : '' ) . '>';
		echo '<h3><span>' . ( $new ? 'افزودن کانال تازه' : esc_html( $c['name'] ) ) . '</span>' . ( $new ? '' : gl_ui_switch( $base . '[on]', $c['on'], '', true ) ) . '</h3>'; // phpcs:ignore
		if ( $new ) {
			echo '<input type="hidden" name="' . esc_attr( $base ) . '[on]" value="1">';
		}
		echo '<input type="hidden" name="' . esc_attr( $base ) . '[id]" value="' . esc_attr( $c['id'] ) . '">';
		echo '<p class="gl-ui-inline"><select name="' . esc_attr( $base ) . '[net]">';
		foreach ( $nets as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $c['net'], $k, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select><input type="text" class="ltr" style="flex:1;min-width:140px" name="' . esc_attr( $base ) . '[chat]" value="' . esc_attr( $c['chat'] ) . '" placeholder="@gilllda_gallery"></p>';
		echo '<p><input type="text" class="w-full" name="' . esc_attr( $base ) . '[name]" value="' . esc_attr( $new ? '' : $c['name'] ) . '" placeholder="نام نمایشی، مثلاً «کانال گالری مشتریان»"></p>';
		echo '<div class="gl-ui-checks">';
		foreach ( $types as $t => $tl ) {
			echo '<label><input type="checkbox" name="' . esc_attr( $base ) . '[types][]" value="' . esc_attr( $t ) . '"' . checked( in_array( $t, (array) $c['types'], true ), true, false ) . '> ' . esc_html( $tl ) . '</label>';
		}
		echo '</div>';
		if ( ! $new ) {
			$url = gl_ch_channel_url( $c );
			echo '<p class="gl-ui-inline"><button class="button button-small" name="do" value="check:' . esc_attr( $c['id'] ) . '">بررسی اتصال</button>' . ( $url ? '<a class="button button-small" target="_blank" rel="noopener" href="' . esc_url( $url ) . '">باز کردن کانال</a>' : '' ) . ( ! gl_ch_bot_ready( $c['net'] ) ? gl_ui_pill( 'ربات ' . $nets[ $c['net'] ] . ' توکن ندارد', 'bad' ) : '' ) . '</p>'; // phpcs:ignore
			if ( $log ) {
				echo '<span class="gl-ui-help">آخرین ارسال: ' . esc_html( gl_ch_when( $log['t'] ) ) . ' — ' . ( $log['ok'] ? gl_ui_pill( 'موفق', 'ok' ) : gl_ui_pill( 'ناموفق', 'bad' ) . ' ' . esc_html( $log['msg'] ) ) . '</span>'; // phpcs:ignore
			}
			echo '<span class="gl-ui-help">برای حذف کانال، شناسه آن را پاک کنید و ذخیره کنید.</span>';
		} else {
			echo '<span class="gl-ui-help">مثلاً کانال تازه «گالری مشتریان» برای عکس‌هایی که خریداران می‌فرستند. پس از ذخیره، یک ردیف خالی تازه برای کانال بعدی ظاهر می‌شود.</span>';
		}
		echo '</div>';
	}
	echo '</div>';
	gl_ui_card_close();

	/* 3. Timing */
	gl_ui_card_open( 3, 'زمان ارسال', 'هیچ پستی بیرون از ساعت مجاز (به وقت تهران) ارسال نمی‌شود؛ مورد تازه‌ای که شب منتشر شود، صبح روز بعد می‌رود. دو پست کانال هیچ‌وقت پشت سر هم نمی‌آیند.', 'ch-time', gl_ui_switch( 'auto', $s['auto'], 'ارسال خودکار' ) );
	gl_ui_field( 'ساعت مجاز', '<span class="gl-ui-inline">از <input type="number" min="0" max="23" name="win_start" value="' . esc_attr( $s['win_start'] ) . '"> تا <input type="number" min="1" max="24" name="win_end" value="' . esc_attr( $s['win_end'] ) . '"></span>', 'پیش‌فرض ۹ تا ۲۲؛ مخاطب فروشگاه عصر و شب فعال‌تر است.' );
	gl_ui_field( 'فاصله بین دو پست', '<input type="number" min="5" max="600" name="gap" value="' . esc_attr( $s['gap'] ) . '"> دقیقه' );
	gl_ui_field( 'تأخیر پس از انتشار', '<input type="number" min="0" max="240" name="delay" value="' . esc_attr( $s['delay'] ) . '"> دقیقه', 'تا تصویر شاخص و متا کامل ذخیره شوند و اگر اشتباهی بود، فرصت اصلاح باشد.' );
	echo gl_ui_note( 'فقط مواردی که <b>پس از راه‌اندازی این بخش</b> منتشر شوند خودکار ارسال می‌شوند؛ مقاله‌ها و محصولات قدیمی را از بخش ۶ (صف تدریجی) یا ارسال دستی بفرستید.' ); // phpcs:ignore
	gl_ui_card_close();

	/* 4. Message */
	gl_ui_card_open( 4, 'متن پیام و دکمه‌ها', 'متن هر پیام خودکار از خود محتوا ساخته می‌شود (خلاصه مقاله، قیمت و رنگ محصول، حرف مشتری). اینجا دکمه‌ها و امضای پایین پیام را تنظیم کنید. برای هر مورد هم می‌توان در صفحه ویرایشش «متن کانال» اختصاصی نوشت.', 'ch-text' );
	gl_ui_field( 'دکمه مقاله', '<input type="text" class="regular-text" name="btn_post" value="' . esc_attr( $s['btn_post'] ) . '">' );
	gl_ui_field( 'دکمه محصول', '<input type="text" class="regular-text" name="btn_product" value="' . esc_attr( $s['btn_product'] ) . '">', 'اگر لندینگ محصول روشن باشد، دکمه به لندینگ می‌رود.' );
	gl_ui_field( 'دکمه‌های گالری', '<span class="gl-ui-inline"><input type="text" class="regular-text" name="btn_showcase" value="' . esc_attr( $s['btn_showcase'] ) . '"><input type="text" class="regular-text" name="btn_gallery" value="' . esc_attr( $s['btn_gallery'] ) . '"></span>', 'اولی به محصولی که مشتری خریده، دومی به صفحه گالری مشتریان.' );
	gl_ui_field( 'خط ارسال محصول', '<input type="text" class="large-text" name="ship_line" value="' . esc_attr( $s['ship_line'] ) . '">' );
	gl_ui_field( 'امضای پایین پیام', '<textarea name="footer" rows="2">' . esc_textarea( $s['footer'] ) . '</textarea>' );
	gl_ui_field( 'گزینه‌ها', '<div class="gl-ui-checks"><label><input type="checkbox" name="photo" value="1"' . checked( $s['photo'], 1, false ) . '> با عکس ارسال شود <small>عکس شاخص؛ برای گالری مشتریان همه عکس‌ها به‌صورت آلبوم</small></label><label><input type="checkbox" name="utm" value="1"' . checked( $s['utm'], 1, false ) . '> پارامتر UTM روی لینک‌ها <small>برای دیدن بازدید از هر کانال در گزارش‌ها</small></label></div>' );
	gl_ui_card_close();

	/* 5. Manual */
	gl_ui_card_open( 5, 'ارسال دستی و پیش‌نمایش', 'یک مورد را انتخاب کنید و پیش‌نمایشش را برای خودتان بفرستید، یا همین حالا در کانال(ها) منتشرش کنید (حتی اگر قبلاً ارسال شده باشد).', 'ch-send' );
	$choices = gl_ch_manual_choices();
	$sel     = '<select name="manual_post" style="max-width:100%"><option value="">— انتخاب کنید —</option>';
	foreach ( $choices as $group => $items ) {
		$sel .= '<optgroup label="' . esc_attr( $group ) . '">';
		foreach ( $items as $id => $label ) {
			$sel .= '<option value="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</option>';
		}
		$sel .= '</optgroup>';
	}
	$sel .= '</select>';
	gl_ui_field( 'مورد', $sel );
	$chs = '<select name="manual_channel"><option value="">همه کانال‌های فعالِ این نوع محتوا</option>';
	foreach ( $s['channels'] as $c ) {
		$chs .= '<option value="' . esc_attr( $c['id'] ) . '">' . esc_html( $c['name'] ) . '</option>';
	}
	$chs .= '</select>';
	gl_ui_field( 'کانال', $chs );
	$btns = '';
	foreach ( $nets as $net => $l ) {
		$btns .= '<button class="button" name="do" value="preview:' . esc_attr( $net ) . '">پیش‌نمایش در ' . esc_html( $l ) . '</button>';
	}
	gl_ui_field( '', '<span class="gl-ui-inline">' . $btns . '<button class="button button-primary" name="do" value="send" onclick="return confirm(\'همین حالا در کانال منتشر شود؟\')">ارسال در کانال</button></span>' );
	gl_ui_card_close();

	/* 6. Gradual queue */
	$queue = gl_ch_backlog();
	$dnext = gl_ch_drip_next();
	gl_ui_card_open( 6, 'ارسال تدریجی موارد قبلی', 'مقاله‌ها و محصولاتی که هنوز در کانال‌ها نیامده‌اند (مثلاً هیچ‌وقت در کانال بله نرفته‌اند) را آرام‌آرام بفرستید: هر روز چند مورد، با فاصله مساوی داخل ساعت مجاز. پیش‌فرض خاموش است.', 'ch-drip', $s['drip_on'] ? gl_ui_pill( 'در حال اجرا', 'ok' ) : gl_ui_pill( 'خاموش' ) );
	gl_ui_field( 'محتوا', '<div class="gl-ui-checks gl-ui-inline"><label><input type="checkbox" name="drip_types[]" value="post" checked> مقاله‌ها</label><label><input type="checkbox" name="drip_types[]" value="product"> محصولات</label></div>' );
	gl_ui_field( 'تعداد در روز', '<input type="number" min="1" max="12" name="drip_day" value="' . esc_attr( $s['drip_day'] ) . '">', 'فاصله هر دو ارسال: ' . gl_ch_n( gl_ch_drip_gap() ) . ' دقیقه.' );
	gl_ui_field(
		'صف',
		'<span class="gl-ui-inline">' . gl_ui_pill( gl_ch_n( count( $queue ) ) . ' مورد در صف' ) . ( $dnext ? gl_ui_pill( 'بعدی: ' . gl_ch_when( $dnext ), 'ok' ) : '' ) . '<button class="button" name="do" value="backlog">ساخت دوباره صف</button>' . ( $s['drip_on'] ? '<button class="button" name="do" value="drip_off">توقف</button>' : '<button class="button button-primary" name="do" value="drip_on">شروع ارسال تدریجی</button>' ) . '</span>'
	);
	gl_ui_card_close();

	/* 7. Log */
	gl_ui_card_open( 7, 'برنامه و گزارش ارسال‌ها', '', 'ch-log' );
	echo '<p class="gl-ui-sub">در صف</p>';
	if ( $up ) {
		echo '<table class="gl-ui-tbl"><tbody>';
		foreach ( $up as $u ) {
			echo '<tr><td>' . esc_html( gl_ch_when( $u[0] ) ) . '</td><td><a href="' . esc_url( (string) get_edit_post_link( $u[1] ) ) . '">' . esc_html( get_the_title( $u[1] ) ) . '</a></td><td class="muted">' . esc_html( isset( $types[ get_post_type( $u[1] ) ] ) ? $types[ get_post_type( $u[1] ) ] : '' ) . '</td></tr>';
		}
		echo '</tbody></table>';
	} else {
		echo '<p class="muted">چیزی در صف نیست.</p>';
	}
	echo '<p class="gl-ui-sub">ارسال‌های اخیر</p>';
	if ( $recent ) {
		echo '<table class="gl-ui-tbl"><thead><tr><th>زمان</th><th>مورد</th><th>کانال</th><th>نتیجه</th></tr></thead><tbody>';
		foreach ( array_slice( $recent, 0, 20 ) as $r ) {
			echo '<tr><td class="muted">' . esc_html( gl_ch_when( $r['t'] ) ) . '</td><td><a href="' . esc_url( (string) get_edit_post_link( $r['post'] ) ) . '">' . esc_html( $r['title'] ) . '</a></td><td>' . esc_html( $r['name'] ) . '</td><td>' . ( $r['ok'] ? gl_ui_pill( 'ارسال شد', 'ok' ) . ( $r['url'] ? ' <a target="_blank" rel="noopener" href="' . esc_url( $r['url'] ) . '">دیدن</a>' : '' ) : gl_ui_pill( 'ناموفق', 'bad' ) . ' <span class="muted">' . esc_html( $r['msg'] ) . '</span>' ) . '</td></tr>'; // phpcs:ignore
		}
		echo '</tbody></table>';
	} else {
		echo '<p class="muted">هنوز ارسالی انجام نشده است.</p>';
	}
	gl_ui_card_close();

	echo '</div><aside class="gl-ui-side">';
	echo '<div class="gl-ui-box gl-ui-save"><button class="button button-primary" name="do" value="save">ذخیره تنظیمات</button></div>';
	gl_ui_nav(
		array(
			array( 'ch-bots', 'ربات‌ها', $ready ? 'ok' : 'bad' ),
			array( 'ch-channels', 'کانال‌ها', $active ? 'ok' : 'bad' ),
			array( 'ch-time', 'زمان ارسال', $s['auto'] ? 'ok' : 'warn' ),
			array( 'ch-text', 'متن پیام', null ),
			array( 'ch-send', 'ارسال دستی', null ),
			array( 'ch-drip', 'صف تدریجی', $s['drip_on'] ? 'ok' : null ),
			array( 'ch-log', 'گزارش', null ),
		)
	);
	if ( $sample ) {
		echo '<div class="gl-ui-box"><h2>نمونه پیام</h2><p>بر پایه آخرین مورد منتشرشده: «' . esc_html( get_the_title( $sample[0] ) ) . '»</p>' . gl_ch_preview_html( $sample[0] ) . '</div>'; // phpcs:ignore
	}
	echo '</aside></div></form>';
	gl_ui_close();
}

/* -------------------------------------------------------------------------
 * Item box: status per channel, «ارسال نشود», custom text, «ارسال دوباره»
 * ---------------------------------------------------------------------- */

add_action(
	'add_meta_boxes',
	static function ( $type ) {
		if ( isset( gl_ch_types()[ $type ] ) ) {
			add_meta_box( 'gl-ch-box', 'انتشار در کانال‌ها', 'gl_ch_meta_box', $type, 'side', 'default' );
		}
	}
);

function gl_ch_meta_box( $post ) {
	wp_nonce_field( 'gl_ch_box', 'gl_ch_box_nonce' );
	$log    = get_post_meta( $post->ID, '_gl_ch_log', true );
	$log    = is_array( $log ) ? $log : array();
	$status = gl_ch_post_status( $post->ID );
	$chs    = gl_ch_active_channels( $post->post_type );
	echo '<p><b>' . esc_html( gl_ch_status_labels()[ $status ] ) . '</b>';
	$at = wp_next_scheduled( 'gl_ch_send', array( (int) $post->ID ) );
	if ( $at ) {
		echo '<br><small>' . esc_html( gl_ch_when( $at ) ) . '</small>';
	}
	echo '</p>';
	if ( $log ) {
		echo '<ul style="margin:0 0 8px">';
		foreach ( $log as $l ) {
			echo '<li>' . ( $l['ok'] ? '✅ ' : '⚠️ ' ) . esc_html( $l['name'] ) . ( ! empty( $l['url'] ) ? ' — <a target="_blank" rel="noopener" href="' . esc_url( $l['url'] ) . '">دیدن</a>' : '' ) . ( $l['ok'] ? '' : '<br><small>' . esc_html( $l['msg'] ) . '</small>' ) . '</li>';
		}
		echo '</ul>';
	}
	if ( ! $chs ) {
		echo '<p><small>هیچ کانال فعالی برای این نوع محتوا نیست. <a href="' . esc_url( gl_ch_settings_url() ) . '">تنظیم کانال‌ها</a></small></p>';
	}
	if ( 'gl_showcase' !== $post->post_type ) {
		echo '<p><label><input type="checkbox" name="gl_ch_skip" value="1"' . checked( (bool) get_post_meta( $post->ID, '_gl_ch_skip', true ), true, false ) . '> ارسال نشود</label></p>';
	}
	echo '<p><label for="gl_ch_text">متن کانال (اختیاری)</label><textarea id="gl_ch_text" name="gl_ch_text" rows="4" style="width:100%" placeholder="خالی = متن خودکار">' . esc_textarea( (string) get_post_meta( $post->ID, '_gl_ch_text', true ) ) . '</textarea></p>';
	if ( 'publish' === $post->post_status && $chs ) {
		echo '<p><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=gl_ch_resend&post=' . $post->ID ), 'gl_ch_resend_' . $post->ID ) ) . '" onclick="return confirm(\'همین حالا در همه کانال‌های مربوط ارسال شود؟\')">' . ( $log ? 'ارسال دوباره' : 'ارسال همین حالا' ) . '</a></p>';
	}
}

add_action(
	'save_post',
	static function ( $post_id ) {
		if ( ! isset( $_POST['gl_ch_box_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['gl_ch_box_nonce'] ) ), 'gl_ch_box' ) || ! current_user_can( 'edit_post', $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		$text = isset( $_POST['gl_ch_text'] ) ? trim( sanitize_textarea_field( wp_unslash( $_POST['gl_ch_text'] ) ) ) : '';
		if ( '' !== $text ) {
			update_post_meta( $post_id, '_gl_ch_text', mb_substr( $text, 0, 900 ) );
		} else {
			delete_post_meta( $post_id, '_gl_ch_text' );
		}
		if ( 'gl_showcase' !== get_post_type( $post_id ) ) {
			if ( ! empty( $_POST['gl_ch_skip'] ) ) {
				update_post_meta( $post_id, '_gl_ch_skip', 1 );
				wp_clear_scheduled_hook( 'gl_ch_send', array( (int) $post_id ) );
			} else {
				delete_post_meta( $post_id, '_gl_ch_skip' );
			}
		}
	},
	5
);

add_action(
	'admin_notices',
	static function () {
		if ( empty( $_GET['gl_ch_done'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$done = sanitize_key( $_GET['gl_ch_done'] ); // phpcs:ignore WordPress.Security.NonceVerification
		echo '<div class="notice ' . ( 'sent' === $done ? 'notice-success' : 'notice-warning' ) . ' is-dismissible"><p>' . ( 'sent' === $done ? 'ارسال به کانال‌ها انجام شد؛ نتیجه هر کانال در جعبه «انتشار در کانال‌ها» آمده است.' : 'این مورد قابل ارسال نیست (منتشر نشده، رمزدار، یا بدون اجازه انتشار).' ) . '</p></div>';
	}
);

/* List column «کانال‌ها». */
add_action(
	'admin_init',
	static function () {
		foreach ( array_keys( gl_ch_types() ) as $type ) {
			add_filter(
				'manage_' . $type . '_posts_columns',
				static function ( $cols ) {
					$cols['gl_ch'] = 'کانال‌ها';
					return $cols;
				},
				20
			);
			add_action(
				'manage_' . $type . '_posts_custom_column',
				static function ( $col, $post_id ) {
					if ( 'gl_ch' !== $col ) {
						return;
					}
					$st  = gl_ch_post_status( $post_id );
					$ico = array( 'sent' => '✅', 'partial' => '◐', 'failed' => '⚠️', 'queued' => '⏳', 'skip' => '—', 'legacy' => '✅', 'none' => '' );
					echo '<span title="' . esc_attr( gl_ch_status_labels()[ $st ] ) . '">' . esc_html( $ico[ $st ] . ' ' . gl_ch_status_labels()[ $st ] ) . '</span>';
				},
				10,
				2
			);
		}
	}
);
