<?php
/**
 * Dashboard: «بازاریابی ← استوری‌ها» (today's circles, optional settings, stats) and the «بنر استوری» box on
 * product / post edit screens. Everything here is optional: the rail builds itself without it.
 *
 * @package bluebox
 */

defined( 'ABSPATH' ) || exit;

const GL_ST_PAGE = 'gl-stories';
const GL_ST_CAP  = 'manage_woocommerce';

add_action(
	'admin_menu',
	static function () {
		$parent = defined( 'GL_MARKETING_MENU' ) ? GL_MARKETING_MENU : 'woocommerce';
		add_submenu_page( $parent, 'استوری‌های سایت', 'استوری‌ها', GL_ST_CAP, GL_ST_PAGE, 'gl_st_admin_page' );
	},
	16
);

function gl_st_admin_url( $args = array() ) {
	return add_query_arg( $args, admin_url( 'admin.php?page=' . GL_ST_PAGE ) );
}

/* -------------------------------------------------------------------------
 * Actions
 * ---------------------------------------------------------------------- */

add_action(
	'admin_post_gl_st_save',
	static function () {
		if ( ! current_user_can( GL_ST_CAP ) ) {
			wp_die( 'دسترسی ندارید.' );
		}
		check_admin_referer( 'gl_st_save' );
		$in  = isset( $_POST['st'] ) && is_array( $_POST['st'] ) ? wp_unslash( $_POST['st'] ) : array(); // phpcs:ignore
		$def = gl_st_settings_defaults();
		$s   = array( 'groups' => array() );
		foreach ( array_keys( $def['groups'] ) as $g ) {
			$s['groups'][ $g ] = empty( $in['groups'][ $g ] ) ? 0 : 1;
		}
		$s['posts']  = max( 1, min( 6, (int) ( $in['posts'] ?? 3 ) ) );
		$s['frames'] = max( 2, min( 6, (int) ( $in['frames'] ?? 4 ) ) );
		$s['max']    = max( 3, min( 20, (int) ( $in['max'] ?? 10 ) ) );
		$s['rank']   = empty( $in['rank'] ) ? 0 : 1;
		foreach ( array( 'pin', 'hide' ) as $k ) {
			$s[ $k ] = isset( $in[ $k ] ) && is_array( $in[ $k ] ) ? array_values( array_unique( array_filter( array_map( 'absint', $in[ $k ] ) ) ) ) : array();
		}
		$s['pin'] = array_values( array_diff( $s['pin'], $s['hide'] ) );
		update_option( 'gl_st_settings', $s, false );
		gl_st_flush();
		gl_st_purge_pages();
		gl_ui_flash( 'stories', 'تنظیمات ذخیره شد و استوری‌های امروز دوباره ساخته می‌شوند.' );
		wp_safe_redirect( gl_st_admin_url() . '#gl-st-set' );
		exit;
	}
);

add_action(
	'admin_post_gl_st_rebuild',
	static function () {
		if ( ! current_user_can( GL_ST_CAP ) ) {
			wp_die( 'دسترسی ندارید.' );
		}
		check_admin_referer( 'gl_st_rebuild' );
		gl_st_flush();
		gl_st_data();
		gl_st_purge_pages();
		gl_ui_flash( 'stories', 'استوری‌های امروز دوباره ساخته شد.' );
		wp_safe_redirect( gl_st_admin_url() );
		exit;
	}
);

add_action(
	'admin_post_gl_st_reset',
	static function () {
		if ( ! current_user_can( GL_ST_CAP ) ) {
			wp_die( 'دسترسی ندارید.' );
		}
		check_admin_referer( 'gl_st_reset' );
		delete_option( 'gl_st_stats' );
		gl_ui_flash( 'stories', 'آمار استوری‌ها صفر شد.' );
		wp_safe_redirect( gl_st_admin_url() . '#gl-st-stats' );
		exit;
	}
);

