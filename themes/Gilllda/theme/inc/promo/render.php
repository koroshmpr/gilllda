<?php
/**
 * Promo front end: top bar (wp_body_open), popups (wp_footer), banner slots (do_action( 'gl_promo_slot', $slot )),
 * timers, coupon hand-over (?glc=CODE) and the stats endpoint.
 *
 * The server only pre-filters (status, page, audience by login, finished schedules); the browser decides the
 * rest (schedule at this second, device, new / returning visitor, frequency, trigger), so a cached page stays
 * correct. Elements that are not live at render time are printed with `hidden`.
 *
 * @package bluebox
 */

defined( 'ABSPATH' ) || exit;

/* -------------------------------------------------------------------------
 * Context
 * ---------------------------------------------------------------------- */

/** Page kinds of the current request (for targeting). */
function gl_pr_page_kinds() {
	static $kinds = null;
	if ( null !== $kinds ) {
		return $kinds;
	}
	$kinds = array();
	$woo   = function_exists( 'is_woocommerce' );
	if ( function_exists( 'gl_is_landing' ) && gl_is_landing() ) {
		$kinds[] = 'landing';
		return $kinds;
	}
	if ( is_front_page() ) {
		$kinds[] = 'home';
	}
	if ( $woo && ( is_shop() || is_product_taxonomy() ) ) {
		$kinds[] = 'shop';
	}
	if ( $woo && is_product() ) {
		$kinds[] = 'product';
	}
	if ( $woo && is_cart() ) {
		$kinds[] = 'cart';
	}
	if ( is_home() || is_singular( 'post' ) || is_category() || is_tag() || is_author() ) {
		$kinds[] = 'blog';
	}
	if ( ! $kinds && is_page() ) {
		$kinds[] = 'pages';
	}
	return $kinds;
}

/** Pages where nothing promotional is shown. */
function gl_pr_quiet_page() {
	if ( is_admin() || wp_doing_ajax() || is_feed() || is_embed() || is_404() ) {
		return true;
	}
	if ( function_exists( 'is_checkout' ) && ( is_checkout() || is_account_page() ) ) {
		return true;
	}
	if ( function_exists( 'gl_sc_is_form' ) && gl_sc_is_form() ) {
		return true;
	}
	if ( is_page_template( 'login.php' ) || is_page( 'login' ) ) {
		return true;
	}
	return (bool) apply_filters( 'gl_promo_quiet_page', false );
}

/** Admin preview of one campaign: ?glp_preview=ID (forced on, no trigger / frequency). */
function gl_pr_preview_id() {
	if ( empty( $_GET['glp_preview'] ) || ! current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		return '';
	}
	return preg_replace( '/[^a-z0-9]/', '', strtolower( wp_unslash( $_GET['glp_preview'] ) ) ); // phpcs:ignore
}

/** Campaigns of a type that may appear on this request. */
function gl_pr_candidates( $type, $slot = '' ) {
	$preview = gl_pr_preview_id();
	$set     = gl_pr_settings();
	$out     = array();
	if ( ! $preview && ( ! $set['on'] || gl_pr_quiet_page() ) ) {
		return $out;
	}
	$kinds   = gl_pr_page_kinds();
	$admin   = current_user_can( 'manage_options' );
	$logged  = is_user_logged_in();
	foreach ( gl_pr_campaigns() as $c ) {
		if ( $c['type'] !== $type || ( $slot && $c['slot'] !== $slot ) ) {
			continue;
		}
		if ( $preview ) {
			if ( $c['id'] === $preview ) {
				$out[] = $c;
			}
			continue;
		}
		if ( 'off' === $c['status'] || ( 'test' === $c['status'] && ! $admin ) ) {
			continue;
		}
		$st = gl_pr_campaign_state( $c );
		if ( $st['over'] ) {
			continue;
		}
		if ( ( 'guest' === $c['audience'] && $logged ) || ( 'user' === $c['audience'] && ! $logged ) ) {
			continue;
		}
		// Page targeting (banners are placed by slot; landing pages only when chosen explicitly).
		if ( 'banner' !== $type ) {
			$pages = $c['pages'];
			if ( in_array( 'landing', $kinds, true ) ) {
				if ( ! in_array( 'landing', $pages, true ) ) {
					continue;
				}
			} elseif ( ! in_array( 'all', $pages, true ) && ! array_intersect( $pages, $kinds ) ) {
				continue;
			}
		}
		if ( $c['products'] && in_array( 'product', $kinds, true ) && ! in_array( (int) get_queried_object_id(), $c['products'], true ) ) {
			continue;
		}
		$out[] = $c;
	}
	return $out;
}

