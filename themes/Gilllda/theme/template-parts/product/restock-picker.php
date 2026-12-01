<?php
/**
 * Grid of products (or colours) that are currently sold out, each linking to its
 * «خبرم کن» form. Used on /make-available/ without a product and by [gl_restock].
 */
if ( ! function_exists( 'wc_get_products' ) || ! function_exists( 'gl_restock_targets' ) ) {
	return;
}
$candidates = wc_get_products(
	array(
		'status'  => 'publish',
		'limit'   => 60,
		'type'    => array( 'simple', 'variable' ),
		'orderby' => 'date',
		'order'   => 'DESC',
	)
);
$items = array();
foreach ( $candidates as $p ) {
	$targets = gl_restock_targets( $p );
	if ( $targets ) {
		$items[] = array( $p, $targets );
	}
}
?>
<?php if ( $items ) : ?>
	<p class="mb-4 text-sm font-bold text-gray-700">کدام محصول را می‌خواهید؟</p>
	<div class="grid grid-cols-2 gap-3 lg:grid-cols-4 lg:gap-5">
		<?php foreach ( $items as $i => list( $p, $targets ) ) :
			$labels = $p->is_type( 'variable' ) ? implode( '، ', wp_list_pluck( $targets, 'label' ) ) : '';
			?>
			<a href="<?php echo esc_url( gl_restock_page_url( $p->get_id() ) ); ?>"
			   data-reveal style="--d:<?php echo (int) ( $i * 60 ); ?>ms"
			   class="group flex flex-col overflow-hidden rounded-3xl border border-gray-100 bg-white shadow-sm transition-all hover:-translate-y-1 hover:shadow-xl hover:shadow-primary/5">
				<span class="relative block aspect-square bg-white p-4">
					<?php echo wp_get_attachment_image( $p->get_image_id(), 'woocommerce_thumbnail', false, array( 'class' => 'size-full object-contain opacity-80 transition group-hover:opacity-100', 'loading' => 'lazy' ) ); ?>
					<span class="absolute start-2 top-2 rounded-full bg-primary/85 px-2.5 py-1 text-[11px] font-bold text-white">ناموجود</span>
				</span>
				<span class="flex min-w-0 flex-1 flex-col gap-1 p-3">
					<span class="line-clamp-1 text-sm font-bold text-gray-800"><?php echo esc_html( $p->get_name() ); ?></span>
					<?php if ( $labels ) : ?>
						<span class="line-clamp-1 text-xs text-gray-500">رنگ: <?php echo esc_html( $labels ); ?></span>
					<?php endif; ?>
					<span class="mt-2 flex min-h-11 items-center justify-center rounded-full border border-secondary/30 text-xs font-bold text-secondary transition group-hover:bg-secondary group-hover:text-white">خبرم کن</span>
				</span>
			</a>
		<?php endforeach; ?>
	</div>
<?php else : ?>
	<div class="rounded-3xl border border-gray-100 bg-white p-8 text-center shadow-sm">
		<p class="text-lg font-black text-gray-800">همه‌ی محصولات موجودند 🎉</p>
		<p class="mt-1 text-sm leading-7 text-gray-600">در حال حاضر محصول ناموجودی نداریم.</p>
		<a href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>"
		   class="mx-auto mt-4 flex min-h-11 w-fit items-center rounded-full bg-primary px-6 text-sm font-bold text-white">رفتن به فروشگاه</a>
	</div>
<?php endif; ?>
