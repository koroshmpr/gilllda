<?php
/**
 * «خبرم کن» request form (Alpine `glRestock`, javascript/restock.js).
 *
 * mode "modal": bottom sheet (mobile) / dialog (desktop) on the product page,
 *   opened by any `$dispatch('gl-restock', { variation })` or the #restock hash.
 * mode "inline": the standalone /make-available/ page.
 *
 * Nothing user-specific is rendered here (full-page cache): the nonce and the
 * logged-in prefill come from ?action=gl_restock_token when the form opens.
 *
 * @var array $args { product: WC_Product, mode?: 'modal'|'inline' }
 */
$product = $args['product'] ?? null;
if ( ! $product || ! function_exists( 'gl_restock_targets' ) ) {
	return;
}
$targets = gl_restock_targets( $product );
if ( ! $targets ) {
	return;
}

$mode        = ( $args['mode'] ?? 'modal' ) === 'inline' ? 'inline' : 'modal';
$is_modal    = 'modal' === $mode;
$pid         = $product->get_id();
$is_variable = $product->is_type( 'variable' );
$fully_out   = ! $product->is_in_stock();
$uid         = 'glr-' . $pid . '-' . $mode;
$thumb       = (string) wp_get_attachment_image_url( $product->get_image_id(), 'woocommerce_thumbnail' );
$price       = gl_restock_last_price( $product );
$waiting     = gl_restock_waiting_count( $pid );

$options = array();
if ( $is_variable ) {
	foreach ( $targets as $t ) {
		$options[] = array(
			'id'    => $t['id'],
			'label' => $t['label'],
			'color' => $t['color'],
			'slug'  => (string) ( $t['attrs']['attribute_pa_color'] ?? '' ),
			'image' => (string) wp_get_attachment_image_url( (int) get_post_thumbnail_id( $t['id'] ), 'woocommerce_thumbnail' ),
		);
	}
}
// More than one choice → ask; a fully sold-out product also gets «هر کدام زودتر».
$need_pick = count( $options ) > 1;
$allow_any = $is_variable && $fully_out && count( $options ) > 1;
$preselect = 1 === count( $options ) ? $options[0]['id'] : 0;

$cfg = array(
	'product'   => $pid,
	'options'   => $options,
	'needPick'  => $need_pick,
	'allowAny'  => $allow_any,
	'variation' => $preselect,
	'modal'     => $is_modal,
	'ajax'      => admin_url( 'admin-ajax.php' ),
);

$channels    = function_exists( 'get_field' ) ? (array) get_field( 'channels', 'option' ) : array();
$channel_url = $channels['shop']['url'] ?? ( $channels['shop']['link'] ?? '' );
?>

