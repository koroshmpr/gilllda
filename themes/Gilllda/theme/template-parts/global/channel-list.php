<?php
/**
 * List of channel cards (network icon, name, @handle, join button). Used by the channels modal and the contact page.
 * $args: channels (gl_public_channels() rows), nets (network labels), class (wrapper classes).
 */
$channels = $args['channels'] ?? [];
$nets     = $args['nets'] ?? ['telegram' => 'تلگرام', 'bale' => 'بله'];
?>
<ul class="grid gap-3 <?= esc_attr($args['class'] ?? ''); ?>">
    <?php foreach ($channels as $c) :
        $is_bale = 'bale' === $c['net']; ?>
        <li class="min-w-0">
            <a href="<?= esc_url($c['url']); ?>" target="_blank" rel="noopener"
               class="group flex min-h-16 items-center gap-4 rounded-2xl border border-gray-100 bg-gray-50 p-3 pe-4 transition hover:-translate-y-0.5 hover:border-gray-200 hover:bg-white hover:shadow-lg hover:shadow-primary/5">
                <span class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-white shadow-sm <?= $is_bale ? 'text-[#00a884]' : 'text-[#229ed9]'; ?>">
                    <?php get_template_part('template-parts/svg/socials/' . ($is_bale ? 'bale' : 'telegram'), null, ['size' => 26]); ?>
                </span>
                <span class="min-w-0 flex-1">
                    <span class="block truncate font-black text-gray-900"><?= esc_html($c['name']); ?></span>
                    <span class="mt-0.5 flex min-w-0 items-center gap-2 text-xs text-gray-500">
                        <span><?= esc_html($nets[$c['net']] ?? $c['net']); ?></span>
                        <?php if ($c['handle']) : ?><span class="truncate font-bold" dir="ltr"><?= esc_html($c['handle']); ?></span><?php endif; ?>
                    </span>
                </span>
                <span class="shrink-0 rounded-full bg-primary px-4 py-2 text-xs font-bold text-white transition group-hover:bg-secondary">عضویت</span>
            </a>
        </li>
    <?php endforeach; ?>
</ul>
