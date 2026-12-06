<?php
get_header();
wp_reset_postdata();
?>
	<section class="container lg:pb-5 relative max-lg:px-0 lg:grid items-start lg:grid-cols-12">
		<?php
		get_template_part('template-parts/product/single/product', 'gallery');
		get_template_part('template-parts/product/single/product', 'attribute');
		get_template_part('template-parts/product/single/product', 'sidebar');
		get_template_part('template-parts/product/single/product', 'content');
		?>
	</section>

<?php
// Customer gallery strip «این کیف در دست مشتریان» (inc/showcase/showcase.php).
do_action( 'gl_product_showcase' );
?>

<div id="comments-section"
		 class="bg-white relative"
		 x-intersect:enter.margin.-15%.0px.-70%.0px="active = 'comments'">
		<?php
		if (comments_open() || get_comments_number()) {
			comments_template();
		}
		?>
	</div>
<?php
get_template_part('template-parts/product/single/mobile-fix-cta');
global $product;
if ( $product ) {
	get_template_part( 'template-parts/product/restock', 'form', array( 'product' => $product, 'mode' => 'modal' ) );
}
get_template_part('template-parts/product/single/product', 'notice');
get_template_part('template-parts/product/single/related-product');
get_template_part('template-parts/product/single/related-post');
get_template_part('template-parts/product/single/other-product');
 get_footer();