/* -------------------------------------------------------------------------
 * Pieces
 * ---------------------------------------------------------------------- */

/**
 * Countdown markup (driven by js/promo.js).
 *
 * @param array $sched Schedule (core.php).
 * @param array $o     variant (card|single|landing|bar|popup|banner|amazing), label, soon (label before the start; ''
 *                     = hidden until it starts), info (line under the clock), reload (reload the page when it ends).
 */
function gl_pr_timer_html( $sched, $o = array() ) {
	$o     = array_merge( array( 'variant' => 'popup', 'label' => '', 'soon' => '', 'info' => '', 'reload' => false, 'pct' => 0 ), $o );
	$st    = gl_pr_sched_state( $sched );
	$state = $st['on'] && $st['end'] ? 'on' : ( $o['soon'] && $st['next'] ? 'soon' : 'off' );
	$cfg   = array(
		's'      => gl_pr_sched_js( $sched ),
		'soon'   => $o['soon'] ? 1 : 0,
		'reload' => $o['reload'] ? 1 : 0,
	);
	$units = array(
		'd' => 'روز',
		'h' => 'ساعت',
		'm' => 'دقیقه',
		's' => 'ثانیه',
	);
	$clock = '';
	foreach ( $units as $k => $u ) {
		$clock .= '<span class="glt-u glt-u-' . $k . '"><b data-u="' . $k . '">' . ( 'd' === $k ? '۰' : '۰۰' ) . '</b><small>' . $u . '</small></span>';
	}
	$icon = '<svg class="glt-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="13" r="8"/><path d="M12 9v4l2.5 2.5M9 2h6"/></svg>';
	ob_start();
	?>
	<div class="glt glt--<?php echo esc_attr( $o['variant'] ); ?>" data-glt="<?php echo esc_attr( wp_json_encode( $cfg ) ); ?>" data-state="<?php echo esc_attr( $state ); ?>"<?php echo 'off' === $state ? ' hidden' : ''; ?> role="timer" aria-live="off">
		<span class="glt-label">
			<?php echo $icon; // phpcs:ignore ?>
			<span class="glt-l-on"><?php echo esc_html( $o['label'] ); ?></span>
			<?php if ( $o['soon'] ) : ?><span class="glt-l-soon"><?php echo esc_html( $o['soon'] ); ?></span><?php endif; ?>
			<?php if ( $o['pct'] && 'card' === $o['variant'] ) : ?><span class="glt-pct"><?php echo esc_html( gl_pr_fa( $o['pct'] ) ); ?>٪</span><?php endif; ?>
		</span>
		<span class="glt-clock" dir="ltr"><?php echo $clock; // phpcs:ignore ?></span>
		<?php if ( $o['info'] ) : ?><span class="glt-info"><?php echo esc_html( $o['info'] ); ?></span><?php endif; ?>
		<span class="glt-done" hidden>این پیشنهاد تمام شد</span>
	</div>
	<?php
	return trim( ob_get_clean() );
}

/** <img> / <picture> of a campaign (mobile image from 1023 px down). */
function gl_pr_picture( $c, $size = 'large', $attr = array() ) {
	$id = $c['image'] ? $c['image'] : $c['image_m'];
	if ( ! $id ) {
		return '';
	}
	$attr = array_merge(
		array(
			'class'    => 'glp-img',
			'loading'  => 'lazy',
			'decoding' => 'async',
			'alt'      => $c['title'] ? $c['title'] : $c['name'],
		),
		$attr
	);
	$img  = wp_get_attachment_image( $id, $size, false, $attr );
	if ( ! $img ) {
		return '';
	}
	if ( $c['image_m'] && $c['image'] && $c['image_m'] !== $c['image'] ) {
		$src    = wp_get_attachment_image_url( $c['image_m'], 'large' );
		$srcset = wp_get_attachment_image_srcset( $c['image_m'], 'large' );
		return '<picture><source media="(max-width: 1023px)" srcset="' . esc_attr( $srcset ? $srcset : $src ) . '" sizes="100vw">' . $img . '</picture>';
	}
	return $img;
}

