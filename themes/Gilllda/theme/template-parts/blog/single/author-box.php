<?php
/**
 * Author card at the end of an article: photo (ACF profile_image → gravatar → monogram), name,
 * short bio (3 lines), article count and a link to the author page.
 *
 * @package bluebox
 */
$author_id = (int) get_post_field('post_author', get_the_ID());
if (!$author_id) {
    return;
}
$name  = (string) get_the_author_meta('display_name', $author_id);
$bio   = trim((string) get_the_author_meta('description', $author_id));
$img   = function_exists('get_field') ? get_field('profile_image', 'user_' . $author_id) : null;
$count = (int) count_user_posts($author_id, 'post', true);
$url   = get_author_posts_url($author_id);
$fa    = static fn($n) => function_exists('gl_fa_num') ? gl_fa_num(number_format_i18n((int) $n)) : number_format_i18n((int) $n);
?>
<section aria-label="درباره نویسنده" class="relative overflow-hidden rounded-3xl border border-gray-100 bg-white p-5 shadow-sm sm:p-7">
    <div class="pointer-events-none absolute -top-24 -start-24 size-64 rounded-full bg-secondary/5 blur-3xl" aria-hidden="true"></div>

    <div class="relative flex flex-col items-center gap-5 text-center sm:flex-row sm:items-center sm:text-start">
        <a href="<?= esc_url($url); ?>" class="relative shrink-0" tabindex="-1" aria-hidden="true">
            <span class="flex size-20 items-center justify-center rounded-3xl bg-gradient-to-br from-primary to-secondary text-3xl font-black text-white shadow-lg shadow-primary/10 lg:size-24"><?= esc_html(mb_substr($name, 0, 1)); ?></span>
            <?php if (!empty($img['url'])) : ?>
                <img src="<?= esc_url($img['url']); ?>" alt="" width="96" height="96" loading="lazy" class="absolute inset-0 size-20 rounded-3xl object-cover lg:size-24">
            <?php else : ?>
                <?= get_avatar($author_id, 96, '404', '', ['class' => 'absolute inset-0 size-20 rounded-3xl object-cover lg:size-24', 'extra_attr' => 'loading="lazy" onerror="this.remove()"']); ?>
            <?php endif; ?>
        </a>

        <div class="min-w-0 flex-1">
            <p class="mb-1 inline-flex items-center gap-2 text-sm font-bold text-secondary"><span class="h-0.5 w-6 bg-secondary" aria-hidden="true"></span>نویسنده این مقاله</p>
            <p class="text-xl font-black text-gray-900 lg:text-2xl">
                <a href="<?= esc_url($url); ?>" class="hover:text-secondary"><?= esc_html($name); ?></a>
            </p>
            <p class="mt-2 line-clamp-3 text-sm leading-7 text-gray-600">
                <?= esc_html($bio ?: 'راهنمای خرید، ست کردن، رنگ و نگهداری کیف زنانه؛ نوشته‌هایی که کمک می‌کنند کیفی انتخاب کنید که سال‌ها همراهتان بماند.'); ?>
            </p>
        </div>

        <a href="<?= esc_url($url); ?>" class="group inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-full bg-primary px-5 text-sm font-bold text-white transition hover:bg-secondary max-sm:w-full">
            <?php if ($count > 1) : ?>همه <?= esc_html($fa($count)); ?> مقاله<?php else : ?>صفحه نویسنده<?php endif; ?>
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="transition group-hover:-translate-x-1" aria-hidden="true"><path d="M19 12H5M11 6l-6 6 6 6"/></svg>
        </a>
    </div>
</section>
