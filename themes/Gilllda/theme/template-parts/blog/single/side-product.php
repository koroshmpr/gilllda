<?php
/**
 * Product card for the article sidebar («محصولات این مقاله»).
 * Hover: lift + second gallery image fades in (same idea as the shop card) + light sweep + arrow slides.
 * On sale (regular sale price or a running flash discount — both lower the displayed price):
 * red ring, «٪ تخفیف» badge on the image, struck regular price and the flash countdown if any.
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
$on_sale  = $reg > 0 && $price > 0 && $price < $reg;
$pct      = $on_sale ? (int) round(($reg - $price) / $reg * 100) : 0;
$in_stock = $p->is_in_stock();
$link     = function_exists('gl_lp_enabled') && gl_lp_enabled($pid)
    ? gl_lp_url($pid, ['utm_source' => 'blog', 'utm_medium' => 'sidebar'])
    : $p->get_permalink();
$gallery  = $p->get_gallery_image_ids();
$hover_id = $gallery[0] ?? 0;
$fmt      = static fn($n) => function_exists('gl_fa_num') ? gl_fa_num(number_format($n)) : number_format_i18n($n);
?>
<a href="<?= esc_url($link); ?>"
   class="group relative isolate flex items-center gap-3 overflow-hidden rounded-2xl border bg-white p-2.5 pe-3 transition duration-300 hover:-translate-y-0.5 hover:shadow-xl hover:shadow-primary/10 motion-reduce:transition-none motion-reduce:hover:translate-y-0 <?= $on_sale ? 'border-secondary/25 bg-gradient-to-l from-secondary/[0.05] to-white' : 'border-gray-100 hover:border-gray-200'; ?>">
    <!-- light sweep on hover -->
    <span class="pointer-events-none absolute inset-y-0 -start-1/2 z-10 w-1/3 -skew-x-12 bg-gradient-to-l from-transparent via-white/60 to-transparent opacity-0 transition duration-700 group-hover:translate-x-[-380%] group-hover:opacity-100 motion-reduce:hidden" aria-hidden="true"></span>

    <span class="relative block size-20 shrink-0 overflow-hidden rounded-xl bg-gray-50">
        <?= $p->get_image('woocommerce_thumbnail', ['class' => 'absolute inset-0 size-full object-cover transition duration-500 group-hover:scale-110' . ($hover_id ? ' group-hover:opacity-0' : '') . ($in_stock ? '' : ' grayscale-[35%]'), 'loading' => 'lazy', 'alt' => esc_attr($p->get_name())]); ?>
        <?php if ($hover_id) : ?>
            <?= wp_get_attachment_image($hover_id, 'woocommerce_thumbnail', false, ['class' => 'absolute inset-0 size-full scale-110 object-cover opacity-0 transition duration-500 group-hover:scale-100 group-hover:opacity-100', 'loading' => 'lazy', 'alt' => '', 'aria-hidden' => 'true']); ?>
        <?php endif; ?>
        <?php if ($on_sale && $pct > 0 && $in_stock) : ?>
            <span class="absolute start-1 top-1 z-[2] inline-flex items-center rounded-full bg-secondary px-1.5 py-0.5 text-[10px] font-black text-white shadow-lg shadow-secondary/30">
                <span class="me-0.5 size-1.5 rounded-full bg-white motion-safe:animate-pulse" aria-hidden="true"></span><?= esc_html(gl_fa_num($pct)); ?>٪
            </span>
        <?php elseif (!$in_stock) : ?>
            <span class="absolute inset-x-1 bottom-1 z-[2] rounded-full bg-primary/85 py-0.5 text-center text-[10px] font-bold text-white">ناموجود</span>
        <?php endif; ?>
    </span>

    <span class="min-w-0 flex-1">
        <span class="block truncate font-black text-gray-900 transition group-hover:text-secondary"><?= esc_html($p->get_name()); ?></span>
        <?php if ($on_sale && $in_stock) : ?>
            <span class="mt-0.5 block text-[11px] font-bold text-secondary"><?= esc_html(gl_fa_num($pct)); ?>٪ تخفیف ویژه</span>
            <span class="mt-0.5 flex flex-wrap items-baseline gap-x-2">
                <span class="text-sm font-black text-gray-900"><span dir="ltr"><?= esc_html($fmt($price)); ?></span> <span class="text-[10px] font-bold text-gray-500">تومان</span></span>
                <del class="text-[11px] text-gray-400" aria-label="قیمت قبل"><span dir="ltr"><?= esc_html($fmt($reg)); ?></span></del>
            </span>
        <?php elseif ($price > 0) : ?>
            <span class="mt-1 block text-sm font-bold text-gray-700"><span dir="ltr"><?= esc_html($fmt($price)); ?></span> <span class="text-[10px] text-gray-500">تومان</span></span>
        <?php endif; ?>
        <?php if ($in_stock && function_exists('gl_flash_timer')) : // flash countdown (running or "starts in") ?>
            <span class="mt-1 block"><?= gl_flash_timer($p, 'card'); // phpcs:ignore -- built from escaped parts. ?></span>
        <?php endif; ?>
    </span>

    <span class="flex size-9 shrink-0 items-center justify-center rounded-full transition duration-300 group-hover:-translate-x-1 <?= $on_sale ? 'bg-secondary text-white' : 'bg-gray-100 text-gray-700 group-hover:bg-primary group-hover:text-white'; ?>" aria-hidden="true">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M19 12H5m6-6-6 6 6 6"/></svg>
    </span>
</a>
