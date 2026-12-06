<?php
/**
 * Gallery card of one customer-showcase item.
 *
 * @param array $args id, i (index for the entrance delay).
 * @package bluebox
 */

$sid     = (int) $args['id'];
$photos  = gl_sc_photo_ids( $sid );
$rating  = (int) get_post_meta( $sid, 'gls_rating', true );
$product = (int) get_post_meta( $sid, 'gls_product', true );
$text    = trim( wp_strip_all_tags( get_post_field( 'post_content', $sid ) ) );
$delay   = min( 6, (int) ( isset( $args['i'] ) ? $args['i'] : 0 ) ) * 60;
?>
<article id="sc-<?php echo esc_attr( $sid ); ?>" class="break-inside-avoid overflow-hidden rounded-3xl border border-gray-100 bg-white shadow-sm transition hover:-translate-y-1 hover:shadow-xl hover:shadow-primary/5" data-reveal style="--d:<?php echo esc_attr( $delay ); ?>ms">
	<?php if ( $photos ) : ?>
		<button type="button" class="relative block w-full" @click="open(<?php echo esc_attr( $sid ); ?>, 0)" aria-label="دیدن عکس‌ها">
			<?php
			echo wp_get_attachment_image(
				$photos[0],
				'medium_large',
				false,
				array(
					'class'   => 'h-auto w-full object-cover',
					'loading' => 'lazy',
					'sizes'   => '(min-width: 1024px) 380px, (min-width: 640px) 50vw, 100vw',
					'alt'     => 'عکس مشتری گیلدا' . ( $product ? ' با ' . get_the_title( $product ) : '' ),
				)
			);
			?>
			<?php if ( count( $photos ) > 1 ) : ?>
				<span class="absolute end-3 top-3 rounded-full bg-black/55 px-3 text-xs font-bold leading-7 text-white"><?php echo esc_html( gl_sc_fa( count( $photos ) - 1 ) ); ?> عکس دیگر</span>
			<?php endif; ?>
		</button>
	<?php endif; ?>
	<div class="p-5">
		<?php if ( $rating ) : ?>
			<p class="mb-2 flex gap-0.5 text-amber-400" aria-label="<?php echo esc_attr( gl_sc_fa( $rating ) . ' از ۵ ستاره' ); ?>">
				<?php for ( $n = 1; $n <= 5; $n++ ) : ?>
					<svg viewBox="0 0 24 24" class="size-4 <?php echo $n <= $rating ? 'fill-current' : 'fill-gray-200'; ?>" aria-hidden="true"><path d="M12 2.8l2.8 5.9 6.4.8-4.7 4.4 1.2 6.4L12 17.2l-5.7 3.1 1.2-6.4L2.8 9.5l6.4-.8z"/></svg>
				<?php endfor; ?>
			</p>
		<?php endif; ?>
		<?php if ( '' !== $text ) : ?>
			<p class="leading-8 text-gray-600"><?php echo esc_html( $text ); ?></p>
		<?php endif; ?>
		<div class="mt-4 flex flex-wrap items-center justify-between gap-2">
			<span class="min-w-0 text-sm font-bold text-gray-800"><?php echo esc_html( gl_sc_public_name( $sid ) ); ?></span>
			<?php if ( $product && 'publish' === get_post_status( $product ) ) : ?>
				<a href="<?php echo esc_url( get_permalink( $product ) ); ?>" class="inline-flex min-h-9 min-w-0 items-center gap-1 rounded-full bg-gray-50 px-3 text-xs font-bold text-primary transition hover:bg-primary hover:text-white">
					<span class="min-w-0 truncate"><?php echo esc_html( get_the_title( $product ) ); ?></span>
					<?php get_template_part( 'template-parts/svg/chevron-left', null, array( 'size' => '12' ) ); ?>
				</a>
			<?php endif; ?>
		</div>
	</div>
</article>
