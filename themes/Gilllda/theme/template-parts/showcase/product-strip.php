<?php
/**
 * «عکس‌های مشتریان از این کیف» — under the single-product summary (inc/showcase/showcase.php).
 *
 * @param array $args ids (showcase ids), product.
 * @package bluebox
 */

$ids = (array) $args['ids'];
?>
<section class="my-10 lg:my-14" dir="rtl" aria-labelledby="gl-sc-strip-title">
	<div class="mb-4 flex items-end justify-between gap-4">
		<div class="min-w-0">
			<p class="mb-1 inline-flex items-center gap-2 text-sm font-bold text-secondary"><span class="h-0.5 w-6 bg-secondary"></span>گالری مشتریان</p>
			<h2 id="gl-sc-strip-title" class="text-2xl font-black text-gray-800 lg:text-3xl">این کیف در دست مشتریان</h2>
		</div>
		<a href="<?php echo esc_url( gl_sc_gallery_url() ); ?>" class="inline-flex min-h-11 shrink-0 items-center gap-1 text-sm font-bold text-primary hover:text-secondary">
			همه عکس‌ها
			<?php get_template_part( 'template-parts/svg/chevron-left', null, array( 'size' => '14' ) ); ?>
		</a>
	</div>
	<div class="flex snap-x gap-3 overflow-x-auto pb-2">
		<?php
		foreach ( $ids as $sid ) :
			$photos = gl_sc_photo_ids( $sid );
			if ( ! $photos ) {
				continue;
			}
			$text = trim( wp_strip_all_tags( get_post_field( 'post_content', $sid ) ) );
			?>
			<a href="<?php echo esc_url( gl_sc_gallery_url() . '#sc-' . $sid ); ?>" class="group relative block w-40 shrink-0 snap-start overflow-hidden rounded-3xl border border-gray-100 bg-white shadow-sm lg:w-52">
				<?php echo wp_get_attachment_image( $photos[0], 'woocommerce_thumbnail', false, array( 'class' => 'aspect-square w-full object-cover transition duration-500 group-hover:scale-105', 'loading' => 'lazy', 'alt' => 'عکس مشتری گیلدا' ) ); ?>
				<span class="block p-3">
					<span class="block text-xs font-bold text-gray-800"><?php echo esc_html( gl_sc_public_name( $sid ) ); ?></span>
					<?php if ( '' !== $text ) : ?>
						<span class="mt-1 line-clamp-2 block text-xs leading-6 text-gray-500"><?php echo esc_html( $text ); ?></span>
					<?php endif; ?>
				</span>
			</a>
		<?php endforeach; ?>
	</div>
</section>