/* -------------------------------------------------------------------------
 * Screen
 * ---------------------------------------------------------------------- */

function gl_st_admin_css() {
	return '<style>
	.gl-st-prev{display:flex;flex-direction:column;gap:14px}
	.gl-st-row{display:flex;gap:14px;align-items:flex-start;padding-bottom:14px;border-bottom:1px solid #f1f2f4}
	.gl-st-row:last-child{border-bottom:0;padding-bottom:0}
	.gl-st-circle{flex:0 0 72px;text-align:center;font-size:12px;line-height:1.5;color:#102542}
	.gl-st-circle i{display:block;width:60px;height:60px;margin:0 auto 4px;border-radius:50%;padding:2px;background:linear-gradient(45deg,#9d0617,#e8a33d)}
	.gl-st-circle img,.gl-st-circle b{display:block;width:56px;height:56px;border-radius:50%;border:2px solid #fff;object-fit:cover;background:#102542}
	.gl-st-frames{display:flex;gap:8px;overflow-x:auto;padding-bottom:4px;min-width:0;flex:1}
	.gl-st-f{position:relative;flex:0 0 68px;height:120px;border-radius:12px;overflow:hidden;background:#102542;color:#fff;font-size:10px;line-height:1.5}
	.gl-st-f.is-cream{background:#f4ede4;color:#102542}.gl-st-f.is-rose{background:#9d0617}
	.gl-st-f img{width:100%;height:100%;object-fit:cover;display:block}
	.gl-st-f.is-product img,.gl-st-f.is-colors img{height:70%;object-fit:contain;background:#fff}
	.gl-st-f span{position:absolute;inset-inline:4px;bottom:4px;padding:2px 4px;border-radius:6px;background:rgba(16,37,66,.75);color:#fff;overflow:hidden;white-space:nowrap;text-overflow:ellipsis}
	.gl-st-f.is-text span{position:static;display:block;margin:8px 4px;background:none;white-space:normal}
	.gl-st-f em{position:absolute;top:4px;inset-inline-start:4px;padding:0 5px;border-radius:6px;background:#9d0617;color:#fff;font-style:normal}
	.gl-st-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:8px}
	.gl-st-grid label{display:flex;gap:6px;align-items:center}
	.gl-st-multi{width:100%;max-width:520px;min-height:150px}
	.gl-st-range{display:inline-flex;gap:4px}
	.gl-st-range a{padding:4px 12px;border-radius:999px;border:1px solid #dcdfe4;text-decoration:none;color:#102542}
	.gl-st-range a.is-on{background:#102542;border-color:#102542;color:#fff}
	.gl-st-tbl td.n,.gl-st-tbl th.n{text-align:center;white-space:nowrap}
	.gl-st-tbl tr.sub td{color:#646970;font-size:12px}
	.gl-st-tbl tr.sub td:first-child{padding-inline-start:28px}
	</style>';
}

function gl_st_admin_page() {
	if ( ! current_user_can( GL_ST_CAP ) ) {
		return;
	}
	$c      = gl_st_data();
	$set    = gl_st_settings();
	$range  = isset( $_GET['range'] ) && '30' === $_GET['range'] ? 30 : 7; // phpcs:ignore
	$report = gl_st_report( $range );
	$frames = 0;
	foreach ( $c['groups'] as $g ) {
		foreach ( $g['items'] as $it ) {
			$frames += count( $it['frames'] );
		}
	}
	$sum = array( 'o' => 0, 'd' => 0, 'v' => 0, 'c' => 0, 'n' => 0, 'r' => 0 );
	foreach ( $report as $row ) {
		foreach ( $sum as $k => $v ) {
			$sum[ $k ] += $row[ $k ];
		}
	}

	echo gl_st_admin_css(); // phpcs:ignore
	gl_ui_open(
		'استوری‌ها',
		'دایره‌های استوری صفحه اصلی و فروشگاه هر روز خودکار از تخفیف‌ها، محصولات تازه، مجله، عکس مشتری‌ها و همه کیف‌های موجود ساخته می‌شوند. این صفحه اختیاری است: برای دیدن، کنترل و آمار.',
		'<a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=gl_st_rebuild' ), 'gl_st_rebuild' ) ) . '">ساخت دوباره</a>'
	);
	gl_ui_flash_print( 'stories' );

	gl_ui_tiles(
		array(
			array( 'دایره‌های امروز', gl_ui_n( count( $c['groups'] ) ), 'ok', gl_ui_n( $frames ) . ' فریم · ساخته‌شده ' . wp_date( 'H:i', (int) ( $c['built'] ?? time() ) ) ),
			array( 'باز شدن (' . gl_ui_n( $range ) . ' روز)', gl_ui_n( number_format( $sum['o'] ) ), null, 'تا آخر دیده: ' . gl_st_pct( $sum['d'], $sum['o'] ) ),
			array( 'نرخ کلیک دکمه', gl_st_pct( $sum['c'], $sum['v'] ), null, gl_ui_n( number_format( $sum['c'] ) ) . ' کلیک' ),
			array( 'سفارش از استوری', gl_ui_n( number_format( $sum['n'] ) ), $sum['n'] ? 'ok' : null, $sum['r'] ? gl_ui_n( number_format( $sum['r'] ) ) . ' تومان' : 'کلیک روی دکمه تا ۷ روز' ),
		)
	);
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<input type="hidden" name="action" value="gl_st_save">
	<?php wp_nonce_field( 'gl_st_save' ); ?>
	<div class="gl-ui-layout"><div>
	<?php
	/* 1. Today */
	gl_ui_card_open( 1, 'استوری‌های امروز', 'به همان ترتیبی که بازدیدکننده می‌بیند (دیده‌شده‌ها در سایت به آخر می‌روند). نیمه‌شب و بعد از هر انتشار یا تغییر تخفیف خودکار نو می‌شود.', 'gl-st-today' );
	if ( ! $c['groups'] ) {
		echo gl_ui_note( 'امروز چیزی برای نمایش نیست: محصول موجودِ عکس‌دار یا مقاله‌ی با تصویر شاخص لازم است.', 'warn', 'warn' ); // phpcs:ignore
	}
	echo '<div class="gl-st-prev">';
	foreach ( $c['groups'] as $g ) {
		echo '<div class="gl-st-row"><div class="gl-st-circle"><i>' . ( $g['thumb'] ? '<img src="' . esc_url( $g['thumb'] ) . '" alt="">' : '<b></b>' ) . '</i>' . esc_html( $g['title'] ) . '</div><div class="gl-st-frames">';
		foreach ( $g['items'] as $it ) {
			foreach ( $it['frames'] as $f ) {
				echo gl_st_admin_frame( $f, $it['base'] ); // phpcs:ignore
			}
		}
		echo '</div></div>';
	}
	echo '</div>';
	gl_ui_card_close();

	/* 2. Stats */
	gl_ui_card_open(
		2,
		'آمار',
		'باز شدن: زدن روی دایره. تا آخر: همه فریم‌های دایره دیده شد. دیدن: هر محصول/مقاله یک‌بار در هر بازدید صفحه. کلیک: دکمه پایین استوری یا کشیدن به بالا. سفارش: سفارشی که تا ۷ روز بعد از کلیک ثبت شد (به مبلغ کل سفارش).',
		'gl-st-stats',
		'<span class="gl-st-range"><a href="' . esc_url( gl_st_admin_url( array( 'range' => 7 ) ) . '#gl-st-stats' ) . '" class="' . ( 7 === $range ? 'is-on' : '' ) . '">۷ روز</a><a href="' . esc_url( gl_st_admin_url( array( 'range' => 30 ) ) . '#gl-st-stats' ) . '" class="' . ( 30 === $range ? 'is-on' : '' ) . '">۳۰ روز</a></span>'
	);
	if ( ! $report ) {
		echo gl_ui_note( 'هنوز آماری ثبت نشده است. از اولین بازدید بعد از انتشار این نسخه شمارش شروع می‌شود.', '', 'info' ); // phpcs:ignore
	} else {
		echo '<table class="widefat striped gl-ui-tbl gl-st-tbl"><thead><tr><th>دایره</th><th class="n">باز شدن</th><th class="n">تا آخر</th><th class="n">دیدن</th><th class="n">کلیک</th><th class="n">نرخ کلیک</th><th class="n">سفارش</th><th class="n">فروش (تومان)</th></tr></thead><tbody>';
		foreach ( $report as $gid => $row ) {
			echo '<tr><td><b>' . esc_html( gl_st_label( $gid ) ) . '</b></td><td class="n">' . esc_html( gl_ui_n( number_format( $row['o'] ) ) ) . '</td><td class="n">' . esc_html( gl_st_pct( $row['d'], $row['o'] ) ) . '</td><td class="n">' . esc_html( gl_ui_n( number_format( $row['v'] ) ) ) . '</td><td class="n">' . esc_html( gl_ui_n( number_format( $row['c'] ) ) ) . '</td><td class="n">' . esc_html( gl_st_pct( $row['c'], $row['v'] ) ) . '</td><td class="n">' . esc_html( gl_ui_n( number_format( $row['n'] ) ) ) . '</td><td class="n">' . esc_html( gl_ui_n( number_format( $row['r'] ) ) ) . '</td></tr>';
			// Circles with several items (magazine, flash, new, campaigns, customers): one line each.
			if ( count( $row['items'] ) > 1 ) {
				uasort( $row['items'], static fn( $a, $b ) => $b['v'] <=> $a['v'] );
				foreach ( $row['items'] as $iid => $it ) {
					echo '<tr class="sub"><td>' . esc_html( gl_st_label( $gid, $iid ) ) . '</td><td></td><td></td><td class="n">' . esc_html( gl_ui_n( number_format( $it['v'] ) ) ) . '</td><td class="n">' . esc_html( gl_ui_n( number_format( $it['c'] ) ) ) . '</td><td class="n">' . esc_html( gl_st_pct( $it['c'], $it['v'] ) ) . '</td><td class="n">' . esc_html( gl_ui_n( number_format( $it['n'] ) ) ) . '</td><td class="n">' . esc_html( gl_ui_n( number_format( $it['r'] ) ) ) . '</td></tr>';
				}
			}
		}
		echo '</tbody></table>';
		echo '<p><a class="button-link button-link-delete" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=gl_st_reset' ), 'gl_st_reset' ) ) . '" onclick="return confirm(\'همه آمار استوری‌ها صفر شود؟\')">صفر کردن آمار</a></p>';
	}
	gl_ui_card_close();

		/* 3. Settings */
		gl_ui_card_open( 3, 'تنظیمات (اختیاری)', 'پیش‌فرض‌ها برای بیشتر روزها کافی‌اند؛ فقط اگر لازم شد عوض کنید.', 'gl-st-set' );
		$names = array(
			'special'  => 'ویژه (کمپین‌هایی که «نمایش در استوری» دارند)',
			'flash'    => 'تخفیف (تخفیف‌های زمان‌دار)',
			'new'      => 'تازه‌ها (۳۰ روز اخیر)',
			'mag'      => 'مجله',
			'cust'     => 'مشتری‌ها (گالری مشتری)',
			'products' => 'یک دایره برای هر کیف',
		);
		$sw = '<div class="gl-st-grid">';
		foreach ( $names as $k => $label ) {
			$sw .= gl_ui_switch( 'st[groups][' . $k . ']', $set['groups'][ $k ], $label );
		}
		$sw .= '</div>';
		gl_ui_field( 'دایره‌ها', $sw );
		gl_ui_field( 'مقاله در روز', '<input type="number" min="1" max="6" name="st[posts]" value="' . esc_attr( $set['posts'] ) . '">', 'هر روز مقاله‌های دیگری می‌آیند؛ تازه‌ها اول.' );
		gl_ui_field( 'فریم هر کیف', '<input type="number" min="2" max="6" name="st[frames]" value="' . esc_attr( $set['frames'] ) . '">', 'عکس اصلی + زاویه‌ها، رنگ‌ها، اندازه و عکس مشتری (کدام‌ها، هر روز فرق می‌کند).' );
		gl_ui_field( 'تعداد دایره کیف‌ها', '<input type="number" min="3" max="20" name="st[max]" value="' . esc_attr( $set['max'] ) . '">' );
		gl_ui_field( 'ترتیب هوشمند', gl_ui_switch( 'st[rank]', $set['rank'], 'کیف‌ها و مقاله‌هایی که بیشتر کلیک می‌خورند جلوتر بیایند' ), 'وقتی کیف یا مقاله‌ای در ۱۴ روز اخیر دست‌کم ۵۰ بار دیده شده باشد. یک در میان با چرخش روزانه، تا بقیه هم دیده شوند. تخفیف‌دارها و تازه‌ها همیشه اول‌اند.' );

		$products = function_exists( 'gl_pr_product_options' ) ? gl_pr_product_options() : array();
		$posts    = array();
		foreach ( get_posts( array( 'numberposts' => 120, 'post_status' => 'publish', 'fields' => 'ids' ) ) as $pid ) {
			$posts[ $pid ] = get_the_title( $pid );
		}
		foreach ( array( 'pin' => array( 'همیشه اول', 'این کیف‌ها و مقاله‌ها هر روز می‌آیند و جلوترند (Ctrl/⌘ برای چند انتخاب).' ), 'hide' => array( 'هرگز نشان نده', 'مثلاً کیفی که عکس خوبی ندارد یا مقاله‌ای قدیمی.' ) ) as $k => $meta ) {
			$h = '<select name="st[' . $k . '][]" multiple class="gl-st-multi"><optgroup label="کیف‌ها">';
			foreach ( $products as $pid => $name ) {
				$h .= '<option value="' . esc_attr( $pid ) . '"' . selected( in_array( (int) $pid, $set[ $k ], true ), true, false ) . '>' . esc_html( $name ) . '</option>';
			}
			$h .= '</optgroup><optgroup label="مقاله‌ها">';
			foreach ( $posts as $pid => $name ) {
				$h .= '<option value="' . esc_attr( $pid ) . '"' . selected( in_array( (int) $pid, $set[ $k ], true ), true, false ) . '>' . esc_html( $name ) . '</option>';
			}
			$h .= '</optgroup></select>';
			gl_ui_field( $meta[0], $h, $meta[1] );
		}
		gl_ui_card_close();
		?>
		</div>
		<aside class="gl-ui-side">
			<div class="gl-ui-box gl-ui-save">
				<h2>ذخیره</h2>
				<p>بعد از ذخیره، استوری‌های امروز با تنظیمات تازه ساخته می‌شوند.</p>
				<p><button class="button button-primary">ذخیره تنظیمات</button></p>
			</div>
			<div class="gl-ui-box">
				<h2>بنر و کمپین</h2>
				<p>برای هر کیف یا مقاله می‌توانید در صفحه ویرایشش یک «بنر استوری» عمودی (۹:۱۶، مثلاً ۱۰۸۰×۱۹۲۰) بگذارید؛ اولین فریم آن می‌شود.</p>
				<?php if ( defined( 'GL_PR_PAGE' ) ) : ?>
					<p>کمپین‌ها با کلید «نمایش در استوری» تا وقتی در جریان‌اند دایره «ویژه» را می‌سازند. <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . GL_PR_PAGE ) ); ?>">کمپین‌ها ←</a></p>
				<?php endif; ?>
				<p>لینک مستقیم یک دایره (برای کانال‌ها): <code dir="ltr"><?php echo esc_html( home_url( '/#story-mag' ) ); ?></code></p>
			</div>
		</aside>
	</div>
	</form>
	<?php
	gl_ui_close();
}

function gl_st_pct( $a, $b ) {
	return $b ? gl_ui_n( round( $a / $b * 100, 1 ) ) . '٪' : '—';
}

/** Small frame thumbnail for the preview. */
function gl_st_admin_frame( $f, $base ) {
	$type = $f['type'] ?? 'product';
	$cls  = 'gl-st-f is-' . $type . ( ! empty( $f['look'] ) ? ' is-' . $f['look'] : '' );
	$img  = $f['img'] ?? ( ! empty( $f['grid'] ) ? $f['grid'][0] : '' );
	$text = $f['tag'] ?? ( $f['title'] ?? ( $base['title'] ?? '' ) );
	$h    = '<div class="' . esc_attr( $cls ) . '" title="' . esc_attr( trim( ( $f['tag'] ?? '' ) . ' ' . ( $f['text'] ?? '' ) ) ) . '">';
	if ( 'banner' === $type ) {
		$h .= '<em>بنر</em>';
	} elseif ( 'video' === $type ) {
		$h .= '<em>ویدیو</em>';
	}
	if ( $img && 'text' !== $type ) {
		$h .= '<img src="' . esc_url( $img ) . '" alt="" loading="lazy">';
	}
	if ( $text && ! in_array( $type, array( 'banner', 'video' ), true ) ) {
		$h .= '<span>' . esc_html( $text ) . '</span>';
	}
	return $h . '</div>';
}

/* -------------------------------------------------------------------------
 * «بنر استوری» box (products and posts)
 * ---------------------------------------------------------------------- */

add_action(
	'add_meta_boxes',
	static function ( $type ) {
		if ( in_array( $type, array( 'product', 'post' ), true ) ) {
			add_meta_box( 'gl-st-banner', 'product' === $type ? 'بنر و ویدیو استوری (اختیاری)' : 'بنر استوری (اختیاری)', 'gl_st_banner_box', $type, 'side', 'low' );
		}
	}
);

add_action(
	'admin_enqueue_scripts',
	static function ( $hook ) {
		$screen = get_current_screen();
		if ( in_array( $hook, array( 'post.php', 'post-new.php' ), true ) && $screen && in_array( $screen->post_type, array( 'product', 'post' ), true ) ) {
			wp_enqueue_media();
		}
	}
);

function gl_st_banner_box( $post ) {
	$id  = (int) get_post_meta( $post->ID, 'gl_st_banner', true );
	$src = $id ? wp_get_attachment_image_url( $id, 'medium' ) : '';
	wp_nonce_field( 'gl_st_banner', 'gl_st_banner_nonce' );
	?>
	<div class="gl-st-bn" data-gl-st-bn>
		<input type="hidden" name="gl_st_banner" value="<?php echo esc_attr( $id ? $id : '' ); ?>">
		<div class="gl-st-bn__img" style="aspect-ratio:9/16;max-width:150px;margin:0 auto 8px;border-radius:12px;overflow:hidden;background:#f0f0f1;<?php echo $src ? '' : 'display:none'; ?>"><img src="<?php echo esc_url( $src ); ?>" alt="" style="width:100%;height:100%;object-fit:cover;display:block"></div>
		<p style="display:flex;gap:8px;justify-content:center;margin:0 0 8px">
			<button type="button" class="button" data-pick><?php echo $id ? 'عوض کردن' : 'انتخاب تصویر'; ?></button>
			<button type="button" class="button-link button-link-delete" data-clear <?php echo $id ? '' : 'hidden'; ?>>حذف</button>
		</p>
		<p class="description">تصویر عمودی ۹:۱۶ (مثلاً ۱۰۸۰×۱۹۲۰) با طرح کامل. اگر بگذارید، اولین فریم استوری این <?php echo 'product' === $post->post_type ? 'کیف' : 'مقاله'; ?> می‌شود و دکمه پایینش به همین صفحه می‌رود. خالی = بدون تغییر.</p>
	</div>
	<script>
	(function(){var b=document.querySelector('[data-gl-st-bn]');if(!b)return;var i=b.querySelector('input'),w=b.querySelector('.gl-st-bn__img'),im=w.querySelector('img'),p=b.querySelector('[data-pick]'),c=b.querySelector('[data-clear]'),f;
	p.addEventListener('click',function(){if(!window.wp||!wp.media)return;if(!f){f=wp.media({title:'بنر استوری (۹:۱۶)',button:{text:'استفاده'},library:{type:'image'},multiple:false});f.on('select',function(){var a=f.state().get('selection').first().toJSON();i.value=a.id;im.src=(a.sizes&&(a.sizes.medium||a.sizes.large||a.sizes.full)||a).url;w.style.display='';c.hidden=false;p.textContent='عوض کردن';});}f.open();});
	c.addEventListener('click',function(){i.value='';w.style.display='none';c.hidden=true;p.textContent='انتخاب تصویر';});})();
	</script>
	<?php
	$pin_until = (string) get_post_meta( $post->ID, 'gl_st_pin_until', true );
	$until     = (string) get_post_meta( $post->ID, 'gl_st_until', true );
	?>
	<hr>
	<p><strong>زمان در استوری (برای مناسبت‌ها)</strong></p>
	<p><label>اول بیاید تا (همین روز هم):<br><input type="text" name="gl_st_pin_until" value="<?php echo esc_attr( gl_st_day_to_input( $pin_until ) ); ?>" placeholder="۱۴۰۵/۰۹/۳۰" dir="ltr" style="width:100%"></label></p>
	<p><label>بعد از این روز دیگر در استوری نیاید:<br><input type="text" name="gl_st_until" value="<?php echo esc_attr( gl_st_day_to_input( $until ) ); ?>" placeholder="۱۴۰۵/۰۹/۳۰" dir="ltr" style="width:100%"></label></p>
	<p class="description">تاریخ شمسی. مثلاً مقاله یلدا: هر دو را ۳۰ آذر بگذارید تا امشب اول باشد و از فردا پیشنهاد نشود. خالی = همیشه، بدون اولویت.</p>
	<?php
	if ( 'product' !== $post->post_type ) {
		return;
	}
	$vids = array_filter( array_map( 'absint', explode( ',', (string) get_post_meta( $post->ID, 'gl_st_video', true ) ) ) );
	?>
	<hr>
	<div data-gl-st-vid>
		<p><strong>ویدیو استوری</strong></p>
		<input type="hidden" name="gl_st_video" value="<?php echo esc_attr( implode( ',', $vids ) ); ?>">
		<ol class="gl-st-vid__list" style="margin:0 1.5em 8px 0">
			<?php foreach ( $vids as $vid ) : ?>
				<li><?php echo esc_html( basename( (string) get_attached_file( $vid ) ) ); ?></li>
			<?php endforeach; ?>
		</ol>
		<p style="display:flex;gap:8px;justify-content:center;margin:0 0 8px">
			<button type="button" class="button" data-add>افزودن ویدیو</button>
			<button type="button" class="button-link button-link-delete" data-clear <?php echo $vids ? '' : 'hidden'; ?>>حذف همه</button>
		</p>
		<p class="description">MP4 عمودی ۹:۱۶، زیر ۵ مگابایت. ویدیوها به همین ترتیب اول استوری این کیف پخش می‌شوند (بی‌صدا شروع می‌شوند؛ اگر صدا داشته باشند دکمه صدا نشان داده می‌شود). اگر لندینگ روشن باشد، دکمه زیر ویدیو «دیدن سه‌بعدی» می‌شود.</p>
	</div>
	<script>
	(function(){var b=document.querySelector('[data-gl-st-vid]');if(!b)return;var i=b.querySelector('input'),l=b.querySelector('ol'),a=b.querySelector('[data-add]'),c=b.querySelector('[data-clear]'),f;
	a.addEventListener('click',function(){if(!window.wp||!wp.media)return;if(!f){f=wp.media({title:'ویدیو استوری (۹:۱۶)',button:{text:'افزودن'},library:{type:'video'},multiple:false});f.on('select',function(){var v=f.state().get('selection').first().toJSON();var ids=i.value?i.value.split(','):[];if(ids.indexOf(String(v.id))>-1)return;ids.push(v.id);i.value=ids.join(',');var li=document.createElement('li');li.textContent=v.filename||v.title;l.appendChild(li);c.hidden=false;});}f.open();});
	c.addEventListener('click',function(){i.value='';l.textContent='';c.hidden=true;});})();
	</script>
	<?php
}

add_action(
	'save_post',
	static function ( $post_id, $post ) {
		if ( ! in_array( $post->post_type, array( 'product', 'post' ), true ) || ! isset( $_POST['gl_st_banner_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['gl_st_banner_nonce'] ) ), 'gl_st_banner' ) || ! current_user_can( 'edit_post', $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		$aid = isset( $_POST['gl_st_banner'] ) ? absint( $_POST['gl_st_banner'] ) : 0;
		if ( $aid && wp_attachment_is_image( $aid ) ) {
			if ( (int) get_post_meta( $post_id, 'gl_st_banner', true ) !== $aid ) {
				update_post_meta( $post_id, 'gl_st_banner', $aid );
			}
		} elseif ( get_post_meta( $post_id, 'gl_st_banner', true ) ) {
			delete_post_meta( $post_id, 'gl_st_banner' );
		}
		foreach ( array( 'gl_st_pin_until', 'gl_st_until' ) as $key ) {
			if ( ! isset( $_POST[ $key ] ) ) {
				continue;
			}
			$day = gl_st_input_to_day( sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) );
			if ( (string) get_post_meta( $post_id, $key, true ) !== $day ) {
				$day ? update_post_meta( $post_id, $key, $day ) : delete_post_meta( $post_id, $key );
			}
		}
		if ( 'product' === $post->post_type && isset( $_POST['gl_st_video'] ) ) {
			$ids = array();
			foreach ( array_filter( array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_POST['gl_st_video'] ) ) ) ) ) as $vid ) {
				if ( 0 === strpos( (string) get_post_mime_type( $vid ), 'video/' ) ) {
					$ids[] = $vid;
				}
			}
			$val = implode( ',', array_unique( $ids ) );
			if ( (string) get_post_meta( $post_id, 'gl_st_video', true ) !== $val ) {
				$val ? update_post_meta( $post_id, 'gl_st_video', $val ) : delete_post_meta( $post_id, 'gl_st_video' );
			}
		}
	},
	10,
	2
);

/** Stored Gregorian day (Y-m-d) → Jalali «Y/m/d» for the box (Gregorian if the promo helpers are missing). */
function gl_st_day_to_input( $day ) {
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) ) {
		return '';
	}
	if ( function_exists( 'gl_pr_split_date' ) ) {
		return gl_pr_split_date( ( new DateTimeImmutable( $day . ' 12:00', wp_timezone() ) )->getTimestamp() )[0];
	}
	return $day;
}

/** Jalali or Gregorian date typed in the box → Gregorian site day (Y-m-d), '' when empty / invalid. */
function gl_st_input_to_day( $in ) {
	$in = trim( (string) $in );
	if ( '' === $in ) {
		return '';
	}
	$ts = function_exists( 'gl_pr_parse_date' ) ? gl_pr_parse_date( $in, '12:00' ) : strtotime( $in . ' 12:00' );
	return $ts ? ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( wp_timezone() )->format( 'Y-m-d' ) : ''; // not wp_date(): Jalali with the Persian-date plugin
}
