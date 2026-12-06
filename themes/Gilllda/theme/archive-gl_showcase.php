<?php
/**
 * «گالری مشتریان» — /gallery/ (CPT gl_showcase archive; only items with the customer's consent).
 * Lightbox: Alpine `glGallery` in javascript/showcase.js.
 *
 * @package bluebox
 */

$s       = gl_sc_settings();
$channel = function_exists( 'gl_ch_public_url' ) ? gl_ch_public_url( GL_SC_CPT ) : '';
$photos  = array();
if ( have_posts() ) {
	foreach ( $GLOBALS['wp_query']->posts as $p ) {
		$photos[ $p->ID ] = array_map(
			static function ( $id ) {
				$src = wp_get_attachment_image_src( $id, 'large' );
				return $src ? array( 'src' => $src[0], 'w' => (int) $src[1], 'h' => (int) $src[2] ) : null;
			},
			gl_sc_photo_ids( $p->ID )
		);
		$photos[ $p->ID ] = array_values( array_filter( $photos[ $p->ID ] ) );
	}
}

get_header();
?>
<main class="bg-gray-50 py-8 lg:py-14" dir="rtl" x-data="glGallery(<?php echo esc_attr( wp_json_encode( (object) $photos ) ); ?>)" @keydown.escape.window="close()" @keydown.arrow-left.window="step(1)" @keydown.arrow-right.window="step(-1)">
	<div class="container">
		<header class="mb-8 text-center lg:mb-12">
			<p class="mag-in mb-2 inline-flex items-center gap-2 text-sm font-bold text-secondary"><span class="h-0.5 w-6 bg-secondary"></span>از دست مشتریان</p>
			<h1 class="mag-in text-3xl font-black text-gray-800 lg:text-5xl" style="--d:60ms"><?php echo esc_html( $s['gallery_title'] ); ?></h1>
			<p class="mag-in mx-auto mt-3 max-w-[40rem] leading-8 text-gray-600" style="--d:120ms"><?php echo esc_html( $s['gallery_intro'] ); ?></p>
			<?php if ( $channel ) : ?>
				<a href="<?php echo esc_url( $channel ); ?>" target="_blank" rel="noopener" class="mag-in mt-5 inline-flex min-h-11 items-center gap-2 rounded-full border border-gray-200 bg-white px-5 text-sm font-bold text-primary transition hover:border-primary" style="--d:180ms">
					کانال گالری مشتریان
					<?php get_template_part( 'template-parts/svg/chevron-left', null, array( 'size' => '16' ) ); ?>
				</a>
			<?php endif; ?>
		</header>

		<?php if ( have_posts() ) : ?>
			<div class="columns-1 gap-5 sm:columns-2 lg:columns-3 [&>*]:mb-5">
				<?php
				$i = 0;
				while ( have_posts() ) :
					the_post();
					get_template_part( 'template-parts/showcase/card', null, array( 'id' => get_the_ID(), 'i' => $i++ ) );
				endwhile;
				?>
			</div>
			<div class="mt-8">
				<?php
				the_posts_pagination(
					array(
						'mid_size'  => 1,
						'prev_text' => 'قبلی',
						'next_text' => 'بعدی',
					)
				);
				?>
			</div>
		<?php else : ?>
			<div class="mx-auto max-w-[36rem] rounded-3xl border border-gray-100 bg-white p-8 text-center shadow-sm">
				<p class="text-xl font-black text-gray-800">به‌زودی…</p>
				<p class="mt-3 leading-8 text-gray-600">اولین عکس‌های مشتریان گیلدا به‌زودی اینجا می‌آید.</p>
			</div>
		<?php endif; ?>

		<section class="mt-12 rounded-3xl bg-primary p-6 text-center text-white lg:p-10">
			<p class="text-2xl font-black lg:text-3xl">شما هم از گیلدا خرید کرده‌اید؟</p>
			<p class="mx-auto mt-3 max-w-[36rem] leading-8 text-white/80">چند روز بعد از رسیدن سفارش، لینک ارسال عکس و نظر برایتان پیامک می‌شود. منتظر عکس کیف شما هستیم!</p>
			<a href="<?php echo esc_url( function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/shop/' ) ); ?>" class="mt-6 inline-flex min-h-11 items-center gap-1 rounded-full bg-secondary px-6 text-sm font-bold text-white transition hover:bg-white hover:text-primary">
				دیدن کیف‌ها
				<?php get_template_part( 'template-parts/svg/chevron-left', null, array( 'size' => '16' ) ); ?>
			</a>
		</section>
	</div>

	<!-- Lightbox -->
	<div class="fixed inset-0 z-[100] flex items-center justify-center bg-black/90 p-4" x-show="openId" x-transition.opacity style="display:none" @click.self="close()" role="dialog" aria-modal="true" aria-label="عکس مشتری">
		<button type="button" class="absolute end-4 top-4 flex size-11 items-center justify-center rounded-full bg-white/10 text-white hover:bg-white/20" @click="close()" aria-label="بستن">
			<?php get_template_part( 'template-parts/svg/close', null, array( 'size' => '18' ) ); ?>
		</button>
		<template x-if="current">
			<img :src="current.src" :width="current.w" :height="current.h" alt="عکس مشتری گیلدا" class="max-h-[85vh] max-w-full rounded-2xl object-contain">
		</template>
		<template x-if="list.length > 1">
			<div>
				<button type="button" class="absolute start-3 top-1/2 flex size-11 -translate-y-1/2 items-center justify-center rounded-full bg-white/10 text-white hover:bg-white/20" @click="step(-1)" aria-label="قبلی">
					<?php get_template_part( 'template-parts/svg/chevron-right', null, array( 'size' => '18' ) ); ?>
				</button>
				<button type="button" class="absolute end-3 top-1/2 flex size-11 -translate-y-1/2 items-center justify-center rounded-full bg-white/10 text-white hover:bg-white/20" @click="step(1)" aria-label="بعدی">
					<?php get_template_part( 'template-parts/svg/chevron-left', null, array( 'size' => '18' ) ); ?>
				</button>
				<p class="absolute inset-x-0 bottom-4 text-center text-sm text-white/80" x-text="faNum(index + 1) + ' از ' + faNum(list.length)"></p>
			</div>
		</template>
	</div>
</main>
<?php
get_footer();
