<?php
/**
 * Template Name: Login
 *
 * ورود / ثبت‌نام: موبایل یا ایمیل یا نام کاربری + رمز (inc/otp-login-form.php)؛
 * اگر پیامک کاوه‌نگار تنظیم باشد مسیر ورود با کد پیامکی هم فعال می‌شود.
 * بعد از ورود به redirect_to (یا حساب کاربری) برمی‌گردد؛ نشست ۳۰ روز می‌ماند.
 */
get_header();
$otp_enabled = function_exists('gl_otp_enabled') && gl_otp_enabled();
$account_url = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : home_url('/');
$redirect    = wp_validate_redirect(isset($_GET['redirect_to']) ? wp_unslash($_GET['redirect_to']) : '', $account_url);
$to_checkout = function_exists('wc_get_checkout_url') && strpos($redirect, untrailingslashit(wc_get_checkout_url())) === 0;
$start       = isset($_GET['register']) ? 5 : ($otp_enabled ? 1 : 4);

$input = 'block w-full min-h-12 rounded-2xl border border-gray-200 bg-white px-4 text-base text-gray-900 placeholder:text-gray-400 transition focus:border-primary focus:outline-none focus:ring-4 focus:ring-primary/10';
$label = 'mb-1.5 block text-sm font-bold text-gray-700';
$btn   = 'inline-flex min-h-12 w-full items-center justify-center gap-2 rounded-2xl px-5 font-bold text-white transition disabled:cursor-wait disabled:opacity-60';
$eye   = '<svg x-show="!show" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg><svg x-show="show" x-cloak width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M3 3l18 18M10.6 10.6a2 2 0 0 0 2.8 2.8M9.9 5.2A10 10 0 0 1 12 5c6.5 0 10 7 10 7a17 17 0 0 1-3.2 4.1M6.1 6.1A17 17 0 0 0 2 12s3.5 7 10 7a10 10 0 0 0 4-.8"/></svg>';
$spin  = '<svg x-show="isLoading" x-cloak class="size-5 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".25" stroke-width="3"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>';
?>
<section dir="rtl" class="relative flex min-h-[calc(100svh-4rem)] items-center justify-center overflow-hidden bg-gray-50 px-4 py-10">
    <div class="pointer-events-none absolute -top-40 start-1/4 size-[28rem] rounded-full bg-secondary/10 blur-3xl" aria-hidden="true"></div>
    <div class="pointer-events-none absolute -bottom-40 -start-20 size-[24rem] rounded-full bg-primary/10 blur-3xl" aria-hidden="true"></div>

    <div x-data="otpAuth()" class="relative w-full max-w-md">
        <div class="rounded-3xl border border-gray-100 bg-white p-6 shadow-xl shadow-primary/5 sm:p-8">
            <a href="<?= esc_url(home_url('/')); ?>" class="mx-auto block w-fit" aria-label="صفحه اصلی">
                <?php get_template_part('template-parts/global/logo', null, ['logoSize' => 'max-h-12 w-auto']); ?>
            </a>
            <h1 class="mt-4 text-center text-2xl font-black text-gray-900" x-text="title"><?= esc_html($start === 5 ? 'ساخت حساب در گیلدا' : 'ورود به گیلدا'); ?></h1>
            <p class="mt-1.5 text-center text-sm leading-6 text-gray-500" x-text="subtitle">
                <?= esc_html($to_checkout ? 'برای ثبت سفارش وارد شوید؛ سبد خریدتان سر جایش می‌ماند.' : 'پیگیری سفارش‌ها، آدرس‌های ذخیره‌شده و خرید سریع‌تر.'); ?>
            </p>

            <!-- تب ورود / ثبت‌نام -->
            <div x-show="step === 4 || step === 5 || step === 1" class="mt-6 grid grid-cols-2 rounded-2xl bg-gray-100 p-1" role="tablist" aria-label="ورود یا ثبت‌نام">
                <button type="button" role="tab" :aria-selected="step !== 5" @click="go2(<?= $otp_enabled ? 1 : 4; ?>)"
                        class="min-h-11 rounded-xl text-sm font-bold transition" :class="step !== 5 ? 'bg-white text-primary shadow-sm' : 'text-gray-500 hover:text-gray-800'">ورود</button>
                <button type="button" role="tab" :aria-selected="step === 5" @click="go2(5)"
                        class="min-h-11 rounded-xl text-sm font-bold transition" :class="step === 5 ? 'bg-white text-primary shadow-sm' : 'text-gray-500 hover:text-gray-800'">ثبت‌نام</button>
            </div>

            <!-- پیام خطا -->
            <div x-show="errorMessage" x-cloak role="alert" aria-live="assertive" class="mt-5 flex items-start gap-2 rounded-2xl bg-red-50 p-3 text-sm leading-6 text-secondary">
                <svg class="mt-0.5 size-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16h.01"/></svg>
                <div class="min-w-0">
                    <p x-text="errorMessage"></p>
                    <button type="button" x-show="loginHint" @click="loginUsername = loginHint; go2(4); $nextTick(() => $refs.pass && $refs.pass.focus())" class="mt-1 font-bold underline underline-offset-4">ورود با همین حساب</button>
                    <a x-show="fallbackUrl" :href="fallbackUrl" class="mt-1 inline-block font-bold underline underline-offset-4">ادامه ورود در صفحه امن وردپرس</a>
                </div>
            </div>

            <div class="mt-6">
                <?php if ($otp_enabled) : ?>
                    <!-- ۱. موبایل برای کد پیامکی -->
                    <form x-show="step === 1" @submit.prevent="sendOtp()" <?= $start !== 1 ? 'style="display:none"' : ''; ?> class="space-y-4">
                        <div>
                            <label for="gl-otp-phone" class="<?= $label; ?>">شماره موبایل</label>
                            <input id="gl-otp-phone" type="tel" inputmode="numeric" autocomplete="tel" dir="ltr" x-model="phone" placeholder="09123456789" class="<?= $input; ?> text-left" required>
                        </div>
                        <button type="submit" :disabled="isLoading" class="<?= $btn; ?> bg-primary hover:bg-primary/90"><?= $spin; ?><span>دریافت کد ورود</span></button>
                        <button type="button" @click="go2(4)" class="w-full min-h-11 text-sm font-bold text-gray-500 hover:text-primary">ورود با رمز عبور</button>
                    </form>

                    <!-- ۲. کد پیامکی -->
                    <form x-show="step === 2" @submit.prevent="verifyOtp()" style="display:none" class="space-y-4">
                        <p class="text-center text-sm text-gray-600">کد ۵ رقمی ارسال‌شده به <span dir="ltr" class="font-bold text-gray-900" x-text="phone"></span></p>
                        <input type="text" x-model="otp" x-ref="otp" autocomplete="one-time-code" inputmode="numeric" maxlength="5" dir="ltr" placeholder="- - - - -" aria-label="کد تأیید" class="<?= $input; ?> text-center text-xl tracking-[0.5em]" @input="if (en(otp).length === 5) verifyOtp()">
                        <button type="submit" :disabled="isLoading" class="<?= $btn; ?> bg-primary hover:bg-primary/90"><?= $spin; ?><span>تأیید و ورود</span></button>
                        <div class="flex items-center justify-between text-sm">
                            <button type="button" @click="go2(1); clearInterval(intervalId)" class="min-h-11 font-bold text-gray-500 hover:text-primary">اصلاح شماره</button>
                            <button type="button" @click="sendOtp()" :disabled="timer > 0 || isLoading" class="min-h-11 font-bold text-primary disabled:text-gray-400">
                                <span x-show="timer === 0">ارسال دوباره کد</span>
                                <span x-show="timer > 0" dir="ltr" x-text="formattedTimer"></span>
                            </button>
                        </div>
                    </form>

                    <!-- ۳. تکمیل ثبت‌نام پیامکی -->
                    <form x-show="step === 3" @submit.prevent="registerUser()" style="display:none" class="space-y-4">
                        <div><label for="gl-otp-name" class="<?= $label; ?>">نام و نام خانوادگی</label><input id="gl-otp-name" type="text" autocomplete="name" x-model="name" required class="<?= $input; ?>"></div>
                        <div><label for="gl-otp-email" class="<?= $label; ?>">ایمیل <span class="font-normal text-gray-400">(اختیاری)</span></label><input id="gl-otp-email" type="email" autocomplete="email" dir="ltr" x-model="email" class="<?= $input; ?> text-left"></div>
                        <button type="submit" :disabled="isLoading" class="<?= $btn; ?> bg-secondary hover:bg-secondary/90"><?= $spin; ?><span>ساخت حساب</span></button>
                    </form>
                <?php endif; ?>

                <!-- ۴. ورود با رمز -->
                <form x-show="step === 4" @submit.prevent="loginWithPassword()" <?= $start !== 4 ? 'style="display:none"' : ''; ?> class="space-y-4" novalidate>
                    <div>
                        <label for="gl-login-user" class="<?= $label; ?>">موبایل، ایمیل یا نام کاربری</label>
                        <input id="gl-login-user" name="username" type="text" autocomplete="username" autocapitalize="off" spellcheck="false" dir="ltr" x-model="loginUsername" placeholder="09123456789" class="<?= $input; ?> text-left">
                    </div>
                    <div x-data="{ show: false }">
                        <div class="mb-1.5 flex items-center justify-between">
                            <label for="gl-login-pass" class="text-sm font-bold text-gray-700">رمز عبور</label>
                            <a href="<?= esc_url(wp_lostpassword_url()); ?>" class="text-xs font-bold text-primary hover:text-secondary">فراموش کرده‌ام</a>
                        </div>
                        <div class="relative">
                            <input id="gl-login-pass" name="password" x-ref="pass" :type="show ? 'text' : 'password'" autocomplete="current-password" dir="ltr" x-model="loginPassword" class="<?= $input; ?> pe-4 ps-12 text-left">
                            <button type="button" @click="show = !show" :aria-label="show ? 'پنهان کردن رمز' : 'نمایش رمز'" class="absolute inset-y-0 start-0 grid w-12 place-items-center text-gray-400 hover:text-primary"><?= $eye; ?></button>
                        </div>
                    </div>
                    <button type="submit" :disabled="isLoading" class="<?= $btn; ?> bg-primary hover:bg-primary/90"><?= $spin; ?><span>ورود</span></button>
                    <p class="text-center text-xs text-gray-400">تا ۳۰ روز روی این دستگاه وارد می‌مانید.</p>
                    <?php if ($otp_enabled) : ?>
                        <button type="button" @click="go2(1)" class="w-full min-h-11 text-sm font-bold text-gray-500 hover:text-primary">ورود با کد پیامکی</button>
                    <?php endif; ?>
                </form>

                <!-- ۵. ثبت‌نام -->
                <form x-show="step === 5" @submit.prevent="registerWithPassword()" <?= $start !== 5 ? 'style="display:none"' : ''; ?> class="space-y-4" novalidate>
                    <div>
                        <label for="gl-reg-name" class="<?= $label; ?>">نام و نام خانوادگی</label>
                        <input id="gl-reg-name" name="name" type="text" autocomplete="name" x-model="name" class="<?= $input; ?>">
                    </div>
                    <div>
                        <label for="gl-reg-phone" class="<?= $label; ?>">شماره موبایل</label>
                        <input id="gl-reg-phone" name="tel" type="tel" inputmode="numeric" autocomplete="tel" dir="ltr" x-model="regPhone" placeholder="09123456789" class="<?= $input; ?> text-left">
                        <p class="mt-1 text-xs text-gray-400">برای ارسال سفارش و ورود بعدی با همین شماره.</p>
                    </div>
                    <div>
                        <label for="gl-reg-email" class="<?= $label; ?>">ایمیل</label>
                        <input id="gl-reg-email" name="email" type="email" autocomplete="email" autocapitalize="off" dir="ltr" x-model="email" placeholder="name@example.com" class="<?= $input; ?> text-left">
                    </div>
                    <div x-data="{ show: false }">
                        <label for="gl-reg-pass" class="<?= $label; ?>">رمز عبور <span class="font-normal text-gray-400">(حداقل ۸ کاراکتر)</span></label>
                        <div class="relative">
                            <input id="gl-reg-pass" name="new-password" :type="show ? 'text' : 'password'" autocomplete="new-password" dir="ltr" x-model="regPassword" @input="evaluatePasswordStrength()" class="<?= $input; ?> pe-4 ps-12 text-left">
                            <button type="button" @click="show = !show" :aria-label="show ? 'پنهان کردن رمز' : 'نمایش رمز'" class="absolute inset-y-0 start-0 grid w-12 place-items-center text-gray-400 hover:text-primary"><?= $eye; ?></button>
                        </div>
                        <div x-show="regPassword.length > 0" x-cloak class="mt-2">
                            <div class="grid grid-cols-4 gap-1" dir="ltr" aria-hidden="true">
                                <template x-for="i in 4" :key="i"><span class="h-1.5 rounded-full transition" :class="passwordScore >= i ? strengthBgColor : 'bg-gray-200'"></span></template>
                            </div>
                            <p class="mt-1 text-xs font-bold" :class="strengthTextColor" x-text="strengthText"></p>
                        </div>
                    </div>
                    <button type="submit" :disabled="isLoading" class="<?= $btn; ?> bg-secondary hover:bg-secondary/90"><?= $spin; ?><span>ساخت حساب</span></button>
                </form>
            </div>
        </div>

        <a href="<?= esc_url(function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/')); ?>" class="mx-auto mt-5 flex min-h-11 w-fit items-center gap-1 text-sm font-bold text-gray-500 hover:text-primary">
            بازگشت به فروشگاه
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg>
        </a>
    </div>
