<?php
/**
 * Product categories: bottom sheet on mobile, centered dialog on desktop.
 *
 * Open/close state is the global `categoryOpen` flag on <body x-data> (header.php).
 * Focus handling and swipe-down-to-close live in javascript/category-sheet.js (`glCatSheet`).
 * Data (image, count, sub-categories) is cached by gl_cat_menu_items() in inc/product/category-menu.php.
 */
$gl_cats = function_exists('gl_cat_menu_items') ? gl_cat_menu_items() : [];
$gl_n    = count($gl_cats);

// Highlight the category being browsed (or the parent of the sub-category being browsed).
$gl_current = [];
if (function_exists('is_product_category') && is_product_category()) {
    $gl_qid     = get_queried_object_id();
    $gl_current = array_map('intval', array_merge([$gl_qid], get_ancestors($gl_qid, 'product_cat', 'taxonomy')));
}

$gl_shop_url = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/shop/');
$gl_cols     = $gl_n >= 3 ? 'lg:grid-cols-3' : ($gl_n === 2 ? 'lg:grid-cols-2' : '');
$gl_width    = $gl_n >= 3 ? 'lg:max-w-[60rem]' : 'lg:max-w-[42rem]';
?>
<div x-data="glCatSheet"
     x-show="categoryOpen"
     x-cloak
     @keydown.escape.window="categoryOpen && (categoryOpen = false)"
     id="categoryModal"
     class="fixed inset-0 z-[100]"
     style="display: none;">

    <div x-show="categoryOpen"
         x-transition:enter="transition-opacity ease-out duration-300 motion-reduce:transition-none"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition-opacity ease-in duration-200 motion-reduce:transition-none"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         @click="categoryOpen = false"
         class="absolute inset-0 bg-primary/40 backdrop-blur-[2px]"
         aria-hidden="true"></div>

    <div class="pointer-events-none absolute inset-0 flex items-end justify-center lg:items-center lg:p-8">
        <section x-ref="panel"
                 x-show="categoryOpen"
                 x-transition:enter="transition duration-[420ms] ease-[cubic-bezier(0.32,0.72,0,1)] lg:duration-300 motion-reduce:transition-none"
                 x-transition:enter-start="translate-y-full lg:translate-y-4 lg:scale-[.97] lg:opacity-0"
                 x-transition:enter-end="translate-y-0 lg:scale-100 lg:opacity-100"
                 x-transition:leave="transition duration-250 ease-in lg:duration-200 motion-reduce:transition-none"
                 x-transition:leave-start="translate-y-0 lg:scale-100 lg:opacity-100"
                 x-transition:leave-end="translate-y-full lg:translate-y-4 lg:scale-[.97] lg:opacity-0"
                 @keydown.tab="trap($event)"
                 role="dialog"
                 aria-modal="true"
                 aria-labelledby="gl-cat-title"
                 tabindex="-1"
                 class="pointer-events-auto relative flex max-h-[85dvh] w-full flex-col overflow-hidden rounded-t-3xl bg-white shadow-2xl outline-none sm:max-w-[36rem] lg:max-h-[min(46rem,88dvh)] lg:rounded-3xl <?php echo esc_attr($gl_width); ?>">

            <div data-gl-drag class="flex cursor-grab touch-none justify-center pb-1 pt-2.5 lg:hidden" aria-hidden="true">
                <span class="h-1.5 w-12 rounded-full bg-gray-300"></span>
            </div>

            <header data-gl-drag class="flex items-start justify-between gap-4 px-5 pb-4 pt-1 max-lg:touch-none lg:px-8 lg:pb-6 lg:pt-7">
                <div class="min-w-0">
                    <p class="flex items-center gap-2 text-sm font-bold text-secondary">
                        <span class="h-0.5 w-6 rounded-full bg-secondary" aria-hidden="true"></span>
                        خرید بر اساس دسته
                    </p>
                    <h2 id="gl-cat-title" class="mt-1.5 text-2xl font-black text-primary lg:text-3xl">دسته‌بندی محصولات</h2>
                    <p class="mt-1 text-sm leading-7 text-gray-500 max-lg:hidden">کیف مناسب هر موقعیت را از دسته‌ی خودش پیدا کنید.</p>
                </div>
                <button type="button"
                        @click="categoryOpen = false"
                        class="flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-2xl bg-gray-50 text-gray-500 transition hover:bg-gray-100 hover:text-primary focus-visible:outline-2 focus-visible:outline-primary"
                        aria-label="بستن دسته‌بندی‌ها">
                    <?php get_template_part('template-parts/svg/close', null, ['size' => 16]); ?>
                </button>
            </header>

            <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-4 pb-[max(1rem,env(safe-area-inset-bottom))] lg:px-8 lg:pb-8">
                <?php if ($gl_cats) : ?>
                    <ul class="grid gap-3 lg:gap-5 <?php echo esc_attr($gl_cols); ?>">
                        <?php foreach ($gl_cats as $gl_i => $gl_cat) :
                            $gl_is_current = in_array($gl_cat['id'], $gl_current, true);
                            $gl_img        = $gl_cat['img'];
                            ?>
                            <li class="gl-cat-in min-w-0" style="--d: <?php echo (int) $gl_i; ?>">
                                <a href="<?php echo esc_url($gl_cat['url']); ?>"
                                   <?php echo $gl_is_current ? 'aria-current="page"' : ''; ?>
                                   class="group flex min-h-11 items-center gap-4 rounded-3xl border bg-white p-2.5 pe-3 shadow-sm transition duration-300 hover:-translate-y-1 hover:shadow-xl hover:shadow-primary/5 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary motion-reduce:transition-none motion-reduce:hover:translate-y-0 lg:flex-col lg:items-stretch lg:gap-0 lg:p-3 <?php echo $gl_is_current ? 'border-secondary/30 ring-1 ring-secondary/20' : 'border-gray-100 hover:border-primary/10'; ?>">

                                    <span class="relative grid size-22 shrink-0 place-items-center overflow-hidden rounded-2xl bg-gradient-to-br from-primary/[0.07] via-gray-50 to-secondary/[0.08] lg:aspect-[5/4] lg:size-auto lg:w-full lg:rounded-[1.25rem]">
                                        <span class="absolute size-[84%] rounded-full bg-white shadow-[0_10px_30px_-8px_rgb(16_37_66/0.18)] transition duration-500 group-hover:scale-105 motion-reduce:transition-none lg:size-[68%]" aria-hidden="true"></span>
                                        <?php if ($gl_img) : ?>
                                            <img src="<?php echo esc_url($gl_img['src']); ?>"
                                                 <?php if ($gl_img['srcset']) : ?>srcset="<?php echo esc_attr($gl_img['srcset']); ?>" sizes="(min-width: 1024px) 260px, 80px"<?php endif; ?>
                                                 width="<?php echo (int) $gl_img['w']; ?>" height="<?php echo (int) $gl_img['h']; ?>"
                                                 alt="" loading="lazy" decoding="async"
                                                 onerror="this.hidden=true;this.nextElementSibling.hidden=false"
                                                 class="relative size-[96%] object-contain drop-shadow-[0_6px_8px_rgb(16_37_66/0.12)] transition duration-500 group-hover:-rotate-3 group-hover:scale-110 motion-reduce:transition-none motion-reduce:group-hover:rotate-0 motion-reduce:group-hover:scale-100 lg:size-[84%]">
                                        <?php endif; ?>
                                        <span class="relative text-primary/40" <?php echo $gl_img ? 'hidden' : ''; ?>>
                                            <?php get_template_part('template-parts/svg/tag', null, ['size' => 28]); ?>
                                        </span>
                                    </span>

                                    <span class="flex min-w-0 flex-1 items-center gap-3 lg:px-2 lg:pb-1 lg:pt-4">
                                        <span class="min-w-0 flex-1">
                                            <span class="block text-base font-black leading-7 text-primary lg:text-lg"><?php echo esc_html($gl_cat['name']); ?></span>
                                            <span class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-gray-500">
                                                <span><?php echo esc_html(gl_fa_num($gl_cat['count'])); ?> محصول</span>
                                                <?php if ($gl_is_current) : ?>
                                                    <span class="rounded-full bg-secondary/10 px-2 py-0.5 font-bold text-secondary">دسته فعلی</span>
                                                <?php endif; ?>
                                            </span>
                                        </span>
                                        <span class="grid size-10 shrink-0 place-items-center rounded-full bg-gray-50 text-primary transition duration-300 group-hover:-translate-x-1 group-hover:bg-secondary group-hover:text-white motion-reduce:transition-none" aria-hidden="true">
                                            <?php get_template_part('template-parts/svg/chevron-left', null, ['size' => 14]); ?>
                                        </span>
                                    </span>
                                </a>

                                <?php if (!empty($gl_cat['subs'])) : ?>
                                    <ul class="mt-2 flex flex-wrap gap-2 px-1" aria-label="<?php echo esc_attr('زیردسته‌های ' . $gl_cat['name']); ?>">
                                        <?php foreach ($gl_cat['subs'] as $gl_sub) :
                                            $gl_sub_current = in_array($gl_sub['id'], $gl_current, true);
                                            ?>
                                            <li>
                                                <a href="<?php echo esc_url($gl_sub['url']); ?>"
                                                   <?php echo $gl_sub_current ? 'aria-current="page"' : ''; ?>
                                                   class="flex min-h-11 items-center rounded-full border px-4 text-xs font-bold transition <?php echo $gl_sub_current ? 'border-primary bg-primary text-white' : 'border-gray-200 bg-white text-gray-600 hover:border-primary hover:text-primary'; ?>">
                                                    <?php echo esc_html($gl_sub['name']); ?>
                                                </a>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php else : ?>
                    <div class="flex flex-col items-center gap-3 rounded-3xl bg-gray-50 px-6 py-10 text-center text-gray-500">
                        <?php get_template_part('template-parts/svg/tag', null, ['size' => 40, 'class' => 'text-gray-300']); ?>
                        <p class="leading-8">هنوز دسته‌بندی‌ای برای نمایش وجود ندارد.</p>
                    </div>
                <?php endif; ?>

                <a href="<?php echo esc_url($gl_shop_url); ?>"
                   class="gl-cat-in group mt-4 flex min-h-13 items-center justify-between gap-3 rounded-2xl bg-primary px-5 py-3 font-bold text-white shadow-lg shadow-primary/15 transition duration-300 hover:bg-secondary hover:shadow-secondary/20 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary motion-reduce:transition-none lg:mt-6"
                   style="--d: <?php echo (int) $gl_n; ?>">
                    <span class="flex min-w-0 items-center gap-3">
                        <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-white/10" aria-hidden="true">
                            <?php get_template_part('template-parts/svg/shop', null, ['size' => 18]); ?>
                        </span>
                        مشاهده همه محصولات
                    </span>
                    <?php get_template_part('template-parts/svg/chevron-left', null, ['size' => 14, 'class' => 'transition duration-300 group-hover:-translate-x-1 motion-reduce:transition-none']); ?>
                </a>
            </div>
        </section>
    </div>
</div>
