<?php
$current_page = (get_query_var('paged')) ? get_query_var('paged') : 1;

// 1. Check if it's the first page
// 2. Check if the $_GET array is empty (no URL parameters like ?filter_color=...)
if ($current_page == 1 && empty($_GET)) :

	// «استوری‌ها» (inc/stories/stories.php): built automatically from products, posts and customer photos.
	if ( function_exists( 'gl_stories_rail' ) ) {
		gl_stories_rail( 'shop' );
	}

	// Banners from «بازاریابی ← کمپین‌ها» (slot «shop») replace the old ACF slider when there are any.
	if ( ! function_exists( 'gl_pr_slot' ) || ! gl_pr_slot( 'shop' ) ) {
		get_template_part('template-parts/shop/slider');
	}

	$args = array(
		'class' => 'w-full mb-4',
        'mobilePerPage' => '1.7',
        'tabletPerPage' => '2.3',
        'lapTopPerPage' => '3.3',
        'perPage' => '4.2',
	);
	get_template_part('template-parts/product/colored-product-slider', null, $args);

endif; 
