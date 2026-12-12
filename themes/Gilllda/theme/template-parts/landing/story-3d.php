<?php
/**
 * Landing — scroll-driven 3D story (layout "3d"). Included from landing-product.php in place of the hero.
 *
 * A tall section with a sticky stage: the bag turns 360° with the scroll (angle shots cross-faded with
 * real CSS 3D rotation, or a WebGL .glb model when one is set), benefits pop up around it, it opens
 * to show the inside, cycles its colours and lands next to the price card.
 * Variables from the parent template: $d, $stars, $icons.
 *
 * @package bluebox
 */

if (!defined('ABSPATH')) {
    exit;
}

$sets    = gl_lp_turntable($d);
$main    = $sets[0] ?? null;
$words   = preg_split('/\s+/u', trim($d['headline']));
$calls   = array_slice($d['benefits'], 0, 4);
$has_in  = $main && (isset($main['frames']['inside']) || isset($main['frames']['top']));
$colors  = count($sets) > 1 ? $sets : [];
$in_text = trim($d['set']['inside_text']);
$in_rows = $in_text ? [] : array_slice($d['specs'], 0, 3);
$model   = $d['set']['model'];

$frame_img = function ($id, $attrs, $eager = false) {
    return wp_get_attachment_image($id, 'large', false, array_merge([
        'loading'  => $eager ? 'eager' : 'lazy',
        'decoding' => 'async',
        'sizes'    => '(min-width: 1024px) 40vw, 80vw',
        'alt'      => '',
        'draggable' => 'false',
    ], $attrs));
};
?>
<section id="lp-story" class="lp3" data-3d <?= $model ? 'data-model="' . esc_url($model) . '" data-gl-src="' . esc_url(get_template_directory_uri() . '/js/landing-gl.min.js?v=' . bluebox_asset_ver('js/landing-gl.min.js')) . '"' : ''; ?> aria-label="<?= esc_attr($d['name']); ?> از هر زاویه">
    <div class="lp3__sticky">
        <div class="lp3__bg" aria-hidden="true">
            <span class="lp3__glow"></span>
            <span class="lp3__ghost" data-ghost><?= esc_html($d['name']); ?></span>
            <span class="lp-grain"></span>
        </div>

        <!-- the object -->
        <div class="lp3__stage" aria-hidden="true">
            <div class="lp3__rig" data-rig>
            <div class="lp3__floor"><span class="lp3__ring" data-ring></span><span class="lp3__shadow" data-shadow></span></div>
            <div class="lp3__obj" data-obj>
                <?php foreach ($sets as $si => $s) : ?>
                    <div class="lp3__set" data-set="<?= (int) $si; ?>" <?= $si ? 'style="opacity:0"' : ''; ?>>
                        <?php $first = min(array_filter(array_keys($s['frames']), 'is_int'));
                        foreach ($s['frames'] as $angle => $img) :
                            if (!is_int($angle)) {
                                continue;
                            }
                            echo $frame_img($img, ['class' => 'lp3__f', 'data-a' => (string) $angle, 'style' => $angle === $first ? '' : 'opacity:0'], $si === 0 && $angle <= 45); // phpcs:ignore
                        endforeach; ?>
                    </div>
                <?php endforeach; ?>
                <?php if ($main) : foreach (['top', 'inside'] as $sp) :
                    if (isset($main['frames'][$sp])) {
                        echo $frame_img($main['frames'][$sp], ['class' => 'lp3__f lp3__sp', 'data-sp' => $sp, 'style' => 'opacity:0']); // phpcs:ignore
                    }
                endforeach; endif; ?>
            </div>
            </div>
            <?php if ($model) : ?><canvas class="lp3__gl" data-gl></canvas><?php endif; ?>
        </div>

        <!-- chapter 0: intro -->
        <div class="lp3__ch lp3__intro" data-ch="intro" data-w="1">
            <div class="lp-wrap">
                <p class="lp-eyebrow lp-in" style="--d:0">
                    <span class="lp-dot"></span><?= esc_html($d['eyebrow']); ?>
                    <?php if ($d['offer']) : ?><span class="lp-chip"><?= esc_html($d['offer']); ?></span><?php endif; ?>
                </p>
                <h1 id="lp-title" class="lp-title">
                    <?php foreach ($words as $i => $w) : ?><span class="lp-word" style="--i:<?= (int) $i; ?>"><span><?= esc_html($w); ?></span></span> <?php endforeach; ?>
                </h1>
                <?php if ($d['tagline']) : ?><p class="lp-lead lp-in" style="--d:3"><?= esc_html($d['tagline']); ?></p><?php endif; ?>
                <div class="lp3__introfoot lp-in" style="--d:5">
                    <div class="lp-price">
                        <?php if ($d['regular'] > $d['price']) : ?><del><?= gl_fa_num(number_format($d['regular'])); ?></del><?php endif; ?>
                        <strong data-price><?= wp_kses_post(gl_lp_money($d['price'])); ?></strong>
                        <?php if ($d['discount']) : ?><span class="lp-off"><?= gl_fa_num($d['discount']); ?>٪</span><?php endif; ?>
                    </div>
                    <a class="lp-btn lp-btn--lg" href="#lp-buy" data-cta="hero" data-magnetic><?= esc_html($d['cta']); ?></a>
                </div>
            </div>
            <span class="lp3__hint lp-in" style="--d:8"><i></i>اسکرول کن تا بچرخه</span>
        </div>

        <!-- chapter 1: 360° turn + benefit callouts -->
        <div class="lp3__ch lp3__turn" data-ch="turn" data-w="<?= esc_attr(max(2, count($calls) * 0.7)); ?>">
            <p class="lp3__label" data-part="0"><span class="lp-kicker">۳۶۰ درجه</span><b>از هر زاویه ببینش</b></p>
            <?php foreach ($calls as $i => $c) : ?>
                <div class="lp3__call lp3__call--<?= $i % 2 ? 'e' : 's'; ?> lp3__call--y<?= (int) $i; ?>" data-call="<?= (int) $i; ?>">
                    <span class="lp3__call-icon"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?= $icons[$i % count($icons)]; // phpcs:ignore ?></svg></span>
                    <span><b><?= esc_html($c[0]); ?></b><?php if ($c[1]) : ?><small><?= esc_html($c[1]); ?></small><?php endif; ?></span>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if ($has_in) : ?>
            <!-- chapter 2: inside -->
            <div class="lp3__ch lp3__inside" data-ch="inside" data-w="1.3">
                <div class="lp3__panel">
                    <p class="lp-kicker">داخل کیف</p>
                    <h2 class="lp-h2"><?= esc_html($d['set']['inside_title'] ?: 'جای همه‌چیز هست'); ?></h2>
                    <?php if ($in_text) : ?>
                        <p class="lp3__p"><?= nl2br(esc_html($in_text)); ?></p>
                    <?php elseif ($in_rows) : ?>
                        <dl class="lp3__specs">
                            <?php foreach ($in_rows as $s) : ?><div><dt><?= esc_html($s[0]); ?></dt><dd><?= esc_html($s[1]); ?></dd></div><?php endforeach; ?>
                        </dl>
                    <?php else : ?>
                        <p class="lp3__p">جیب‌بندی مرتب برای گوشی، کیف پول، کلید و وسایل هرروزه‌ات.</p>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($colors) : ?>
            <!-- chapter 3: colours -->
            <div class="lp3__ch lp3__colors" data-ch="colors" data-w="<?= esc_attr(min(2.4, count($colors) * 0.6)); ?>">
                <div class="lp3__panel">
                    <p class="lp-kicker"><?= gl_fa_num(count($colors)); ?> رنگ</p>
                    <h2 class="lp-h2">رنگ خودت را انتخاب کن</h2>
                    <div class="lp3__swatches">
                        <?php foreach ($colors as $si => $s) : ?>
                            <button type="button" class="lp3__sw" data-set-btn="<?= (int) $si; ?>" <?= $s['pick'] ? 'data-pick="' . esc_attr($s['pick']['k']) . '" data-value="' . esc_attr($s['pick']['v']) . '"' : ''; ?> style="--c:<?= esc_attr($s['color'] ?: '#ccc'); ?>">
                                <i></i><span><?= esc_html($s['name'] ?: 'رنگ ' . gl_fa_num($si + 1)); ?></span>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- chapter 4: land next to the buy card -->
        <div class="lp3__ch lp3__end" data-ch="end" data-w="1">
            <div class="lp3__card">
                <p class="lp-kicker"><?= esc_html($d['eyebrow']); ?></p>
                <h2 class="lp-h2"><?= esc_html($d['name']); ?></h2>
                <?php if ($d['rating_n']) : ?>
                    <p class="lp-rating"><span class="lp-stars"><?= $stars($d['rating']); // phpcs:ignore ?></span><span><?= gl_fa_num(number_format($d['rating'], 1)); ?> از <?= gl_fa_num($d['rating_n']); ?> نظر</span></p>
                <?php endif; ?>
                <div class="lp-price">
                    <?php if ($d['regular'] > $d['price']) : ?><del><?= gl_fa_num(number_format($d['regular'])); ?></del><?php endif; ?>
                    <strong data-price><?= wp_kses_post(gl_lp_money($d['price'])); ?></strong>
                    <?php if ($d['discount']) : ?><span class="lp-off"><?= gl_fa_num($d['discount']); ?>٪</span><?php endif; ?>
                </div>
                <?php if ($d['deadline']) : ?>
                    <div class="lp-countdown" data-countdown aria-live="polite">
                        <span class="lp-muted">پیشنهاد تا پایان:</span>
                        <span class="lp-cd"><b data-cd="d">۰</b><small>روز</small></span>
                        <span class="lp-cd"><b data-cd="h">۰۰</b><small>ساعت</small></span>
                        <span class="lp-cd"><b data-cd="m">۰۰</b><small>دقیقه</small></span>
                        <span class="lp-cd"><b data-cd="s">۰۰</b><small>ثانیه</small></span>
                    </div>
                <?php endif; ?>
                <a class="lp-btn lp-btn--lg lp-btn--block" href="#lp-buy" data-cta="story"><?= esc_html($d['cta']); ?></a>
            </div>
        </div>

        <!-- progress rail -->
        <ol class="lp3__rail" aria-hidden="true">
            <li data-rail="intro">معرفی</li>
            <li data-rail="turn">۳۶۰°</li>
            <?php if ($has_in) : ?><li data-rail="inside">داخل</li><?php endif; ?>
            <?php if ($colors) : ?><li data-rail="colors">رنگ‌ها</li><?php endif; ?>
            <li data-rail="end">خرید</li>
        </ol>
    </div>
</section>
