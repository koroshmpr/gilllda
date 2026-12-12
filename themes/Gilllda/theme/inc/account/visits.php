<?php
/**
 * شمارنده سبک بازدید سایت برای پنل فروشگاه.
 *
 * - هر صفحه یک beacon کوچک (navigator.sendBeacon) به /wp-json/gl/v1/hit می‌فرستد؛ پس کش صفحه هم شمارش را خراب نمی‌کند.
 * - ربات‌ها (بدون JS یا با user-agent ربات) و کاربرانی که می‌توانند فروشگاه را مدیریت کنند شمرده نمی‌شوند.
 * - «بازدیدکننده» = اولین بازدید هر مرورگر در هر روز (localStorage)، «بازدید» = هر صفحه.
 * - ذخیره: دو option شمارنده برای هر روز (gl_vv_YYYYMMDD / gl_vu_YYYYMMDD) با افزایش اتمیک SQL،
 *   autoload خاموش؛ روزهای قدیمی‌تر از ۹۰ روز پاک می‌شوند.
 *
 * @package bluebox
 */

if (!defined('ABSPATH')) {
    exit;
}

const GL_VISITS_KEEP_DAYS = 90;

/** کلید روز (میلادی، به وقت سایت). wp_date() عمداً استفاده نشده: افزونه تاریخ شمسی آن را شمسی می‌کند. */
function gl_visits_day($ts = null) {
    return (new DateTimeImmutable('@' . (int) ($ts ?? time())))->setTimezone(wp_timezone())->format('Ymd');
}

/** افزایش اتمیک یک شمارنده روزانه. */
function gl_visits_bump($name) {
    global $wpdb;
    if (false === get_option($name, false)) {
        add_option($name, 0, '', false);
        // روز جدید: پاک کردن روزهای خیلی قدیمی
        $old = gl_visits_day(time() - (GL_VISITS_KEEP_DAYS + 1) * DAY_IN_SECONDS);
        delete_option('gl_vv_' . $old);
        delete_option('gl_vu_' . $old);
    }
    $wpdb->query($wpdb->prepare("UPDATE {$wpdb->options} SET option_value = option_value + 1 WHERE option_name = %s", $name));
    wp_cache_delete($name, 'options');
    wp_cache_delete('notoptions', 'options');
}

add_action('rest_api_init', function () {
    register_rest_route('gl/v1', '/hit', [
        'methods'             => 'POST',
        'permission_callback' => '__return_true',
        'callback'            => function (WP_REST_Request $req) {
            $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
            if ($ua === '' || preg_match('/bot|crawl|spider|slurp|preview|headless|lighthouse|pingdom|monitor|curl|wget|python|axios|go-http/i', $ua)) {
                return new WP_REST_Response(null, 204);
            }
            if (is_user_logged_in() && current_user_can('manage_woocommerce')) {
                return new WP_REST_Response(null, 204);
            }
            $day = gl_visits_day();
            gl_visits_bump('gl_vv_' . $day);
            if ($req->get_param('n') === '1') {
                gl_visits_bump('gl_vu_' . $day);
            }
            return new WP_REST_Response(null, 204);
        },
    ]);
});

/** Beacon: فقط صفحات عمومی؛ نه برای مدیرها، نه در پیش‌نمایش/سفارشی‌ساز. */
add_action('wp_footer', function () {
    if (is_admin() || is_customize_preview() || is_preview() || (is_user_logged_in() && current_user_can('manage_woocommerce'))) {
        return;
    }
    $url = esc_url_raw(rest_url('gl/v1/hit'));
    ?>
<script>(function(){try{if(!navigator.sendBeacon||document.visibilityState==='prerender')return;var d=new Date(),k=d.getFullYear()+'-'+d.getMonth()+'-'+d.getDate(),n=localStorage.getItem('gl_vd')!==k;if(n)localStorage.setItem('gl_vd',k);var f=new FormData();f.append('n',n?'1':'0');navigator.sendBeacon(<?= wp_json_encode($url); ?>,f);}catch(e){}})();</script>
    <?php
}, 99);

/**
 * آمار بازدید N روز اخیر: ['days' => [Ymd => ['v'=>, 'u'=>]], 'v' => جمع, 'u' => جمع].
 */
function gl_visits_range($days) {
    global $wpdb;
    $keys = [];
    for ($i = $days - 1; $i >= 0; $i--) {
        $keys[] = gl_visits_day(time() - $i * DAY_IN_SECONDS);
    }
    $names = [];
    foreach ($keys as $k) {
        $names[] = 'gl_vv_' . $k;
        $names[] = 'gl_vu_' . $k;
    }
    $in   = implode(',', array_fill(0, count($names), '%s'));
    $rows = $wpdb->get_results($wpdb->prepare("SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name IN ($in)", $names), OBJECT_K);
    $out  = ['days' => [], 'v' => 0, 'u' => 0];
    foreach ($keys as $k) {
        $v = isset($rows['gl_vv_' . $k]) ? (int) $rows['gl_vv_' . $k]->option_value : 0;
        $u = isset($rows['gl_vu_' . $k]) ? (int) $rows['gl_vu_' . $k]->option_value : 0;
        $out['days'][$k] = ['v' => $v, 'u' => $u];
        $out['v'] += $v;
        $out['u'] += $u;
    }
    return $out;
}
