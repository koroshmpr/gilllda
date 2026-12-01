<?php
/**
 * Single product buy form.
 *
 * Rendered twice on the product page (desktop sidebar + mobile bottom sheet,
 * switched with CSS), so every id is suffixed with the render context.
 *
 * - With JS: javascript/cart.js intercepts submit ([data-gl-cart-form]) and adds
 *   via ?wc-ajax=gl_add_to_cart without a reload.
 * - Without JS: normal POST to the product page (variation resolved server-side
 *   from the colour radio, see inc/product/ajax-cart.php).
 *
 * @var array $args { context?: string }
 */
global $product;
if ( ! $product ) {
	return;
}

$context = sanitize_key( $args['context'] ?? 'main' );
$uid     = $context . '-' . $product->get_id();

if ( $product->is_in_stock() ) :
	$is_variable = $product->is_type( 'variable' );
	$variations  = $is_variable ? $product->get_available_variations() : array();

	// Which attribute values have at least one purchasable, in-stock variation.
	$value_in_stock = array();
	$any_value      = array();
	foreach ( $variations as $variation ) {
		foreach ( (array) $variation['attributes'] as $attr_key => $attr_value ) {
			if ( '' === $attr_value ) {
				$any_value[ $attr_key ] = ! empty( $any_value[ $attr_key ] ) || ! empty( $variation['is_in_stock'] );
				continue;
			}
			if ( ! empty( $variation['is_in_stock'] ) && ! empty( $variation['is_purchasable'] ) ) {
				$value_in_stock[ $attr_key ][ $attr_value ] = true;
			}
		}
	}

	$attr_labels = array();
	if ( $is_variable ) {
		foreach ( $product->get_attributes() as $attribute ) {
			if ( $attribute->get_variation() && $attribute->is_taxonomy() ) {
				$name                 = 'attribute_' . sanitize_title( $attribute->get_name() );
				$attr_labels[ $name ] = wc_attribute_label( $attribute->get_name(), $product );
			}
		}
	}

	$thumb_url = (string) wp_get_attachment_image_url( $product->get_image_id(), 'woocommerce_thumbnail' );
	$show_qty  = ! $product->is_sold_individually();
	?>

	<form class="<?php echo $is_variable ? 'variations_form ' : ''; ?>cart gl-buyform"
	      action="<?php echo esc_url( $product->get_permalink() ); ?>"
	      method="post"
	      enctype="multipart/form-data"
	      data-gl-cart-form
	      data-product_id="<?php echo absint( $product->get_id() ); ?>"
	      data-variable="<?php echo $is_variable ? '1' : '0'; ?>"
	      data-gl-image="<?php echo esc_url( $thumb_url ); ?>"
	      data-gl-attrs="<?php echo esc_attr( wp_json_encode( $attr_labels ) ); ?>"
	      <?php if ( $is_variable ) : ?>
	      data-product_variations="<?php echo esc_attr( wp_json_encode( $variations ) ); ?>"
	      <?php endif; ?>>

		<input type="hidden" name="add-to-cart" value="<?php echo esc_attr( $product->get_id() ); ?>"/>
		<input type="hidden" name="variation_id" class="variation_id" value="0"/>

		<?php
		if ( $is_variable ) :
			foreach ( $product->get_attributes() as $attribute ) :
				if ( ! $attribute->get_variation() || ! $attribute->is_taxonomy() ) {
					continue;
				}

				$taxonomy  = $attribute->get_name(); // e.g. pa_color.
				$attr_name = 'attribute_' . sanitize_title( $taxonomy );
				$label     = wc_attribute_label( $taxonomy, $product );
				$terms     = wc_get_product_terms( $product->get_id(), $taxonomy, array( 'fields' => 'all' ) );
				$states    = function_exists( 'gl_stock_term_states' ) ? gl_stock_term_states( $product, $taxonomy, $terms ) : array();
				$out_names = array();
				?>
				<input type="hidden" name="<?php echo esc_attr( $attr_name ); ?>" value=""/>

				<fieldset class="gl-attr mb-3" data-gl-attr="<?php echo esc_attr( $attr_name ); ?>">
					<legend class="mb-2 flex w-full items-center justify-between text-sm text-gray-700">
						<span>انتخاب <?php echo esc_html( $label ); ?></span>
						<span class="text-xs font-bold text-primary" data-gl-attr-chosen aria-live="polite"></span>
					</legend>

					<div class="flex flex-wrap gap-2">
						<?php foreach ( $terms as $term ) :
							$input_id  = 'var-' . $taxonomy . '-' . $term->slug . '-' . $context;
							$acf_color = function_exists( 'get_field' ) ? get_field( 'color', $term->taxonomy . '_' . $term->term_id ) : '';
							$in_stock  = ! empty( $value_in_stock[ $attr_name ][ $term->slug ] ) || ! empty( $any_value[ $attr_name ] );
							$st        = $states[ $term->slug ] ?? array( 'state' => $in_stock ? 'in' : 'out', 'qty' => null );
							if ( ! $in_stock ) {
								$st          = array( 'state' => 'out', 'qty' => null );
								$out_names[] = $term->name;
							}
							$st_label  = function_exists( 'gl_stock_label' ) ? gl_stock_label( $st['state'], $st['qty'] ) : array( 'text' => $in_stock ? '' : 'ناموجود', 'tone' => 'red' );
							$tone      = array(
								'green' => 'text-emerald-600',
								'amber' => 'text-amber-600',
								'red'   => 'text-secondary',
								'gray'  => 'text-gray-500',
							)[ $st_label['tone'] ] ?? 'text-gray-500';
							?>
							<label for="<?php echo esc_attr( $input_id ); ?>"
							       class="gl-swatch group relative flex min-h-11 cursor-pointer items-center gap-2 rounded-2xl border border-gray-200 bg-white py-1.5 pe-3.5 ps-1.5 text-sm text-gray-700 transition-all hover:border-primary/40 has-checked:border-primary has-checked:bg-primary has-checked:text-white has-checked:shadow-md has-checked:shadow-primary/20 has-focus-visible:ring-2 has-focus-visible:ring-primary/40 has-disabled:cursor-not-allowed has-disabled:border-dashed has-disabled:bg-gray-50">
								<input class="variation-input sr-only"
								       type="radio"
								       id="<?php echo esc_attr( $input_id ); ?>"
								       name="<?php echo esc_attr( $attr_name ); ?>"
								       value="<?php echo esc_attr( $term->slug ); ?>"
								       data-attribute_name="<?php echo esc_attr( $attr_name ); ?>"
								       data-label="<?php echo esc_attr( $term->name ); ?>"
								       <?php disabled( ! $in_stock ); ?>
								       required/>
								<?php if ( $acf_color ) : ?>
									<span class="relative size-8 shrink-0 overflow-hidden rounded-full ring-1 ring-black/10 group-has-checked:ring-white/60 <?php echo $in_stock ? '' : 'opacity-50'; ?>"
									      style="background-color: <?php echo esc_attr( $acf_color ); ?>;" aria-hidden="true">
										<?php if ( ! $in_stock ) : ?>
											<span class="absolute inset-x-0 top-1/2 h-px -rotate-45 bg-gray-500"></span>
										<?php endif; ?>
									</span>
								<?php endif; ?>
								<span class="flex flex-col leading-tight">
									<span class="font-medium <?php echo $in_stock ? '' : 'text-gray-400 line-through decoration-gray-300'; ?>"><?php echo esc_html( $term->name ); ?></span>
									<?php if ( $st_label['text'] ) : ?>
										<span class="mt-0.5 text-[11px] font-bold <?php echo esc_attr( $tone ); ?> group-has-checked:text-white/80"><?php echo esc_html( $st_label['text'] ); ?></span>
									<?php endif; ?>
								</span>
							</label>
						<?php endforeach; ?>
					</div>
					<?php if ( $out_names ) : ?>
						<button type="button"
						        @click="openForm = false; $dispatch('gl-restock', {})"
						        class="mt-2 flex min-h-11 w-full cursor-pointer items-center justify-between gap-2 rounded-2xl border border-dashed border-secondary/30 bg-secondary/5 px-3 text-start text-xs text-gray-700 transition hover:bg-secondary/10">
							<span class="min-w-0"><?php echo esc_html( implode( '، ', $out_names ) ); ?> تمام شده؛ <strong class="text-secondary">وقتی موجود شد خبرم کن</strong></span>
							<?php get_template_part( 'template-parts/svg/chevron-left', null, array( 'size' => '16', 'class' => 'shrink-0 text-secondary' ) ); ?>
						</button>
					<?php endif; ?>
				</fieldset>
			<?php endforeach; ?>

			<div class="woocommerce-variation-price mb-3 rounded-2xl bg-gray-700 py-3 text-center text-white" style="display:none;">
				<?php echo $product->get_price_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</div>
		<?php endif; ?>

		<p hidden class="gl-form-error mb-3 flex items-center gap-2 rounded-2xl border border-secondary/20 bg-secondary/5 px-3 py-2.5 text-sm text-secondary" data-gl-form-error role="alert"></p>

		<div class="flex flex-col gap-2">
			<?php if ( $show_qty ) :
				$max_qty = $product->get_max_purchase_quantity();
				?>
				<div class="flex items-center justify-between gap-3">
				<span class="text-sm text-gray-700" aria-hidden="true">تعداد</span>
				<div class="flex shrink-0 items-center rounded-2xl border border-gray-200 bg-white" role="group" aria-label="تعداد">
					<button type="button" aria-label="افزایش تعداد" data-gl-step="1"
					        class="flex size-11 cursor-pointer items-center justify-center rounded-2xl text-primary transition hover:bg-primary/5">
						<?php get_template_part( 'template-parts/svg/plus', null, array( 'size' => '18' ) ); ?>
					</button>
					<label for="quantity-<?php echo esc_attr( $uid ); ?>" class="sr-only">تعداد</label>
					<input type="number" name="quantity" value="1" id="quantity-<?php echo esc_attr( $uid ); ?>" min="1" step="1"
					       <?php echo $max_qty > 0 ? 'max="' . esc_attr( $max_qty ) . '"' : ''; ?>
					       inputmode="numeric"
					       class="w-9 border-none bg-transparent p-0 text-center text-sm font-bold focus:ring-0 [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none"/>
					<button type="button" aria-label="کاهش تعداد" data-gl-step="-1"
					        class="flex size-11 cursor-pointer items-center justify-center rounded-2xl text-primary transition hover:bg-primary/5">
						<?php get_template_part( 'template-parts/svg/dash', null, array( 'size' => '18' ) ); ?>
					</button>
				</div>
				</div>
			<?php endif; ?>

			<button type="submit"
			        class="gl-atc relative flex min-h-12 w-full cursor-pointer items-center justify-center overflow-hidden rounded-2xl bg-primary px-4 text-white shadow-sm shadow-primary/20 transition-all duration-300 hover:brightness-110 active:scale-[0.98]">
				<span class="gl-atc-idle flex items-center gap-2 whitespace-nowrap text-sm font-bold">
					<?php get_template_part( 'template-parts/svg/shop', null, array( 'size' => '18', 'class' => 'text-white' ) ); ?>
					<?php echo $product->is_purchasable() ? 'افزودن به سبد خرید' : esc_html( $product->add_to_cart_text() ); ?>
				</span>
				<span class="gl-atc-loading" aria-hidden="true"><span class="gl-spinner"></span></span>
				<span class="gl-atc-done whitespace-nowrap text-sm font-bold" aria-hidden="true">
					<svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path class="gl-check-path" stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
					به سبد اضافه شد
				</span>
			</button>
		</div>
	</form>
