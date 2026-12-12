<?php
global $product;

// Customer photos for this bag: «تجربه مشتریان» items + legacy «نمونه کار» posts (inc/showcase/showcase.php).
$gl_cust = function_exists('gl_product_customer_photos') ? gl_product_customer_photos(get_the_ID()) : ['items' => [], 'photos' => [], 'legacy' => []];
$has_portfolio = (bool) ($gl_cust['items'] || $gl_cust['legacy']);
?>

<div x-data="{ active: 'details' }"
	 class="lg:col-span-12 xl:col-span-9 z-0 bg-white flex flex-col lg:py-8 max-lg:px-3 lg:pe-8 rtl" dir="rtl">

	<nav class="sticky w-full <?= is_admin_bar_showing() ? 'lg:top-22' : 'lg:top-14 '; ?> top-12 gap-x-2 flex border-b z-[2] bg-white border-black/10">
		<?php
		$btnClass = 'py-3 pl-2 text-sm cursor-pointer transition-all duration-300 font-bold text-nowrap';
		$titleClass = 'border-b-2 w-fit font-bold py-2 my-4 border-primary/70';
		$sectionCLass = 'bg-white border-b border-black/10 flex flex-col relative pb-5';
		?>

		<div
			class="absolute bottom-0 h-0.5 bg-primary transition-all duration-300 ease-in-out"
			:class="{
              'right-0 w-[55px]': active === 'details',
              'right-[65px] w-[90px]': active === 'gallery',
              '<?= $has_portfolio ? 'right-[165px]' : 'right-[65px]'; ?> w-[45px]': active === 'comments'
          }">
		</div>

		<button
			@click.prevent="document.getElementById('details').scrollIntoView({behavior: 'smooth'})"
			:class="active === 'details' ? 'text-primary' : 'text-gray-400 hover:text-gray-600'"
			class="<?= $btnClass; ?>">
			توضیحات
		</button>

		<?php if ($has_portfolio): ?>
			<button
				@click.prevent="document.getElementById('gallery').scrollIntoView({behavior: 'smooth'})"
				:class="active === 'gallery' ? 'text-primary' : 'text-gray-400 hover:text-gray-600'"
				class="<?= $btnClass; ?>">
				عکس مشتریان
			</button>
		<?php endif; ?>

		<button
			@click.prevent="document.getElementById('comments-section').scrollIntoView({behavior: 'smooth'})"
			:class="active === 'comments' ? 'text-primary' : 'text-gray-400 hover:text-gray-600'"
			class="<?= $btnClass; ?>">
			دیدگاه
		</button>
	</nav>
<!--    --><?php //wc_display_product_attributes($product);?>

	<div class="<?= $sectionCLass; ?>"
		 x-data="{showMore : true}"
		 id="details"
		 x-intersect:enter.margin.-15%.0px.-70%.0px="active = 'details'">
		<h2 class="<?= $titleClass; ?>">توضیحات</h2>
		<article :class="showMore ? 'max-h-[150px]' : ''"
				 class="prose prose-sm max-w-none h-fit duration-500 overflow-hidden text-justify transition-all leading-7">
			<?php the_content() ?>
		</article>

		<div :class="showMore ? '' : 'hidden'"
			 class="bg-gradient-to-t from-white/95 via-white/85 via-70% h-24 absolute bottom-0 w-full"></div>
		<button
			:class="showMore ? '-translate-y-1/2' : ' my-3 sticky bottom-32 lg:bottom-5'"
			@click="showMore = !showMore"
			class="bg-icon border flex items-center justify-center gap-1 text-sm z-0 border-icon transition-all cursor-pointer hover:brightness-105 rounded-sm px-16 lg:px-12 mx-auto py-1">
          <span x-show="!showMore">
             <?php get_template_part('template-parts/svg/close', null, ['class' => 'text-gray-700', 'size' => '15']); ?>
          </span>
			<span x-text="showMore ? 'بیشتر' : 'بستن'"></span>
		</button>
	</div>

	<?php if ($has_portfolio): ?>
		<div id="gallery"
			 x-intersect:enter.margin.-15%.0px.-70%.0px="active = 'gallery'"
			 class="<?= $sectionCLass; ?> py-6 overflow-hidden">
			<div class="flex items-center justify-between gap-3">
				<h2 class="<?= $titleClass; ?>">عکس‌های مشتریان</h2>
				<?php if (function_exists('gl_sc_gallery_url')) : ?>
					<a href="<?= esc_url(gl_sc_gallery_url()); ?>" class="inline-flex min-h-11 shrink-0 items-center gap-1 text-sm font-bold text-primary hover:text-secondary">
						همه عکس‌ها
						<?php get_template_part('template-parts/svg/chevron-left', null, ['size' => '14']); ?>
					</a>
				<?php endif; ?>
			</div>

			<div class="flex snap-x gap-3 overflow-x-auto pb-2">
				<?php foreach ($gl_cust['items'] as $sid) :
					$photos = gl_sc_photo_ids($sid);
					$text   = trim(wp_strip_all_tags(get_post_field('post_content', $sid)));
					?>
					<a href="<?= esc_url(gl_sc_gallery_url() . '#sc-' . $sid); ?>" class="group relative block w-40 shrink-0 snap-start overflow-hidden rounded-3xl border border-gray-100 bg-white shadow-sm lg:w-48">
						<span class="relative block overflow-hidden">
							<?= wp_get_attachment_image($photos[0], 'woocommerce_thumbnail', false, ['class' => 'aspect-square w-full object-cover transition duration-500 group-hover:scale-105', 'loading' => 'lazy', 'alt' => 'عکس مشتری گیلدا با ' . get_the_title()]); ?>
							<?php if (count($photos) > 1) : ?>
								<span class="absolute bottom-2 start-2 rounded-full bg-black/55 px-2 text-[11px] font-bold leading-5 text-white"><?= esc_html(gl_sc_fa(count($photos)) . ' عکس'); ?></span>
							<?php endif; ?>
						</span>
						<span class="block p-3">
							<span class="block text-xs font-bold text-gray-800"><?= esc_html(gl_sc_public_name($sid)); ?></span>
							<?php if ('' !== $text) : ?>
								<span class="mt-1 line-clamp-2 block text-xs leading-6 text-gray-500"><?= esc_html($text); ?></span>
							<?php endif; ?>
						</span>
					</a>
				<?php endforeach; ?>
				<?php foreach ($gl_cust['legacy'] as $pid) : ?>
					<span class="block w-40 shrink-0 snap-start overflow-hidden rounded-3xl border border-gray-100 bg-white shadow-sm lg:w-48">
						<?= get_the_post_thumbnail($pid, 'woocommerce_thumbnail', ['class' => 'aspect-square w-full object-cover', 'loading' => 'lazy', 'alt' => esc_attr(get_the_title($pid))]); ?>
					</span>
				<?php endforeach; ?>
			</div>
		</div>
	<?php endif; ?>
        <?php
        $args = array(
            'title' => 'سوالات متداول'
        );
        get_template_part('template-parts/global/faq-list', null, $args);?>
    <div class="bg-white relative">
        <?php get_template_part('template-parts/blog/single/rating', null, ['class' => 'w-full max-lg:border-b-4 lg:border-s-4 max-lg:border-b-amber-400 lg:border-s-amber-400 rounded-lg flex max-lg:flex-col border-amber-400/30 ']);
        if (wp_is_mobile()):
            get_template_part('template-parts/shop/property', null, ['class' => 'lg:hidden  border-b pb-3 border-gray-200']);
        endif;
        ?>
    </div>
</div>
