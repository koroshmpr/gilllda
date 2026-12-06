<?php
add_action( 'wp_enqueue_scripts', function() {
    if ( is_product() ) {
        wp_enqueue_script( 'wc-add-to-cart-variation' );
    }
});
add_filter( 'woocommerce_localisation_address_formats', 'wc_single_line_address_format', 20 );

function wc_single_line_address_format( $formats ) {
    // تغییر فرمت برای کشور ایران (IR)
    $formats['IR'] = "{name} {country} {city} ,{address_1}, {address_2}, {postcode}";
    return $formats;
}
//{company}<br>
/**
 * Free shipping from a coupon (e.g. «no-transportation» for buyers the owner delivers to himself): when the
 * coupon-only free-shipping method is available, hide the paid rates so the customer cannot pick them by mistake.
 * Needs a «حمل و نقل رایگان» method with «نیازمند: کد تخفیف معتبر» in each shipping zone.
 */
add_filter(
	'woocommerce_package_rates',
	static function ( $rates ) {
		$free = array();
		foreach ( $rates as $id => $rate ) {
			if ( 'free_shipping' === $rate->get_method_id() ) {
				$free[ $id ] = $rate;
			}
		}
		return $free ? $free : $rates;
	},
	100
);
