<?php
/**
 * «پنل فروشگاه» — نمای مدیر در داشبورد حساب کاربری (فقط manage_woocommerce).
 *
 * فروش امروز / ۷ روز / ۳۰ روز، سفارش‌های منتظر اقدام، بازدید سایت (inc/account/visits.php)
 * با نمودار ۱۴ روزه، پرفروش‌ها، موجودی کم، پربازدیدترین مقاله‌ها و آخرین سفارش‌ها.
 * داده‌ها ۵ دقیقه کش می‌شوند و با هر تغییر وضعیت سفارش پاک می‌شوند؛ دکمه «به‌روزرسانی» کش را دور می‌زند.
 *
 * @package bluebox
 */

if (!defined('ABSPATH')) {
    exit;
}

const GL_STORE_PANEL_TTL = 5 * MINUTE_IN_SECONDS;

add_action('woocommerce_order_status_changed', function () {
    delete_transient('gl_store_panel');
});
add_action('woocommerce_new_order', function () {
    delete_transient('gl_store_panel');
});

/** وضعیت‌هایی که فروش قطعی حساب می‌شوند. */
function gl_store_paid_statuses() {
    $s = array_merge(wc_get_is_paid_statuses(), function_exists('gl_order_progress_shipped_statuses') ? gl_order_progress_shipped_statuses() : []);
    return array_values(array_unique(array_map(static fn($x) => str_replace('wc-', '', $x), $s)));
}

/** داده‌های پنل (کش‌شده). */
function gl_store_panel_data($fresh = false) {
    if (!$fresh) {
        $cached = get_transient('gl_store_panel');
        if (is_array($cached)) {
            return $cached;
        }
    }

    $now      = time();
    $today0   = (new DateTimeImmutable('today', wp_timezone()))->getTimestamp();
    $from30   = $today0 - 29 * DAY_IN_SECONDS;
    $paid     = gl_store_paid_statuses();
    $valid_st = array_keys(wc_get_order_statuses());
    $paid     = array_values(array_filter($paid, static fn($s) => in_array('wc-' . $s, $valid_st, true)));

    $orders = wc_get_orders([
        'status'       => $paid,
        'date_created' => '>=' . $from30,
        'limit'        => -1,
        'type'         => 'shop_order',
    ]);

    $daily = [];
    for ($i = 13; $i >= 0; $i--) {
        $daily[gl_visits_day($today0 - $i * DAY_IN_SECONDS)] = ['s' => 0.0, 'o' => 0];
    }
    $sum   = ['today' => [0.0, 0], 'week' => [0.0, 0], 'month' => [0.0, 0]];
    $items = [];
    foreach ($orders as $o) {
        if (!$o instanceof WC_Order) {
            continue;
        }
        $t     = $o->get_date_created() ? $o->get_date_created()->getTimestamp() : 0;
        $total = (float) $o->get_total() - (float) $o->get_total_refunded();
        $sum['month'][0] += $total;
        $sum['month'][1]++;
        if ($t >= $today0 - 6 * DAY_IN_SECONDS) {
            $sum['week'][0] += $total;
            $sum['week'][1]++;
        }
        if ($t >= $today0) {
            $sum['today'][0] += $total;
            $sum['today'][1]++;
        }
        $k = gl_visits_day($t);
        if (isset($daily[$k])) {
            $daily[$k]['s'] += $total;
            $daily[$k]['o']++;
        }
        foreach ($o->get_items() as $it) {
            $pid = $it->get_product_id();
            if (!$pid) {
                continue;
            }
            $items[$pid] = ($items[$pid] ?? 0) + (int) $it->get_quantity();
        }
    }
    arsort($items);

    $count = static function ($status) {
        $c = wc_get_orders(['status' => $status, 'limit' => -1, 'return' => 'ids', 'type' => 'shop_order']);
        return is_array($c) ? count($c) : 0;
    };

    // موجودی کم / ناموجود (فقط محصولات منتشرشده)
    $low_ids = wc_get_products([
        'status'       => 'publish',
        'limit'        => 6,
        'stock_status' => ['outofstock'],
        'return'       => 'ids',
        'orderby'      => 'modified',
        'order'        => 'DESC',
    ]);
    $low_n = (int) (new WP_Query([
        'post_type'      => 'product',
        'post_status'    => 'publish',
        'posts_per_page' => 1,
        'fields'         => 'ids',
        'meta_query'     => [['key' => '_stock_status', 'value' => 'outofstock']],
    ]))->found_posts;

    $top_posts = get_posts([
        'post_type'      => 'post',
        'posts_per_page' => 5,
        'meta_key'       => 'post_views',
        'orderby'        => 'meta_value_num',
        'order'          => 'DESC',
        'fields'         => 'ids',
    ]);

    $data = [
        'at'         => $now,
        'sum'        => $sum,
        'daily'      => $daily,
        'top'        => array_slice($items, 0, 5, true),
        'processing' => $count('processing'),
        'on_hold'    => $count('on-hold'),
        'pending'    => $count('pending'),
        'low_ids'    => $low_ids,
        'low_n'      => $low_n,
        'products'   => (int) wp_count_posts('product')->publish,
        'top_posts'  => $top_posts,
        'recent'     => array_map(static fn($o) => $o->get_id(), wc_get_orders(['limit' => 6, 'orderby' => 'date', 'order' => 'DESC', 'type' => 'shop_order'])),
    ];
    if (function_exists('gl_visits_range')) {
        $data['visits_30'] = gl_visits_range(30);
    }
    set_transient('gl_store_panel', $data, GL_STORE_PANEL_TTL);
    return $data;
}