<div x-data="glRestock(<?php echo esc_attr( wp_json_encode( $cfg ) ); ?>)"
     <?php if ( $is_modal ) : ?>
	     @gl-restock.window="openWith($event.detail)"
	     @keydown.escape.window="open && close()"
	     x-show="open"
	     x-cloak
	     style="display:none"
	     class="fixed inset-0 z-[110] flex items-end justify-center md:items-center md:p-6"
     <?php else : ?>
	     class="relative"
     <?php endif; ?>
     id="restock"
     data-gl-restock>

	<?php if ( $is_modal ) : ?>
		<div x-show="open" x-transition.opacity.duration.300ms @click="close()"
		     class="absolute inset-0 bg-primary/40 backdrop-blur-[2px]" aria-hidden="true"></div>
	<?php endif; ?>

	<section x-ref="panel"
	         <?php if ( $is_modal ) : ?>
		         x-show="open"
		         x-transition:enter="transition ease-out duration-300 transform"
		         x-transition:enter-start="translate-y-full md:translate-y-4 md:opacity-0"
		         x-transition:enter-end="translate-y-0 md:opacity-100"
		         x-transition:leave="transition ease-in duration-200 transform"
		         x-transition:leave-start="translate-y-0 md:opacity-100"
		         x-transition:leave-end="translate-y-full md:translate-y-4 md:opacity-0"
		         @keydown.tab="trap($event)"
		         role="dialog" aria-modal="true" aria-labelledby="<?php echo esc_attr( $uid ); ?>-title"
		         class="relative max-h-[92dvh] w-full overflow-y-auto overscroll-contain rounded-t-3xl bg-white px-4 pb-[max(1.25rem,env(safe-area-inset-bottom))] pt-2 shadow-2xl md:max-h-[88dvh] md:w-[28rem] md:max-w-[calc(100vw-3rem)] md:rounded-3xl md:p-5"
	         <?php else : ?>
		         class="relative w-full rounded-3xl border border-gray-100 bg-white p-4 shadow-sm lg:p-6"
	         <?php endif; ?>
	         dir="rtl">

		<?php if ( $is_modal ) : ?>
			<div class="flex justify-center pb-2 md:hidden" aria-hidden="true"><span class="h-1.5 w-12 rounded-full bg-gray-300"></span></div>
		<?php endif; ?>

		<!-- Head -->
		<div class="mb-4 flex items-start gap-3">
			<span class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-secondary/10 text-secondary" aria-hidden="true">
				<svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>
			</span>
			<div class="min-w-0 flex-1">
				<p id="<?php echo esc_attr( $uid ); ?>-title" class="text-base font-black text-gray-800">وقتی موجود شد خبرم کن</p>
				<p class="text-xs leading-6 text-gray-500">به محض موجود شدن، اولین نفر باخبر می‌شوید.</p>
			</div>
			<?php if ( $is_modal ) : ?>
				<button type="button" @click="close()" x-ref="close" aria-label="بستن"
				        class="flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-2xl bg-gray-100 text-gray-600 transition hover:bg-gray-200">
					<?php get_template_part( 'template-parts/svg/close', null, array( 'size' => '20', 'class' => '' ) ); ?>
				</button>
			<?php endif; ?>
		</div>

		<!-- Product -->
		<div class="mb-4 flex items-center gap-3 rounded-3xl border border-gray-100 bg-gray-50 p-2.5">
			<?php if ( $thumb ) : ?>
				<img src="<?php echo esc_url( $thumb ); ?>" alt="<?php echo esc_attr( $product->get_name() ); ?>" width="72" height="72" loading="lazy"
				     class="size-16 shrink-0 rounded-2xl border border-gray-100 bg-white object-contain p-1"
				     :src="optionImage || '<?php echo esc_url( $thumb ); ?>'">
			<?php endif; ?>
			<div class="min-w-0 flex-1">
				<p class="line-clamp-1 text-sm font-bold text-gray-800"><?php echo esc_html( $product->get_name() ); ?></p>
				<p class="mt-0.5 text-xs text-gray-500" x-show="chosenLabel" x-text="'رنگ: ' + chosenLabel" style="display:none"></p>
				<?php if ( $price > 0 ) : ?>
					<p class="mt-1 text-xs text-gray-500">
						آخرین قیمت:
						<span class="font-bold text-gray-700" dir="ltr"><?php echo esc_html( number_format( $price ) ); ?></span> تومان
					</p>
				<?php endif; ?>
			</div>
			<span class="shrink-0 self-start rounded-full bg-secondary/10 px-2.5 py-1 text-[11px] font-bold text-secondary">ناموجود</span>
		</div>

		<!-- Done -->
		<div x-show="step === 'done'" style="display:none" class="py-4 text-center" role="status" aria-live="polite">
			<span class="mx-auto mb-3 flex size-16 items-center justify-center rounded-full bg-emerald-50 text-emerald-600">
				<svg class="size-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path class="gl-check-path" stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
			</span>
			<p class="text-lg font-black text-gray-800" x-text="again ? 'درخواستتان به‌روز شد' : 'درخواستتان ثبت شد'"></p>
			<p class="mx-auto mt-1 max-w-[20rem] text-sm leading-7 text-gray-600">
				به محض موجود شدن، به شماره
				<span class="font-bold text-gray-800" dir="ltr" x-text="faNum(doneMobile)"></span>
				خبر می‌دهیم.
			</p>
			<p x-show="others > 0" class="mt-2 text-xs text-gray-500" x-text="faNum(others) + ' نفر دیگر هم منتظر این محصول هستند.'"></p>
			<div class="mt-5 flex flex-col gap-2 sm:flex-row">
				<a href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>"
				   class="flex min-h-11 flex-1 items-center justify-center rounded-full bg-primary px-5 text-sm font-bold text-white transition hover:brightness-125">دیدن کیف‌های موجود</a>
				<?php if ( $channel_url ) : ?>
					<a href="<?php echo esc_url( $channel_url ); ?>" target="_blank" rel="noopener"
					   class="flex min-h-11 flex-1 items-center justify-center rounded-full border border-gray-200 px-5 text-sm font-bold text-primary transition hover:bg-gray-50">کانال تلگرام گیلدا</a>
				<?php elseif ( $is_modal ) : ?>
					<button type="button" @click="close()"
					        class="flex min-h-11 flex-1 cursor-pointer items-center justify-center rounded-full border border-gray-200 px-5 text-sm font-bold text-primary transition hover:bg-gray-50">بستن</button>
				<?php endif; ?>
			</div>
		</div>

		<!-- Form -->
		<form x-show="step === 'form'" @submit.prevent="submit()" novalidate class="flex flex-col gap-3">
			<?php if ( $need_pick || $allow_any ) : ?>
				<fieldset>
					<legend class="mb-2 text-sm font-bold text-gray-700">کدام رنگ را می‌خواهید؟</legend>
					<div class="flex flex-wrap gap-2">
						<?php foreach ( $options as $o ) : ?>
							<label class="flex min-h-11 cursor-pointer items-center gap-2 rounded-2xl border border-gray-200 bg-white py-1.5 pe-3.5 ps-1.5 text-sm text-gray-700 transition-all hover:border-primary/40 has-checked:border-primary has-checked:bg-primary has-checked:text-white has-focus-visible:ring-2 has-focus-visible:ring-primary/40">
								<input type="radio" class="sr-only" name="variation" value="<?php echo esc_attr( $o['id'] ); ?>" x-model.number="variation">
								<?php if ( $o['color'] ) : ?>
									<span class="size-7 rounded-full ring-1 ring-black/10" style="background-color: <?php echo esc_attr( $o['color'] ); ?>;" aria-hidden="true"></span>
								<?php endif; ?>
								<span class="font-medium"><?php echo esc_html( $o['label'] ); ?></span>
							</label>
						<?php endforeach; ?>
						<?php if ( $allow_any ) : ?>
							<label class="flex min-h-11 cursor-pointer items-center rounded-2xl border border-dashed border-gray-300 bg-white px-3.5 text-sm text-gray-600 transition-all hover:border-primary/40 has-checked:border-solid has-checked:border-primary has-checked:bg-primary has-checked:text-white has-focus-visible:ring-2 has-focus-visible:ring-primary/40">
								<input type="radio" class="sr-only" name="variation" value="0" x-model.number="variation">
								هر کدام زودتر موجود شد
							</label>
						<?php endif; ?>
					</div>
					<p x-show="field === 'variation'" x-text="error" class="mt-1.5 text-xs text-secondary" style="display:none"></p>
				</fieldset>
			<?php endif; ?>

			<div class="grid gap-3 <?php echo $is_modal ? '' : 'sm:grid-cols-2'; ?>">
				<div>
					<label for="<?php echo esc_attr( $uid ); ?>-mobile" class="mb-1.5 block text-sm font-bold text-gray-700">شماره موبایل <span class="text-secondary">*</span></label>
					<input id="<?php echo esc_attr( $uid ); ?>-mobile" x-ref="mobile" x-model="mobile" type="tel" inputmode="tel" autocomplete="tel" dir="ltr" required
					       placeholder="09xx xxx xxxx"
					       :aria-invalid="field === 'mobile' ? 'true' : 'false'"
					       :class="field === 'mobile' ? '!border-secondary ring-2 ring-secondary/15' : ''"
					       class="min-h-12 w-full rounded-2xl border border-gray-200 bg-white px-4 text-right text-sm text-gray-800 placeholder:text-gray-400 focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/15">
					<p x-show="field === 'mobile'" x-text="error" class="mt-1.5 text-xs text-secondary" style="display:none"></p>
				</div>
				<div>
					<label for="<?php echo esc_attr( $uid ); ?>-name" class="mb-1.5 block text-sm font-bold text-gray-700">نام</label>
					<input id="<?php echo esc_attr( $uid ); ?>-name" x-model="name" type="text" autocomplete="name" maxlength="80" placeholder="مثلاً سارا"
					       class="min-h-12 w-full rounded-2xl border border-gray-200 bg-white px-4 text-sm text-gray-800 placeholder:text-gray-400 focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/15">
				</div>
			</div>

			<div class="flex items-center justify-between gap-3 rounded-2xl border border-gray-100 bg-gray-50 py-1 pe-1 ps-4">
				<span class="text-sm text-gray-700" id="<?php echo esc_attr( $uid ); ?>-qty">چند عدد لازم دارید؟</span>
				<div class="flex shrink-0 items-center rounded-2xl border border-gray-200 bg-white" role="group" aria-labelledby="<?php echo esc_attr( $uid ); ?>-qty">
					<button type="button" @click="qty = Math.min(20, qty + 1)" aria-label="افزایش تعداد"
					        class="flex size-11 cursor-pointer items-center justify-center rounded-2xl text-primary transition hover:bg-primary/5">
						<?php get_template_part( 'template-parts/svg/plus', null, array( 'size' => '18' ) ); ?>
					</button>
					<span class="w-8 text-center text-sm font-bold text-gray-800" x-text="faNum(qty)" aria-live="polite">۱</span>
					<button type="button" @click="qty = Math.max(1, qty - 1)" aria-label="کاهش تعداد"
					        class="flex size-11 cursor-pointer items-center justify-center rounded-2xl text-primary transition hover:bg-primary/5">
						<?php get_template_part( 'template-parts/svg/dash', null, array( 'size' => '18' ) ); ?>
					</button>
				</div>
			</div>

			<div>
				<button type="button" x-show="!more" @click="more = true; $nextTick(() => $refs.email && $refs.email.focus())"
				        class="flex min-h-11 cursor-pointer items-center gap-1.5 text-sm font-bold text-primary hover:text-secondary">
					<?php get_template_part( 'template-parts/svg/plus', null, array( 'size' => '16' ) ); ?>
					ایمیل یا توضیح اضافه
				</button>
				<div x-show="more" x-transition.opacity.duration.250ms style="display:none" class="flex flex-col gap-3">
					<div>
						<label for="<?php echo esc_attr( $uid ); ?>-email" class="mb-1.5 block text-sm font-bold text-gray-700">ایمیل <span class="font-normal text-gray-400">(اختیاری)</span></label>
						<input id="<?php echo esc_attr( $uid ); ?>-email" x-ref="email" x-model="email" type="email" autocomplete="email" dir="ltr"
						       placeholder="name@example.com"
						       :class="field === 'email' ? '!border-secondary ring-2 ring-secondary/15' : ''"
						       class="min-h-12 w-full rounded-2xl border border-gray-200 bg-white px-4 text-right text-sm text-gray-800 placeholder:text-gray-400 focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/15">
						<p x-show="field === 'email'" x-text="error" class="mt-1.5 text-xs text-secondary" style="display:none"></p>
					</div>
					<div>
						<label for="<?php echo esc_attr( $uid ); ?>-note" class="mb-1.5 block text-sm font-bold text-gray-700">توضیحات <span class="font-normal text-gray-400">(اختیاری)</span></label>
						<textarea id="<?php echo esc_attr( $uid ); ?>-note" x-model="note" rows="3" maxlength="500" placeholder="مثلاً: برای هدیه تا آخر ماه لازم دارم"
						          class="w-full rounded-2xl border border-gray-200 bg-white px-4 py-3 text-sm leading-7 text-gray-800 placeholder:text-gray-400 focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/15"></textarea>
					</div>
				</div>
			</div>

			<!-- honeypot -->
			<div class="absolute -start-[9999px] size-px overflow-hidden" aria-hidden="true">
				<label>وب‌سایت <input type="text" name="website" x-model="website" tabindex="-1" autocomplete="off"></label>
			</div>

			<p x-show="error && !['mobile','email','variation'].includes(field)" x-text="error" role="alert" style="display:none"
			   class="rounded-2xl border border-secondary/20 bg-secondary/5 px-3 py-2.5 text-sm text-secondary"></p>

			<button type="submit" :disabled="loading"
			        class="relative flex min-h-12 w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-secondary px-5 text-sm font-bold text-white shadow-sm shadow-secondary/20 transition-all hover:brightness-110 active:scale-[0.98] disabled:cursor-wait disabled:opacity-70">
				<span x-show="!loading" class="flex items-center gap-2">
					<svg class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>
					ثبت درخواست
				</span>
				<span x-show="loading" style="display:none" class="gl-spinner" aria-hidden="true"></span>
				<span x-show="loading" style="display:none" class="sr-only">در حال ثبت…</span>
			</button>

			<p class="flex items-center justify-center gap-1.5 text-center text-[11px] leading-6 text-gray-500">
				<svg class="size-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
				شماره شما فقط برای خبر دادن موجود شدن همین محصول استفاده می‌شود.
				<?php if ( $waiting > 0 ) : ?>
					<span class="text-gray-400">· <?php echo esc_html( gl_fa_num( $waiting ) ); ?> نفر منتظرند</span>
				<?php endif; ?>
			</p>
		</form>
	</section>
</div>
