<?php
/**
 * Customer showcase form — /r/{key}/ (see inc/showcase/form.php).
 * Personal page (from the invite SMS / e-mail or a manual link): never cached, noindex.
 * Alpine component `glShowcase` in javascript/showcase.js.
 *
 * @package bluebox
 */

$ctx = gl_sc_form_context( get_query_var( 'gl_sc_key' ) );
$s   = gl_sc_settings();
$open_products = array_values(
	array_filter(
		$ctx['products'],
		static function ( $p ) {
			return ! $p['done'];
		}
	)
);
$cfg = array(
	'ajax'     => admin_url( 'admin-ajax.php' ),
	'nonce'    => wp_create_nonce( 'gl_sc_submit' ),
	'key'      => $ctx['key'],
	'products' => $open_products,
	'name'     => $ctx['name'],
	'max'      => (int) $s['max_photos'],
	'gallery'  => gl_sc_gallery_url(),
);
$first = $ctx['name'] ? preg_split( '/\s+/u', trim( $ctx['name'] ) )[0] : '';

get_header();
?>
<main class="bg-gray-50 py-8 lg:py-14" dir="rtl">
	<div class="container max-w-[68rem]">
		<header class="mb-6 text-center lg:mb-10">
			<p class="mag-in mb-2 inline-flex items-center gap-2 text-sm font-bold text-secondary"><span class="h-0.5 w-6 bg-secondary"></span>گالری مشتریان گیلدا</p>
			<h1 class="mag-in text-3xl font-black text-gray-800 lg:text-5xl" style="--d:60ms">
				<?php echo esc_html( $first ? $first . ' عزیز، کیفتان رسید؟' : 'کیفتان رسید؟' ); ?>
			</h1>
			<p class="mag-in mx-auto mt-3 max-w-[38rem] leading-8 text-gray-600" style="--d:120ms">
				چند عکس از کیفتان و چند خط از تجربه‌تان برای ما بفرستید. عکس‌های منتخب، با اجازه خودتان، در گالری مشتریان و کانال‌های گیلدا منتشر می‌شود.
			</p>
		</header>

		<?php if ( 'ok' !== $ctx['state'] ) : ?>
			<?php
			$msgs = array(
				'done'    => array( 'تجربه شما ثبت شده است', 'ممنون که وقت گذاشتید! بعد از بررسی، در گالری مشتریان گیلدا منتشر می‌شود.' ),
				'expired' => array( 'مهلت این لینک تمام شده است', 'اگر هنوز دوست دارید عکس کیفتان را بفرستید، از راه پشتیبانی یا دایرکت با ما در تماس باشید.' ),
				'closed'  => array( 'این لینک فعال نیست', 'این سفارش امکان ثبت تجربه ندارد.' ),
				'invalid' => array( 'لینک معتبر نیست', 'لطفاً لینک را کامل از پیامک یا ایمیل باز کنید.' ),
			);
			$m    = isset( $msgs[ $ctx['state'] ] ) ? $msgs[ $ctx['state'] ] : $msgs['invalid'];
			?>
			<div class="mx-auto max-w-[36rem] rounded-3xl border border-gray-100 bg-white p-8 text-center shadow-sm">
				<p class="text-xl font-black text-gray-800"><?php echo esc_html( $m[0] ); ?></p>
				<p class="mt-3 leading-8 text-gray-600"><?php echo esc_html( $m[1] ); ?></p>
				<a href="<?php echo esc_url( gl_sc_gallery_url() ); ?>" class="mt-6 inline-flex min-h-11 items-center justify-center gap-1 rounded-full bg-primary px-6 text-sm font-bold text-white transition hover:bg-secondary">
					دیدن گالری مشتریان
					<?php get_template_part( 'template-parts/svg/chevron-left', null, array( 'size' => '16' ) ); ?>
				</a>
			</div>
		<?php else : ?>
			<div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_20rem] xl:grid-cols-[minmax(0,1fr)_22rem]"
				 x-data="glShowcase(<?php echo esc_attr( wp_json_encode( $cfg ) ); ?>)">

				<form class="min-w-0 rounded-3xl border border-gray-100 bg-white p-5 shadow-sm lg:p-8" x-show="!done" @submit.prevent="submit" novalidate>

					<?php if ( count( $open_products ) > 1 ) : ?>
						<fieldset class="mb-8">
							<legend class="mb-3 text-lg font-black text-gray-800">عکس کدام کیف را می‌فرستید؟</legend>
							<div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
								<?php foreach ( $open_products as $p ) : ?>
									<label class="relative flex min-w-0 cursor-pointer flex-col items-center gap-2 rounded-2xl border-2 p-3 text-center transition"
										   :class="product === <?php echo (int) $p['id']; ?> ? 'border-primary bg-primary/5' : 'border-gray-100 hover:border-gray-300'">
										<input type="radio" class="sr-only" name="product" value="<?php echo (int) $p['id']; ?>" x-model.number="product">
										<?php if ( $p['image'] ) : ?>
											<img src="<?php echo esc_url( $p['image'] ); ?>" alt="" class="aspect-square w-full rounded-2xl object-cover" loading="lazy">
										<?php endif; ?>
										<span class="min-w-0 text-sm font-bold text-gray-800"><?php echo esc_html( $p['name'] ); ?></span>
									</label>
								<?php endforeach; ?>
							</div>
							<p class="mt-2 text-sm text-secondary" x-show="field === 'product'" x-text="error"></p>
						</fieldset>
					<?php elseif ( $open_products ) : ?>
						<div class="mb-8 flex items-center gap-4 rounded-2xl bg-gray-50 p-3">
							<?php if ( $open_products[0]['image'] ) : ?>
								<img src="<?php echo esc_url( $open_products[0]['image'] ); ?>" alt="" class="size-16 shrink-0 rounded-2xl object-cover">
							<?php endif; ?>
							<p class="min-w-0"><span class="block text-sm text-gray-500">کیف شما</span><span class="font-black text-gray-800"><?php echo esc_html( $open_products[0]['name'] ); ?></span></p>
						</div>
					<?php endif; ?>

					<fieldset class="mb-8">
						<legend class="mb-3 text-lg font-black text-gray-800">چقدر از کیفتان راضی هستید؟</legend>
						<div class="flex flex-row-reverse justify-end gap-1" role="radiogroup" aria-label="امتیاز">
							<template x-for="n in [5,4,3,2,1]" :key="n">
								<button type="button" class="flex size-11 items-center justify-center rounded-2xl transition hover:bg-gray-50"
										role="radio" :aria-checked="rating === n" :aria-label="faNum(n) + ' ستاره'" @click="rating = n">
									<svg viewBox="0 0 24 24" class="size-8 transition" :class="rating >= n ? 'fill-amber-400 text-amber-400' : 'fill-gray-200 text-gray-200'" aria-hidden="true"><path d="M12 2.8l2.8 5.9 6.4.8-4.7 4.4 1.2 6.4L12 17.2l-5.7 3.1 1.2-6.4L2.8 9.5l6.4-.8z"/></svg>
								</button>
							</template>
						</div>
					</fieldset>

					<fieldset class="mb-8">
						<legend class="mb-1 text-lg font-black text-gray-800">عکس‌های کیفتان</legend>
						<p class="mb-3 text-sm leading-7 text-gray-500">تا <span x-text="faNum(cfg.max)"></span> عکس؛ در دست، کنار لباس یا هر جا که دوست دارید. عکس‌ها پیش از ارسال در گوشی شما سبک می‌شوند (بدون افت کیفیت قابل‌دیدن) و اطلاعات مکان از آن‌ها حذف می‌شود.</p>
						<div class="grid grid-cols-3 gap-3 sm:grid-cols-4">
							<template x-for="(ph, i) in photos" :key="ph.id">
								<div class="relative aspect-square min-w-0 overflow-hidden rounded-2xl border border-gray-100 bg-gray-50">
									<img :src="ph.url" alt="" class="size-full object-cover">
									<span class="absolute inset-x-1.5 bottom-1.5 truncate rounded-full bg-black/55 px-2 text-center text-[10px] leading-5 text-white" x-text="ph.label"></span>
									<button type="button" class="absolute end-1.5 top-1.5 flex size-8 items-center justify-center rounded-full bg-white/90 text-gray-700 shadow-sm hover:text-secondary" @click="remove(i)" aria-label="حذف عکس">
										<?php get_template_part( 'template-parts/svg/close', null, array( 'size' => '14' ) ); ?>
									</button>
								</div>
							</template>
							<label x-show="photos.length < cfg.max"
								   class="flex aspect-square min-w-0 cursor-pointer flex-col items-center justify-center gap-1 rounded-2xl border-2 border-dashed border-gray-200 text-center text-sm font-bold text-gray-500 transition hover:border-primary hover:text-primary"
								   :class="busy ? 'pointer-events-none opacity-60' : ''">
								<input type="file" accept="image/*" multiple class="sr-only" @change="pick($event)">
								<?php get_template_part( 'template-parts/svg/plus', null, array( 'size' => '24' ) ); ?>
								<span x-text="busy ? 'در حال آماده‌سازی…' : 'افزودن عکس'"></span>
							</label>
						</div>
						<p class="mt-2 text-xs text-gray-500" x-show="photos.length" x-text="savings"></p>
						<p class="mt-2 text-sm text-secondary" x-show="field === 'photos'" x-text="error"></p>
					</fieldset>

					<div class="mb-8">
						<label for="gl-sc-text" class="mb-1 block text-lg font-black text-gray-800">چند خط از تجربه‌تان</label>
						<p class="mb-3 text-sm text-gray-500">جنس، اندازه، رنگ، بسته‌بندی، هر چیزی که برای خریداران بعدی مفید است.</p>
						<textarea id="gl-sc-text" rows="5" maxlength="1500" x-model="text"
								  class="w-full rounded-2xl border border-gray-200 p-4 leading-8 text-gray-800 outline-none transition focus:border-primary"
								  placeholder="مثلاً: رنگش از عکس هم قشنگ‌تر بود، جای همه وسایلم می‌شود…"></textarea>
						<p class="mt-2 text-sm text-secondary" x-show="field === 'text'" x-text="error"></p>
					</div>

					<div class="mb-6 grid gap-4 sm:grid-cols-2">
						<label class="block min-w-0">
							<span class="mb-1 block text-sm font-bold text-gray-800">نام شما</span>
							<input type="text" maxlength="40" x-model="name" class="min-h-11 w-full rounded-2xl border border-gray-200 px-4 outline-none transition focus:border-primary">
						</label>
						<label class="flex min-h-11 items-center gap-3 self-end text-sm text-gray-700">
							<input type="checkbox" x-model="showName" class="size-5 rounded accent-primary">
							نامم کنار عکس نمایش داده شود <span class="text-gray-400" x-show="showName" x-text="'(' + shortName + ')'"></span>
						</label>
					</div>

					<label class="mb-6 flex items-start gap-3 rounded-2xl bg-gray-50 p-4 text-sm leading-7 text-gray-700">
						<input type="checkbox" x-model="consent" class="mt-1 size-5 shrink-0 rounded accent-primary">
						<span>اجازه می‌دهم عکس‌ها و متنم در <b>گالری مشتریان سایت</b> و <b>کانال‌های گیلدا</b> (تلگرام و بله) منتشر شود. <span class="text-gray-500">اگر تیک نزنید، فقط تیم گیلدا آن را می‌بیند.</span></span>
					</label>

					<input type="text" name="website" x-model="website" class="hidden" tabindex="-1" autocomplete="off" aria-hidden="true">

					<p class="mb-4 rounded-2xl bg-secondary/5 p-3 text-sm text-secondary" x-show="error && !field" x-text="error"></p>

					<button type="submit" class="relative flex min-h-12 w-full items-center justify-center gap-2 overflow-hidden rounded-full bg-secondary px-6 font-bold text-white transition hover:bg-primary disabled:opacity-70" :disabled="loading || busy">
						<span class="absolute inset-y-0 start-0 bg-white/20 transition-all" :style="'width:' + progress + '%'" x-show="loading"></span>
						<span class="relative" x-text="loading ? 'در حال ارسال… ' + faNum(progress) + '٪' : 'ارسال تجربه من'"></span>
					</button>
				</form>

				<div class="min-w-0 rounded-3xl border border-gray-100 bg-white p-8 text-center shadow-sm" x-show="done" style="display:none">
					<div class="mx-auto mb-4 flex size-16 items-center justify-center rounded-full bg-green-50 text-green-600">
						<?php get_template_part( 'template-parts/svg/check', null, array( 'size' => '32' ) ); ?>
					</div>
					<p class="text-2xl font-black text-gray-800">ممنونیم!</p>
					<p class="mt-3 leading-8 text-gray-600" x-text="doneMessage"></p>
					<div class="mt-6 flex flex-wrap justify-center gap-3">
						<button type="button" x-show="left > 0" class="inline-flex min-h-11 items-center rounded-full border border-gray-200 px-6 text-sm font-bold text-primary hover:bg-gray-50" @click="window.location.reload()">ارسال عکس کیف دیگر</button>
						<a :href="cfg.gallery" class="inline-flex min-h-11 items-center gap-1 rounded-full bg-primary px-6 text-sm font-bold text-white hover:bg-secondary">
							دیدن گالری مشتریان
							<?php get_template_part( 'template-parts/svg/chevron-left', null, array( 'size' => '16' ) ); ?>
						</a>
					</div>
				</div>

				<aside class="rounded-3xl border border-gray-100 bg-white p-5 shadow-sm lg:sticky lg:top-24">
					<p class="mb-4 text-sm font-black text-gray-800">بعد از ارسال چه می‌شود؟</p>
					<ol class="flex flex-col gap-4 text-sm leading-7 text-gray-600">
						<?php
						$steps = array(
							array( 'بررسی می‌کنیم', 'تیم گیلدا عکس‌ها و متن شما را می‌بیند.' ),
							array( 'در گالری منتشر می‌شود', 'با اجازه شما در گالری مشتریان و کانال‌های گیلدا.' ),
							array( 'به بقیه کمک می‌کنید', 'نظرتان به‌عنوان «خریدار» زیر صفحه همین کیف هم دیده می‌شود.' ),
						);
						foreach ( $steps as $i => $st ) :
							?>
							<li class="flex gap-3">
								<span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-primary text-sm font-bold text-white"><?php echo esc_html( gl_sc_fa( $i + 1 ) ); ?></span>
								<span class="min-w-0"><strong class="block text-gray-800"><?php echo esc_html( $st[0] ); ?></strong><?php echo esc_html( $st[1] ); ?></span>
							</li>
						<?php endforeach; ?>
					</ol>
				</aside>
			</div>
		<?php endif; ?>
	</div>
</main>
<?php
get_footer();