/** Coupon box with copy button. */
function gl_pr_coupon_html( $c ) {
	if ( ! $c['coupon'] ) {
		return '';
	}
	return '<div class="glp-coupon"><span class="glp-coupon-l">کد تخفیف</span><code dir="ltr">' . esc_html( $c['coupon'] ) . '</code><button type="button" class="glp-copy" data-glp-copy="' . esc_attr( $c['coupon'] ) . '"><span class="glp-copy-a">کپی</span><span class="glp-copy-b">کپی شد ✓</span></button></div>';
}

/** Timer of a campaign ('' when none). */
function gl_pr_campaign_timer( $c, $variant ) {
	if ( 'none' === $c['timer'] ) {
		return '';
	}
	$sched = gl_pr_campaign_sched( $c );
	if ( 'always' === gl_pr_sched_clean( $sched )['mode'] ) {
		return '';
	}
	return gl_pr_timer_html( $sched, array( 'variant' => $variant, 'label' => $c['timer_label'] ) );
}

/** data-glp config for the browser. $preview = dashboard preview (always shown, nothing remembered). */
function gl_pr_runtime_cfg( $c, $extra = array(), $preview = false ) {
	return array_merge(
		array(
			'id'  => $c['id'],
			'tp'  => $c['type'],
			's'   => gl_pr_sched_js( gl_pr_campaign_sched( $c ) ),
			'dev' => $c['device'],
			'aud' => $c['audience'],
			'pv'  => $preview || gl_pr_preview_id() === $c['id'] ? 1 : 0,
		),
		$extra
	);
}

/** Style attribute with the theme colours. */
function gl_pr_theme_style( $c ) {
	$t = gl_pr_themes()[ $c['theme'] ];
	return '--glp-bg:' . $t[1] . ';--glp-fg:' . $t[2] . ';--glp-cta:' . $t[3] . ';--glp-cta-fg:' . $t[4] . ';';
}

/** CTA link/button. */
function gl_pr_cta_html( $c, $class = 'glp-cta' ) {
	$url = gl_pr_link( $c );
	if ( ! $url || ! $c['cta'] ) {
		return '';
	}
	return '<a class="' . esc_attr( $class ) . '" href="' . esc_url( $url ) . '" data-glp-click>' . esc_html( $c['cta'] ) . '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5m6-6-6 6 6 6"/></svg></a>';
}

/* -------------------------------------------------------------------------
 * Renderers (also used by the dashboard preview)
 * ---------------------------------------------------------------------- */

