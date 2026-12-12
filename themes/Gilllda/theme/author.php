<?php
/**
 * Author page — «نویسنده مجله گیلدا».
 * Profile (avatar, bio, stats, favourite topics) + the author's articles: 9 first, then
 * «مقاله‌های بیشتر» appends the next 9 over admin-ajax (inc/blog/author-page.php) — no paginated URLs.
 *
 * @package bluebox
 */

get_header();

$author    = get_queried_object();
$author_id = (int) get_queried_object_id();
$name      = $author ? $author->display_name : '';
$bio       = trim((string) get_the_author_meta('description', $author_id));
$site      = (string) get_the_author_meta('user_url', $author_id);
$stats     = function_exists('gl_author_stats') ? gl_author_stats($author_id) : ['posts' => 0, 'minutes' => 0, 'views' => 0, 'cats' => []];
$blog_url  = get_permalink(get_option('page_for_posts')) ?: home_url('/blog/');
$total     = (int) $GLOBALS['wp_query']->found_posts;
$has_more  = (int) $GLOBALS['wp_query']->max_num_pages > 1;
$fa        = static fn($n) => function_exists('gl_fa_num') ? gl_fa_num(number_format_i18n((int) $n)) : number_format_i18n((int) $n);
?>

<!-- ============ PROFILE ============ -->
<header class="relative overflow-hidden">
    <div class="pointer-events-none absolute -top-40 start-1/3 size-[30rem] rounded-full bg-secondary/10 blur-3xl" aria-hidden="true"></div>
    <div class="pointer-events-none absolute -bottom-40 -start-20 size-[24rem] rounded-full bg-primary/10 blur-3xl" aria-hidden="true"></div>

    <div class="container relative px-4 pb-10 pt-6 lg:px-0 lg:pb-14 lg:pt-10">
        <nav aria-label="مسیر صفحه" class="mb-6">
            <ol class="flex flex-wrap items-center gap-2 text-xs text-gray-500">
                <li><a class="hover:text-secondary" href="<?= esc_url(home_url('/')); ?>">خانه</a></li>
                <li aria-hidden="true">/</li>
                <li><a class="hover:text-secondary" href="<?= esc_url($blog_url); ?>">مجله گیلدا</a></li>
                <li aria-hidden="true">/</li>
                <li class="text-gray-700"><?= esc_html($name); ?></li>
            </ol>
        </nav>

        <div class="grid items-center gap-8 rounded-3xl border border-gray-100 bg-white/80 p-6 shadow-sm backdrop-blur sm:p-8 lg:grid-cols-12 lg:gap-10 lg:p-10">
            <div class="flex flex-col items-center gap-5 text-center sm:flex-row sm:items-start sm:text-start lg:col-span-8">
                <span class="relative shrink-0 mag-in" style="--d:0">
                    <!-- Monogram under the avatar: shows when there is no photo (gravatar default=404 → img removed). -->
                    <span class="flex size-28 items-center justify-center rounded-3xl bg-gradient-to-br from-primary to-secondary text-5xl font-black text-white shadow-xl shadow-primary/10 ring-4 ring-white lg:size-32" aria-hidden="true"><?= esc_html(mb_substr($name, 0, 1)); ?></span>
                    <?= get_avatar($author_id, 128, '404', esc_attr($name), ['class' => 'absolute inset-0 size-28 rounded-3xl object-cover ring-4 ring-white lg:size-32', 'extra_attr' => 'onerror="this.remove()"']); ?>
                    <span class="absolute inset-x-0 -bottom-2 mx-auto w-fit rounded-full bg-secondary px-3 py-1 text-[11px] font-bold text-white shadow-lg">نویسنده</span>
                </span>
                <div class="min-w-0">
                    <p class="mb-2 inline-flex items-center gap-2 text-sm font-bold text-secondary mag-in" style="--d:1"><span class="h-0.5 w-6 bg-secondary" aria-hidden="true"></span>نویسنده مجله گیلدا</p>
                    <h1 class="text-3xl font-black text-gray-900 lg:text-5xl mag-in" style="--d:1"><?= esc_html($name); ?></h1>
                    <p class="mt-4 max-w-2xl leading-8 text-gray-600 mag-in" style="--d:2">
                        <?= $bio ? esc_html($bio) : esc_html('راهنمای خرید، ست کردن، رنگ و نگهداری کیف زنانه؛ نوشته‌هایی که کمک می‌کنند کیفی انتخاب کنید که سال‌ها همراهتان بماند.'); ?>
                    </p>
                    <?php if ($stats['cats'] || $site) : ?>
                        <div class="mt-5 flex flex-wrap justify-center gap-2 sm:justify-start mag-in" style="--d:3">
                            <?php foreach ($stats['cats'] as $cid) :
                                $c = get_category($cid);
                                if (!$c || is_wp_error($c)) continue; ?>
                                <a href="<?= esc_url(get_category_link($c)); ?>" class="inline-flex min-h-9 items-center rounded-full border border-gray-200 bg-white px-3.5 text-xs font-bold text-gray-600 transition hover:border-secondary/40 hover:text-secondary"><?= esc_html($c->name); ?></a>
                            <?php endforeach; ?>
                            <?php if ($site) : ?>
                                <a href="<?= esc_url($site); ?>" rel="noopener nofollow" target="_blank" class="inline-flex min-h-9 items-center gap-1.5 rounded-full bg-primary px-3.5 text-xs font-bold text-white transition hover:bg-secondary">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/></svg>وب‌سایت
                                </a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <dl class="grid grid-cols-3 gap-3 lg:col-span-4 lg:grid-cols-1 xl:grid-cols-3">
                <?php foreach ([
                    ['مقاله', $stats['posts'], 'M7 3h7l5 5v13H7z M14 3v5h5'],
                    ['دقیقه خواندنی', $stats['minutes'], 'M12 7v5l3 3 M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z'],
                    ['بازدید', $stats['views'], 'M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6z'],
                ] as $i => [$label, $num, $path]) : ?>
                    <div class="flex flex-col items-center justify-center rounded-2xl bg-gray-50 p-3 text-center mag-in lg:flex-row lg:justify-start lg:gap-3 lg:text-start xl:flex-col xl:justify-center xl:gap-0 xl:text-center" style="--d:<?= 2 + $i; ?>">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="mb-1 text-secondary lg:mb-0 xl:mb-1" aria-hidden="true"><path d="<?= esc_attr($path); ?>"/></svg>
                        <dd class="text-xl font-black text-gray-900"><?= esc_html($fa($num)); ?></dd>
                        <dt class="text-xs text-gray-500"><?= esc_html($label); ?></dt>
                    </div>
                <?php endforeach; ?>
            </dl>
        </div>
    </div>