</section>

<script>
    document.addEventListener('alpine:init', () => {
        Alpine.data('otpAuth', () => ({
            step: <?= (int) $start; ?>,
            phone: '',
            regPhone: '',
            otp: '',
            name: '',
            email: '',
            loginUsername: '',
            loginPassword: '',
            regPassword: '',
            isLoading: false,
            errorMessage: '',
            loginHint: '',
            fallbackUrl: '',
            timer: 0,
            intervalId: null,
            ajaxUrl: <?= wp_json_encode(admin_url('admin-ajax.php')); ?>,
            redirectTo: <?= wp_json_encode($redirect); ?>,
            checkout: <?= $to_checkout ? 'true' : 'false'; ?>,

            passwordScore: 0,
            strengthText: '',
            strengthTextColor: '',
            strengthBgColor: '',

            get title() {
                return this.step === 5 || this.step === 3 ? 'ساخت حساب در گیلدا' : 'ورود به گیلدا';
            },
            get subtitle() {
                if (this.step === 2) return 'کد پیامک‌شده را وارد کنید.';
                if (this.step === 3) return 'شماره‌تان تأیید شد؛ فقط نامتان مانده.';
                if (this.checkout) return 'برای ثبت سفارش وارد شوید؛ سبد خریدتان سر جایش می‌ماند.';
                return this.step === 5 ? 'یک دقیقه طول می‌کشد؛ سفارش‌ها و آدرس‌ها برایتان ذخیره می‌شوند.' : 'پیگیری سفارش‌ها، آدرس‌های ذخیره‌شده و خرید سریع‌تر.';
            },

            go2(step) {
                this.step = step;
                this.errorMessage = '';
                this.loginHint = '';
                this.fallbackUrl = '';
                const url = new URL(window.location.href);
                if (step === 5) url.searchParams.set('register', '1'); else url.searchParams.delete('register');
                history.replaceState(null, '', url);
                this.$nextTick(() => {
                    const el = this.$root.querySelector('form:not([style*="display: none"]) input');
                    if (el && window.matchMedia('(pointer:fine)').matches) el.focus();
                });
            },

            fail(msg) {
                this.errorMessage = msg;
            },

            get formattedTimer() {
                const m = Math.floor(this.timer / 60).toString().padStart(2, '0');
                const s = (this.timer % 60).toString().padStart(2, '0');
                return `${m}:${s}`;
            },

            startTimer(duration) {
                this.timer = duration;
                clearInterval(this.intervalId);
                this.intervalId = setInterval(() => {
                    if (this.timer > 0) this.timer--; else clearInterval(this.intervalId);
                }, 1000);
            },

            evaluatePasswordStrength() {
                const pass = this.regPassword;
                let score = 0;
                if (pass.length >= 8) score++;
                if (pass.length >= 12 || (/[a-z]/.test(pass) && /[A-Z]/.test(pass))) score++;
                if (/[0-9]/.test(pass)) score++;
                if (/[^A-Za-z0-9]/.test(pass)) score++;
                if (pass.length < 8) score = Math.min(score, 1);
                this.passwordScore = score;
                const map = [
                    ['کوتاه است', 'text-secondary', 'bg-secondary'],
                    ['کوتاه است', 'text-secondary', 'bg-secondary'],
                    ['قابل قبول', 'text-amber-600', 'bg-amber-400'],
                    ['خوب', 'text-emerald-600', 'bg-emerald-500'],
                    ['عالی', 'text-emerald-700', 'bg-emerald-600'],
                ];
                [this.strengthText, this.strengthTextColor, this.strengthBgColor] = map[score];
            },

            // ارقام فارسی/عربی کیبورد موبایل → انگلیسی
            en(v) {
                return String(v || '').replace(/[۰-۹]/g, d => '۰۱۲۳۴۵۶۷۸۹'.indexOf(d)).replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/\s+/g, '');
            },
            mobile(v) {
                let p = this.en(v).replace(/[-+()]/g, '');
                if (/^98\d{10}$/.test(p)) p = '0' + p.slice(2);
                if (/^9\d{9}$/.test(p)) p = '0' + p;
                return p;
            },

            go(url) {
                window.location.href = url || this.redirectTo;
            },

            async sendRequest(action, data) {
                this.isLoading = true;
                this.errorMessage = '';
                this.loginHint = '';
                this.fallbackUrl = '';
                const formData = new FormData();
                formData.append('action', action);
                if (typeof jsData !== 'undefined' && jsData.nonce) formData.append('security', jsData.nonce);
                for (const key in data) formData.append(key, data[key]);
                try {
                    const response = await fetch(this.ajaxUrl, { method: 'POST', body: formData, credentials: 'same-origin' });
                    const text = await response.text();
                    let result = null;
                    try { result = JSON.parse(text); } catch (e) {}
                    if (!result || typeof result !== 'object') {
                        // nonce منقضی (پاسخ -1) یا خطای سرور
                        this.isLoading = false;
                        return { success: false, data: { message: response.status === 403 ? 'صفحه مدتی باز مانده بود؛ یک‌بار تازه‌اش کنید و دوباره امتحان کنید.' : 'ارتباط با سرور برقرار نشد؛ دوباره امتحان کنید.' } };
                    }
                    result.data = result.data || {};
                    if (!result.success) this.isLoading = false; // موفق: تا رفتن به صفحه بعد در حالت بارگذاری بماند
                    return result;
                } catch (error) {
                    this.isLoading = false;
                    return { success: false, data: { message: 'اینترنت قطع است یا سرور پاسخ نداد؛ دوباره امتحان کنید.' } };
                }
            },

            async sendOtp() {
                this.phone = this.mobile(this.phone);
                if (!/^09\d{9}$/.test(this.phone)) return this.fail('شماره موبایل باید ۱۱ رقم و با ۰۹ شروع شود.');
                const res = await this.sendRequest('kavenegar_send_otp', { phone: this.phone });
                this.isLoading = false;
                if (!res.success) return this.fail(res.data.message || 'ارسال کد انجام نشد.');
                this.step = 2;
                this.otp = '';
                this.startTimer(parseInt(res.data.timer || 60, 10));
                this.$nextTick(() => this.$refs.otp && this.$refs.otp.focus());
            },

            async verifyOtp() {
                this.otp = this.en(this.otp);
                if (this.otp.length < 5 || this.isLoading) return;
                const res = await this.sendRequest('kavenegar_verify_otp', { phone: this.phone, otp: this.otp });
                if (!res.success) return this.fail(res.data.message || 'کد درست نیست.');
                clearInterval(this.intervalId);
                if (res.data.action === 'logged_in') return this.go();
                this.isLoading = false;
                this.step = 3;
            },

            async registerUser() {
                if (!this.name.trim()) return this.fail('نام و نام خانوادگی را وارد کنید.');
                const res = await this.sendRequest('kavenegar_register_user', { phone: this.phone, otp: this.otp, name: this.name, email: this.email });
                if (res.success) return this.go();
                this.fail(res.data.message || 'ساخت حساب انجام نشد.');
            },

            async loginWithPassword() {
                const user = this.loginUsername.trim();
                if (!user || !this.loginPassword) return this.fail('موبایل یا ایمیل و رمز عبور را وارد کنید.');
                const m = this.mobile(user);
                const res = await this.sendRequest('classic_login', { username: /^09\d{9}$/.test(m) ? m : user, password: this.loginPassword, redirect_to: this.redirectTo });
                if (res.success) return this.go();
                this.fallbackUrl = res.data.fallback || '';
                this.fail(res.data.message || 'ورود انجام نشد.');
            },

            async registerWithPassword() {
                this.regPhone = this.mobile(this.regPhone);
                if (!this.name.trim()) return this.fail('نام و نام خانوادگی را وارد کنید.');
                if (!/^09\d{9}$/.test(this.regPhone)) return this.fail('شماره موبایل باید ۱۱ رقم و با ۰۹ شروع شود.');
                if (!/^\S+@\S+\.\S+$/.test(this.email.trim())) return this.fail('ایمیل را درست وارد کنید؛ مثل name@example.com');
                if (this.regPassword.length < 8) return this.fail('رمز عبور باید دست‌کم ۸ کاراکتر باشد.');
                const res = await this.sendRequest('classic_register', { name: this.name, email: this.email.trim(), password: this.regPassword, phone: this.regPhone });
                if (res.success) return this.go();
                this.loginHint = res.data.login || '';
                this.fail(res.data.message || 'ساخت حساب انجام نشد.');
            }
        }));
    });
</script>
<?php
get_footer();
