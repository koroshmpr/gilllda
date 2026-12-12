<?php
/**
 * Product banner for the article sidebar — one per related product chosen on the post.
 * Photo (second gallery image fades in on hover) with the discount badge and, during a timed sale,
 * the countdown along the photo's bottom edge; below it name, price (struck regular price when
 * discounted) and a full-width CTA.
 *
 * $args: product (WC_Product).
 */
$p = $args['product'] ?? null;
if (!$p instanceof WC_Product) {
    return;
}
$pid = $p->get_id();
if ($p->is_type('variable')) {
    $price = (float) $p->get_variation_price('min', true);
    $reg   = (float) $p->get_variation_regular_price('min', true);
} else {
    $price = (float) wc_get_price_to_display($p);
    $reg   = (float) wc_get_price_to_display($p, ['price' => $p->get_regular_price()]);
}
$in_stock = $p->is_in_stock();
$on_sale  = $in_stock && $reg > 0 && $price > 0 && $price < $reg;
$pct      = $on_sale ? (int) round(($reg - $price) / $reg * 100) : 0;
$link     = function_exists('gl_lp_enabled') && gl_lp_enabled($pid)
    ? gl_lp_url($pid, ['utm_source' => 'blog', 'utm_medium' => 'sidebar'])
    : $p->get_permalink();
$gallery  = $p->get_gallery_image_ids();
$hover_id = $gallery[0] ?? 0;
$timer    = ($in_stock && function_exists('gl_flash_timer')) ? gl_flash_timer($p, 'card') : '';
$cats     = wc_get_product_terms($pid, 'product_cat', ['fields' => 'names']);
$fmt      = static fn($n) => function_exists('gl_fa_num') ? gl_fa_num(number_format($n)) : number_format_i18n($n);
?>
<a href="<?= esc_url($link); ?>"
   class="group relative block overflow-hidden rounded-3xl border bg-white shadow-sm transition duration-300 hover:-translate-y-1 hover:shadow-xl hover:shadow-primary/10 motion-reduce:transition-none motion-reduce:hover:translate-y-0 <?= $on_sale ? 'border-secondary/25' : 'border-gray-100'; ?>">

    <span class="relative block aspect-[16/10] overflow-hidden bg-gradient-to-b from-gray-50 to-white">
        <?= $p->get_image('woocommerce_single', ['class' => 'absolute inset-0 size-full object-contain p-4 transition duration-500 group-hover:scale-105' . ($hover_id ? ' group-hover:opacity-0' : '') . ($in_stock ? '' : ' grayscale-[35%]'), 'loading' => 'lazy', 'sizes' => '380px', 'alt' => esc_attr($p->get_name())]); ?>
        <?php if ($hover_id) : ?>
            <?= wp_get_attachment_image($hover_id, 'woocommerce_single', false, ['class' => 'absolute inset-0 size-full scale-105 object-contain p-4 opacity-0 transition duration-500 group-hover:scale-100 group-hover:opacity-100', 'loading' => 'lazy', 'sizes' => '380px', 'alt' => '', 'aria-hidden' => 'true']); ?>
        <?php endif; ?>

        <?php if ($cats) : ?>
            <span class="absolute end-3 top-3 z-[2] rounded-full bg-white/90 px-2.5 py-1 text-[11px] font-bold text-gray-700 shadow-sm backdrop-blur"><?= esc_html($cats[0]); ?></span>
        <?php endif; ?>
        <?php if ($on_sale && $pct > 0) : ?>
            <span class="absolute start-3 top-3 z-[2] inline-flex items-center gap-1 rounded-full bg-secondary px-2.5 py-1 text-xs font-black text-white shadow-lg shadow-secondary/30">
                <span class="size-1.5 rounded-full bg-white motion-safe:animate-pulse" aria-hidden="true"></span><?= esc_html(gl_fa_num($pct)); ?>٪ تخفیف
            </span>
        <?php elseif (!$in_stock) : ?>
            <span class="absolute start-3 top-3 z-[2] rounded-full bg-primary/85 px-2.5 py-1 text-xs font-bold text-white">ناموجود</span>
        <?php endif; ?>

        <?= $timer; // phpcs:ignore -- built from escaped parts; .glt--card sits on the photo's bottom edge. ?>
    </span>

    <span class="block p-4 pt-3">
        <span class="flex items-start justify-between gap-3">
            <span class="min-w-0 truncate text-lg font-black text-gray-900 transition group-hover:text-secondary"><?= esc_html($p->get_name()); ?></span>
            <?php if ($price > 0) : ?>
                <span class="shrink-0 text-end leading-tight">
                    <?php if ($on_sale) : ?>
                        <del class="block text-xs text-gray-400" aria-label="قیمت قبل"><span dir="ltr"><?= esc_html($fmt($reg)); ?></span></del>
                    <?php endif; ?>
                    <span class="block text-base font-black <?= $on_sale ? 'text-secondary' : 'text-gray-900'; ?>"><span dir="ltr"><?= esc_html($fmt($price)); ?></span> <span class="text-[11px] font-bold text-gray-500">تومان</span></span>
                </span>
            <?php endif; ?>
        </span>

        <span class="mt-3 flex min-h-11 items-center justify-center gap-2 rounded-2xl text-sm font-bold text-white transition duration-300 <?= $on_sale ? 'bg-secondary group-hover:bg-secondary/90' : 'bg-primary group-hover:bg-secondary'; ?>">
            <?= $in_stock ? ($on_sale ? 'خرید با تخفیف' : 'مشاهده و خرید') : 'مشاهده محصول'; ?>
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" class="transition duration-300 group-hover:-translate-x-1" aria-hidden="true"><path d="M19 12H5m6-6-6 6 6 6"/></svg>
        </span>
    </span>
</a>
