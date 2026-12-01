<?php
/**
 * Template Name: درخواست موجودی (خبرم کن)
 *
 * Used automatically for the page with slug `make-available` (see inc/product/restock.php).
 * /make-available/?product=ID (or the legacy /make-available/?ID) shows the form for that
 * product; without a product it lists every sold-out product to pick from.
 */
get_header();

$product = null;
if ( function_exists( 'wc_get_product' ) && function_exists( 'gl_restock_request_product_id' ) ) {
	$pid     = gl_restock_request_product_id();
	$product = $pid ? wc_get_product( $pid ) : null;
	if ( $product && ( 'publish' !== $product->get_status() || ! gl_restock_targets( $product ) ) ) {
		$product = null;
	}
}
?>
<main class="bg-gray-50 py-8 lg:py-14" dir="rtl">
	<div class="container max-w-[68rem]">
		<header class="mb-6 text-center lg:mb-10">
			<p class="mag-in mb-2 inline-flex items-center gap-2 text-sm font-bold text-secondary"><span class="h-0.5 w-6 bg-secondary"></span>خبرم کن</p>
			<h1 class="mag-in text-3xl font-black text-gray-800 lg:text-5xl" style="--d:60ms"><?php the_title(); ?></h1>
			<p class="mag-in mx-auto mt-3 max-w-[36rem] leading-8 text-gray-600" style="--d:120ms">
				کیفی که دوستش دارید تمام شده؟ شماره‌تان را بگذارید؛ به محض موجود شدن، اولین نفری هستید که باخبر می‌شود.
			</p>
		</header>

		<?php if ( $product ) : ?>
			<div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_20rem] xl:grid-cols-[minmax(0,1fr)_22rem]">
				<div class="min-w-0">
					<?php get_template_part( 'template-parts/product/restock', 'form', array( 'product' => $product, 'mode' => 'inline' ) ); ?>
				</div>
				<aside class="rounded-3xl border border-gray-100 bg-white p-5 shadow-sm lg:sticky lg:top-24">
					<p class="mb-4 text-sm font-black text-gray-800">چطور خبرتان می‌کنیم؟</p>
					<ol class="flex flex-col gap-4 text-sm leading-7 text-gray-600">
						<?php
						$steps = array(
							array( 'درخواست را ثبت کنید', 'رنگ و تعداد مورد نیاز را مشخص کنید.' ),
							array( 'ما در جریانیم', 'تعداد درخواست‌ها در تأمین دوباره‌ی همین مدل اثر دارد.' ),
							array( 'اولین نفر باخبر می‌شوید', 'به محض موجود شدن، با پیامک یا تماس خبرتان می‌کنیم.' ),
						);
						foreach ( $steps as $i => $s ) :
							?>
							<li class="flex gap-3">
								<span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-primary text-sm font-bold text-white"><?php echo esc_html( gl_fa_num( $i + 1 ) ); ?></span>
								<span><strong class="block text-gray-800"><?php echo esc_html( $s[0] ); ?></strong><?php echo esc_html( $s[1] ); ?></span>
							</li>
						<?php endforeach; ?>
					</ol>
					<a href="<?php echo esc_url( $product->get_permalink() ); ?>"
					   class="mt-5 flex min-h-11 items-center justify-center gap-1 rounded-full border border-gray-200 text-sm font-bold text-primary transition hover:bg-gray-50">
						بازگشت به صفحه‌ی محصول
						<?php get_template_part( 'template-parts/svg/chevron-left', null, array( 'size' => '16' ) ); ?>
					</a>
				</aside>
			</div>
		<?php else : ?>
			<?php get_template_part( 'template-parts/product/restock', 'picker' ); ?>
		<?php endif; ?>
	</div>
</main>
<?php
get_footer();