<?php else :
	// Sold out: last price (muted, no discount), per-colour status, «خبرم کن».
	$rows    = function_exists( 'gl_stock_rows' ) ? gl_stock_rows( $product ) : array();
	$price   = function_exists( 'gl_restock_last_price' ) ? gl_restock_last_price( $product ) : 0;
	$waiting = function_exists( 'gl_restock_waiting_count' ) ? gl_restock_waiting_count( $product->get_id() ) : 0;
	?>
	<div class="rounded-3xl border border-gray-100 bg-white p-4 shadow-sm">
		<div class="mb-3 flex flex-wrap items-center justify-between gap-2">
			<span class="inline-flex items-center gap-1.5 rounded-full bg-secondary/10 px-3 py-1 text-xs font-bold text-secondary">
				<span class="size-1.5 rounded-full bg-secondary"></span>
				فعلاً تمام شده
			</span>
			<?php if ( $price > 0 ) : ?>
				<span class="text-xs text-gray-400">آخرین قیمت <span class="font-bold text-gray-500" dir="ltr"><?php echo esc_html( number_format( $price ) ); ?></span> تومان</span>
			<?php endif; ?>
		</div>

		<?php if ( $product->is_type( 'variable' ) && $rows ) : ?>
			<ul class="mb-3 flex flex-col divide-y divide-gray-100 rounded-2xl border border-gray-100 bg-gray-50/60 px-3">
				<?php foreach ( $rows as $row ) : ?>
					<li class="flex min-h-11 items-center justify-between gap-2 text-sm">
						<span class="flex min-w-0 items-center gap-2 text-gray-700">
							<?php if ( $row['color'] ) : ?>
								<span class="size-5 shrink-0 rounded-full ring-1 ring-black/10" style="background-color: <?php echo esc_attr( $row['color'] ); ?>;" aria-hidden="true"></span>
							<?php endif; ?>
							<span class="min-w-0 truncate"><?php echo esc_html( $row['label'] ); ?></span>
						</span>
						<button type="button" @click="openForm = false; $dispatch('gl-restock', { variation: <?php echo (int) $row['id']; ?> })"
						        class="flex min-h-11 shrink-0 cursor-pointer items-center text-xs font-bold text-secondary hover:underline">ناموجود · خبرم کن</button>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>

		<a href="<?php echo esc_url( function_exists( 'gl_restock_page_url' ) ? gl_restock_page_url( $product->get_id() ) : home_url( '/make-available/' ) ); ?>"
		   @click.prevent="openForm = false; $dispatch('gl-restock', {})"
		   class="flex min-h-12 w-full items-center justify-center gap-2 rounded-full bg-secondary px-4 text-sm font-bold text-white shadow-sm shadow-secondary/20 transition hover:brightness-110 active:scale-[0.98]">
			<svg class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>
			وقتی موجود شد خبرم کن
		</a>
		<p class="mt-2 text-center text-[11px] leading-6 text-gray-500">
			<?php echo $waiting > 0 ? esc_html( gl_fa_num( $waiting ) . ' نفر منتظر موجود شدن این محصول هستند.' ) : 'اولین نفری باشید که باخبر می‌شود.'; ?>
		</p>
	</div>
<?php endif; ?>