</header>

<!-- ============ ARTICLES ============ -->
<section class="container px-4 pb-16 lg:px-0 lg:pb-24" aria-labelledby="author-posts-title"
         x-data="{ page: 1, loading: false, more: <?= $has_more ? 'true' : 'false'; ?>, error: false,
                   async load() {
                       if (this.loading || !this.more) return;
                       this.loading = true; this.error = false;
                       try {
                           const r = await fetch('<?= esc_url(admin_url('admin-ajax.php')); ?>?action=gl_author_more&author=<?= $author_id; ?>&page=' + (this.page + 1), { credentials: 'same-origin' });
                           const j = await r.json();
                           if (!j.success) throw 0;
                           $refs.grid.insertAdjacentHTML('beforeend', j.data.html);
                           this.page++; this.more = j.data.more;
                           window.glReveal && window.glReveal();
                       } catch (e) { this.error = true; }
                       this.loading = false;
                   } }">
    <div class="mb-8 flex items-end justify-between gap-4">
        <div>
            <p class="mb-2 inline-flex items-center gap-2 text-sm font-bold text-secondary"><span class="h-0.5 w-6 bg-secondary" aria-hidden="true"></span>نوشته‌ها</p>
            <h2 id="author-posts-title" class="text-2xl font-black text-gray-900 lg:text-4xl">مقاله‌های <?= esc_html($name); ?></h2>
        </div>
        <?php if ($total) : ?><span class="shrink-0 rounded-full bg-gray-100 px-3 py-1.5 text-xs font-bold text-gray-600"><?= esc_html($fa($total)); ?> مقاله</span><?php endif; ?>
    </div>

    <?php if (have_posts()) : ?>
        <div x-ref="grid" class="grid gap-x-6 gap-y-10 md:grid-cols-2 lg:grid-cols-3">
            <?php while (have_posts()) : the_post();
                get_template_part('template-parts/blog/mag-card', null, ['eager' => $GLOBALS['wp_query']->current_post < 3, 'd' => $GLOBALS['wp_query']->current_post % 3]);
            endwhile; ?>
        </div>

        <?php if ($has_more) : ?>
            <div class="mt-12 flex flex-col items-center gap-3" x-show="more || error">
                <button type="button" @click="load()" :disabled="loading" :aria-busy="loading"
                        class="inline-flex min-h-12 items-center gap-2 rounded-full bg-primary px-8 text-sm font-bold text-white shadow-lg shadow-primary/20 transition hover:bg-secondary disabled:opacity-70">
                    <svg x-show="loading" class="size-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true" style="display:none"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".3" stroke-width="3"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
                    <span x-text="loading ? 'در حال بارگذاری…' : 'مقاله‌های بیشتر'">مقاله‌های بیشتر</span>
                </button>
                <p x-show="error" class="text-sm text-secondary" style="display:none">بارگذاری انجام نشد؛ دوباره امتحان کنید.</p>
            </div>
        <?php endif; ?>
    <?php else : ?>
        <p class="rounded-3xl border border-dashed border-gray-200 p-10 text-center text-gray-500">هنوز مقاله‌ای از این نویسنده منتشر نشده است.</p>
    <?php endif; ?>
</section>

<?php
get_footer();
