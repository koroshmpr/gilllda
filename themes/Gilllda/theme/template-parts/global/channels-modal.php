<?php
/**
 * Channels modal — the Telegram / Bale channels that match the current page type
 * (articles on magazine pages, products on store pages). Bottom sheet on mobile, dialog on desktop.
 * Opened by template-parts/global/channel-btn.php via the `channelsOpen` flag on <body x-data>.
 */
$type     = function_exists('gl_header_channel') ? gl_header_channel() : '';
$channels = ($type && function_exists('gl_public_channels')) ? gl_public_channels($type) : [];
if (!$channels) {
    return;
}
$nets  = function_exists('gl_ch_networks') ? gl_ch_networks() : ['telegram' => 'تلگرام', 'bale' => 'بله'];
$title = 'blog' === $type ? 'کانال‌های مجله گیلدا' : 'کانال‌های فروشگاه گیلدا';
$intro = 'blog' === $type
    ? 'مقاله‌های تازه‌ی مجله (راهنمای استایل، ست کردن کیف، نگهداری و خرید) را در کانال‌ها دنبال کنید.'
    : 'کیف‌های تازه و عکس‌های مشتری‌ها را زودتر از همه در کانال‌ها ببینید.';
?>
<div x-show="channelsOpen" x-cloak id="channelsModal" class="fixed inset-0 z-[100]" style="display: none;"
     @keydown.escape.window="channelsOpen && (channelsOpen = false)">
    <div x-show="channelsOpen"
         x-transition:enter="transition-opacity ease-out duration-300 motion-reduce:transition-none" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
         x-transition:leave="transition-opacity ease-in duration-200 motion-reduce:transition-none" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
         @click="channelsOpen = false" class="absolute inset-0 bg-primary/40 backdrop-blur-[2px]" aria-hidden="true"></div>

    <div class="pointer-events-none absolute inset-0 flex items-end justify-center lg:items-center lg:p-8">
        <section x-show="channelsOpen" role="dialog" aria-modal="true" aria-labelledby="channelsModalTitle"
                 x-init="$watch('channelsOpen', v => v && $nextTick(() => $el.querySelector('a, button')?.focus()))"
                 x-transition:enter="transition duration-300 ease-out motion-reduce:transition-none" x-transition:enter-start="translate-y-full opacity-0 lg:translate-y-4" x-transition:enter-end="translate-y-0 opacity-100"
                 x-transition:leave="transition duration-200 ease-in motion-reduce:transition-none" x-transition:leave-start="translate-y-0 opacity-100" x-transition:leave-end="translate-y-full opacity-0 lg:translate-y-4"
                 class="pointer-events-auto relative w-full rounded-t-3xl lg:max-w-[34rem] bg-white p-5 pb-8 shadow-2xl sm:p-7 lg:rounded-3xl">
            <span class="mx-auto mb-4 block h-1 w-10 rounded-full bg-gray-200 lg:hidden" aria-hidden="true"></span>
            <header class="mb-5 flex items-start justify-between gap-4">
                <div class="min-w-0">
                    <p class="mb-1 flex items-center gap-2 text-sm font-bold text-secondary"><span class="h-0.5 w-6 bg-secondary" aria-hidden="true"></span>کانال‌های ما</p>
                    <h2 id="channelsModalTitle" class="text-xl font-black text-gray-900"><?= esc_html($title); ?></h2>
                    <p class="mt-2 text-sm leading-7 text-gray-600"><?= esc_html($intro); ?></p>
                </div>
                <button type="button" @click="channelsOpen = false" class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-gray-100 text-gray-600 transition hover:bg-gray-200" aria-label="بستن">
                    <?php get_template_part('template-parts/svg/close', null, ['size' => 18]); ?>
                </button>
            </header>
            <?php get_template_part('template-parts/global/channel-list', null, ['channels' => $channels, 'nets' => $nets]); ?>
        </section>
    </div>
</div>