function gl_pr_render_bar( $c, $preview = false ) {
	$st     = gl_pr_campaign_state( $c );
	$live   = $preview || $st['on'] || gl_pr_preview_id() === $c['id'];
	$url    = gl_pr_link( $c );
	$cfg    = gl_pr_runtime_cfg( $c, array(), $preview );
	$timer  = gl_pr_campaign_timer( $c, 'bar' );
	$text   = $c['title'] ? $c['title'] : $c['text'];
	ob_start();
	?>
	<div class="glp glp-bar glp-dev-<?php echo esc_attr( $c['device'] ); ?><?php echo $preview ? ' is-preview' : ''; ?>" data-glp="<?php echo esc_attr( wp_json_encode( $cfg ) ); ?>" style="<?php echo esc_attr( gl_pr_theme_style( $c ) ); ?>"<?php echo $live ? '' : ' hidden'; ?> role="region" aria-label="<?php echo esc_attr( $c['name'] ? $c['name'] : 'اطلاعیه' ); ?>">
		<div class="glp-bar-in">
			<?php if ( $c['badge'] ) : ?><span class="glp-bar-badge"><?php echo esc_html( $c['badge'] ); ?></span><?php endif; ?>
			<?php if ( $url && ! $c['cta'] ) : ?>
				<a class="glp-bar-text" href="<?php echo esc_url( $url ); ?>" data-glp-click><?php echo esc_html( $text ); ?></a>
			<?php else : ?>
				<span class="glp-bar-text"><?php echo esc_html( $text ); ?></span>
			<?php endif; ?>
			<?php echo $timer; // phpcs:ignore ?>
			<?php if ( $c['coupon'] ) : ?><button type="button" class="glp-bar-code" data-glp-copy="<?php echo esc_attr( $c['coupon'] ); ?>" title="کپی کد"><code dir="ltr"><?php echo esc_html( $c['coupon'] ); ?></code><span class="glp-copy-b">کپی شد ✓</span></button><?php endif; ?>
			<?php echo gl_pr_cta_html( $c, 'glp-bar-cta' ); // phpcs:ignore ?>
		</div>
		<?php if ( $c['closable'] ) : ?>
			<button type="button" class="glp-x" data-glp-close aria-label="بستن"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
		<?php endif; ?>
	</div>
	<?php
	return trim( ob_get_clean() );
}

function gl_pr_render_popup( $c, $preview = false ) {
	$cfg = gl_pr_runtime_cfg(
		$c,
		array(
			'trg'  => $c['trigger'],
			'dl'   => $c['delay'],
			'sc'   => $c['scroll'],
			'fq'   => $c['freq'],
			'fd'   => $c['freq_days'],
			'pr'   => $c['priority'],
		),
		$preview
	);
	$layout = $c['layout'];
	if ( 'image' === $layout && ! $c['image'] && ! $c['image_m'] ) {
		$layout = 'text';
	}
	if ( 'split' === $layout && ! $c['image'] && ! $c['image_m'] ) {
		$layout = 'text';
	}
	$url   = gl_pr_link( $c );
	$timer = gl_pr_campaign_timer( $c, 'popup' );
	$title_id = 'glp-t-' . $c['id'];
	ob_start();
	?>
	<div class="glp glp-pop glp-pos-<?php echo esc_attr( $c['position'] ); ?> glp-lay-<?php echo esc_attr( $layout ); ?> glp-dev-<?php echo esc_attr( $c['device'] ); ?><?php echo $preview ? ' is-preview is-open' : ''; ?>" data-glp="<?php echo esc_attr( wp_json_encode( $cfg ) ); ?>" style="<?php echo esc_attr( gl_pr_theme_style( $c ) ); ?>"<?php echo $preview ? '' : ' hidden'; ?>>
		<?php if ( 'corner' !== $c['position'] ) : ?><div class="glp-shade" data-glp-close></div><?php endif; ?>
		<div class="glp-dialog" role="dialog" aria-modal="<?php echo 'corner' === $c['position'] ? 'false' : 'true'; ?>" aria-labelledby="<?php echo esc_attr( $title_id ); ?>" tabindex="-1">
			<button type="button" class="glp-x" data-glp-close aria-label="بستن"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
			<?php if ( 'image' === $layout ) : ?>
				<?php if ( $url ) : ?><a class="glp-media" href="<?php echo esc_url( $url ); ?>" data-glp-click><?php else : ?><div class="glp-media"><?php endif; ?>
					<?php echo gl_pr_picture( $c, 'large' ); // phpcs:ignore ?>
				<?php echo $url ? '</a>' : '</div>'; ?>
				<h2 class="screen-reader-text" id="<?php echo esc_attr( $title_id ); ?>"><?php echo esc_html( $c['title'] ? $c['title'] : $c['name'] ); ?></h2>
				<?php if ( $timer || $c['coupon'] || ( $url && $c['cta'] ) ) : ?>
					<div class="glp-foot">
						<?php echo $timer; // phpcs:ignore ?>
						<?php echo gl_pr_coupon_html( $c ); // phpcs:ignore ?>
						<?php echo gl_pr_cta_html( $c ); // phpcs:ignore ?>
					</div>
				<?php endif; ?>
			<?php else : ?>
				<?php if ( 'split' === $layout ) : ?>
					<div class="glp-media"><?php echo gl_pr_picture( $c, 'large' ); // phpcs:ignore ?></div>
				<?php endif; ?>
				<div class="glp-body">
					<?php if ( $c['badge'] ) : ?><span class="glp-badge"><?php echo esc_html( $c['badge'] ); ?></span><?php endif; ?>
					<h2 class="glp-title" id="<?php echo esc_attr( $title_id ); ?>"><?php echo esc_html( $c['title'] ? $c['title'] : $c['name'] ); ?></h2>
					<?php if ( $c['text'] ) : ?><p class="glp-text"><?php echo nl2br( esc_html( $c['text'] ) ); ?></p><?php endif; ?>
					<?php echo $timer; // phpcs:ignore ?>
					<?php echo gl_pr_coupon_html( $c ); // phpcs:ignore ?>
					<div class="glp-actions">
						<?php echo gl_pr_cta_html( $c ); // phpcs:ignore ?>
						<?php if ( $c['dismiss'] ) : ?><button type="button" class="glp-dismiss" data-glp-close><?php echo esc_html( $c['dismiss'] ); ?></button><?php endif; ?>
					</div>
				</div>
			<?php endif; ?>
		</div>
	</div>
	<?php
	return trim( ob_get_clean() );
}

