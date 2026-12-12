<?php
/**
 * Channels — the message for one item and one network.
 *
 *   article  📖 title, series line, «خلاصه» (gl_tldr / excerpt), up to 3 takeaways, reading time + hashtags
 *   product  🛍 title, short description, price (with discount), colours, shipping line, hashtags
 *   showcase 📸 «از گالری مشتریان», stars, the customer's words, name, the bag, hashtags (1–10 photos)
 *
 * A per-item «متن کانال» (meta _gl_ch_text) replaces the generated body. Captions stay under the Bot API
 * photo-caption limit (1024 characters) so the photo and the text go out as one post.
 *
 * @package bluebox
 */

defined( 'ABSPATH' ) || exit;

/** Telegram / Bale photo caption limit. */
const GL_CH_CAPTION_MAX = 1024;

/** Plain text from HTML (shortcodes, tags and entities removed, spaces collapsed). */
function gl_ch_clean( $html ) {
	$t = strip_shortcodes( (string) $html );
	$t = wp_strip_all_tags( $t );
	$t = html_entity_decode( $t, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$t = preg_replace( '/[\x{200B}\x{FEFF}]/u', '', $t );
	return trim( preg_replace( '/[ \t\x{00A0}]+/u', ' ', $t ) );
}

/** Cut text at the last sentence end within $max characters (or at a word, with «…»). */
function gl_ch_cut( $text, $max ) {
	$text = trim( (string) $text );
	if ( mb_strlen( $text ) <= $max ) {
		return $text;
	}
	$cut  = mb_substr( $text, 0, $max );
	$best = 0;
	foreach ( array( '. ', '؟ ', '! ', '؛ ', '.', '؟', '!' ) as $end ) {
		$pos = mb_strrpos( $cut, $end );
		if ( false !== $pos && $pos > $best ) {
			$best = $pos + 1;
		}
	}
	if ( $best >= $max * 0.55 ) {
		return trim( mb_substr( $cut, 0, $best ) );
	}
	$sp = mb_strrpos( $cut, ' ' );
	return trim( mb_substr( $cut, 0, $sp ? $sp : $max - 1 ) ) . '…';
}

/** Escape for Bot API HTML (only &, <, >). */
function gl_ch_e( $t ) {
	return htmlspecialchars( (string) $t, ENT_NOQUOTES, 'UTF-8' );
}

/** «#tag» from a name. */
function gl_ch_tag( $name ) {
	$n = preg_replace( '/[^\p{L}\p{N}]+/u', '_', html_entity_decode( (string) $name, ENT_QUOTES, 'UTF-8' ) );
	$n = trim( $n, '_' );
	return '' !== $n ? '#' . $n : '';
}

/** Persian digits. */
function gl_ch_fa( $n ) {
	return function_exists( 'gl_fa_num' ) ? gl_fa_num( $n ) : (string) $n;
}

/** URL with UTM for buttons (the canonical stays clean). */
function gl_ch_utm( $url, $net, $campaign ) {
	if ( ! gl_ch_settings()['utm'] || 0 !== strpos( $url, home_url() ) ) {
		return $url;
	}
	return add_query_arg(
		array(
			'utm_source'   => $net,
			'utm_medium'   => 'channel',
			'utm_campaign' => $campaign,
		),
		$url
	);
}

/** Product URL: its landing page when enabled, else the product page. */
function gl_ch_product_url( $product_id ) {
	if ( function_exists( 'gl_lp_enabled' ) && function_exists( 'gl_lp_url' ) && gl_lp_enabled( $product_id ) ) {
		return gl_lp_url( $product_id );
	}
	return get_permalink( $product_id );
}

/** Body lines of an article. */
function gl_ch_lines_post( $post ) {
	$lines = array( '📖 <b>' . gl_ch_e( gl_ch_clean( get_the_title( $post ) ) ) . '</b>', '' );
	$series = function_exists( 'gl_series_info' ) ? gl_series_info( $post->ID ) : null;
	if ( $series && ! empty( $series['total'] ) && $series['total'] > 1 ) {
		$lines[] = '🗂 پرونده «' . gl_ch_e( $series['name'] ) . '» — قسمت ' . gl_ch_fa( $series['number'] );
		$lines[] = '';
	}
	$summary = trim( (string) get_post_meta( $post->ID, 'gl_tldr', true ) );
	if ( '' === $summary ) {
		$summary = has_excerpt( $post ) ? $post->post_excerpt : wp_trim_words( gl_ch_clean( $post->post_content ), 60, '…' );
	}
	$lines[] = gl_ch_e( gl_ch_cut( gl_ch_clean( $summary ), 420 ) );
	$take    = function_exists( 'gl_meta_lines' ) ? array_slice( gl_meta_lines( $post->ID, 'gl_takeaways' ), 0, 3 ) : array();
	if ( $take ) {
		$lines[] = '';
		foreach ( $take as $t ) {
			$lines[] = '✔️ ' . gl_ch_e( gl_ch_cut( gl_ch_clean( $t ), 140 ) );
		}
	}
	$lines[] = '';
	$tags    = array();
	foreach ( (array) get_the_category( $post->ID ) as $cat ) {
		if ( 'uncategorized' !== $cat->slug ) {
			$tags[] = gl_ch_tag( $cat->name );
		}
	}
	$tags[]  = '#مجله_گیلدا';
	$minutes = function_exists( 'gl_reading_minutes' ) ? (int) gl_reading_minutes( $post->ID ) : 0;
	$lines[] = ( $minutes ? '⏱ ' . gl_ch_fa( $minutes ) . ' دقیقه مطالعه  ·  ' : '' ) . implode( ' ', array_slice( array_unique( array_filter( $tags ) ), 0, 4 ) );
	return $lines;
}

/** Body lines of a product. */
function gl_ch_lines_product( $post ) {
	$p     = function_exists( 'wc_get_product' ) ? wc_get_product( $post->ID ) : null;
	$title = gl_ch_clean( get_the_title( $post ) );
	$s     = gl_ch_settings();
	$lines = array( '🛍 <b>' . gl_ch_e( $title ) . '</b>', '' );
	if ( $p ) {
		$short = gl_ch_clean( $p->get_short_description() ? $p->get_short_description() : $p->get_description() );
		if ( '' !== $short ) {
			$lines[] = gl_ch_e( gl_ch_cut( $short, 380 ) );
			$lines[] = '';
		}
		$price   = (float) ( $p->is_type( 'variable' ) ? $p->get_variation_price( 'min', true ) : wc_get_price_to_display( $p ) );
		$regular = (float) ( $p->is_type( 'variable' ) ? $p->get_variation_regular_price( 'min', true ) : wc_get_price_to_display( $p, array( 'price' => $p->get_regular_price() ) ) );
		if ( $price > 0 ) {
			$line = '💰 ' . ( $p->is_type( 'variable' ) && $p->get_variation_price( 'max', true ) > $p->get_variation_price( 'min', true ) ? 'از ' : '' ) . gl_ch_fa( number_format( $price ) ) . ' تومان';
			if ( $regular > $price ) {
				$line .= '  <s>' . gl_ch_fa( number_format( $regular ) ) . '</s>  🔥 ' . gl_ch_fa( (int) round( 100 - $price / $regular * 100 ) ) . '٪ تخفیف';
			}
			$lines[] = $line;
		}
		$colors = $p->get_attribute( 'pa_color' );
		if ( $colors ) {
			$lines[] = '🎨 رنگ‌ها: ' . gl_ch_e( str_replace( ', ', '، ', $colors ) );
		}
		if ( '' !== trim( $s['ship_line'] ) ) {
			$lines[] = gl_ch_e( $s['ship_line'] );
		}
		$lines[] = '';
	}
	$tags = array( gl_ch_tag( $title ) );
	foreach ( (array) get_the_terms( $post->ID, 'product_cat' ) as $t ) {
		if ( $t instanceof WP_Term && 'uncategorized' !== $t->slug ) {
			$tags[] = gl_ch_tag( $t->name );
		}
	}
	$tags[]  = '#کیف_زنانه';
	$tags[]  = '#گیلدا';
	$lines[] = implode( ' ', array_slice( array_unique( array_filter( $tags ) ), 0, 5 ) );
	return $lines;
}

/** Body lines of a customer-gallery post. */
function gl_ch_lines_showcase( $post ) {
	$rating  = (int) get_post_meta( $post->ID, 'gls_rating', true );
	$product = (int) get_post_meta( $post->ID, 'gls_product', true );
	$name    = function_exists( 'gl_sc_public_name' ) ? gl_sc_public_name( $post->ID ) : '';
	$text    = gl_ch_clean( $post->post_content );
	$lines   = array( '📸 <b>از گالری مشتریان گیلدا</b>', '' );
	if ( $rating ) {
		$lines[] = str_repeat( '⭐', max( 1, min( 5, $rating ) ) );
	}
	if ( '' !== $text ) {
		$lines[] = '«' . gl_ch_e( gl_ch_cut( $text, 560 ) ) . '»';
	}
	if ( $name ) {
		$lines[] = '— ' . gl_ch_e( $name );
	}
	if ( $product ) {
		$lines[] = '';
		$lines[] = '👜 ' . gl_ch_e( gl_ch_clean( get_the_title( $product ) ) );
	}
	$lines[] = '';
	$lines[] = '#گالری_مشتریان #گیلدا' . ( $product ? ' ' . gl_ch_tag( gl_ch_clean( get_the_title( $product ) ) ) : '' );
	return $lines;
}

/** Inline keyboard for an item. */
function gl_ch_buttons( $post, $net ) {
	$s    = gl_ch_settings();
	$type = $post->post_type;
	if ( 'gl_showcase' === $type ) {
		$rows    = array();
		$product = (int) get_post_meta( $post->ID, 'gls_product', true );
		if ( $product && 'publish' === get_post_status( $product ) ) {
			$rows[] = array( array( 'text' => $s['btn_showcase'], 'url' => gl_ch_utm( gl_ch_product_url( $product ), $net, 'showcase' ) ) );
		}
		$archive = get_post_type_archive_link( 'gl_showcase' );
		if ( $archive ) {
			$rows[] = array( array( 'text' => $s['btn_gallery'], 'url' => gl_ch_utm( $archive, $net, 'showcase' ) ) );
		}
		return $rows;
	}
	if ( 'product' === $type ) {
		return array( array( array( 'text' => $s['btn_product'], 'url' => gl_ch_utm( gl_ch_product_url( $post->ID ), $net, 'product' ) ) ) );
	}
	return array( array( array( 'text' => $s['btn_post'], 'url' => gl_ch_utm( get_permalink( $post ), $net, $type ) ) ) );
}

/**
 * Raster image files of an item (featured image; for a showcase every photo, at most 10).
 *
 * @return string[] attachment ids
 */
function gl_ch_photo_ids( $post ) {
	if ( 'gl_showcase' === $post->post_type ) {
		$ids = function_exists( 'gl_sc_photo_ids' ) ? gl_sc_photo_ids( $post->ID ) : array();
		return array_slice( $ids, 0, 10 );
	}
	$id = (int) get_post_thumbnail_id( $post );
	return (array) apply_filters( 'gl_ch_photo_ids', $id ? array( $id ) : array(), $post );
}

/** Usable source file of an attachment (raster only). */
function gl_ch_photo_source( $att_id ) {
	$file = get_attached_file( $att_id );
	if ( ! $file || ! file_exists( $file ) ) {
		return '';
	}
	$type = wp_check_filetype( $file );
	return in_array( $type['type'], array( 'image/jpeg', 'image/png', 'image/webp', 'image/avif', 'image/gif' ), true ) ? $file : '';
}

/**
 * PNG (maybe transparent) → JPEG on a white background. GD first, Imagick as fallback.
 *
 * @return string|null JPEG path.
 */
function gl_ch_flatten_white( $png, $jpg ) {
	if ( function_exists( 'imagecreatefrompng' ) ) {
		$im = @imagecreatefrompng( $png ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( $im ) {
			$w   = imagesx( $im );
			$h   = imagesy( $im );
			$out = imagecreatetruecolor( $w, $h );
			imagefill( $out, 0, 0, imagecolorallocate( $out, 255, 255, 255 ) );
			imagealphablending( $out, true );
			imagecopy( $out, $im, 0, 0, 0, 0, $w, $h );
			$ok = imagejpeg( $out, $jpg, 85 );
			imagedestroy( $im );
			imagedestroy( $out );
			if ( $ok && file_exists( $jpg ) ) {
				return $jpg;
			}
		}
	}
	if ( class_exists( 'Imagick' ) ) {
		try {
			$i = new Imagick( $png );
			$i->setImageBackgroundColor( 'white' );
			$i = $i->mergeImageLayers( Imagick::LAYERMETHOD_FLATTEN );
			$i->setImageFormat( 'jpeg' );
			$i->setImageCompressionQuality( 85 );
			$i->writeImage( $jpg );
			return file_exists( $jpg ) ? $jpg : null;
		} catch ( Exception $e ) {
			return null;
		}
	}
	return null;
}

/**
 * A JPEG copy (≤ 1280 px) of an attachment for upload. Caller deletes the file when 'temp' is true.
 *
 * @return array{path:string,temp:bool}|null
 */
function gl_ch_photo_file( $att_id ) {
	$src = gl_ch_photo_source( $att_id );
	if ( ! $src ) {
		return null;
	}
	$ed = wp_get_image_editor( $src );
	if ( ! is_wp_error( $ed ) ) {
		$ed->resize( 1280, 1280, false );
		$ed->set_quality( 82 );
		$base = trailingslashit( get_temp_dir() ) . 'gl-ch-' . (int) $att_id . '-' . wp_generate_password( 6, false, false );
		// Transparent product cut-outs (WebP/PNG) turn black as JPEG: resize to PNG, then flatten onto white.
		$png = $ed->save( $base . '.png', 'image/png' );
		if ( ! is_wp_error( $png ) && ! empty( $png['path'] ) && file_exists( $png['path'] ) ) {
			$jpg = gl_ch_flatten_white( $png['path'], $base . '.jpg' );
			wp_delete_file( $png['path'] );
			if ( $jpg ) {
				return array( 'path' => $jpg, 'temp' => true );
			}
		}
		$saved = $ed->save( $base . '.jpg', 'image/jpeg' );
		if ( ! is_wp_error( $saved ) && ! empty( $saved['path'] ) && file_exists( $saved['path'] ) ) {
			return array( 'path' => $saved['path'], 'temp' => true );
		}
	}
	$type = wp_check_filetype( $src );
	if ( in_array( $type['type'], array( 'image/jpeg', 'image/png' ), true ) && filesize( $src ) < 9 * 1048576 ) {
		return array( 'path' => $src, 'temp' => false );
	}
	return null;
}

/**
 * Build the message of an item for one network.
 *
 * @return array{html:string,plain:string,buttons:array,photos:int[],length:int}
 */
function gl_ch_compose( $post_id, $net ) {
	$post = get_post( $post_id );
	$s    = gl_ch_settings();
	if ( ! $post ) {
		return array( 'html' => '', 'plain' => '', 'buttons' => array(), 'photos' => array(), 'length' => 0 );
	}
	$custom = trim( (string) get_post_meta( $post->ID, '_gl_ch_text', true ) );
	if ( '' !== $custom ) {
		$lines = array( '<b>' . gl_ch_e( gl_ch_clean( 'gl_showcase' === $post->post_type ? 'از گالری مشتریان گیلدا' : get_the_title( $post ) ) ) . '</b>', '', gl_ch_e( $custom ) );
	} elseif ( 'product' === $post->post_type ) {
		$lines = gl_ch_lines_product( $post );
	} elseif ( 'gl_showcase' === $post->post_type ) {
		$lines = gl_ch_lines_showcase( $post );
	} else {
		$lines = gl_ch_lines_post( $post );
	}
	$foot = trim( (string) $s['footer'] );
	if ( '' !== $foot ) {
		$lines[] = '';
		$lines[] = gl_ch_e( $foot );
	}
	$buttons = gl_ch_buttons( $post, $net );
	// The link also goes into the text: media groups cannot carry buttons, and it survives a refused keyboard.
	if ( $buttons ) {
		$lines[] = '';
		$lines[] = '🔗 <a href="' . htmlspecialchars( $buttons[0][0]['url'], ENT_QUOTES, 'UTF-8' ) . '">' . gl_ch_e( preg_replace( '/^\W+\s*/u', '', $buttons[0][0]['text'] ) ) . '</a>';
	}
	$html   = trim( preg_replace( "/\n{3,}/", "\n\n", implode( "\n", $lines ) ) );
	$plain  = html_entity_decode( wp_strip_all_tags( preg_replace( '#<a href="([^"]+)">([^<]*)</a>#', '$2: $1', $html ) ), ENT_QUOTES, 'UTF-8' );
	$len    = mb_strlen( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) );
	$photos = $s['photo'] ? array_values( array_filter( gl_ch_photo_ids( $post ), 'gl_ch_photo_source' ) ) : array();
	if ( $photos && $len > GL_CH_CAPTION_MAX ) {
		// Too long for a caption: shorten the longest line until it fits.
		while ( $len > GL_CH_CAPTION_MAX - 10 ) {
			$longest = -1;
			$max_len = 0;
			foreach ( $lines as $i => $l ) {
				$l_len = mb_strlen( html_entity_decode( wp_strip_all_tags( $l ), ENT_QUOTES, 'UTF-8' ) );
				if ( false === strpos( $l, '<a ' ) && $l_len > $max_len ) {
					$longest = $i;
					$max_len = $l_len;
				}
			}
			if ( $longest < 0 ) {
				break;
			}
			$plain_l = html_entity_decode( wp_strip_all_tags( $lines[ $longest ] ), ENT_QUOTES, 'UTF-8' );
			$target  = max( 60, mb_strlen( $plain_l ) - ( $len - GL_CH_CAPTION_MAX + 20 ) );
			if ( $target >= mb_strlen( $plain_l ) ) {
				break;
			}
			$lines[ $longest ] = gl_ch_e( gl_ch_cut( $plain_l, $target ) );
			$html              = trim( preg_replace( "/\n{3,}/", "\n\n", implode( "\n", $lines ) ) );
			$len               = mb_strlen( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) );
		}
		$plain = html_entity_decode( wp_strip_all_tags( preg_replace( '#<a href="([^"]+)">([^<]*)</a>#', '$2: $1', $html ) ), ENT_QUOTES, 'UTF-8' );
	}
	return array(
		'html'    => $html,
		'plain'   => $plain,
		'buttons' => $buttons,
		'photos'  => $len <= GL_CH_CAPTION_MAX ? $photos : array(),
		'length'  => $len,
	);
}
