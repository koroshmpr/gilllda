<?php
$showCategory = get_field('show_category_on_mobile_menu', 'option');
?>
<div
        @keydown.escape.window="menuOpen = false" id="mobileMenu"
        :class="menuOpen ? '!z-50 !opacity-100' : ''"
        class="fixed inset-0 flex justify-center z-[-1] bg-black/50 opacity-0 items-end lg:hidden backdrop-blur-sm transition-all duration-300"
        @click.self="menuOpen = false"
>
    <div x-data="{ activeTab: 'menu' }"
         class="relative flex max-h-[85vh] w-full max-w-md flex-col rounded-t-3xl bg-gray-50 px-4 pt-3 pb-[max(1rem,env(safe-area-inset-bottom))] text-gray-800 shadow-2xl translate-y-full transition-all duration-300"
         :class="menuOpen ? 'delay-200 !translate-y-0' : 'translate-y-full'"
         role="dialog" aria-modal="true" aria-label="منوی سایت"
    >
        <!-- Grabber + close -->
        <span class="mx-auto mb-1 block h-1.5 w-12 shrink-0 rounded-full bg-gray-200" aria-hidden="true"></span>
        <div class="mb-2 flex shrink-0 items-center justify-between">
            <p class="text-base font-black text-primary">منو</p>
            <button @click="menuOpen = false" aria-label="بستن منو" class="-me-2 grid size-11 place-items-center rounded-2xl text-gray-500 transition hover:bg-white hover:text-primary">
                <?php get_template_part('template-parts/svg/close', null, ['size' => '20', 'class' => '']); ?>
            </button>
        </div>

        <?php
        // Account card: who is logged in (icon + green dot) or a sign-in button.
        if (function_exists('wc_get_page_permalink')) :
            if (is_user_logged_in()) :
                $gl_u = wp_get_current_user(); ?>
                <div class="mb-3 flex shrink-0 items-center gap-3 rounded-3xl border border-gray-100 bg-white p-3 shadow-sm">
                    <span class="relative grid size-11 shrink-0 place-items-center rounded-full bg-gradient-to-br from-primary to-secondary text-white">
                        <?php get_template_part('template-parts/svg/person', null, ['size' => 20]); ?>
                        <span class="absolute -bottom-0.5 -end-0.5 size-3 rounded-full bg-emerald-500 ring-2 ring-white" aria-hidden="true"></span>
                    </span>
                    <a href="<?= esc_url(wc_get_page_permalink('myaccount')); ?>" class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-black text-primary"><?= esc_html($gl_u->display_name); ?></span>
                        <span class="block text-xs text-gray-500">وارد شده‌اید · پنل کاربری</span>
                    </a>
                    <a href="<?= esc_url(wc_get_account_endpoint_url('orders')); ?>" class="inline-flex min-h-11 shrink-0 items-center rounded-full bg-primary px-4 text-xs font-bold text-white">سفارش‌ها</a>
                </div>
            <?php else : ?>
                <a href="<?= esc_url(home_url('/login/')); ?>" class="mb-3 flex min-h-12 shrink-0 items-center gap-3 rounded-3xl bg-primary p-3 text-white shadow-sm">
                    <span class="grid size-10 shrink-0 place-items-center rounded-full bg-white/10"><?php get_template_part('template-parts/svg/person', null, ['size' => 20]); ?></span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-sm font-black">ورود / ثبت‌نام</span>
                        <span class="block text-xs text-white/70">برای پیگیری سفارش‌ها و خرید سریع‌تر</span>
                    </span>
                </a>
            <?php endif;
        endif; ?>

        <?php if ($showCategory): ?>
            <div class="mb-3 flex shrink-0 items-center rounded-2xl border border-gray-200 bg-gray-100 p-1 text-sm font-bold" role="tablist">
                <button type="button" role="tab" :aria-selected="activeTab === 'menu'" @click="activeTab = 'menu'"
                        :class="activeTab === 'menu' ? 'bg-white text-primary shadow-sm' : 'text-gray-500'" class="min-h-11 flex-1 rounded-xl transition-all duration-300">منوی سایت
                </button>
                <button type="button" role="tab" :aria-selected="activeTab === 'cats'" @click="activeTab = 'cats'"
                        :class="activeTab === 'cats' ? 'bg-white text-primary shadow-sm' : 'text-gray-500'" class="min-h-11 flex-1 rounded-xl transition-all duration-300">دسته‌بندی محصولات
                </button>
            </div>
        <?php endif; ?>

        <!-- Mobile Menu Items -->
        <nav class="min-h-0 flex-1 overflow-y-auto overscroll-contain" x-show="activeTab === 'menu'" aria-label="منوی موبایل">
            <?php
            wp_nav_menu(
                array(
                    'theme_location' => 'menu-3',
                    'menu_id' => 'mobile-menu',
                    'menu_class' => 'm-0 grid list-none gap-2 p-0',
                    'container' => false,
                    'show_submenus'  => true,
                    'walker' => new Mobile_Walker_Nav_Menu()
                )
            );
            ?>
        </nav>
        <?php if ($showCategory): ?>
            <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain" x-show="activeTab === 'cats'" x-cloak>
                <?php get_template_part('template-parts/product/category-accordion-list',null,['listColor' => 'bg-white']); ?>
            </div>
        <?php endif; ?>

        <?php
        // Support shortcut (theme options phone).
        $gl_sup = function_exists('gl_acc_support') ? gl_acc_support() : [];
        if (!empty($gl_sup['tel'])) : ?>
            <a href="tel:<?= esc_attr($gl_sup['tel']); ?>" class="mt-3 flex min-h-12 shrink-0 items-center justify-center gap-2 rounded-2xl border border-gray-200 bg-white text-sm font-bold text-primary transition hover:border-primary">
                <?php get_template_part('template-parts/svg/phone', null, ['size' => 18]); ?>
                <span>پشتیبانی</span>
                <span dir="ltr" class="text-gray-500"><?= esc_html(function_exists('gl_acc_num') ? gl_acc_num($gl_sup['phone']) : $gl_sup['phone']); ?></span>
            </a>
        <?php endif; ?>

    </div>
</div>