function gl_pr_render_banner( $c, $preview = false, $eager = false ) {
	$st     = gl_pr_campaign_state( $c );
	$live   = $preview || $st['on'] || gl_pr_preview_id() === $c['id'];
	$cfg    = gl_pr_runtime_cfg( $c, array(), $preview );
	$url    = gl_pr_link( $c );
	$timer  = gl_pr_campaign_timer( $c, 'banner' );
	$layout = 'image' === $c['layout'] && ( $c['image'] || $c['image_m'] ) ? 'image' : 'card';
	$tag    = $url ? 'a' : 'div';
	$href   = $url ? ' href="' . esc_url( $url ) . '" data-glp-click' : '';
	$label  = $c['title'] ? $c['title'] : $c['name'];
	ob_start();
	?>
	<div class="glp glp-banner glp-lay-<?php echo esc_attr( $layout ); ?> glp-slot-<?php echo esc_attr( $c['slot'] ); ?> glp-dev-<?php echo esc_attr( $c['device'] ); ?><?php echo $preview ? ' is-preview' : ''; ?>" data-glp="<?php echo esc_attr( wp_json_encode( $cfg ) ); ?>" style="<?php echo esc_attr( gl_pr_theme_style( $c ) ); ?>"<?php echo $live ? '' : ' hidden'; ?>>
		<?php if ( 'image' === $layout ) : ?>
			<<?php echo $tag . $href; // phpcs:ignore ?> class="glp-banner-media" aria-label="<?php echo esc_attr( $label ); ?>">
				<?php
				echo gl_pr_picture( // phpcs:ignore
					$c,
					'full',
					array(
						'loading'       => $eager ? 'eager' : 'lazy',
						'fetchpriority' => $eager ? 'high' : 'auto',
						'sizes'         => '(min-width: 1280px) 1280px, 100vw',
					)
				);
				?>
			</<?php echo $tag; // phpcs:ignore ?>>
			<?php if ( $timer ) : ?><div class="glp-banner-chip"><?php echo $timer; // phpcs:ignore ?></div><?php endif; ?>
		<?php else : ?>
			<div class="glp-banner-card">
				<div class="glp-body">
					<?php if ( $c['badge'] ) : ?><span class="glp-badge"><?php echo esc_html( $c['badge'] ); ?></span><?php endif; ?>
					<h2 class="glp-title"><?php echo esc_html( $label ); ?></h2>
					<?php if ( $c['text'] ) : ?><p class="glp-text"><?php echo nl2br( esc_html( $c['text'] ) ); ?></p><?php endif; ?>
					<?php echo $timer; // phpcs:ignore ?>
					<?php echo gl_pr_coupon_html( $c ); // phpcs:ignore ?>
					<?php if ( $url && $c['cta'] ) : ?><div class="glp-actions"><?php echo gl_pr_cta_html( $c ); // phpcs:ignore ?></div><?php endif; ?>
				</div>
				<?php if ( $c['image'] || $c['image_m'] ) : ?><div class="glp-media"><?php echo gl_pr_picture( $c, 'large' ); // phpcs:ignore ?></div><?php endif; ?>
			</div>
		<?php endif; ?>
	</div>
	<?php
	return trim( ob_get_clean() );
}

