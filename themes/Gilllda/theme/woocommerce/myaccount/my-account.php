<?php
/**
 * My Account page
 *
 * Gilllda: app-like shell — sticky profile/nav card on desktop, scrollable tab chips on mobile.
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/myaccount/my-account.php.
 *
 * HOWEVER, on occasion WooCommerce will need to update template files and you
 * (the theme developer) will need to copy the new files to your theme to
 * maintain compatibility. We try to do this as little as possible, but it does
 * happen. When this occurs the version of the template file will be bumped and
 * the readme will list any important changes.
 *
 * @see     https://woocommerce.com/document/template-structure/
 * @package WooCommerce\Templates
 * @version 3.5.0
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="gl-acc grid min-w-0 items-start gap-4 pt-2 pb-28 lg:pt-0 lg:grid-cols-[17rem_minmax(0,1fr)] lg:gap-6 lg:pb-16 xl:grid-cols-[19rem_minmax(0,1fr)]">
	<?php
	/**
	 * My Account navigation.
	 *
	 * @since 2.6.0
	 */
	do_action( 'woocommerce_account_navigation' );
	?>

	<div class="woocommerce-MyAccount-content gl-acc-content min-w-0">
		<?php
		/**
		 * My Account content.
		 *
		 * @since 2.6.0
		 */
		do_action( 'woocommerce_account_content' );
		?>
	</div>
</div>
