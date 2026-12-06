<?php
/**
 * Shared dashboard UI kit for the theme's own settings screens (channels, customer showcase …).
 *
 * Same structure as the PSB-CO kit (header + lead, status tiles, «how it works» steps, numbered cards with a
 * plain-language description, labelled fields, switches, pills, notes and a sticky side column with the save
 * button), in Gilllda's brand: navy #102542, accent #9d0617, rounded 12/16 px surfaces.
 *
 * @package bluebox
 */

defined( 'ABSPATH' ) || exit;

if ( function_exists( 'gl_ui_open' ) ) {
	return;
}

/** Small monochrome icons for notes and tiles. */
function gl_ui_icon( $name ) {
	$paths = array(
		'info'  => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>',
		'check' => '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
		'warn'  => '<path d="M12 4l9 16H3z"/><path d="M12 10v4M12 17h.01"/>',
		'send'  => '<path d="M21 3L10 14M21 3l-7 18-4-7-7-4z"/>',
		'photo' => '<rect x="3" y="5" width="18" height="14" rx="3"/><circle cx="9" cy="10" r="2"/><path d="M21 16l-5-5-8 8"/>',
		'chat'  => '<path d="M4 5h16v11H9l-5 4z"/>',
	);
	$p = isset( $paths[ $name ] ) ? $paths[ $name ] : $paths['info'];
	return '<svg class="gl-ui-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
}

/** Persian digits. */
function gl_ui_n( $n ) {
	return strtr( (string) $n, array( '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹' ) );
}