/* -------------------------------------------------------------------------
 * Output
 * ---------------------------------------------------------------------- */

/** Runtime settings for js/promo.js. */
function gl_pr_js_cfg() {
	$set = gl_pr_settings();
	return array(
		'tz'    => gl_pr_tz_offset(),
		'ajax'  => admin_url( 'admin-ajax.php' ),
		'max'   => (int) $set['max_popups'],
		'gap'   => (int) $set['gap'],
		'user'  => is_user_logged_in() ? 1 : 0,
	);
}

/** Should the promo assets load on this request? */
function gl_pr_needs_assets() {
	static $need = null;
	if ( null === $need ) {
		$need = (bool) ( gl_pr_candidates( 'bar' ) || gl_pr_candidates( 'popup' ) || gl_pr_candidates( 'banner' ) || gl_flash_index() );
	}
	return $need;
}

add_action(
	'wp_enqueue_scripts',
	static function () {
		if ( is_admin() || ! gl_pr_needs_assets() ) {
			return;
		}
		$dir = get_template_directory_uri();
		wp_enqueue_style( 'gl-promo', $dir . '/css/promo.css', array(), bluebox_asset_ver( 'css/promo.css' ) );
		wp_enqueue_script( 'gl-promo', $dir . '/js/promo.js', array(), bluebox_asset_ver( 'js/promo.js' ), array( 'in_footer' => true, 'strategy' => 'defer' ) );
		wp_add_inline_script( 'gl-promo', 'window.GLP=' . wp_json_encode( gl_pr_js_cfg() ) . ';', 'before' );
	},
	30
);

// Top bar: first thing in <body>; an inline check hides a dismissed bar before it paints.
add_action(
	'wp_body_open',
	static function () {
		$bars = gl_pr_candidates( 'bar' );
		if ( ! $bars ) {
			return;
		}
		echo '<div class="glp-bars">';
		foreach ( $bars as $c ) {
			echo gl_pr_render_bar( $c ); // phpcs:ignore
		}
		echo '</div>';
		echo '<script>(function(){try{var d=JSON.parse(localStorage.getItem("glp")||"{}").x||{};var f=0;document.querySelectorAll(".glp-bar[data-glp]").forEach(function(b){var c=JSON.parse(b.getAttribute("data-glp"));if(f||(d[c.id]&&!c.pv))b.hidden=true;else f=1;});}catch(e){}})();</script>';
	},
	5
);

add_action(
	'wp_footer',
	static function () {
		$pops = gl_pr_candidates( 'popup' );
		if ( ! $pops ) {
			return;
		}
		echo '<div class="glp-pops">';
		foreach ( $pops as $c ) {
			echo gl_pr_render_popup( $c ); // phpcs:ignore
		}
		echo '</div>';
	},
	20
);

/**
 * Banner slot. Several live banners in one slot become a slider (theme Swiper `.post-slider`).
 *
 * @return bool Whether something was printed (the shop slot replaces the old ACF slider).
 */
