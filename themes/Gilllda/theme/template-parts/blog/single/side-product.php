<?php
/**
 * Product banner for the article sidebar — one per related product chosen on the post.
 * Short 4:1 strip: photo (second gallery image fades in on hover), name, price with the struck
 * regular price and a «٪ تخفیف» badge when discounted (sale price or a running timed sale), arrow.
 * No countdown here — the strip stays calm; the product page / cards carry the timer.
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
$fmt      = static fn($n) => function_exists('gl_fa_num') ? gl_fa_num(number_format($n)) : number_format_i18n($n);
?>
<a href="<?= esc_url($link); ?>"
   class="group relative flex aspect-[4/1] w-full items-stretch overflow-hidden rounded-2xl border bg-white transition duration-300 hover:-translate-y-0.5 hover:shadow-lg hover:shadow-primary/10 motion-reduce:transition-none motion-reduce:hover:translate-y-0 <?= $on_sale ? 'border-secondary/25 bg-gradient-to-l from-white via-white to-secondary/[0.07]' : 'border-gray-100 hover:border-gray-200'; ?>">

    <span class="relative block aspect-square h-full shrink-0 overflow-hidden bg-gray-50">
        <?= $p->get_image('woocommerce_thumbnail', ['class' => 'absolute inset-0 size-full object-contain p-1.5 transition duration-500 group-hover:scale-110' . ($hover_id ? ' group-hover:opacity-0' : '') . ($in_stock ? '' : ' grayscale-[35%]'), 'loading' => 'lazy', 'sizes' => '96px', 'alt' => esc_attr($p->get_name())]); ?>
        <?php if ($hover_id) : ?>
            <?= wp_get_attachment_image($hover_id, 'woocommerce_thumbnail', false, ['class' => 'absolute inset-0 size-full scale-110 object-contain p-1.5 opacity-0 transition duration-500 group-hover:scale-100 group-hover:opacity-100', 'loading' => 'lazy', 'sizes' => '96px', 'alt' => '', 'aria-hidden' => 'true']); ?>
        <?php endif; ?>
    </span>

    <span class="flex min-w-0 flex-1 flex-col justify-center gap-1 px-3">
        <span class="flex min-w-0 items-center gap-2">
            <span class="truncate font-black text-gray-900 transition group-hover:text-secondary"><?= esc_html($p->get_name()); ?></span>
            <?php if ($on_sale && $pct > 0) : ?>
                <span class="inline-flex shrink-0 items-center gap-1 rounded-full bg-secondary px-2 py-0.5 text-[11px] font-black text-white">
                    <span class="size-1.5 rounded-full bg-white motion-safe:animate-pulse" aria-hidden="true"></span><?= esc_html(gl_fa_num($pct)); ?>٪ تخفیف
                </span>
            <?php elseif (!$in_stock) : ?>
                <span class="shrink-0 rounded-full bg-gray-100 px-2 py-0.5 text-[11px] font-bold text-gray-500">ناموجود</span>
            <?php endif; ?>
        </span>
        <?php if ($price > 0) : ?>
            <span class="flex min-w-0 flex-wrap items-baseline gap-x-2 leading-tight">
                <span class="text-sm font-black <?= $on_sale ? 'text-secondary' : 'text-gray-700'; ?>"><span dir="ltr"><?= esc_html($fmt($price)); ?></span> <span class="text-[10px] font-bold text-gray-500">تومان</span></span>
                <?php if ($on_sale) : ?>
                    <del class="text-[11px] text-gray-400" aria-label="قیمت قبل"><span dir="ltr"><?= esc_html($fmt($reg)); ?></span></del>
                <?php endif; ?>
            </span>
        <?php endif; ?>
    </span>

    <span class="flex shrink-0 items-center pe-3">
        <span class="flex size-9 items-center justify-center rounded-full transition duration-300 group-hover:-translate-x-1 <?= $on_sale ? 'bg-secondary text-white' : 'bg-gray-100 text-gray-700 group-hover:bg-primary group-hover:text-white'; ?>" aria-hidden="true">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M19 12H5m6-6-6 6 6 6"/></svg>
        </span>
    </span>
</a>