/** مبلغ خوانا به تومان با ارقام فارسی. */
function gl_store_money($amount) {
    return html_entity_decode(wp_strip_all_tags(wc_price($amount)), ENT_QUOTES, 'UTF-8');
}

/** رندر پنل. */
function gl_store_panel() {
    if (!current_user_can('manage_woocommerce') || !function_exists('wc_get_orders')) {
        return;
    }
    $fresh = isset($_GET['gl_refresh']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['gl_refresh'])), 'gl_store_refresh');
    $d     = gl_store_panel_data($fresh);
    $n     = static fn($x) => gl_acc_num(number_format_i18n((int) $x));
    $hpos  = class_exists('\Automattic\WooCommerce\Utilities\OrderUtil') && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
    $o_url = static fn($status = '') => admin_url($hpos ? 'admin.php?page=wc-orders' . ($status ? '&status=wc-' . $status : '') : 'edit.php?post_type=shop_order' . ($status ? '&post_status=wc-' . $status : ''));

    $v       = $d['visits_30'] ?? null;
    $v_today = $v ? end($v['days']) : ['v' => 0, 'u' => 0];
    $v_7     = ['v' => 0, 'u' => 0];
    if ($v) {
        foreach (array_slice($v['days'], -7, 7, true) as $row) {
            $v_7['v'] += $row['v'];
            $v_7['u'] += $row['u'];
        }
    }
    $conv = ($v && $v['u'] > 0) ? round($d['sum']['month'][1] / $v['u'] * 100, 1) : null;
    $aov  = $d['sum']['month'][1] ? $d['sum']['month'][0] / $d['sum']['month'][1] : 0;

    // نمودار ۱۴ روزه: فروش (ستون) + بازدیدکننده (نقطه)
    $chart = [];
    foreach ($d['daily'] as $k => $row) {
        $chart[$k] = ['s' => $row['s'], 'o' => $row['o'], 'u' => $v['days'][$k]['u'] ?? 0];
    }
    $max_s = max(1, max(array_column($chart, 's')));
    $max_u = max(1, max(array_column($chart, 'u')));

    $tiles = [
        ['امروز', $d['sum']['today'], $v_today['u']],
        ['۷ روز اخیر', $d['sum']['week'], $v_7['u']],
        ['۳۰ روز اخیر', $d['sum']['month'], $v ? $v['u'] : 0],
    ];
    $todo = [
        ['در حال انجام', $d['processing'], 'processing', 'bg-sky-50 text-sky-700'],
        ['در انتظار بررسی', $d['on_hold'], 'on-hold', 'bg-amber-50 text-amber-700'],
        ['در انتظار پرداخت', $d['pending'], 'pending', 'bg-gray-100 text-gray-600'],
    ];
    $refresh = add_query_arg('gl_refresh', wp_create_nonce('gl_store_refresh'), wc_get_account_endpoint_url('dashboard'));
    ?>
    <section class="gl-store space-y-4" aria-labelledby="gl-store-title">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div class="min-w-0">
                <p class="inline-flex items-center gap-2 text-sm font-bold text-secondary"><span class="h-0.5 w-6 bg-secondary" aria-hidden="true"></span>فقط برای مدیر</p>
                <h2 id="gl-store-title" class="mt-1 flex flex-wrap items-baseline gap-x-3 text-xl font-black text-primary lg:text-2xl">
                    پنل فروشگاه
                    <span class="text-xs font-medium text-gray-400">به‌روز: <?= esc_html(gl_acc_num((new DateTimeImmutable('@' . (int) $d['at']))->setTimezone(wp_timezone())->format('H:i'))); ?></span>
                </h2>
            </div>
            <div class="grid grid-cols-2 gap-2 text-sm sm:flex sm:shrink-0">
                <a href="<?= esc_url($refresh); ?>" class="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-full border border-gray-200 bg-white px-4 font-bold text-gray-600 transition hover:border-primary hover:text-primary"><?= gl_acc_icon('refresh', 'size-4'); // phpcs:ignore ?>به‌روزرسانی</a>
                <a href="<?= esc_url(admin_url()); ?>" class="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-full bg-primary px-4 font-bold text-white transition hover:bg-secondary"><?= gl_acc_icon('dashboard', 'size-4'); // phpcs:ignore ?>مدیریت سایت</a>
            </div>
        </div>

        <!-- فروش و بازدید: امروز برجسته (تمام‌عرض در موبایل)، ۷ و ۳۰ روز کنار هم -->
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
            <?php foreach ($tiles as $i => [$label, $s, $u]) :
                $hero = $i === 0; ?>
                <div class="min-w-0 rounded-3xl p-4 <?= $hero ? 'relative col-span-2 overflow-hidden bg-gradient-to-l from-primary to-[#1f3d68] text-white shadow-[0_14px_30px_-18px_rgba(16,37,66,0.8)] sm:col-span-1' : 'border border-gray-100 bg-white shadow-sm'; ?>">
                    <?php if ($hero) : ?><span class="pointer-events-none absolute -top-10 -left-8 size-28 rounded-full bg-secondary/40 blur-2xl" aria-hidden="true"></span><?php endif; ?>
                    <p class="relative text-xs font-bold <?= $hero ? 'text-white/70' : 'text-gray-500'; ?>"><?= esc_html($label); ?></p>
                    <p class="relative mt-1 break-words font-black <?= $hero ? 'text-2xl sm:text-xl' : 'text-base text-primary sm:text-xl'; ?>"><?= esc_html(gl_store_money($s[0])); ?></p>
                    <p class="relative mt-2 flex flex-wrap gap-x-3 gap-y-1 text-xs <?= $hero ? 'text-white/70' : 'text-gray-500'; ?>">
                        <span><?= esc_html($n($s[1])); ?> سفارش</span>
                        <?php if ($v) : ?><span><?= esc_html($n($u)); ?> بازدیدکننده</span><?php endif; ?>
                    </p>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- نمودار ۱۴ روز -->
        <div class="rounded-3xl border border-gray-100 bg-white p-4 shadow-sm sm:p-5">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                <p class="font-black text-primary">۱۴ روز اخیر</p>
                <p class="flex items-center gap-4 text-xs text-gray-500">
                    <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-sm bg-primary"></span>فروش</span>
                    <?php if ($v) : ?><span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-secondary"></span>بازدیدکننده</span><?php endif; ?>
                </p>
            </div>
            <div class="flex h-36 items-end gap-1 sm:gap-2" dir="rtl">
                <?php foreach ($chart as $k => $c) :
                    $ts  = DateTimeImmutable::createFromFormat('Ymd H:i', $k . ' 12:00', wp_timezone());
                    $day = $ts ? (function_exists('shamsi_date') ? shamsi_date('j F', $ts->getTimestamp()) : wp_date('j M', $ts->getTimestamp())) : $k;
                    $tip = gl_acc_num($day) . ' · ' . gl_store_money($c['s']) . ' · ' . $n($c['o']) . ' سفارش' . ($v ? ' · ' . $n($c['u']) . ' بازدیدکننده' : '');
                    ?>
                    <div class="group relative flex h-full min-w-0 flex-1 flex-col justify-end" title="<?= esc_attr($tip); ?>">
                        <?php if ($v) : ?>
                            <span class="absolute inset-x-0 mx-auto size-2 rounded-full bg-secondary ring-2 ring-white" style="bottom:calc(<?= esc_attr(round($c['u'] / $max_u * 100)); ?>% - 4px)" aria-hidden="true"></span>
                        <?php endif; ?>
                        <span class="block w-full rounded-t-lg bg-primary/80 transition group-hover:bg-primary" style="height:<?= esc_attr(max(2, round($c['s'] / $max_s * 100))); ?>%"></span>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="mt-2 flex justify-between text-[11px] text-gray-400">
                <span><?= esc_html(gl_acc_num(function_exists('shamsi_date') ? shamsi_date('j F', time() - 13 * DAY_IN_SECONDS) : '')); ?></span>
                <span>امروز</span>
            </div>
            <dl class="mt-4 grid grid-cols-2 gap-3 border-t border-gray-100 pt-4 text-center sm:grid-cols-4">
                <div><dt class="text-xs text-gray-500">میانگین سفارش (۳۰ روز)</dt><dd class="mt-1 text-sm font-black text-primary"><?= esc_html(gl_store_money($aov)); ?></dd></div>
                <div><dt class="text-xs text-gray-500">نرخ تبدیل (۳۰ روز)</dt><dd class="mt-1 text-sm font-black text-primary"><?= esc_html($conv === null ? '—' : gl_acc_num($conv) . '٪'); ?></dd></div>
                <div><dt class="text-xs text-gray-500">بازدید صفحه امروز</dt><dd class="mt-1 text-sm font-black text-primary"><?= esc_html($v ? $n($v_today['v']) : '—'); ?></dd></div>
                <div><dt class="text-xs text-gray-500">محصولات فعال</dt><dd class="mt-1 text-sm font-black text-primary"><?= esc_html($n($d['products'])); ?></dd></div>
            </dl>
        </div>

        <!-- منتظر اقدام -->
        <div class="grid grid-cols-3 gap-3">
            <?php foreach ($todo as [$label, $num, $st, $tone]) : ?>
                <a href="<?= esc_url($o_url($st)); ?>" class="flex min-w-0 flex-col items-center justify-center gap-1 rounded-3xl border border-gray-100 bg-white p-3 text-center shadow-sm transition hover:-translate-y-0.5 hover:border-primary/20">
                    <span class="grid min-w-10 place-items-center rounded-2xl px-2 py-1 text-lg font-black <?= esc_attr($tone); ?>"><?= esc_html($n($num)); ?></span>
                    <span class="text-xs font-bold text-gray-600"><?= esc_html($label); ?></span>
                </a>
            <?php endforeach; ?>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <!-- آخرین سفارش‌ها (min-w-0: بدون آن عنوان‌های بلندِ truncate ستون گرید را پهن می‌کنند و صفحه در موبایل بیرون می‌زند) -->
            <div class="min-w-0 rounded-3xl border border-gray-100 bg-white shadow-sm">
                <div class="flex items-center justify-between gap-2 border-b border-gray-100 px-4 py-3 sm:px-5">
                    <p class="font-black text-primary">آخرین سفارش‌ها</p>
                    <a href="<?= esc_url($o_url()); ?>" class="inline-flex min-h-11 items-center gap-1 text-sm font-bold text-gray-500 hover:text-primary">همه<?= gl_acc_icon('chevron', 'size-4'); // phpcs:ignore ?></a>
                </div>
                <ul class="divide-y divide-gray-100">
                    <?php
                    $any = false;
                    foreach ($d['recent'] as $oid) :
                        $o = wc_get_order($oid);
                        if (!$o) continue;
                        $any  = true;
                        $name = trim($o->get_billing_first_name() . ' ' . $o->get_billing_last_name()) ?: 'مشتری';
                        ?>
                        <li>
                            <a href="<?= esc_url($o->get_edit_order_url()); ?>" class="block min-h-14 px-4 py-3 transition hover:bg-gray-50 sm:px-5">
                                <span class="flex items-center gap-3">
                                    <span class="min-w-0 flex-1 truncate text-sm font-bold text-gray-800"><?= esc_html('#' . gl_acc_num($o->get_order_number()) . ' · ' . $name); ?></span>
                                    <span class="shrink-0 text-sm font-black text-primary"><?= esc_html(gl_store_money($o->get_total())); ?></span>
                                </span>
                                <span class="mt-1.5 flex items-center justify-between gap-3">
                                    <span class="min-w-0 truncate text-xs text-gray-500"><?= esc_html(gl_acc_date($o->get_date_created(), true, false)); ?></span>
                                    <?= gl_acc_status_chip($o, 'shrink-0 !py-0.5'); // phpcs:ignore ?>
                                </span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                    <?php if (!$any) : ?><li class="px-5 py-8 text-center text-sm text-gray-500">هنوز سفارشی ثبت نشده است.</li><?php endif; ?>
                </ul>
            </div>

            <div class="min-w-0 space-y-4">
                <!-- پرفروش‌ها -->
                <div class="min-w-0 rounded-3xl border border-gray-100 bg-white p-4 shadow-sm sm:p-5">
                    <p class="mb-3 font-black text-primary">پرفروش‌های ۳۰ روز</p>
                    <?php if ($d['top']) : ?>
                        <ol class="space-y-2">
                            <?php foreach ($d['top'] as $pid => $qty) :
                                $p = wc_get_product($pid);
                                if (!$p) continue; ?>
                                <li class="flex items-center gap-3">
                                    <span class="size-10 shrink-0 overflow-hidden rounded-xl bg-gray-50"><?= $p->get_image([80, 80], ['class' => 'size-full object-cover', 'loading' => 'lazy']); // phpcs:ignore ?></span>
                                    <a href="<?= esc_url(get_edit_post_link($pid)); ?>" class="min-w-0 flex-1 truncate text-sm font-bold text-gray-700 hover:text-primary"><?= esc_html($p->get_name()); ?></a>
                                    <span class="shrink-0 rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-bold text-gray-600"><?= esc_html($n($qty)); ?> عدد</span>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                    <?php else : ?>
                        <p class="text-sm text-gray-500">در ۳۰ روز اخیر فروشی ثبت نشده.</p>
                    <?php endif; ?>
                </div>

                <!-- ناموجود -->
                <div class="rounded-3xl border <?= $d['low_n'] ? 'border-red-100 bg-red-50/40' : 'border-gray-100 bg-white'; ?> p-4 shadow-sm sm:p-5">
                    <div class="mb-3 flex items-center justify-between gap-2">
                        <p class="font-black text-primary">ناموجودها</p>
                        <a href="<?= esc_url(admin_url('edit.php?post_type=product&stock_status=outofstock')); ?>" class="inline-flex min-h-11 items-center text-xs font-bold text-gray-500 hover:text-primary"><?= esc_html($n($d['low_n'])); ?> محصول</a>
                    </div>
                    <?php if ($d['low_ids']) : ?>
                        <div class="flex flex-wrap gap-2">
                            <?php foreach ($d['low_ids'] as $pid) : ?>
                                <a href="<?= esc_url(get_edit_post_link($pid)); ?>" class="block max-w-full truncate rounded-full border border-red-100 bg-white px-3 text-xs font-bold leading-9 text-gray-700 hover:text-secondary" title="<?= esc_attr(get_the_title($pid)); ?>"><?= esc_html(get_the_title($pid)); ?></a>
                            <?php endforeach; ?>
                        </div>
                    <?php else : ?>
                        <p class="text-sm text-gray-500">همه محصولات موجودند.</p>
                    <?php endif; ?>
                </div>

                <?php if ($d['top_posts']) : ?>
                    <!-- پربازدیدترین مقاله‌ها -->
                    <div class="rounded-3xl border border-gray-100 bg-white p-4 shadow-sm sm:p-5">
                        <p class="mb-3 font-black text-primary">پربازدیدترین مقاله‌ها</p>
                        <ol class="space-y-2">
                            <?php foreach ($d['top_posts'] as $pid) : ?>
                                <li class="flex items-center gap-3">
                                    <a href="<?= esc_url(get_permalink($pid)); ?>" class="min-w-0 flex-1 truncate text-sm text-gray-700 hover:text-primary"><?= esc_html(get_the_title($pid)); ?></a>
                                    <span class="shrink-0 text-xs font-bold text-gray-500"><?= esc_html($n(get_post_meta($pid, 'post_views', true))); ?> بازدید</span>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php if ($v && !$v['u']) : ?>
            <p class="text-xs text-gray-400">شمارش بازدید از امروز شروع شده؛ نمودار بازدید از فردا پر می‌شود. بازدیدهای خود مدیر شمرده نمی‌شود.</p>
        <?php endif; ?>
    </section>
    <?php
}
