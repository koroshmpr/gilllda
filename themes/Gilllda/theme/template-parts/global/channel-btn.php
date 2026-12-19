<?php
/**
 * Header button that opens the channels modal (template-parts/global/channels-modal.php)
 * with the channels of the current page type: magazine pages → article channels, store pages → product channels.
 * State: `channelsOpen` on <body x-data> (header.php). Renders nothing when the page type has no public channel.
 *
 * $args: type ('blog'|'shop'), class (extra classes).
 */
$type     = $args['type'] ?? '';
$class    = $args['class'] ?? '';
$channels = ($type && function_exists('gl_public_channels')) ? gl_public_channels($type) : [];
if (!$channels) {
    return;
}
$label = 'blog' === $type ? 'کانال‌های مجله گیلدا' : 'کانال‌های فروشگاه گیلدا';
?>
<button type="button" @click="channelsOpen = true" aria-haspopup="dialog" aria-controls="channelsModal"
        aria-label="<?= esc_attr($label); ?>" title="<?= esc_attr($label); ?>"
        class="relative flex min-h-11 min-w-11 items-center justify-center rounded-2xl text-primary transition hover:bg-primary hover:text-white lg:min-h-10 lg:min-w-10 lg:border lg:border-gray-200 lg:bg-gray-50 <?= esc_attr($class); ?>">
    <?php get_template_part('template-parts/svg/megaphone', null, ['size' => 20]); ?>
    <span class="absolute -end-0.5 -top-0.5 size-2.5 rounded-full bg-secondary ring-2 ring-white" aria-hidden="true"></span>
</button>