function gl_pr_slot( $slot ) {
	$list = gl_pr_candidates( 'banner', $slot );
	if ( count( $list ) > 1 && ! gl_pr_preview_id() ) {
		// A slider holds only banners that are live now (a cached page is purged at the next boundary).
		$list = array_values(
			array_filter(
				$list,
				static function ( $c ) {
					return gl_pr_campaign_state( $c )['on'];
				}
			)
		);
	}
	if ( ! $list ) {
		return false;
	}
	$eager = in_array( $slot, array( 'shop', 'home' ), true );
	echo '<section class="glp-slot glp-slot--' . esc_attr( $slot ) . '" aria-label="پیشنهادها">';
	if ( count( $list ) > 1 ) {
		$uid = 'glp-' . $slot;
		echo '<div class="swiper post-slider glp-swiper" data-index="' . esc_attr( $uid ) . '" data-perfix="glp" data-space="12" data-perpage="1" data-laptop="1" data-tablet="1" data-mobile="1" data-autoplay="6000" data-speed="700" data-loop="0" data-free="0"><div class="swiper-wrapper">';
		foreach ( $list as $i => $c ) {
			echo '<div class="swiper-slide">' . gl_pr_render_banner( $c, false, $eager && 0 === $i ) . '</div>'; // phpcs:ignore
		}
		echo '</div><div class="swiper-pagination glp-dots"></div></div>';
	} else {
		echo gl_pr_render_banner( $list[0], false, $eager ); // phpcs:ignore
	}
	echo '</section>';
	return true;
}
add_action( 'gl_promo_slot', 'gl_pr_slot' );

// Slots without a template hook of their own.
add_action(
	'woocommerce_before_cart',
	static function () {
		gl_pr_slot( 'cart' );
	},
	5
);

/* -------------------------------------------------------------------------
 * Coupon hand-over: ?glc=CODE keeps the code in the session and applies it as soon as the cart has items.
 * ---------------------------------------------------------------------- */

add_action(
	'wp_loaded',
	static function () {
		if ( empty( $_GET['glc'] ) || ! function_exists( 'WC' ) || ! WC()->session ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$code = strtoupper( preg_replace( '/[^A-Za-z0-9_\-]/', '', wp_unslash( $_GET['glc'] ) ) ); // phpcs:ignore
		if ( ! $code || ! wc_get_coupon_id_by_code( $code ) ) {
			return;
		}
		if ( ! WC()->session->has_session() ) {
			WC()->session->set_customer_session_cookie( true );
		}
		WC()->session->set( 'gl_pr_coupon', $code );
	},
	30
);

function gl_pr_apply_session_coupon() {
	if ( ! function_exists( 'WC' ) || ! WC()->session || ! WC()->cart || WC()->cart->is_empty() ) {
		return;
	}
	$code = WC()->session->get( 'gl_pr_coupon' );
	if ( ! $code ) {
		return;
	}
	WC()->session->set( 'gl_pr_coupon', null );
	if ( ! WC()->cart->has_discount( $code ) ) {
		WC()->cart->apply_coupon( $code );
	}
}
add_action( 'woocommerce_add_to_cart', 'gl_pr_apply_session_coupon', 30 );
add_action(
	'template_redirect',
	static function () {
		if ( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() ) ) {
			gl_pr_apply_session_coupon();
		}
	}
);

/* -------------------------------------------------------------------------
 * Stats endpoint (sendBeacon): action=gl_promo_hit, id, ev=v|c|x
 * ---------------------------------------------------------------------- */

function gl_pr_hit() {
	$id = isset( $_POST['id'] ) ? preg_replace( '/[^a-z0-9]/', '', strtolower( wp_unslash( $_POST['id'] ) ) ) : ''; // phpcs:ignore
	$ev = isset( $_POST['ev'] ) ? sanitize_key( wp_unslash( $_POST['ev'] ) ) : ''; // phpcs:ignore
	if ( $id && ! current_user_can( 'manage_options' ) ) {
		// One hit per IP / campaign / event / 10 min keeps bots and reloads from inflating the numbers.
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key = 'glp_h_' . md5( $ip . '|' . $id . '|' . $ev );
		if ( ! get_transient( $key ) ) {
			set_transient( $key, 1, 10 * MINUTE_IN_SECONDS );
			gl_pr_stat_add( $id, $ev );
		}
	}
	wp_die( '', '', array( 'response' => 204 ) );
}
add_action( 'wp_ajax_gl_promo_hit', 'gl_pr_hit' );
add_action( 'wp_ajax_nopriv_gl_promo_hit', 'gl_pr_hit' );