function gl_ui_css() {
	return '<style id="gl-ui-css">
.gl-ui{max-width:1240px;color:#102542}
.gl-ui *{box-sizing:border-box}
.gl-ui-ic{width:18px;height:18px;flex:none}
.gl-ui-head{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;margin:14px 0 16px}
.gl-ui-head h1{font-size:22px;font-weight:800;margin:0 0 4px;padding:0;line-height:1.5;color:#102542}
.gl-ui-head p{margin:0;color:#5b6474;font-size:13px;max-width:800px;line-height:1.9}
.gl-ui-head-actions{display:flex;gap:8px;flex-wrap:wrap;flex:none}
.gl-ui .notice{margin:0 0 16px}
.gl-ui-tiles{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:10px;margin:0 0 16px}
.gl-ui-tile{background:#fff;border:1px solid #e5e7eb;border-radius:16px;padding:12px 16px;min-width:0;color:inherit;text-decoration:none;display:block;box-shadow:0 1px 2px rgba(16,37,66,.04)}
a.gl-ui-tile:hover{border-color:#102542;color:inherit}
.gl-ui-tile span{display:block;font-size:12px;color:#5b6474}
.gl-ui-tile b{display:flex;align-items:center;gap:6px;font-size:16px;margin:4px 0 2px;line-height:1.5}
.gl-ui-tile small{display:block;font-size:12px;color:#5b6474;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.gl-ui-dot{width:8px;height:8px;border-radius:50%;background:#9aa3af;flex:none;display:inline-block}
.gl-ui-dot.is-ok{background:#15803d}.gl-ui-dot.is-bad{background:#9d0617}.gl-ui-dot.is-warn{background:#b45309}
.gl-ui-flow{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));background:#fff;border:1px solid #e5e7eb;border-radius:16px;margin:0 0 16px;overflow:hidden}
.gl-ui-step{padding:14px 16px;border-inline-start:1px solid #f1f2f4}
.gl-ui-step:first-child{border-inline-start:0}
.gl-ui-step em{font-style:normal;display:inline-flex;align-items:center;justify-content:center;width:24px;height:24px;border-radius:50%;background:#102542;color:#fff;font-size:12px;margin-inline-end:6px}
.gl-ui-step b{font-size:13px}
.gl-ui-step p{margin:6px 0 0;font-size:12px;color:#5b6474;line-height:1.9}
.gl-ui-layout{display:grid;grid-template-columns:minmax(0,1fr) 320px;gap:16px;align-items:start}
.gl-ui-side{position:sticky;top:46px;display:flex;flex-direction:column;gap:12px}
.gl-ui-card{background:#fff;border:1px solid #e5e7eb;border-radius:16px;margin:0 0 16px;scroll-margin-top:50px;box-shadow:0 1px 2px rgba(16,37,66,.04)}
.gl-ui-card>header{display:flex;gap:12px;align-items:flex-start;padding:14px 18px;border-bottom:1px solid #f1f2f4}
.gl-ui-card>header>div{flex:1;min-width:0}
.gl-ui-num{flex:none;width:30px;height:30px;border-radius:10px;background:#f3f4f6;color:#102542;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:13px}
.gl-ui-card h2{font-size:15px;margin:2px 0;padding:0;display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.gl-ui-card>header p{margin:0;font-size:12.5px;color:#5b6474;line-height:1.9}
.gl-ui-card>header .gl-ui-aside{flex:none;padding-top:2px}
.gl-ui-card.is-off>.gl-ui-body{opacity:.55}
.gl-ui-body{padding:14px 18px}
.gl-ui-field{display:grid;grid-template-columns:190px minmax(0,1fr);gap:4px 16px;padding:12px 0;border-top:1px solid #f3f4f6}
.gl-ui-field:first-child{border-top:0;padding-top:2px}
.gl-ui-lab{font-weight:700;font-size:13px;padding:6px 0 0;line-height:1.6}
.gl-ui-help,.gl-ui .description{display:block;font-size:12px!important;color:#5b6474;line-height:1.9;margin-top:4px!important;font-style:normal}
.gl-ui input[type=text],.gl-ui input[type=url],.gl-ui input[type=email],.gl-ui input[type=password],.gl-ui input[type=number],.gl-ui input[type=tel],.gl-ui select,.gl-ui textarea{border:1px solid #e5e7eb;border-radius:10px;min-height:36px;box-shadow:none}
.gl-ui input:focus,.gl-ui select:focus,.gl-ui textarea:focus{border-color:#102542;box-shadow:0 0 0 1px #102542;outline:0}
.gl-ui input[type=number],.gl-ui .small-text{width:84px}
.gl-ui .regular-text{width:100%;max-width:420px}
.gl-ui .large-text,.gl-ui .w-full{width:100%;max-width:640px}
.gl-ui textarea{font-family:inherit;font-size:13px;line-height:1.9;width:100%;max-width:640px}
.gl-ui select{background-position:left 8px top 55%;padding:0 10px 0 28px;max-width:100%}
.gl-ui .ltr,.gl-ui [dir=ltr]{direction:ltr;text-align:left}
.gl-ui-checks label{display:flex;gap:8px;align-items:flex-start;margin:0 0 8px;font-size:13px;line-height:1.7}
.gl-ui-checks label input{margin-top:3px}
.gl-ui-checks small{display:block;color:#5b6474;font-size:12px}
.gl-ui-inline{display:flex;flex-wrap:wrap;align-items:center;gap:8px}
.gl-ui .button{border-radius:12px;min-height:36px;line-height:34px;padding:0 14px;border-color:#e5e7eb;color:#102542;background:#fff;display:inline-flex;align-items:center;gap:6px}
.gl-ui .button:hover{border-color:#102542;color:#102542;background:#f9fafb}
.gl-ui .button-primary{background:#102542;border-color:#102542;color:#fff}
.gl-ui .button-primary:hover,.gl-ui .button-primary:focus{background:#9d0617;border-color:#9d0617;color:#fff}
.gl-ui .button-link-delete{color:#9d0617}
.gl-ui-pill{display:inline-flex;align-items:center;gap:5px;font-size:12px;border-radius:999px;padding:2px 10px;background:#f3f4f6;color:#5b6474;white-space:nowrap;font-weight:600;line-height:1.7}
.gl-ui-pill.is-ok{background:#ecfdf3;color:#15803d}.gl-ui-pill.is-bad{background:#fef2f2;color:#9d0617}.gl-ui-pill.is-warn{background:#fff7ed;color:#b45309}
.gl-ui-sw{position:relative;display:inline-flex;align-items:center;gap:8px;cursor:pointer;font-size:13px;font-weight:700;white-space:nowrap}
.gl-ui-sw input{position:absolute;opacity:0;width:1px;height:1px}
.gl-ui-sw i{width:38px;height:22px;border-radius:999px;background:#d1d5db;position:relative;transition:background .15s;flex:none}
.gl-ui-sw i:after{content:"";position:absolute;top:3px;right:3px;width:16px;height:16px;border-radius:50%;background:#fff;transition:transform .15s;box-shadow:0 1px 2px rgba(0,0,0,.2)}
.gl-ui-sw input:checked+i{background:#15803d}
.gl-ui-sw input:checked+i:after{transform:translateX(-16px)}
.gl-ui-sw input:focus-visible+i{outline:2px solid #102542;outline-offset:2px}
.gl-ui-note{display:flex;gap:8px;align-items:flex-start;font-size:12.5px;line-height:1.9;background:#f9fafb;border-radius:12px;padding:8px 12px;margin:0 0 12px;color:#102542}
.gl-ui-note .gl-ui-ic{color:#5b6474;margin-top:3px}
.gl-ui-note.is-warn{background:#fff7ed}.gl-ui-note.is-warn .gl-ui-ic{color:#b45309}
.gl-ui-note.is-bad{background:#fef2f2}.gl-ui-note.is-bad .gl-ui-ic{color:#9d0617}
.gl-ui-note.is-ok{background:#ecfdf3}.gl-ui-note.is-ok .gl-ui-ic{color:#15803d}
.gl-ui-tbl{width:100%;border-collapse:collapse;font-size:13px}
.gl-ui-tbl th{text-align:right;font-weight:700;color:#5b6474;font-size:12px;padding:6px 8px;border-bottom:1px solid #e5e7eb}
.gl-ui-tbl td{padding:7px 8px;border-bottom:1px solid #f3f4f6;vertical-align:middle;line-height:1.8}
.gl-ui-tbl tr:last-child td{border-bottom:0}
.gl-ui .muted{color:#5b6474}
.gl-ui-sub{font-size:13px;font-weight:800;margin:16px 0 6px}
.gl-ui-sub:first-child{margin-top:0}
.gl-ui-grid2{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:12px}
.gl-ui-panel{border:1px solid #e5e7eb;border-radius:14px;padding:12px 14px}
.gl-ui-panel.is-off{opacity:.6}
.gl-ui-panel h3{display:flex;justify-content:space-between;align-items:center;gap:8px;margin:0 0 8px;font-size:14px}
.gl-ui-box{background:#fff;border:1px solid #e5e7eb;border-radius:16px;padding:14px}
.gl-ui-box h2{font-size:14px;margin:0 0 6px;padding:0}
.gl-ui-box>p{margin:0 0 8px;font-size:12px;color:#5b6474;line-height:1.8}
.gl-ui-save .button-primary{width:100%;justify-content:center;min-height:42px;font-size:14px}
.gl-ui-nav{list-style:none;margin:0;padding:0}
.gl-ui-nav li{margin:0}
.gl-ui-nav a{display:flex;align-items:center;gap:8px;padding:6px 8px;border-radius:10px;color:#102542;text-decoration:none;font-size:13px}
.gl-ui-nav a:hover{background:#f3f4f6}
.gl-ui-nav a em{font-style:normal;width:22px;height:22px;border-radius:8px;background:#f3f4f6;display:inline-flex;align-items:center;justify-content:center;font-size:11px;font-weight:800;flex:none}
.gl-ui-nav .gl-ui-dot{margin-inline-start:auto}
.gl-ui code{font-size:12px;background:#f3f4f6;border-radius:6px;padding:1px 5px}
.gl-ui details.gl-ui-how{margin-top:12px;border:1px solid #f1f2f4;border-radius:12px;padding:8px 12px;background:#fafbfc}
.gl-ui details.gl-ui-how summary{cursor:pointer;font-weight:700;font-size:13px}
.gl-ui details.gl-ui-how ol,.gl-ui details.gl-ui-how ul{margin:8px 0 0;padding-inline-start:20px;font-size:12.5px;line-height:2}
.gl-ui-preview{white-space:pre-wrap;font-size:12.5px;line-height:1.9;background:#eef3f8;border-radius:14px;padding:10px 12px;max-height:420px;overflow:auto}
.gl-ui-preview img{display:block;width:100%;border-radius:10px;margin-bottom:8px}
.gl-ui-preview .btns span{display:block;text-align:center;background:#fff;border-radius:10px;margin-top:6px;padding:4px;font-weight:700}
@media (max-width:1180px){.gl-ui-layout{grid-template-columns:1fr}.gl-ui-side{position:static;order:-1}}
@media (max-width:900px){.gl-ui-field{grid-template-columns:1fr}.gl-ui-step{border-inline-start:0;border-top:1px solid #f1f2f4}.gl-ui-head{flex-direction:column}}
</style>';
}

/** Dim a card / panel when its switch is off. */
function gl_ui_js() {
	return '<script>(function(){document.querySelectorAll("[data-ui-switch]").forEach(function(t){var c=t.closest(".gl-ui-card,.gl-ui-panel");if(!c)return;t.addEventListener("change",function(){c.classList.toggle("is-off",!t.checked);});});})();</script>';
}

/** Open a screen: styles, RTL wrapper, title, lead and header actions. */
function gl_ui_open( $title, $lead = '', $actions = '' ) {
	echo gl_ui_css(); // phpcs:ignore
	echo '<div class="wrap gl-ui" dir="rtl"><div class="gl-ui-head"><div><h1>' . esc_html( $title ) . '</h1>' . ( $lead ? '<p>' . wp_kses_post( $lead ) . '</p>' : '' ) . '</div>' . ( $actions ? '<div class="gl-ui-head-actions">' . $actions . '</div>' : '' ) . '</div><hr class="wp-header-end">'; // phpcs:ignore
}

function gl_ui_close() {
	echo '</div>' . gl_ui_js(); // phpcs:ignore
}

/**
 * Status tiles.
 *
 * @param array $tiles List of [label, value, state ok|bad|warn|''|null, sub, url?].
 */
function gl_ui_tiles( $tiles ) {
	echo '<div class="gl-ui-tiles">';
	foreach ( $tiles as $t ) {
		$url = ! empty( $t[4] ) ? $t[4] : '';
		echo ( $url ? '<a href="' . esc_url( $url ) . '"' : '<div' ) . ' class="gl-ui-tile"><span>' . esc_html( $t[0] ) . '</span><b>';
		if ( isset( $t[2] ) && null !== $t[2] ) {
			echo '<i class="gl-ui-dot' . ( $t[2] ? ' is-' . esc_attr( $t[2] ) : '' ) . '"></i>';
		}
		echo '<bdi>' . esc_html( $t[1] ) . '</bdi></b>' . ( ! empty( $t[3] ) ? '<small title="' . esc_attr( $t[3] ) . '">' . esc_html( $t[3] ) . '</small>' : '' ) . ( $url ? '</a>' : '</div>' );
	}
	echo '</div>';
}

/** «How it works» steps: list of [title, text]. */
function gl_ui_steps( $steps ) {
	echo '<div class="gl-ui-flow" aria-label="روند کار">';
	foreach ( $steps as $i => $st ) {
		echo '<div class="gl-ui-step"><em>' . esc_html( gl_ui_n( $i + 1 ) ) . '</em><b>' . esc_html( $st[0] ) . '</b><p>' . wp_kses_post( $st[1] ) . '</p></div>';
	}
	echo '</div>';
}

/** Numbered card. $desc may hold <b>, <code>, <a>. $aside = HTML at the header end (switch / pill). */
function gl_ui_card_open( $num, $title, $desc = '', $id = '', $aside = '', $off = false ) {
	echo '<section class="gl-ui-card' . ( $off ? ' is-off' : '' ) . '"' . ( $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '><header>' . ( '' !== (string) $num ? '<span class="gl-ui-num">' . esc_html( gl_ui_n( $num ) ) . '</span>' : '' ) . '<div><h2>' . esc_html( $title ) . '</h2>' . ( $desc ? '<p>' . wp_kses_post( $desc ) . '</p>' : '' ) . '</div>' . ( $aside ? '<div class="gl-ui-aside">' . $aside . '</div>' : '' ) . '</header><div class="gl-ui-body">'; // phpcs:ignore
}

function gl_ui_card_close() {
	echo '</div></section>';
}

/** One labelled field row ($html is trusted markup built by the caller). */
function gl_ui_field( $label, $html, $help = '' ) {
	echo '<div class="gl-ui-field"><span class="gl-ui-lab">' . esc_html( $label ) . '</span><div>' . $html . ( $help ? '<span class="gl-ui-help">' . wp_kses_post( $help ) . '</span>' : '' ) . '</div></div>'; // phpcs:ignore
}

/** Note box: type '', ok, warn, bad. */
function gl_ui_note( $html, $type = '', $icon = 'info' ) {
	return '<div class="gl-ui-note' . ( $type ? ' is-' . esc_attr( $type ) : '' ) . '">' . gl_ui_icon( $icon ) . '<span>' . wp_kses_post( $html ) . '</span></div>';
}

function gl_ui_pill( $text, $state = '' ) {
	return '<span class="gl-ui-pill' . ( $state ? ' is-' . esc_attr( $state ) : '' ) . '">' . esc_html( $text ) . '</span>';
}

/** Switch (checkbox, value 1). $dim = dims the surrounding card / panel when off. */
function gl_ui_switch( $name, $on, $label = '', $dim = false ) {
	return '<label class="gl-ui-sw"><input type="checkbox" name="' . esc_attr( $name ) . '" value="1" ' . checked( (bool) $on, true, false ) . ( $dim ? ' data-ui-switch' : '' ) . '><i></i>' . ( '' !== $label ? '<span>' . esc_html( $label ) . '</span>' : '' ) . '</label>';
}

/** Side navigation box: list of [id, label, state|null]. */
function gl_ui_nav( $items, $title = 'بخش‌های این صفحه' ) {
	echo '<div class="gl-ui-box"><h2>' . esc_html( $title ) . '</h2><ul class="gl-ui-nav">';
	foreach ( $items as $i => $it ) {
		echo '<li><a href="#' . esc_attr( $it[0] ) . '"><em>' . esc_html( gl_ui_n( $i + 1 ) ) . '</em>' . esc_html( $it[1] ) . ( isset( $it[2] ) && null !== $it[2] ? '<i class="gl-ui-dot' . ( $it[2] ? ' is-' . esc_attr( $it[2] ) : '' ) . '"></i>' : '' ) . '</a></li>';
	}
	echo '</ul></div>';
}

/** Flash message for admin-post redirects (per user, one read). */
function gl_ui_flash( $key, $msg = null, $ok = true ) {
	$k = 'gl_ui_flash_' . $key . '_' . get_current_user_id();
	if ( null !== $msg ) {
		set_transient( $k, array( (bool) $ok, (string) $msg ), 120 );
		return null;
	}
	$m = get_transient( $k );
	if ( $m ) {
		delete_transient( $k );
		return $m;
	}
	return null;
}

/** Print a flash notice. */
function gl_ui_flash_print( $key ) {
	$m = gl_ui_flash( $key );
	if ( $m ) {
		echo gl_ui_note( esc_html( $m[1] ), $m[0] ? 'ok' : 'bad', $m[0] ? 'check' : 'warn' ); // phpcs:ignore
	}
}
