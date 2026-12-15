<?php
/**
 * Core Functions
 *
 * WC_GZD core functions.
 *
 * @author        Vendidero
 * @version     1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
} // Exit if accessed directly

use Vendidero\Germanized\Shopmark;
use Vendidero\Germanized\Shopmarks;

require WC_GERMANIZED_ABSPATH . 'includes/wc-gzd-product-functions.php';

/**
 * Defect Description.
 */
if ( function_exists( 'do_blocks' ) ) {
	add_filter( 'woocommerce_gzd_defect_description', 'do_blocks', 9 );
}
add_filter( 'woocommerce_gzd_defect_description', 'wptexturize' );
add_filter( 'woocommerce_gzd_defect_description', 'convert_smilies' );
add_filter( 'woocommerce_gzd_defect_description', 'convert_chars' );
add_filter( 'woocommerce_gzd_defect_description', 'wpautop' );
add_filter( 'woocommerce_gzd_defect_description', 'shortcode_unautop' );
add_filter( 'woocommerce_gzd_defect_description', 'prepend_attachment' );
add_filter( 'woocommerce_gzd_defect_description', 'do_shortcode', 11 ); // After wpautop().
add_filter( 'woocommerce_gzd_defect_description', 'wc_format_product_short_description', 9999999 );
add_filter( 'woocommerce_gzd_defect_description', 'wc_do_oembeds' );
add_filter( 'woocommerce_gzd_defect_description', array( $GLOBALS['wp_embed'], 'run_shortcode' ), 8 ); // Before wpautop().

/**
 * @param null $instance
 *
 * @return WC_GZD_Dependencies
 */
function wc_gzd_get_dependencies( $instance = null ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
	wc_deprecated_function( 'WC_GZD_Dependencies', '4.0.0' );

	/** This filter is documented in woocommerce-germanized.php */
	return apply_filters( 'woocommerce_gzd_dependencies_instance', WC_GZD_Dependencies::class );
}

/**
 * Whether WooCommerce core ships its own MPN (manufacturer part number) product field (WC 11.4+).
 *
 * @return bool
 */
function wc_gzd_woocommerce_supports_mpn() {
	return method_exists( 'WC_Product', 'get_mpn' );
}

function wc_gzd_post_has_woocommerce_block( $post_content ) {
	if ( ! function_exists( 'has_blocks' ) ) {
		return false;
	}

	if ( false === has_blocks( $post_content ) ) {
		return false;
	}

	return false !== strpos( $post_content, '<!-- wp:woocommerce/' );
}

/**
 * @return Vendidero\Germanized\Shopmark[]
 */
function wc_gzd_get_single_product_shopmarks() {
	return Shopmarks::get( 'single_product' );
}

/**
 * @return Vendidero\Germanized\Shopmark[]
 */
function wc_gzd_get_single_product_grouped_shopmarks() {
	return Shopmarks::get( 'single_product_grouped' );
}

/**
 * @return Vendidero\Germanized\Shopmark[]
 */
function wc_gzd_get_product_loop_shopmarks() {
	return Shopmarks::get( 'product_loop' );
}

/**
 * @return Vendidero\Germanized\Shopmark[]
 */
function wc_gzd_get_product_block_shopmarks() {
	return Shopmarks::get( 'product_block' );
}

/**
 * @return Vendidero\Germanized\Shopmark[]
 */
function wc_gzd_get_cart_shopmarks() {

	$cart = Shopmarks::get( 'cart' );

	if ( 'yes' === get_option( 'woocommerce_gzd_differential_taxation_checkout_notices' ) ) {
		if ( wc_gzd_cart_contains_differential_taxed_product() ) {
			$shopmark = _wc_gzd_get_differential_taxation_shopmark( 'cart' );
			$cart[]   = $shopmark;
		}
	}

	return $cart;
}

/**
 * @return Vendidero\Germanized\Shopmark[]
 */
function wc_gzd_get_mini_cart_shopmarks() {
	$mini_cart = Shopmarks::get( 'mini_cart' );

	if ( 'yes' === get_option( 'woocommerce_gzd_differential_taxation_checkout_notices' ) ) {
		if ( wc_gzd_cart_contains_differential_taxed_product() ) {
			$shopmark    = _wc_gzd_get_differential_taxation_shopmark( 'mini_cart' );
			$mini_cart[] = $shopmark;
		}
	}

	return $mini_cart;
}

function _wc_gzd_get_differential_taxation_shopmark( $location ) {
	$default_filter = 'order' === $location ? 'woocommerce_order_item_name' : 'woocommerce_cart_item_name';

	$shopmark = new Shopmark(
		array(
			'default_priority' => wc_gzd_get_hook_priority( 'cart_product_differential_taxation' ),
			'callback'         => 'wc_gzd_cart_product_differential_taxation_mark',
			'default_filter'   => $default_filter,
			'location'         => $location,
			'type'             => 'differential_taxation',
			'default_enabled'  => true,
		)
	);

	return $shopmark;
}

/**
 * @return Vendidero\Germanized\Shopmark[]
 */
function wc_gzd_get_checkout_shopmarks() {
	$checkout = Shopmarks::get( 'checkout' );

	if ( 'yes' === get_option( 'woocommerce_gzd_differential_taxation_checkout_notices' ) ) {
		if ( wc_gzd_cart_contains_differential_taxed_product() ) {
			$shopmark   = _wc_gzd_get_differential_taxation_shopmark( 'checkout' );
			$checkout[] = $shopmark;
		}
	}

	return $checkout;
}

/**
 * @return Vendidero\Germanized\Shopmark[]
 */
function wc_gzd_get_order_shopmarks() {
	$order_shopmarks = Shopmarks::get( 'order' );

	if ( 'yes' === get_option( 'woocommerce_gzd_differential_taxation_checkout_notices' ) ) {
		global $wp;
		$order_id = false;

		if ( is_wc_endpoint_url( 'order-received' ) ) {
			$order_id = $wp->query_vars['order-received'];
		} elseif ( is_wc_endpoint_url( 'order-pay' ) ) {
			$order_id = $wp->query_vars['order-pay'];
		}

		if ( $order_id && ( $order = wc_get_order( $order_id ) ) ) {
			if ( wc_gzd_cart_contains_differential_taxed_product( $order->get_items() ) ) {
				$shopmark          = _wc_gzd_get_differential_taxation_shopmark( 'order' );
				$order_shopmarks[] = $shopmark;
			}
		}
	}

	return $order_shopmarks;
}

/**
 * @param $location
 * @param $type
 *
 * @return bool|Vendidero\Germanized\Shopmark $shopmark
 */
function wc_gzd_get_shopmark( $location, $type ) {
	$shopmarks = Shopmarks::get( $location );

	foreach ( $shopmarks as $shopmark ) {
		if ( $type === $shopmark->get_type() ) {
			return $shopmark;
		}
	}

	return false;
}

function wc_gzd_shopmark_is_enabled( $location, $type ) {
	if ( $shopmark = wc_gzd_get_shopmark( $location, $type ) ) {
		return $shopmark->is_enabled();
	}

	return false;
}

/**
 * @param WC_Order|integer|null $order
 *
 * @return bool
 */
function wc_gzd_send_instant_order_confirmation( $order = null ) {
	if ( is_numeric( $order ) ) {
		$order = wc_get_order( $order );
	}

	/**
	 * Filter to enable/disable instant order confirmation.
	 * This filter may be used to disable the instant order confirmation sent by Germanized
	 * to the customer right after submitting the order. Warning: You should check with your lawyer
	 * before disabling this option.
	 *
	 * ```php
	 * function ex_disable_instant_order_confirmation() {
	 *      return false;
	 * }
	 * add_filter( 'woocommerce_gzd_instant_order_confirmation', 'ex_disable_instant_order_confirmation', 10 );
	 * ```
	 *
	 * @param bool $enable Set to `false` to disable instant order confirmation.
	 * @param WC_Order|null $order The order, if available.
	 *
	 * @since 1.0.0
	 */
	return ( apply_filters( 'woocommerce_gzd_instant_order_confirmation', true, $order ) && ( 'yes' !== get_option( 'woocommerce_gzd_disable_instant_order_confirmation' ) ) );
}

function wc_gzd_get_legal_product_notice_types() {
	wc_deprecated_function( __FUNCTION__, '3.0' );
}

function wc_gzd_get_age_verification_min_ages() {
	/**
	 * Returns minimum age options.
	 *
	 * This filter might be used to adjust the minimum age options available to choose from
	 * e.g. on product level.
	 *
	 * ```php
	 * function ex_filter_add_min_ages( $ages ) {
	 *      $ages[14] = '>= 14 years';
	 *      return $ages;
	 * }
	 * add_filter( 'woocommerce_gzd_age_verification_min_ages', 'ex_filter_add_min_ages', 10, 1 );
	 * ```
	 *
	 * @param array $ages Array containing age => value elements.
	 *
	 * @since 2.3.5
	 *
	 */
	return apply_filters(
		'woocommerce_gzd_age_verification_min_ages',
		array(
			12 => __( '>= 12 years', 'woocommerce-germanized' ),
			16 => __( '>= 16 years', 'woocommerce-germanized' ),
			18 => __( '>= 18 years', 'woocommerce-germanized' ),
			21 => __( '>= 21 years', 'woocommerce-germanized' ),
			25 => __( '>= 25 years', 'woocommerce-germanized' ),
		)
	);
}

function wc_gzd_get_age_verification_min_ages_select() {
	$age_select = array( '-1' => _x( 'None', 'age', 'woocommerce-germanized' ) ) + wc_gzd_get_age_verification_min_ages();

	return $age_select;
}

/**
 * Format tax rate percentage for output in frontend
 *
 * @param float $rate
 * @param boolean $percent show percentage after number
 *
 * @return string
 */
function wc_gzd_format_tax_rate_percentage( $rate, $percent = false ) {
	$decimal_separator = wc_get_price_decimal_separator();
	$formatted_number  = wc_format_decimal( str_replace( '%', '', $rate ), true, true );

	if ( '.' !== $decimal_separator ) {
		$formatted_number = str_replace( '.', $decimal_separator, $formatted_number );
	}

	return apply_filters( 'woocommerce_gzd_formatted_tax_rate_percentage', $formatted_number . ( $percent ? ' %' : '' ), $rate, $percent );
}

function wc_gzd_format_alcohol_content( $alcohol_content, $is_non_alcoholic = false ) {
	if ( $is_non_alcoholic && $alcohol_content > 0 ) {
		$formatted_content = sprintf( '< %1$s %% vol', wc_gzd_format_food_attribute_value( $alcohol_content, array( 'attribute_type' => 'alcohol_content' ) ) );
	} else {
		$formatted_content = sprintf( '%1$s %% vol', wc_gzd_format_food_attribute_value( $alcohol_content, array( 'attribute_type' => 'alcohol_content' ) ) );
	}

	return apply_filters( 'woocommerce_gzd_formatted_alcohol_content', $formatted_content, $is_non_alcoholic );
}

/**
 * @param WP_Term|integer|string $term
 *
 * @return WC_GZD_Manufacturer|null
 */
function wc_gzd_get_manufacturer( $term ) {
	if ( is_numeric( $term ) ) {
		$term = WC_germanized()->manufacturers->get_manufacturer_term( $term, 'id' );
	} elseif ( is_string( $term ) ) {
		$term = WC_germanized()->manufacturers->get_manufacturer_term( $term );
	}

	if ( ! is_a( $term, 'WP_Term' ) || 'product_manufacturer' !== $term->taxonomy ) {
		return null;
	}

	return new WC_GZD_Manufacturer( $term );
}

function wc_gzd_format_food_attribute_value( $decimal, $args = array() ) {
	/**
	 * Some strings might not be numeric, e.g. < 0,5 g - do not format them again.
	 */
	if ( ! is_numeric( $decimal ) ) {
		return $decimal;
	}

	$args = apply_filters(
		'wc_gzdp_food_attribute_args',
		wp_parse_args(
			$args,
			array(
				'decimal_separator'  => wc_get_price_decimal_separator(),
				'thousand_separator' => '',
				'decimals'           => 3,
				'attribute_type'     => 'nutrient',
			)
		)
	);

	$original_decimal = $decimal;

	// Convert to float to avoid issues on PHP 8.
	$decimal = (float) $decimal;
	$decimal = apply_filters( 'woocommerce_gzd_formatted_food_attribute_value', number_format( $decimal, $args['decimals'], $args['decimal_separator'], $args['thousand_separator'] ), $decimal, $args, $original_decimal );

	if ( apply_filters( 'woocommerce_gzd_food_attribute_trim_zeros', true, $args ) && $args['decimals'] > 0 ) {
		$decimal = preg_replace( '/' . preg_quote( $args['decimal_separator'], '/' ) . '*(0+)$/', '', $decimal );
	}

	return $decimal;
}

function wc_gzd_maybe_mask_ip_address( $ip ) {
	return current_user_can( 'manage_options' ) ? $ip : preg_replace( '/(?!\d{1,3}\.\d{1,3}\.)\d/', '*', $ip );
}

/**
 * Returns the user meta key used to store the (pending) DOI activation code.
 * Within a multisite the activation code is stored per site (similar to Woo's site user meta)
 * to prevent an activation pending on one site from affecting other sites of the network.
 * Single sites keep using the (legacy) global meta key.
 *
 * @param int|null $blog_id The blog id, defaults to the current blog.
 *
 * @return string
 */
function wc_gzd_get_customer_activation_meta_key( $blog_id = null ) {
	global $wpdb;

	$meta_key = '_woocommerce_activation';

	if ( is_multisite() ) {
		$blog_id  = is_null( $blog_id ) ? get_current_blog_id() : absint( $blog_id );
		$meta_key = $meta_key . '_' . rtrim( $wpdb->get_blog_prefix( $blog_id ), '_' );
	}

	return $meta_key;
}

/**
 * Returns the legacy (network-wide) activation meta key.
 *
 * @return string
 */
function wc_gzd_get_customer_legacy_activation_meta_key() {
	return '_woocommerce_activation';
}

/**
 * Returns the meta keys which may contain a (pending) activation code for the current site,
 * e.g. the site-specific key and the legacy, global key within a multisite.
 *
 * @return string[]
 */
function wc_gzd_get_customer_activation_meta_keys() {
	return array_values( array_unique( array( wc_gzd_get_customer_activation_meta_key(), wc_gzd_get_customer_legacy_activation_meta_key() ) ) );
}

/**
 * Returns the (pending) activation code of a customer for the current site.
 * Falls back to the legacy, global activation code within a multisite.
 *
 * @param int $user_id
 *
 * @return string
 */
function wc_gzd_get_customer_activation_code( $user_id ) {
	$activation_code = '';

	foreach ( wc_gzd_get_customer_activation_meta_keys() as $meta_key ) {
		$activation_code = (string) get_user_meta( $user_id, $meta_key, true );

		if ( ! empty( $activation_code ) ) {
			break;
		}
	}

	return $activation_code;
}

/**
 * Stores a (pending) activation code for the current site.
 *
 * @param int $user_id
 * @param string $activation_code
 *
 * @return void
 */
function wc_gzd_update_customer_activation_code( $user_id, $activation_code ) {
	$meta_key = wc_gzd_get_customer_activation_meta_key();

	update_user_meta( $user_id, $meta_key, $activation_code );

	/**
	 * Remove the legacy, global code in favor of the site-specific one.
	 */
	if ( wc_gzd_get_customer_legacy_activation_meta_key() !== $meta_key ) {
		delete_user_meta( $user_id, wc_gzd_get_customer_legacy_activation_meta_key() );
	}
}

/**
 * Deletes the (pending) activation code(s) for the current site, e.g. after the customer has been activated.
 *
 * @param int $user_id
 *
 * @return void
 */
function wc_gzd_delete_customer_activation_code( $user_id ) {
	foreach ( wc_gzd_get_customer_activation_meta_keys() as $meta_key ) {
		delete_user_meta( $user_id, $meta_key );
	}
}

function wc_gzd_is_customer_activated( $user_id = '' ) {
	if ( is_a( $user_id, 'WP_User' ) ) {
		$user_id = $user_id->ID;
	}

	if ( is_user_logged_in() && empty( $user_id ) ) {
		$user_id = get_current_user_id();
	}

	if ( empty( $user_id ) || ! $user_id ) {
		return false;
	}

	return ( wc_gzd_get_customer_activation_code( $user_id ) ? false : true );
}

function wc_gzd_customer_has_pending_email_change( $user_id = '' ) {
	if ( is_a( $user_id, 'WP_User' ) ) {
		$user_id = $user_id->ID;
	}

	if ( is_user_logged_in() && empty( $user_id ) ) {
		$user_id = get_current_user_id();
	}

	if ( empty( $user_id ) || ! $user_id ) {
		return false;
	}

	if ( wc_gzd_is_customer_activated( $user_id ) ) {
		return false;
	}

	$new_email = get_user_meta( $user_id, '_woocommerce_gzd_pending_email_change', true );

	return ( ! empty( $new_email ) ? true : false );
}

function wc_gzd_get_hook_priority( $hook ) {
	return WC_GZD_Hook_Priorities::instance()->get_hook_priority( $hook );
}

function wc_gzd_get_legal_pages( $email_attachable_only = false ) {
	$legal_pages = array(
		'terms'         => __( 'Terms & Conditions', 'woocommerce-germanized' ),
		'revocation'    => __( 'Cancellation Policy', 'woocommerce-germanized' ),
		'imprint'       => __( 'Imprint', 'woocommerce-germanized' ),
		'data_security' => __( 'Privacy Policy', 'woocommerce-germanized' ),
	);

	$secondary_pages = array(
		'payment_methods'     => __( 'Payment Methods', 'woocommerce-germanized' ),
		'shipping_costs'      => __( 'Shipping Costs', 'woocommerce-germanized' ),
		'review_authenticity' => __( 'Review Authenticity', 'woocommerce-germanized' ),
	);

	if ( ! $email_attachable_only ) {
		$legal_pages = $legal_pages + $secondary_pages;
	}

	/**
	 * Filters pages considered as legal pages.
	 *
	 * @param array $legal_pages Array containing key and title of legal pages.
	 * @param bool $email_attachable_only Whether to include those attachable to emails only or not.
	 *
	 * @since 1.0.0
	 *
	 */
	return apply_filters( 'woocommerce_gzd_legal_pages', $legal_pages, $email_attachable_only );
}

function wc_gzd_get_default_email_attachment_order() {
	return 'terms,revocation,data_security,imprint,warranties,eu_guarantees,review_authenticity';
}

function wc_gzd_get_email_attachment_order( $legal_pages_only = false ) {
	$available = wc_gzd_get_legal_pages( true );

	if ( ! $legal_pages_only ) {
		$available['warranties'] = __( 'Product Warranties', 'woocommerce-germanized' );

		if ( wc_gzd_is_legal_guarantee_enabled() || wc_gzd_is_garan_label_enabled() ) {
			$available['eu_guarantees'] = __( 'EU Guarantee Labels', 'woocommerce-germanized' );
		}
	}

	$current_order = explode( ',', get_option( 'woocommerce_gzd_mail_attach_order', wc_gzd_get_default_email_attachment_order() ) );

	// Make sure that only available items exist in current order
	$current_order = array_values( array_intersect( $current_order, array_keys( $available ) ) );
	// Mare sure all default items exist within option order array
	$current_order = array_unique( array_merge( $current_order, array_diff( array_keys( $available ), $current_order ) ) );
	$items         = array();

	foreach ( $current_order as $key => $item ) {
		$items[ $item ] = ( isset( $available[ $item ] ) ? $available[ $item ] : '' );
	}

	return $items;
}

function wc_gzd_get_page_permalink( $type ) {
	$page_id = wc_get_page_id( $type );

	if ( 'data_security' === $type ) {
		$page_id = wc_gzd_get_privacy_policy_page_id();
	}

	$link = ( $page_id > 0 ) ? get_permalink( $page_id ) : '';

	/**
	 * Filters the page permalink for a certain legal page.
	 *
	 * @param string $type Legal page identifier e.g. terms.
	 *
	 * @see wc_gzd_get_legal_pages
	 *
	 * @since 1.0.0
	 */
	return apply_filters( 'woocommerce_gzd_legal_page_permalink', $link, $type );
}

/**
 * @return bool
 *
 * @since 3.1.9
 */
function wc_gzd_is_small_business() {
	return 'yes' === get_option( 'woocommerce_gzd_small_enterprise' );
}

/**
 * Default small business notices by country. Countries without
 * a specific notice fall back to the German notice.
 *
 * @param bool $translate Whether to return translated notices or the original strings.
 *
 * @return string[]
 */
function wc_gzd_get_small_business_default_notices( $translate = true ) {
	$swiss_notice = $translate ? __( 'We are not registered for VAT, therefore no VAT is charged.', 'woocommerce-germanized' ) : 'We are not registered for VAT, therefore no VAT is charged.';

	return array(
		'DE' => $translate ? __( 'Value added tax is not collected, as small businesses according to §19 (1) UStG.', 'woocommerce-germanized' ) : 'Value added tax is not collected, as small businesses according to §19 (1) UStG.',
		'AT' => $translate ? __( 'VAT exempt due to the small business regulation according to § 6 (1) no. 27 UStG.', 'woocommerce-germanized' ) : 'VAT exempt due to the small business regulation according to § 6 (1) no. 27 UStG.',
		'CH' => $swiss_notice,
		'LI' => $swiss_notice,
	);
}

/**
 * @param string $country The country, defaults to the base country.
 *
 * @return string
 */
function wc_gzd_get_small_business_default_notice( $country = '' ) {
	$country = empty( $country ) ? wc_gzd_get_base_country() : $country;
	$notices = wc_gzd_get_small_business_default_notices();
	$notice  = array_key_exists( $country, $notices ) ? $notices[ $country ] : $notices['DE'];

	/**
	 * Filter the default small business notice for a certain country.
	 *
	 * @param string $notice The default notice.
	 * @param string $country The country.
	 *
	 * @since 4.2.2
	 */
	return apply_filters( 'woocommerce_gzd_small_business_default_notice', $notice, $country );
}

/**
 * Returns the legal reference of the small business regulation for a certain country.
 *
 * @param string $country The country, defaults to the base country.
 *
 * @return array
 */
function wc_gzd_get_small_business_legal_reference( $country = '' ) {
	$country    = empty( $country ) ? wc_gzd_get_base_country() : $country;
	$references = array(
		'DE' => array(
			'title' => __( '§19 UStG', 'woocommerce-germanized' ),
			'url'   => 'https://www.gesetze-im-internet.de/ustg_1980/__19.html',
		),
		'AT' => array(
			'title' => __( '§ 6 (1) no. 27 UStG', 'woocommerce-germanized' ),
			'url'   => 'https://www.ris.bka.gv.at/NormDokument.wxe?Abfrage=Bundesnormen&Gesetzesnummer=10004873&Paragraf=6',
		),
		'CH' => array(
			'title' => __( 'Art. 10 MWSTG', 'woocommerce-germanized' ),
			'url'   => 'https://www.fedlex.admin.ch/eli/cc/2009/615/de#art_10',
		),
	);

	$references['LI'] = $references['CH'];
	$reference        = array_key_exists( $country, $references ) ? $references[ $country ] : $references['DE'];

	/**
	 * Filter the legal reference (title, url) of the small business regulation for a certain country.
	 *
	 * @param array $reference The reference containing title and url.
	 * @param string $country The country.
	 *
	 * @since 4.2.2
	 */
	return apply_filters( 'woocommerce_gzd_small_business_legal_reference', $reference, $country );
}

/**
 * Returns the (unfiltered) small business notice option value. In case the stored notice
 * equals the untouched default of another country (e.g. the German default stored on install
 * before the shop's base country was set) the default notice of the current base country is used instead.
 *
 * @return string
 */
function wc_gzd_get_small_business_notice_option_value() {
	$default_notice = wc_gzd_get_small_business_default_notice();
	$notice         = get_option( 'woocommerce_gzd_small_enterprise_text', false );

	if ( false === $notice ) {
		return $default_notice;
	}

	$notice = trim( $notice );

	if ( ! empty( $notice ) && $notice !== $default_notice ) {
		$defaults = array_merge( array_values( wc_gzd_get_small_business_default_notices() ), array_values( wc_gzd_get_small_business_default_notices( false ) ) );

		if ( in_array( $notice, $defaults, true ) ) {
			$notice = $default_notice;
		}
	}

	return $notice;
}

function wc_gzd_get_small_business_notice() {
	/**
	 * Filter the (global) small business notice.
	 *
	 * @param string $html The notice HTML.
	 *
	 * @since 1.0.0
	 */
	return apply_filters( 'woocommerce_gzd_small_business_notice', wc_gzd_get_small_business_notice_option_value() );
}

/**
 * Whether the base country belongs to the Swiss VAT area (Switzerland and Liechtenstein).
 *
 * @return bool
 */
function wc_gzd_base_country_is_swiss_vat_area() {
	return in_array( wc_gzd_get_base_country(), array( 'CH', 'LI' ), true );
}

function wc_gzd_get_differential_taxation_mark() {
	/**
	 * Filters the general differential taxation notice mark.
	 *
	 * @param string $notice The notice mark, e.g. `*`.
	 *
	 * @since 1.5.0
	 */
	return apply_filters( 'woocommerce_gzd_differential_taxation_notice_text_mark', '** ' );
}

function wc_gzd_get_differential_taxation_checkout_notice() {
	$mark = wc_gzd_get_differential_taxation_mark();

	/**
	 * Filter to adjust the differential taxation notice text during checkout.
	 *
	 * @param string $html The notice.
	 *
	 * @since 1.9.3
	 */
	$notice = apply_filters( 'woocommerce_gzd_differential_taxation_notice_text_checkout', $mark . wc_gzd_get_differential_taxation_notice_text() );

	return $notice;
}

function wc_gzd_shipping_method_id_matches_supported( $method_id, $supported = array() ) {
	if ( ! is_array( $supported ) ) {
		$supported = array( $supported );
	}

	$new_supported = $supported;
	$new_method_id = $method_id;

	/**
	 * E.g. Flexible shipping uses underscores. Add them to the search array.
	 */
	foreach ( $supported as $supported_method ) {
		$supported_method = str_replace( ':', '_', $supported_method );
		$new_supported[]  = $supported_method;
	}

	/**
	 * Remove the last part of a compatible shipping method id. E.g.:
	 * flexible_shipping_4_1 - remove _1 from the string to compare it to our search array.
	 */
	$method_parts = explode( '_', $new_method_id );

	if ( ! empty( $method_parts ) ) {
		$last_part = $method_parts[ count( $method_parts ) - 1 ];

		if ( is_numeric( $last_part ) ) {
			$method_parts = array_slice( $method_parts, 0, ( count( $method_parts ) - 1 ) );

			if ( ! empty( $method_parts ) ) {
				$new_method_id = implode( '_', $method_parts );
			}
		}
	}

	$is_supported = in_array( $new_method_id, $new_supported ) ? true : false; // phpcs:ignore WordPress.PHP.StrictInArray.MissingTrueStrict

	/**
	 * Filter to check whether a certain shipping method id matches one of the
	 * shipping method expected (e.g. from the settings).
	 *
	 * @param bool   $return Whether the method id matches one of the expected methods or not.
	 * @param string $method_id The shipping method id.
	 * @param array  $supported The shipping method ids to search for.
	 *
	 * @since 3.2.2
	 */
	return apply_filters( 'woocommerce_gzd_shipping_method_id_matches_supported', $is_supported, $method_id, $supported );
}

function wc_gzd_is_parcel_delivery_data_transfer_checkbox_enabled( $rate_ids = array() ) {
	$return = false;

	if ( $checkbox = wc_gzd_get_legal_checkbox( 'parcel_delivery' ) ) {
		if ( $checkbox->is_enabled() ) {
			$show = $checkbox->show_special;

			if ( 'always' === $show ) {
				$return = true;
			} else {
				$supported = $checkbox->show_shipping_methods ? $checkbox->show_shipping_methods : array();

				if ( ! is_array( $supported ) ) {
					$supported = array();
				}

				$return = false;

				if ( ! empty( $rate_ids ) ) {
					foreach ( $rate_ids as $rate_id ) {
						if ( wc_gzd_shipping_method_id_matches_supported( $rate_id, $supported ) ) {
							$return = true;
							break;
						}
					}
				}
			}
		}
	}

	/**
	 * Filter that allows adjusting whether to show the parcel delivery data transfer
	 * checkbox or not for rate ids.
	 *
	 * @param bool $return Whether to display the checkbox or not.
	 * @param array $rate_ids Shipping rate ids to check against.
	 *
	 * @since 1.9.7
	 *
	 */
	return apply_filters( 'woocommerce_gzd_enable_parcel_delivery_data_transfer_checkbox', $return, $rate_ids );
}

function wc_gzd_get_dispute_resolution_text() {
	$type = get_option( 'woocommerce_gzd_dispute_resolution_type', 'none' );

	return get_option( 'woocommerce_gzd_alternative_complaints_text_' . $type );
}

function wc_gzd_show_taxes_before_total( $location = 'checkout' ) {
	return apply_filters( 'woocommerce_gzd_show_taxes_before_total', 'before' === get_option( 'woocommerce_gzd_tax_totals_display' ), $location );
}

function wc_gzd_get_tax_rate_label( $rate_percentage, $type = 'incl' ) {
	if ( 'incl' === $type ) {
		$label = ( 'itemized' === get_option( 'woocommerce_tax_total_display' ) ? sprintf( __( 'incl. %s%% VAT', 'woocommerce-germanized' ), wc_gzd_format_tax_rate_percentage( $rate_percentage ) ) : __( 'incl. VAT', 'woocommerce-germanized' ) );
	} else {
		$label = ( 'itemized' === get_option( 'woocommerce_tax_total_display' ) ? sprintf( __( '%s%% VAT', 'woocommerce-germanized' ), wc_gzd_format_tax_rate_percentage( $rate_percentage ) ) : __( 'VAT', 'woocommerce-germanized' ) );
	}

	/**
	 * Allow adjusting the tax rate label e.g. "incl. 19% tax".
	 *
	 * @param string $label The label.
	 * @param int $rate_percentage The percentage e.g. 19.
	 *
	 * @since 2.3.3
	 *
	 */
	return apply_filters( 'woocommerce_gzd_tax_rate_label', $label, $rate_percentage, $type );
}

/**
 * @param $tax_rate_id
 * @param WC_Order $order
 *
 * @return mixed|void
 */
function wc_gzd_get_order_tax_rate_percentage( $tax_rate_id, $order ) {
	$taxes      = $order->get_taxes();
	$percentage = null;

	foreach ( $taxes as $tax ) {
		if ( (int) $tax->get_rate_id() === (int) $tax_rate_id ) {
			if ( is_callable( array( $tax, 'get_rate_percent' ) ) ) {
				$percentage = $tax->get_rate_percent();
				break;
			}
		}
	}

	/**
	 * In case order does not contain tax rate percentage. Look for the global percentage instead.
	 */
	if ( is_null( $percentage ) || '' === $percentage ) {
		if ( is_callable( array( 'WC_Tax', 'get_rate_percent_value' ) ) ) {
			$percentage = WC_Tax::get_rate_percent_value( $tax_rate_id );
		} elseif ( is_callable( array( 'WC_Tax', 'get_rate_percent' ) ) ) {
			$percentage = filter_var( WC_Tax::get_rate_percent( $tax_rate_id ), FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION );
		}
	}

	if ( ! is_numeric( $percentage ) ) {
		$percentage = 0;
	}

	/**
	 * Allow adjusting the order tax rate percentage for a certain tax rate id.
	 *
	 * @param int $percentage The percentage e.g. 19.
	 * @param int $tax_rate_id The tax rate id.
	 * @param WC_Order $order The order object
	 *
	 * @since 3.1.9
	 */
	return apply_filters( 'woocommerce_gzd_order_tax_rate_percentage', $percentage, $tax_rate_id, $order );
}

function wc_gzd_get_shipping_costs_text( $product = false ) {
	$replacements = array(
		'{link}'  => '<a href="' . esc_url( wc_gzd_get_page_permalink( 'shipping_costs' ) ) . '" target="_blank">',
		'{/link}' => '</a>',
	);

	if ( $product ) {
		$html = $product->has_free_shipping() ? get_option( 'woocommerce_gzd_free_shipping_text' ) : get_option( 'woocommerce_gzd_shipping_costs_text' );

		/**
		 * Filter to adjust the shipping costs legal text for a certain product.
		 *
		 * @param string $html The notice output.
		 * @param WC_GZD_Product $product The product object.
		 *
		 * @since 1.8.5
		 *
		 */
		return apply_filters( 'woocommerce_gzd_shipping_costs_text', wc_gzd_replace_label_shortcodes( $html, $replacements ), $product );
	} else {

		/**
		 * Filter to adjust the shipping costs legal text during cart, checkout and orders.
		 *
		 * @param string $html The notice output.
		 *
		 * @since 1.8.5
		 *
		 */
		return apply_filters( 'woocommerce_gzd_shipping_costs_cart_text', wc_gzd_replace_label_shortcodes( get_option( 'woocommerce_gzd_shipping_costs_text' ), $replacements ) );
	}
}

/**
 * Sanitize html text field, e.g. to be passed to wp_editor.
 * Be aware that calling update_post_meta with the value returned might
 * lead to losing slashes as update_post_meta calls wp_unslash itself.
 *
 * @param string $value Slashed data expected
 *
 * @return string Unslashed HTML
 */
function wc_gzd_sanitize_html_text_field( $value ) {
	return trim( wp_unslash( wp_filter_post_kses( addslashes( $value ) ) ) );
}

/**
 * Prepares stored HTML content (e.g. product or legal page meta) to be loaded into an editor (wp_editor).
 * Legacy values may be stored entity-encoded and are decoded to show the actual markup. Decoding may turn
 * (sanitized) plain text into markup again - sanitize after decoding, as done when outputting the content.
 *
 * @param string $content
 *
 * @return string
 */
function wc_gzd_prepare_html_for_editor( $content ) {
	return wp_kses_post( htmlspecialchars_decode( (string) $content ) );
}

function wc_gzd_convert_coupon_to_voucher( $coupon ) {
	$coupon = new WC_Coupon( $coupon );
	WC_GZD_Coupon_Helper::instance()->convert_coupon_to_voucher( $coupon );
}

function wc_gzd_get_differential_taxation_notice_text() {
	/**
	 * Filter to adjust the differential taxation notice text.
	 *
	 * @param string $html The notice.
	 *
	 * @since 1.9.1
	 */
	return apply_filters( 'woocommerce_gzd_differential_taxation_notice_text', get_option( 'woocommerce_gzd_differential_taxation_notice_text' ) );
}

function wc_gzd_get_privacy_policy_page_id() {
	/**
	 * Filter to adjust the Germanized privacy page id.
	 *
	 * @param int $page_id The page id.
	 *
	 * @since 1.9.10
	 *
	 */
	return apply_filters( 'woocommerce_gzd_privacy_policy_page_id', wc_get_page_id( 'data_security' ) );
}

function wc_gzd_get_privacy_policy_url() {
	return wc_gzd_get_page_permalink( 'data_security' );
}

function wc_gzd_get_customer_title_options() {

	/**
	 * Filter default customer title options e.g. Mr. or Ms.
	 *
	 * ```php
	 * function ex_adjust_title_options( $titles ) {
	 *      // Add a extra title option
	 *      $titles[3] = __( 'Neutral', 'my-text-domain' );
	 *
	 *      return $titles;
	 * }
	 * add_filter( 'woocommerce_gzd_title_options', 'ex_adjust_title_options', 10, 1 );
	 * ```
	 *
	 * @param array $titles Array containing title selection options.
	 *
	 * @since 1.0.0
	 *
	 */
	$titles = apply_filters(
		'woocommerce_gzd_title_options',
		array(
			0 => _x( 'None', 'title-option', 'woocommerce-germanized' ),
			1 => __( 'Mr.', 'woocommerce-germanized' ),
			2 => __( 'Ms.', 'woocommerce-germanized' ),
			3 => __( 'Mx', 'woocommerce-germanized' ),
		)
	);

	return $titles;
}

function wc_gzd_get_customer_title( $value ) {
	$option = is_numeric( $value ) ? absint( $value ) : $value;
	$titles = wc_gzd_get_customer_title_options();
	$title  = '';

	if ( '[deleted]' === $value ) {
		$title = $value;
	} elseif ( array_key_exists( $option, $titles ) ) {
			$title = $titles[ $option ];
	} elseif ( ! is_numeric( $title ) ) {
		$title = $option;
	} else {
		$title = __( 'Ms.', 'woocommerce-germanized' );
	}

	/**
	 * In case the customer has chosen a gender-neutral title or no title at all - do not use a specific title as output.
	 */
	if ( __( 'Mx', 'woocommerce-germanized' ) === $title || _x( 'None', 'title-option', 'woocommerce-germanized' ) === $title ) {
		$title = '';
	}

	return apply_filters( 'woocommerce_gzd_customer_formatted_title', $title, $value );
}

function wc_gzd_register_legal_checkbox( $id, $args ) {
	$manager = WC_GZD_Legal_Checkbox_Manager::instance();

	return $manager->register( $id, $args );
}

function wc_gzd_update_legal_checkbox( $id, $args ) {
	$manager = WC_GZD_Legal_Checkbox_Manager::instance();

	return $manager->update( $id, $args );
}

/**
 * @param $id
 *
 * @return false|WC_GZD_Legal_Checkbox
 */
function wc_gzd_get_legal_checkbox( $id ) {
	$manager = WC_GZD_Legal_Checkbox_Manager::instance();

	return $manager->get_checkbox( $id );
}

function wc_gzd_remove_legal_checkbox( $id ) {
	$manager = WC_GZD_Legal_Checkbox_Manager::instance();
	$manager->remove( $id );
}

function wc_gzd_checkbox_is_enabled( $id ) {
	$manager = WC_GZD_Legal_Checkbox_Manager::instance();
	$enabled = false;

	if ( $checkbox = $manager->get_checkbox( $id ) ) {
		$enabled = $checkbox->is_enabled();
	}

	return $enabled;
}

/**
 * Remove Class Filter Without Access to Class Object
 *
 * In order to use the core WordPress remove_filter() on a filter added with the callback
 * to a class, you either have to have access to that class object, or it has to be a call
 * to a static method.  This method allows you to remove filters with a callback to a class
 * you don't have access to.
 *
 * Works with WordPress 1.2+ (4.7+ support added 9-19-2016)
 * Updated 2-27-2017 to use internal WordPress removal for 4.7+ (to prevent PHP warnings output)
 *
 * @param string $tag Filter to remove
 * @param string $class_name Class name for the filter's callback
 * @param string $method_name Method name for the filter's callback
 * @param int $priority Priority of the filter (default 10)
 *
 * @return bool Whether the function is removed.
 */
function wc_gzd_remove_class_filter( $tag, $class_name = '', $method_name = '', $priority = 10 ) {
	global $wp_filter;

	// Check that filter actually exists first
	if ( ! isset( $wp_filter[ $tag ] ) ) {
		return false;
	}

	/**
	 * If filter config is an object, means we're using WordPress 4.7+ and the config is no longer
	 * a simple array, rather it is an object that implements the ArrayAccess interface.
	 *
	 * To be backwards compatible, we set $callbacks equal to the correct array as a reference (so $wp_filter is updated)
	 *
	 * @see https://make.wordpress.org/core/2016/09/08/wp_hook-next-generation-actions-and-filters/
	 */
	if ( is_object( $wp_filter[ $tag ] ) && isset( $wp_filter[ $tag ]->callbacks ) ) {
		// Create $fob object from filter tag, to use below
		$fob       = $wp_filter[ $tag ];
		$callbacks = &$wp_filter[ $tag ]->callbacks;
	} else {
		$callbacks = &$wp_filter[ $tag ];
	}

	// Exit if there aren't any callbacks for specified priority
	if ( ! isset( $callbacks[ $priority ] ) || empty( $callbacks[ $priority ] ) ) {
		return false;
	}

	// Loop through each filter for the specified priority, looking for our class & method
	foreach ( (array) $callbacks[ $priority ] as $filter_id => $filter ) {

		// Filter should always be an array - array( $this, 'method' ), if not goto next
		if ( ! isset( $filter['function'] ) || ! is_array( $filter['function'] ) ) {
			continue;
		}

		// If first value in array is not an object, it can't be a class
		if ( ! is_object( $filter['function'][0] ) ) {
			continue;
		}

		// Method doesn't match the one we're looking for, goto next
		if ( $filter['function'][1] !== $method_name ) {
			continue;
		}

		// Method matched, now let's check the Class
		if ( get_class( $filter['function'][0] ) === $class_name ) {

			// WordPress 4.7+ use core remove_filter() since we found the class object
			if ( isset( $fob ) ) {
				// Handles removing filter, reseting callback priority keys mid-iteration, etc.
				$fob->remove_filter( $tag, $filter['function'], $priority );

			} else {
				// Use legacy removal process (pre 4.7)
				unset( $callbacks[ $priority ][ $filter_id ] );
				// and if it was the only filter in that priority, unset that priority
				if ( empty( $callbacks[ $priority ] ) ) {
					unset( $callbacks[ $priority ] );
				}
				// and if the only filter for that tag, set the tag to an empty array
				if ( empty( $callbacks ) ) {
					$callbacks = array();
				}
				// Remove this filter from merged_filters, which specifies if filters have been sorted
				unset( $GLOBALS['merged_filters'][ $tag ] );
			}

			return true;
		}
	}

	return false;
}

/**
 * Remove Class Action Without Access to Class Object
 *
 * In order to use the core WordPress remove_action() on an action added with the callback
 * to a class, you either have to have access to that class object, or it has to be a call
 * to a static method.  This method allows you to remove actions with a callback to a class
 * you don't have access to.
 *
 * Works with WordPress 1.2+ (4.7+ support added 9-19-2016)
 *
 * @param string $tag Action to remove
 * @param string $class_name Class name for the action's callback
 * @param string $method_name Method name for the action's callback
 * @param int $priority Priority of the action (default 10)
 *
 * @return bool               Whether the function is removed.
 */
function wc_gzd_remove_class_action( $tag, $class_name = '', $method_name = '', $priority = 10 ) {
	wc_gzd_remove_class_filter( $tag, $class_name, $method_name, $priority );
}

function wc_gzd_replace_label_shortcodes( $html, $replacements ) {
	$needs_closing = array();
	$original_html = $html;

	foreach ( $replacements as $search => $replace ) {
		if ( strstr( $search, '{/' ) ) {
			$opener = str_replace( '{/', '{', $search );

			// Check whether the closing tag is missing
			if ( ! strstr( $original_html, $search ) && strstr( $original_html, $opener ) ) {
				$needs_closing[ $search ] = $replace;
				// Check whether the closing tag exists but the opener is missing
			} elseif ( strstr( $original_html, $search ) && ! strstr( $original_html, $opener ) && array_key_exists( $opener, $replacements ) ) {
				$needs_closing[ $opener ] = $replacements[ $opener ];
			}
		}

		$html = str_replace( $search, $replace, $html );
	}

	/**
	 * Close missing opened/closed placeholders
	 */
	foreach ( $needs_closing as $search => $replace ) {
		if ( strstr( $search, '{/' ) ) {
			$html = $html . $replace;
		} else {
			$html = $replace . $html;
		}
	}

	global $shortcode_tags;
	$original_shortcode_tags = $shortcode_tags;
	$shortcode_tags          = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

	add_shortcode( 'page', '_wc_gzd_page_shortcode' );

	foreach ( wc_gzd_get_legal_pages() as $legal_page => $title ) {
		add_shortcode( $legal_page, '_wc_gzd_legal_page_shortcode' );
	}

	$html = do_shortcode( $html );

	$shortcode_tags = $original_shortcode_tags; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

	return $html;
}

function _wc_gzd_page_shortcode( $atts, $content = '' ) {
	$atts = wp_parse_args(
		$atts,
		array(
			'id'     => 0,
			'target' => '_blank',
			'text'   => '',
			'url'    => '',
		)
	);

	if ( ( empty( $atts['id'] ) || ! get_post( $atts['id'] ) ) && empty( $atts['url'] ) ) {
		return false;
	}

	if ( empty( $content ) ) {
		if ( empty( $atts['text'] ) ) {
			$content = get_the_title( $atts['id'] );
		} else {
			/**
			 * Shortcode attributes are plain text. Older WordPress versions decode escape sequences (e.g. \x3c)
			 * within attributes which would otherwise allow injecting markup.
			 */
			$content = esc_html( $atts['text'] );
		}
	}

	$content = wp_kses_post( $content );
	$url     = ( empty( $atts['url'] ) ? get_permalink( $atts['id'] ) : $atts['url'] );

	return '<a href="' . esc_url( $url ) . '" target="' . esc_attr( $atts['target'] ) . '">' . $content . '</a>';
}

function _wc_gzd_legal_page_shortcode( $atts, $content, $tag ) {
	$atts       = wp_parse_args( $atts, array() );
	$atts['id'] = wc_get_page_id( $tag );

	return _wc_gzd_page_shortcode( $atts, $content );
}

function woocommerce_gzd_show_add_more_variants_notice( $product ) {
	if ( 'variable' === $product->get_type() && apply_filters( 'woocommerce_gzd_show_variable_more_variants_notice', false, $product ) ) {
		return true;
	}

	return false;
}

function woocommerce_gzd_get_more_variants_notice( $product ) {
	$text = apply_filters( 'woocommerce_gzd_variable_more_variants_notice_text', __( 'More variants available', 'woocommerce-germanized' ), $product );
	$html = '<span class="small smaller wc-gzd-additional-info more-variants-available-info">' . $text . '</span>';

	return $html;
}

/**
 * Variable Pricing
 */
add_filter( 'woocommerce_format_price_range', 'woocommmerce_gzd_price_range', 10, 3 );

function woocommmerce_gzd_price_range( $price_html, $from, $to ) {

	/**
	 * Filter to decide whether Germanized should adjust the price range format or not.
	 *
	 * @param bool $adjust Whether to adjust price range format or not.
	 *
	 * @since 2.2.6
	 *
	 */
	if ( ! apply_filters( 'woocommerce_gzd_adjust_price_range_format', true ) ) {
		return $price_html;
	}

	$format     = woocommerce_gzd_get_price_range_format();
	$price_html = str_replace(
		array(
			'{min_price}',
			'{max_price}',
		),
		array( is_numeric( $from ) ? wc_price( $from ) : $from, is_numeric( $to ) ? wc_price( $to ) : $to ),
		$format
	);

	return $price_html;
}

function woocommerce_gzd_price_range_format_is_min_price() {
	return strpos( woocommerce_gzd_get_price_range_format(), '{max_price}' ) === false;
}

function woocommerce_gzd_price_range_format_is_max_price() {
	return strpos( woocommerce_gzd_get_price_range_format(), '{min_price}' ) === false;
}

function woocommerce_gzd_get_price_range_format() {
	return apply_filters( 'woocommerce_gzd_price_range_format', get_option( 'woocommerce_gzd_price_range_format_text', __( '{min_price} &ndash; {max_price}', 'woocommerce-germanized' ) ) );
}

function woocommerce_gzd_get_unit_price_range_format() {
	return apply_filters( 'woocommerce_gzd_unit_price_range_format', __( '{min_price} &ndash; {max_price}', 'woocommerce-germanized' ) );
}

function woocommerce_gzd_format_unit_price_range( $min_price, $max_price ) {
	add_filter( 'woocommerce_gzd_price_range_format', 'woocommerce_gzd_get_unit_price_range_format', 10 );
	$formatted = wc_format_price_range( $min_price, $max_price );
	remove_filter( 'woocommerce_gzd_price_range_format', 'woocommerce_gzd_get_unit_price_range_format', 10 );

	return $formatted;
}

function wc_gzd_get_legal_guarantee_variants() {
	return array(
		'full'    => _x( 'Full', 'eu-label-variant', 'woocommerce-germanized' ),
		'preview' => _x( 'Preview', 'eu-label-variant', 'woocommerce-germanized' ),
		'link'    => _x( 'Link', 'eu-label-variant', 'woocommerce-germanized' ),
	);
}

function wc_gzd_get_garan_label_model_id_properties() {
	return apply_filters(
		'woocommerce_gzd_garan_label_model_id_properties',
		array(
			'gtin' => __( 'GTIN', 'woocommerce-germanized' ),
			'mpn'  => __( 'MPN', 'woocommerce-germanized' ),
			'sku'  => __( 'SKU', 'woocommerce-germanized' ),
		)
	);
}

function wc_gzd_get_garan_label_variants() {
	return array(
		'full'   => _x( 'Full', 'eu-label-variant', 'woocommerce-germanized' ),
		'nested' => _x( 'Nested', 'eu-label-variant', 'woocommerce-germanized' ),
	);
}

function wc_gzd_is_garan_label_enabled() {
	return 'yes' === get_option( 'woocommerce_gzd_garan_label_enabled', 'no' );
}

function wc_gzd_get_garan_label_variant( $variant = '', $location = '' ) {
	$default_variant = get_option( 'woocommerce_gzd_garan_label_default_display_variant', 'nested' );
	$options         = wc_gzd_get_garan_label_variants();

	if ( ! array_key_exists( $default_variant, $options ) ) {
		$default_variant = 'full';
	}

	$variant = empty( $variant ) ? $default_variant : $variant;

	return apply_filters( 'woocommerce_gzd_garan_label_variant', ( array_key_exists( $variant, $options ) ? $variant : $default_variant ), $location );
}

function wc_gzd_is_legal_guarantee_enabled() {
	return 'yes' === get_option( 'woocommerce_gzd_legal_guarantee_enabled', 'no' );
}

function wc_gzd_get_legal_guarantee_global_locations() {
	$locations = array();

	if ( wc_gzd_is_legal_guarantee_enabled() ) {
		$locations = array_filter( (array) get_option( 'woocommerce_gzd_legal_guarantee_display_locations', array( 'footer' ) ) );
	}

	return $locations;
}

function wc_gzd_get_legal_guarantee_variant( $variant = '', $location = '' ) {
	$default_variant = get_option( 'woocommerce_gzd_legal_guarantee_default_display_variant', 'preview' );
	$options         = wc_gzd_get_legal_guarantee_variants();

	if ( ! array_key_exists( $default_variant, $options ) ) {
		$default_variant = 'preview';
	}

	$variant = empty( $variant ) ? $default_variant : $variant;

	return apply_filters( 'woocommerce_gzd_legal_guarantee_variant', ( array_key_exists( $variant, $options ) ? $variant : $default_variant ), $location );
}

function wc_gzd_get_legal_guarantee_location_hook( $location ) {
	$hook = array(
		'hook'     => '',
		'priority' => 15,
	);

	if ( 'footer' === $location ) {
		$custom_hooks = array(
			'astra'      => array(
				'hook'     => 'astra_footer',
				'priority' => 55,
			),
			'storefront' => array(
				'hook'     => 'storefront_footer',
				'priority' => 25,
			),
		);

		$theme = function_exists( 'wp_get_theme' ) ? wp_get_theme() : '';
		$hook  = array(
			'hook'     => 'wp_footer',
			'priority' => 9,
		);

		if ( array_key_exists( $theme->get_template(), $custom_hooks ) ) {
			$hook = wp_parse_args(
				$custom_hooks[ $theme->get_template() ],
				array(
					'hook'     => '',
					'priority' => 15,
				)
			);
		}
	} elseif ( 'checkout' === $location ) {
		if ( 'link' === wc_gzd_get_legal_guarantee_variant( '', 'checkout' ) ) {
			$hook = array(
				'hook'     => 'woocommerce_checkout_before_terms_and_conditions',
				'priority' => 15,
			);
		} else {
			$hook = array(
				'hook'     => 'woocommerce_after_order_notes',
				'priority' => 15,
			);
		}
	} elseif ( 'cart' === $location ) {
		$hook = array(
			'hook'     => 'woocommerce_after_cart_totals',
			'priority' => 15,
		);
	}

	return apply_filters( 'woocommerce_gzd_legal_guarantee_location_hook', $hook, $location );
}

function wc_gzd_get_legal_guarantee_languages() {
	$available_languages = array(
		'bg' => 'гаранции',
		'cs' => 'záruky_cs',
		'da' => 'garantier',
		'de' => 'garantien',
		'el' => 'εγγυήσεις',
		'en' => 'guarantees',
		'es' => 'garantías',
		'et' => 'garantiid',
		'fi' => 'virhevastuu',
		'fr' => 'garanties',
		'ga' => 'ráthaíochtaí',
		'hr' => 'jamstva_hr',
		'hu' => 'jótállás',
		'it' => 'garanzie',
		'lt' => 'garantijos',
		'lv' => 'garantijas',
		'mt' => 'garanziji',
		'nl' => 'garantie',
		'pl' => 'gwarancje',
		'pt' => 'garantias',
		'ro' => 'garanții',
		'sk' => 'záruky_sk',
		'sl' => 'jamstva_sl',
		'sv' => 'reklamationsrätt',
	);

	return $available_languages;
}

function wc_gzd_get_legal_guarantee_html( $variant = '', $lang = '', $location = '' ) {
	$variant           = wc_gzd_get_legal_guarantee_variant( $variant, $location );
	$html              = '<div class="wc-gzd-legal-guarantee-label wc-gzd-legal-guarantee-label-' . esc_attr( $variant ) . ' ' . ( in_array( $variant, array( 'preview', 'link' ), true ) ? 'wc-gzd-popover-wrapper' : '' ) . '">';
	$mixed_notice_html = ( in_array( $location, array( 'checkout', 'cart' ), true ) && wc_gzd_cart_contains_products_without_legal_guarantee() ) ? wc_gzd_cart_get_legal_guarantee_mixed_cart_notice( $variant ) : '';
	$alt_text          = apply_filters( 'woocommerce_gzd_legal_guarantee_alt_text', __( 'Your legal guarantee rights: Minimum two-year legal guarantee protection for goods sold in the European Union.', 'woocommerce-germanized' ), $variant, $lang, $location );

	if ( 'link' !== $variant && ! empty( $mixed_notice_html ) ) {
		$html .= '<p class="wc-gzd-legal-guarantee-mixed-cart-notice">' . esc_html( $mixed_notice_html ) . '</p>';
	}

	if ( 'link' === $variant ) {
		$trigger_html = __( 'Your legal guarantee rights', 'woocommerce-germanized' );

		if ( ! empty( $mixed_notice_html ) ) {
			$trigger_html = $mixed_notice_html . ' ' . $trigger_html;
		}

		$popover_html = wc_get_template_html(
			'global/popover.php',
			array(
				'popover_description'      => __( 'Your legal guarantee rights', 'woocommerce-germanized' ),
				'popover_fallback_url'     => wc_gzd_get_legal_guarantee_image_url( $lang ),
				'popover_enable_mouseover' => apply_filters( 'woocommerce_gzd_legal_guarantee_enable_mouseover', true, $variant, $location ),
				'popover_html'             => '<img class="wc-gzd-legal-guarantee-popover-image" src="' . esc_url( wc_gzd_get_legal_guarantee_image_url( $lang ) ) . '" alt="' . esc_attr( $alt_text ) . '" /><p class="wc-gzd-popover-caption"><a href="' . esc_url( wc_gzd_get_legal_guarantee_url( $lang ) ) . '" target="_blank">' . esc_html( __( 'Your legal guarantee rights', 'woocommerce-germanized' ) ) . '</a></p>',
				'popover_trigger_html'     => apply_filters( 'woocommerce_gzd_legal_guarantee_link_description', $trigger_html, $location ),
			)
		);

		$html .= $popover_html;
	} elseif ( 'preview' === $variant ) {
		$popover_html = wc_get_template_html(
			'global/popover.php',
			array(
				'popover_description'      => __( 'Your legal guarantee rights', 'woocommerce-germanized' ),
				'popover_fallback_url'     => wc_gzd_get_legal_guarantee_image_url( $lang ),
				'popover_enable_mouseover' => apply_filters( 'woocommerce_gzd_legal_guarantee_enable_mouseover', true, $variant, $location ),
				'popover_html'             => '<img class="wc-gzd-legal-guarantee-popover-image wc-gzd-popover-image" src="' . esc_url( wc_gzd_get_legal_guarantee_image_url( $lang ) ) . '" alt="' . esc_attr( $alt_text ) . '" /><p class="wc-gzd-popover-caption"><a href="' . esc_url( wc_gzd_get_legal_guarantee_url( $lang ) ) . '" target="_blank">' . esc_html( __( 'Your legal guarantee rights', 'woocommerce-germanized' ) ) . '</a></p>',
				'popover_trigger_html'     => '<img class="wc-gzd-legal-guarantee-image-preview" src="' . esc_url( wc_gzd_get_legal_guarantee_image_url( $lang ) ) . '" alt="' . esc_attr( $alt_text ) . '" />',
			)
		);

		$html .= $popover_html;
	} else {
		$html .= '<a class="wc-gzd-legal-guarantee-label-image-link" href="' . esc_url( wc_gzd_get_legal_guarantee_url( $lang ) ) . '" target="_blank"><img class="wc-gzd-legal-guarantee-label-image" src="' . esc_url( wc_gzd_get_legal_guarantee_image_url( $lang ) ) . '" alt="' . esc_attr( $alt_text ) . '" /></a>';
	}

	$html .= '</div>';

	return apply_filters( 'woocommerce_gzd_legal_guarantee_html', $html, $variant, $lang );
}

function wc_gzd_determine_legal_guarantee_lang( $lang = '' ) {
	if ( empty( $lang ) ) {
		if ( function_exists( 'determine_locale' ) ) {
			$locale = determine_locale();
		} else {
			// @todo Remove when start supporting WP 5.0 or later.
			$locale = is_admin() ? get_user_locale() : get_locale();
		}

		$locale = explode( '_', $locale );
		$lang   = apply_filters( 'woocommerce_gzd_legal_guarantee_current_request_lang', strtolower( $locale[0] ) );
	}

	$lang                = strtolower( $lang );
	$available_languages = wc_gzd_get_legal_guarantee_languages();

	if ( array_key_exists( $lang, $available_languages ) ) {
		return $lang;
	} else {
		return strtolower( apply_filters( 'woocommerce_gzd_legal_guarantee_fallback_lang', 'en' ) );
	}
}

function wc_gzd_get_legal_guarantee_url( $lang = '' ) {
	$lang      = wc_gzd_determine_legal_guarantee_lang( $lang );
	$languages = wc_gzd_get_legal_guarantee_languages();
	$endpoint  = $languages[ $lang ];
	$url       = "https://europa.eu/youreurope/{$endpoint}";

	return apply_filters( 'woocommerce_gzd_legal_guarantee_url', $url, $lang );
}

function wc_gzd_get_legal_guarantee_image_url( $lang = '' ) {
	$lang = wc_gzd_determine_legal_guarantee_lang( $lang );

	return apply_filters( 'woocommerce_gzd_legal_guarantee_image_url', WC_germanized()->plugin_url( 'assets/images/legal-guarantee/legal_guarantee_notice-' . $lang . '.png' ), $lang );
}

function wc_gzd_get_legal_guarantee_pdf_path( $lang = '' ) {
	$lang = wc_gzd_determine_legal_guarantee_lang( $lang );

	return apply_filters( 'woocommerce_gzd_legal_guarantee_pdf_path', WC_germanized()->plugin_path( 'assets/images/legal-guarantee/pdf/legal_guarantee_notice-' . $lang . '.pdf' ), $lang );
}

function wc_gzd_get_garan_label_svg( $args, $variant = 'full' ) {
	$args = wp_parse_args(
		$args,
		array(
			'guarantee_length' => 0,
			'model_id'         => '',
			'brand_name'       => '',
			'keep_xml_header'  => true,
		)
	);

	if ( ! array_key_exists( $variant, wc_gzd_get_garan_label_variants() ) ) {
		$variant = 'full';
	}

	$label_file = "garan-label-{$variant}.svg";
	$file       = apply_filters( 'woocommerce_gzd_garan_label_svg_template_file', WC_germanized()->plugin_path( "assets/images/garan-label/{$label_file}" ), $variant );

	if ( ! file_exists( $file ) ) {
		return false;
	}

	$svg = @file_get_contents( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

	if ( false === $svg ) {
		return false;
	}

	$replacements = array(
		'{garan_length}'     => wc_clean( $args['guarantee_length'] ),
		'{garan_id}'         => wc_clean( $args['model_id'] ),
		'{garan_brand}'      => wc_clean( $args['brand_name'] ),
		'{garan_aria_label}' => esc_attr( sprintf( __( '%1$s-Year guarantee from %2$s for model %3$s', 'woocommerce-germanized' ), $args['guarantee_length'], $args['brand_name'], $args['model_id'] ) ),
	);

	$svg = str_replace( array_keys( $replacements ), array_values( $replacements ), $svg );

	if ( ! $args['keep_xml_header'] ) {
		$svg = preg_replace( '/<\\?xml.*\\?>/', '', $svg, 1 );
	}

	return $svg;
}

function wc_gzd_garan_label_guarantee_to_years( $length ) {
	$years = 0;

	if ( ! empty( $length ) ) {
		$years = wc_format_localized_decimal( round( $length / 12, 1 ) );
	}

	return $years;
}

function wc_gzd_get_default_revocation_address() {
	$countries = isset( WC()->countries ) && WC()->countries ? WC()->countries : false;
	$default   = '';

	if ( $countries ) {
		$default = $countries->get_formatted_address(
			array(
				'company'   => get_bloginfo( 'name' ),
				'city'      => $countries->get_base_city(),
				'country'   => $countries->get_base_country(),
				'address_1' => $countries->get_base_address(),
				'address_2' => $countries->get_base_address_2(),
				'postcode'  => $countries->get_base_postcode(),
			)
		);
	}

	$address = str_replace( '<br/>', "\n", $default );

	return $address;
}

function wc_gzd_get_formatted_revocation_address() {
	$legacy  = get_option( 'woocommerce_gzd_revocation_address' );
	$address = wc_gzd_get_default_revocation_address();

	if ( ! empty( $legacy ) ) {
		$address = $legacy;
	}

	return nl2br( $address );
}

/**
 * @param WP_Error $error
 */
function wc_gzd_wp_error_has_errors( $error ) {
	if ( is_callable( array( $error, 'has_errors' ) ) ) {
		return $error->has_errors();
	} else {
		$errors = $error->errors;

		return ( ! empty( $errors ) ? true : false );
	}
}

/**
 * @param WC_Email $email
 */
function wc_gzd_get_email_helper( $email ) {
	return new WC_GZD_Email_Helper( $email );
}

function wc_gzd_switch_to_email_locale( $email, $lang = false ) {
	do_action( 'woocommerce_gzd_switch_email_locale', $email, $lang );
}

function wc_gzd_restore_email_locale( $email ) {
	do_action( 'woocommerce_gzd_restore_email_locale', $email );
}

/**
 * Switch Germanized to site language.
 *
 * @since 3.1.0
 */
function wc_gzd_switch_to_site_locale() {
	if ( function_exists( 'switch_to_locale' ) ) {
		switch_to_locale( get_locale() );

		// Filter on plugin_locale so load_plugin_textdomain loads the correct locale.
		add_filter( 'plugin_locale', 'get_locale' );

		// Init WCG locale.
		WC_germanized()->load_plugin_textdomain();

		if ( function_exists( 'WC_germanized_pro' ) ) {
			WC_germanized_pro()->load_plugin_textdomain();
		}
	}
}

/**
 * Switch Germanized language to original.
 *
 * @since 3.1.0
 */
function wc_gzd_restore_locale() {
	if ( function_exists( 'restore_previous_locale' ) ) {
		restore_previous_locale();

		// Remove filter.
		remove_filter( 'plugin_locale', 'get_locale' );

		// Init WCG locale.
		WC_germanized()->load_plugin_textdomain();

		if ( function_exists( 'WC_germanized_pro' ) ) {
			WC_germanized_pro()->load_plugin_textdomain();
		}
	}
}

function wc_gzd_format_unit( $unit ) {
	$html = '';

	if ( ! empty( $unit ) ) {
		$html = '<span class="unit">' . $unit . '</span>';
	}

	return $html;
}

function wc_gzd_format_unit_base( $unit_base ) {
	/**
	 * Filter that allows changing the amount which is used to determine whether
	 * the base for the unit price should be skipped or not. Defaults to 1.
	 *
	 * @param int $amount The amount.
	 *
	 * @since 1.0.0
	 */
	$hide_amount = apply_filters( 'woocommerce_gzd_unit_base_hide_amount', 1.0 );
	$html        = '';

	if ( '' !== $unit_base ) {
		$html = ( floatval( $unit_base ) !== floatval( $hide_amount ) ? '<span class="unit-base">' . $unit_base . '</span>' : '' );
	}

	return $html;
}

function wc_gzd_format_product_units_decimal( $unit_product ) {
	return str_replace( '.', ',', $unit_product );
}

function wc_gzd_format_deposit_amount( $amount, $args ) {
	$args = wp_parse_args(
		$args,
		array(
			'type'            => '',
			'quantity'        => 1,
			'packaging_type'  => '',
			'amount_per_unit' => '',
		)
	);

	$text                        = get_option( 'woocommerce_gzd_deposit_text' );
	$deposit_type_name           = '';
	$deposit_packaging_type_name = ! empty( $args['packaging_type'] ) ? WC_germanized()->deposit_types->get_packaging_type_title( $args['packaging_type'] ) : '';

	if ( ! is_a( $args['type'], 'WP_Term' ) ) {
		if ( $deposit_type_term = WC_germanized()->deposit_types->get_deposit_type_term( $args['type'] ) ) {
			$deposit_type_name = $deposit_type_term->name;
		} else {
			$deposit_type_name = $args['type'];
		}
	} else {
		$deposit_type_name = $args['type']->name;
	}

	$replacements = array(
		'{amount}'          => $amount,
		'{type}'            => '' === $deposit_type_name ? '' : '<span class="deposit-type">' . esc_html( $deposit_type_name ) . '</span>',
		'{packaging_type}'  => '' === $deposit_packaging_type_name ? '' : '<span class="deposit-packaging-type">' . esc_html( $deposit_packaging_type_name ) . '</span>',
		'{quantity}'        => '' === $args['quantity'] ? '' : '<span class="deposit-quantity">' . esc_html( $args['quantity'] ) . '</span>',
		'{amount_per_unit}' => '' === $args['amount_per_unit'] ? '' : '<span class="deposit-amount-per-unit">' . $args['amount_per_unit'] . '</span>',
	);

	$html = wc_gzd_replace_label_shortcodes( $text, $replacements );

	/**
	 * Filter to adjust the formatted deposit amount.
	 *
	 * @param string $html  The html output
	 * @param string $price The price html
	 * @param array $args   Additional arguments
	 *
	 * @since 3.9.0
	 */
	return apply_filters( 'woocommerce_gzd_formatted_deposit_price', $html, $amount, $args );
}

function wc_gzd_format_unit_price( $price, $unit, $unit_base, $product_units = '' ) {
	$text = get_option( 'woocommerce_gzd_unit_price_text' );

	/**
	 * Filter to adjust the unit price base separator.
	 *
	 * @param string $separator The separator.
	 *
	 * @since 1.0.0
	 */
	$separator = apply_filters( 'wc_gzd_unit_price_base_seperator', ' ' );

	$replacements = array(
		'{product_units}' => $product_units,
		'{unit_price}'    => $price,
		'{base_price}'    => $price,
		'{unit}'          => $unit,
		'{base}'          => $unit_base,
		'{price}'         => $price . apply_filters( 'wc_gzd_unit_price_seperator', ' / ' ) . $unit_base . $separator . $unit,
	);

	if ( ! empty( $replacements['{product_units}'] ) ) {
		$replacements['{product_units}'] = '<span class="product-units">' . $replacements['{product_units}'] . '</span>';
	}

	$html = wc_gzd_replace_label_shortcodes( $text, $replacements );

	/**
	 * Filter to adjust the formatted unit price.
	 *
	 * @param string $html  The html output
	 * @param string $price The price html
	 * @param string $unit_base The unit base html
	 * @param string $unit The unit html
	 *
	 * @since 3.2.0
	 */
	return apply_filters( 'woocommerce_gzd_formatted_unit_price', $html, $price, $unit_base, $unit );
}

function wc_gzd_get_additional_costs_tax_calculation_mode() {
	$value = get_option( 'woocommerce_gzd_tax_mode_additional_costs', 'main_service' );

	if ( ! in_array( $value, array( 'none', 'split_tax', 'main_service' ), true ) ) {
		$value = 'none';
	}

	return $value;
}

function wc_gzd_enable_additional_costs_split_tax_calculation() {
	return 'split_tax' === wc_gzd_get_additional_costs_tax_calculation_mode();
}

function wc_gzd_calculate_additional_costs_taxes_based_on_main_service() {
	return 'main_service' === wc_gzd_get_additional_costs_tax_calculation_mode();
}

function wc_gzd_additional_costs_taxes_detect_main_service_by() {
	$value = get_option( 'woocommerce_gzd_tax_mode_additional_costs_detect_main_service', 'highest_net_amount' );

	if ( ! in_array( $value, array( 'highest_net_amount', 'highest_tax_rate' ), true ) ) {
		$value = 'highest_net_amount';
	}

	return $value;
}

function wc_gzd_additional_costs_include_tax() {
	/**
	 * Filter to adjust whether additional costs (e.g. shipping costs, fees) are treated including taxes or not.
	 * This filter will only be applied in case split tax calculation is enabled within the Germanized settings.
	 *
	 * @param boolean $include_tax Whether additional costs include taxes or not
	 *
	 * @since 3.3.4
	 */
	return ( ( wc_gzd_enable_additional_costs_split_tax_calculation() || wc_gzd_calculate_additional_costs_taxes_based_on_main_service() ) && apply_filters( 'woocommerce_gzd_additional_costs_include_tax', wc_prices_include_tax() ) );
}

function wc_gzd_base_country_is_eu() {
	$eu_countries = WC()->countries->get_european_union_countries();
	$base_country = wc_gzd_get_base_country();

	return in_array( $base_country, $eu_countries, true );
}

function wc_gzd_get_cart_defect_descriptions( $items = false ) {
	$items        = $items ? (array) $items : WC()->cart->get_cart();
	$descriptions = array();
	$is_cart      = true;

	if ( ! empty( $items ) ) {
		foreach ( $items as $cart_item_key => $values ) {
			if ( is_a( $values, 'WC_Order_Item_Product' ) ) {
				if ( $gzd_item = wc_gzd_get_order_item( $values ) ) {
					if ( $gzd_item->get_defect_description() ) {
						if ( ! empty( $values->get_product_id() ) && ! array_key_exists( $values->get_product_id(), $descriptions ) ) {
							$descriptions[ wp_kses_post( $values->get_name() ) ] = $gzd_item->get_defect_description();
						}
					}
				}

				$is_cart = false;
			} elseif ( isset( $values['data'] ) ) {
				$_product = apply_filters( 'woocommerce_cart_item_product', $values['data'], $values, $cart_item_key );

				if ( is_a( $_product, 'WC_Product' ) ) {
					$_gzd_product = wc_gzd_get_gzd_product( $_product );

					if ( $_gzd_product->is_defective_copy() && ! array_key_exists( $_product->get_id(), $descriptions ) ) {
						$descriptions[ wp_kses_post( $_product->get_name() ) ] = $_gzd_product->get_formatted_defect_description();
					}
				}
			}
		}
	}

	if ( ! $is_cart ) {
		/**
		 * Returns a list of defect descriptions on a per product base.
		 *
		 * @param string[] $descriptions The defect descriptions as key => value pairs.
		 * @param array $items The order items.
		 *
		 * @since 3.8.0
		 */
		return apply_filters( 'woocommerce_gzd_order_defect_descriptions', $descriptions, $items );
	} else {
		/**
		 * Returns a list of defect descriptions on a per product base.
		 *
		 * @param string[] $descriptions The defect descriptions as key => value pairs.
		 * @param array $items The cart items.
		 *
		 * @since 3.8.0
		 */
		return apply_filters( 'woocommerce_gzd_cart_defect_descriptions', $descriptions, $items );
	}
}

function wc_gzd_update_page_content( $page_id, $content, $append = true ) {
	$page = get_post( $page_id );

	if ( $page ) {
		$is_shortcode    = preg_match( '/^\[[a-z]+(?:_[a-z]+)*]$/m', $content ) > 0;
		$current_content = $append ? $page->post_content . "\n" : '';
		$new_content     = $current_content . wp_kses_post( $content );

		if ( function_exists( 'has_blocks' ) && has_blocks( $page_id ) ) {
			if ( $is_shortcode ) {
				$new_content = $current_content . "<!-- wp:shortcode -->\n" . ' ' . esc_html( $content ) . ' ' . "\n  <!-- /wp:shortcode -->";
			} else {
				$new_content = $current_content . wp_kses_post( $content );
			}
		}

		wp_update_post(
			array(
				'ID'           => $page_id,
				'post_content' => apply_filters( 'woocommerce_gzd_update_page_content', $new_content, $page_id, $content, $page->post_content, $append, $is_shortcode ),
			)
		);
	}
}

function wc_gzd_post_content_has_shortcode( $tag = '' ) {
	if ( function_exists( 'wc_post_content_has_shortcode' ) ) {
		return wc_post_content_has_shortcode( $tag );
	} else {
		global $post;

		return is_singular() && is_a( $post, 'WP_Post' ) && has_shortcode( $post->post_content, $tag );
	}
}

function wc_gzd_content_has_shortcode( $content, $shortcode ) {
	global $shortcode_tags;

	$shortcode_exists = shortcode_exists( $shortcode );

	/**
	 * Temporarily register the shortcode to enable finding non-registered shortcodes too.
	 */
	if ( ! $shortcode_exists ) {
		$shortcode_tags[ $shortcode ] = '__return_false'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	$has_shortcode = has_shortcode( $content, $shortcode );

	if ( ! $shortcode_exists ) {
		unset( $shortcode_tags[ $shortcode ] );
	}

	return $has_shortcode;
}

function wc_gzd_print_item_defect_descriptions( $descriptions, $do_echo = false ) {
	$strings = array();

	foreach ( $descriptions as $name => $description ) {
		$strings[] = sprintf(
			_x( '%1$s (%2$s)', 'defect-descriptions', 'woocommerce-germanized' ),
			wp_kses(
				$description,
				array(
					'strong' => array(),
					'i'      => array(),
					'em'     => array(),
					'a'      => array(),
					'b'      => array(),
				)
			),
			$name
		);
	}

	$string = implode( apply_filters( 'woocommerce_gzd_item_defect_descriptions_separator', '; ' ), $strings );

	if ( $do_echo ) {
		echo wp_kses_post( $string );
	}

	return $string;
}

function wc_gzd_get_post_plain_content( $content_post, $shortcodes_allowed = array() ) {
	global $post;
	$reset_post = $post;

	if ( is_numeric( $content_post ) ) {
		$post = get_post( $content_post ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	} else {
		$post = $content_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	$content = '';

	if ( is_a( $post, 'WP_Post' ) ) {
		setup_postdata( $post );

		do_action( 'woocommerce_gzd_before_get_post_plain_content', $post, $shortcodes_allowed );

		$content = $post->post_content;

		// Find all registered tag names in $content.
		preg_match_all( '@\[([^<>&/\[\]\x00-\x20=]++)@', $content, $matches );
		$shortcodes_to_remove = array_unique( array_diff( $matches[1], $shortcodes_allowed ) );

		if ( ! empty( $shortcodes_to_remove ) ) {
			$content = do_shortcodes_in_html_tags( $content, true, $shortcodes_to_remove );

			foreach ( $shortcodes_to_remove as $shortcode_tag ) {
				$pattern = get_shortcode_regex( array( $shortcode_tag ) );
				$content = preg_replace_callback(
					"/$pattern/s",
					function ( $matches ) {
						if ( ! empty( $matches[5] ) ) {
							return $matches[5];
						}

						return '';
					},
					$content
				);
			}
		}

		$content = preg_replace( '/<p[^>]*>(?:\s|&nbsp;)*<\/p>/', '', $content );
		$content = apply_filters( 'the_content', $content );

		/**
		 * Remove shortcodes which may be added (but not rendered) during the apply_filters call too, e.g. by VC builder.
		 */
		$content = preg_replace( '~(?:\[/?)[^/\]]+/?\]~s', '', $content );
		$content = unescape_invalid_shortcodes( $content );
		$content = str_replace( ']]>', ']]&gt;', $content );
		/**
		 * Remove <style></style> tags, e.g. added by Elementor as those inline styles
		 * will be escaped by wp_kses_post().
		 */
		$content = preg_replace( '/(<(style)\b[^>]*>).*?(<\/\2>)/is', '', $content );

		/**
		 * Remove html comments which may be added by certain pagebuilder.
		 */
		$content = preg_replace( '/<!--(.*)-->/Uis', '', $content );

		do_action( 'woocommerce_gzd_after_get_post_plain_content', $post, $shortcodes_allowed );
	}

	/**
	 * Reset post data to keep global loop valid.
	 */
	if ( $reset_post && is_a( $reset_post, 'WP_Post' ) ) {
		$post = $reset_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		setup_postdata( $post );
	}

	// Remove empty p tags
	$content = preg_replace( '/<p[^>]*>(?:\s|&nbsp;)*<\/p>/', '', $content );
	$content = trim( $content );

	return apply_filters( 'woocommerce_gzd_post_plain_content', $content, $content_post );
}

add_filter( 'oss_woocommerce_enable_extended_logging', 'wc_gzd_is_extended_debug_mode_enabled', 5 );

function wc_gzd_is_extended_debug_mode_enabled() {
	return 'yes' === get_option( 'woocommerce_gzd_extended_debug_mode' );
}

function wc_gzd_get_base_country() {
	if ( WC()->countries ) {
		return WC()->countries->get_base_country();
	} elseif ( function_exists( 'wc_get_base_location' ) ) {
		return wc_get_base_location()['country'];
	} else {
		return 'DE';
	}
}

function wc_gzd_is_admin_order_request() {
	return \Vendidero\EUTaxHelper\Helper::is_admin_order_request();
}

function wc_gzd_get_dom_document( $html ) {
	if ( ! class_exists( 'DOMDocument' ) ) {
		return false;
	}

	$html = trim( $html );

	if ( empty( $html ) ) {
		return false;
	}

	libxml_use_internal_errors( true );
	$dom                      = new DOMDocument( '1.0', 'utf-8' );
	$dom->preserveWhiteSpace  = true; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
	$dom->formatOutput        = false; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
	$dom->strictErrorChecking = false; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase

	if ( ! defined( 'LIBXML_HTML_NOIMPLIED' ) ) {
		return false;
	}

	/**
	 * Replace braces (incl. their character references) by a placeholder which is restored on serialization.
	 * libxml's HTML serializer does not escape attribute values between &{ and the next } (HTML 4 script entities)
	 * which would turn a sanitized value such as &amp;{&gt;} into a raw > within the attribute.
	 *
	 * @see wc_gzd_get_dom_document_html()
	 */
	$html = wc_gzd_dom_document_protect_braces( $html );

	/**
	 * Load without HTML wrappers (html, body). Force UTF-8 encoding.
	*/
	@$dom->loadHTML( '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . $html, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	// Explicitly force utf-8 encoding
	$dom->encoding = 'UTF-8';

	libxml_clear_errors();

	if ( ! $dom->hasChildNodes() ) {
		return false;
	}

	return $dom;
}

/**
 * @param \DomDocument $dom
 *
 * @return string|false
 */
function wc_gzd_get_dom_document_html( $dom ) {
	$html = $dom->saveHTML();

	if ( $html ) {
		$html = str_replace( '<?xml version="1.0" encoding="UTF-8"?>', '', $html );
		$html = wc_gzd_dom_document_restore_braces( $html );

		/**
		 * libxml's HTML serializer does not escape attribute values between &{ and the next }.
		 * Braces are replaced before loading the document (see wc_gzd_get_dom_document()) - never return
		 * markup which still contains an unescaped &{ sequence.
		 */
		if ( false !== strpos( $html, '&{' ) ) {
			$html = false;
		}
	}

	return $html;
}

/**
 * Returns a (per request) random placeholder used to replace braces before loading HTML into a DOMDocument.
 *
 * @return string
 */
function wc_gzd_dom_document_brace_placeholder() {
	static $placeholder = null;

	if ( is_null( $placeholder ) ) {
		$placeholder = 'wcgzdbrace' . strtolower( wp_generate_password( 12, false ) );
	}

	return $placeholder;
}

/**
 * Replaces braces, incl. their numeric and named character references, by a placeholder.
 *
 * @param string $html
 *
 * @return string
 */
function wc_gzd_dom_document_protect_braces( $html ) {
	$placeholder = wc_gzd_dom_document_brace_placeholder();
	$html        = str_replace( '{', $placeholder, $html );
	$html        = preg_replace( '/&#0*123(?![0-9]);?|&#x0*7b(?![0-9a-f]);?|&lbrace;|&lcub;/i', $placeholder, $html );

	return is_string( $html ) ? $html : '';
}

/**
 * Restores braces replaced by wc_gzd_dom_document_protect_braces().
 *
 * @param string $html
 *
 * @return string
 */
function wc_gzd_dom_document_restore_braces( $html ) {
	return str_replace( wc_gzd_dom_document_brace_placeholder(), '{', $html );
}

/**
 * Executes the hooks registered for certain locations (e.g. after the price) of a product block and inserts
 * their output right after the element located via XPath.
 *
 * The block HTML may contain (author-controlled) markup which has already been sanitized. To make sure that markup
 * stays byte-for-byte unchanged, the DOM is only used to locate the element. The hook output is spliced into
 * the original HTML string right after the element's closing tag (located via WP_HTML_Tag_Processor) instead of
 * re-serializing the document (DOMDocument::saveHTML() may turn sanitized attribute values into executable markup).
 *
 * WordPress versions without WP_HTML_Tag_Processor (< 6.2) fall back to inserting the output via DOM and
 * re-serializing the (hardened, see wc_gzd_get_dom_document_html()) document.
 *
 * @param string $html
 * @param string[] $x_paths
 * @param WC_Product $org_product
 * @param string $hook_prefix
 *
 * @return string
 */
function wc_gzd_register_hooks_in_product_block_html( $html, $x_paths, $org_product, $hook_prefix = 'woocommerce_gzd_after_product_grid_block_after_' ) {
	if ( ! is_string( $html ) ) {
		return $html;
	}

	if ( ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
		return wc_gzd_register_hooks_in_product_block_html_via_dom( $html, $x_paths, $org_product, $hook_prefix );
	}

	$dom = wc_gzd_get_dom_document( $html );

	if ( ! $dom ) {
		return $html;
	}

	$finder     = new DomXPath( $dom );
	$insertions = array();

	foreach ( $x_paths as $location => $x_path ) {
		$nodes = $finder->query( $x_path );

		if ( ! $nodes || count( $nodes ) <= 0 ) {
			continue;
		}

		$node   = $nodes->item( 0 );
		$offset = wc_gzd_get_html_offset_after_dom_node( $html, $node, $finder );

		if ( false === $offset ) {
			continue;
		}

		$hook_html = wc_gzd_get_product_block_hook_html( $org_product, $hook_prefix . $location );

		if ( '' !== trim( $hook_html ) ) {
			$insertions[] = array(
				'offset' => $offset,
				'html'   => $hook_html,
			);
		}
	}

	if ( ! empty( $insertions ) ) {
		$html = \Vendidero\Germanized\Utilities\HtmlTagProcessor::insert_at_offsets( $html, $insertions );
	}

	return $html;
}

/**
 * Renders the output of a product block hook for a certain product.
 *
 * @param WC_Product $org_product
 * @param string $hook_name
 *
 * @return string
 */
function wc_gzd_get_product_block_hook_html( $org_product, $hook_name ) {
	global $product;

	ob_start();
	$old_product = false;

	if ( $product && is_a( $product, 'WC_Product' ) ) {
		$old_product = $product;
	}

	$product = $org_product;

	do_action( $hook_name );
	$hook_html = ob_get_clean();

	if ( $old_product ) {
		$product = $old_product;
	}

	return is_string( $hook_html ) ? $hook_html : '';
}

/**
 * Fallback for WordPress versions without WP_HTML_Tag_Processor: insert the hook output via DOM
 * and re-serialize the (hardened) document.
 *
 * @param string $html
 * @param string[] $x_paths
 * @param WC_Product $org_product
 * @param string $hook_prefix
 *
 * @return string
 */
function wc_gzd_register_hooks_in_product_block_html_via_dom( $html, $x_paths, $org_product, $hook_prefix ) {
	$dom = wc_gzd_get_dom_document( $html );

	if ( ! $dom ) {
		return $html;
	}

	$finder       = new DomXPath( $dom );
	$html_updated = false;

	foreach ( $x_paths as $location => $x_path ) {
		$nodes = $finder->query( $x_path );

		if ( ! $nodes || count( $nodes ) <= 0 ) {
			continue;
		}

		$node      = $nodes->item( 0 );
		$hook_html = wc_gzd_get_product_block_hook_html( $org_product, $hook_prefix . $location );

		if ( '' === trim( $hook_html ) ) {
			continue;
		}

		$tmp_dom = wc_gzd_get_dom_document( $hook_html );

		if ( $tmp_dom ) {
			$fragment = $node->ownerDocument->createDocumentFragment(); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase

			foreach ( $tmp_dom->childNodes as $child ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				$fragment->appendChild( $fragment->ownerDocument->importNode( $child, true ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			}

			if ( count( $fragment->childNodes ) > 0 ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				$node->parentNode->insertBefore( $fragment, $node->nextSibling ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				$html_updated = true;
			}
		}
	}

	if ( $html_updated ) {
		$new_html = wc_gzd_get_dom_document_html( $dom );

		if ( $new_html ) {
			$html = $new_html;
		}
	}

	return $html;
}

/**
 * Returns the byte offset within the original HTML string right after the element represented by a DOM node
 * (which has been located within a DOM loaded from that HTML) or false in case it could not be located reliably.
 *
 * The element is identified by its tag name, its exact class attribute and its occurrence among
 * elements sharing tag name and class attribute.
 *
 * @param string $html
 * @param DOMElement $node
 * @param DOMXPath $finder
 *
 * @return int|false
 */
function wc_gzd_get_html_offset_after_dom_node( $html, $node, $finder ) {
	if ( ! is_a( $node, 'DOMElement' ) || ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
		return false;
	}

	$tag_name   = strtolower( $node->nodeName ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
	$class_attr = $node->hasAttribute( 'class' ) ? wc_gzd_dom_document_restore_braces( $node->getAttribute( 'class' ) ) : null;
	$occurrence = 0;

	if ( ! preg_match( '/^[a-z][a-z0-9-]*$/', $tag_name ) ) {
		return false;
	}

	foreach ( $finder->query( '//' . $tag_name ) as $element ) {
		if ( $element->isSameNode( $node ) ) {
			break;
		}

		$element_class = $element->hasAttribute( 'class' ) ? wc_gzd_dom_document_restore_braces( $element->getAttribute( 'class' ) ) : null;

		if ( $element_class === $class_attr ) {
			++$occurrence;
		}
	}

	return \Vendidero\Germanized\Utilities\HtmlTagProcessor::get_element_end_offset( $html, $tag_name, $class_attr, $occurrence );
}

function wc_gzd_get_html_classes( $classes ) {
	if ( is_array( $classes ) ) {
		$classes = implode( ' ', array_map( 'esc_attr', $classes ) );
	}

	return $classes;
}

if ( ! function_exists( 'wc_gzd_wp_theme_get_element_class_name' ) ) {
	/**
	 * Given an element name, returns a class name.
	 *
	 * If the WP-related function is not defined, return empty string.
	 *
	 * @param string $element The name of the element.
	 *
	 * @return string
	 */
	function wc_gzd_wp_theme_get_element_class_name( $element ) {
		if ( function_exists( 'wc_wp_theme_get_element_class_name' ) ) {
			return wc_wp_theme_get_element_class_name( $element );
		} elseif ( function_exists( 'wp_theme_get_element_class_name' ) ) {
			return wp_theme_get_element_class_name( $element );
		}

		return '';
	}
}

function wc_gzd_base_country_supports_photovoltaic_system_vat_exempt() {
	$base_country    = wc_gzd_get_base_country();
	$supports_exempt = false;

	if ( in_array( $base_country, array( 'DE' ), true ) ) {
		$supports_exempt = true;
	} elseif ( \Vendidero\EUTaxHelper\Helper::is_eu_vat_country( $base_country ) && \Vendidero\EUTaxHelper\Helper::oss_procedure_is_enabled() ) {
		$supports_exempt = true;
	}

	return apply_filters( 'woocommerce_gzd_base_country_supports_photovoltaic_system_vat_exempt', $supports_exempt );
}

function wc_gzd_current_theme_is_fse_theme() {
	if ( function_exists( 'wp_is_block_theme' ) ) {
		return wp_is_block_theme();
	} elseif ( function_exists( 'wc_current_theme_is_fse_theme' ) ) {
		return wc_current_theme_is_fse_theme();
	} else {
		return false;
	}
}

function wc_gzd_has_checkout_block() {
	if ( is_callable( array( WC_Tracker::class, 'get_block_tracker_data' ) ) ) {
		$info = WC_Tracker::get_block_tracker_data( 'woocommerce/checkout', 'checkout' );

		if ( true === wc_string_to_bool( $info['page_contains_block'] ) ) {
			return true;
		}
	}

	return false;
}

function wc_gzd_get_photovoltaic_system_customer_location( $args = array() ) {
	$location = \Vendidero\EUTaxHelper\Helper::get_taxable_location();

	if ( empty( $args ) ) {
		if ( is_checkout() ) {
			$args = array(
				'country'  => WC_GZD_Checkout::instance()->get_checkout_value( 'shipping_country' ) ? WC_GZD_Checkout::instance()->get_checkout_value( 'shipping_country' ) : WC_GZD_Checkout::instance()->get_checkout_value( 'billing_country' ),
				'postcode' => WC_GZD_Checkout::instance()->get_checkout_value( 'shipping_postcode' ) ? WC_GZD_Checkout::instance()->get_checkout_value( 'shipping_postcode' ) : WC_GZD_Checkout::instance()->get_checkout_value( 'billing_postcode' ),
				'company'  => WC_GZD_Checkout::instance()->get_checkout_value( 'billing_company' ) ? WC_GZD_Checkout::instance()->get_checkout_value( 'billing_company' ) : WC_GZD_Checkout::instance()->get_checkout_value( 'shipping_company' ),
			);
		} else {
			$args = array(
				'country'  => $location[0],
				'postcode' => $location[2],
				'company'  => '',
			);
		}
	} else {
		$args = wp_parse_args(
			$args,
			array(
				'country'  => '',
				'postcode' => '',
				'company'  => '',
			)
		);
	}

	return $args;
}

function wc_gzd_customer_applies_for_photovoltaic_system_vat_exemption( $args = array() ) {
	$args                                   = wc_gzd_get_photovoltaic_system_customer_location( $args );
	$applies_for_photovoltaic_vat_exemption = false;
	$is_vat_exempt                          = WC()->customer && WC()->customer->is_vat_exempt();

	if ( ! $is_vat_exempt && ( empty( $args['company'] ) || apply_filters( 'woocommerce_gzd_allow_b2b_photovoltaic_system_vat_exemption', false ) ) ) {
		/**
		 * Allow VAT exemption for:
		 * - shipments to a country supporting photovoltaic exempts (from the base country or from another EU country which takes part in OSS procedure).
		 * - shipments inner EU if base country supports photovoltaic exempts and not taking part in OSS procedure
		 */
		if ( wc_gzd_base_country_supports_photovoltaic_system_vat_exempt() && wc_gzd_shipping_country_supports_photovoltaic_system_vat_exempt( $args['country'] ) && ! \Vendidero\EUTaxHelper\Helper::is_eu_vat_postcode_exemption( $args['country'], $args['postcode'] ) ) {
			$applies_for_photovoltaic_vat_exemption = true;
		} elseif ( ! \Vendidero\EUTaxHelper\Helper::oss_procedure_is_enabled() && wc_gzd_base_country_supports_photovoltaic_system_vat_exempt() && \Vendidero\EUTaxHelper\Helper::is_eu_vat_country( $args['country'], $args['postcode'] ) && wc_gzd_get_base_country() !== $args['country'] ) {
			$applies_for_photovoltaic_vat_exemption = true;
		}
	}

	return apply_filters( 'woocommerce_gzd_customer_applies_for_photovoltaic_system_vat_exemption', $applies_for_photovoltaic_vat_exemption, $args );
}

/**
 * @param $country
 *
 * @return boolean
 */
function wc_gzd_shipping_country_supports_photovoltaic_system_vat_exempt( $country ) {
	return apply_filters( 'woocommerce_gzd_shipping_country_supports_photovoltaic_system_vat_exempt', in_array( $country, array( 'DE' ), true ) );
}

function wc_gzd_remove_all_hooks( $hook, $priority = 10 ) {
	global $wp_filter;

	/**
	 * Remove the anonymous filter by its specific priority. In case the current
	 * priority matches the target priority (e.g. remove self) do not use the WP core's
	 * remove_all_filters as it contains a bug when called within the current priority.
	 *
	 * @see https://core.trac.wordpress.org/ticket/61263
	 */
	if ( isset( $wp_filter[ $hook ] ) && isset( $wp_filter[ $hook ]->callbacks[ $priority ] ) ) {
		$current_priority = $wp_filter[ $hook ]->current_priority();

		if ( $priority === $current_priority ) {
			array_pop( $wp_filter[ $hook ]->callbacks[ $priority ] );
		} else {
			remove_all_filters( $hook, $priority );
		}
	}
}

function wc_gzd_kses_post_svg( $html ) {
	$kses_post = wp_kses_allowed_html( 'post' );

	$svg_args = array(
		'svg'      => array(
			'class'           => true,
			'aria-hidden'     => true,
			'aria-labelledby' => true,
			'aria-label'      => true,
			'role'            => true,
			'xmlns'           => true,
			'xmlns:xlink'     => true,
			'width'           => true,
			'height'          => true,
			'viewbox'         => true,
			'text'            => true,
			'title'           => true,
		),
		'rect'     => array(
			'class'           => true,
			'width'           => true,
			'height'          => true,
			'fill'            => true,
			'rx'              => true,
			'ry'              => true,
			'opacity'         => true,
			'x'               => true,
			'y'               => true,
			'style'           => true,
			'shape-rendering' => true,
		),
		'line'     => array(
			'class'        => true,
			'x1'           => true,
			'y1'           => true,
			'x2'           => true,
			'y2'           => true,
			'stroke-width' => true,
			'stroke'       => true,
			'style'        => true,
		),
		'g'        => array(
			'fill'      => true,
			'id'        => true,
			'class'     => true,
			'style'     => true,
			'transform' => true,
		),
		'text'     => array(
			'x'         => true,
			'y'         => true,
			'class'     => true,
			'transform' => true,
			'style'     => true,
		),
		'tspan'    => array(
			'x' => true,
			'y' => true,
		),
		'title'    => array(
			'title' => true,
		),
		'polygon'  => array(
			'class'  => true,
			'points' => true,
			'style'  => true,
		),
		'circle'   => array(
			'cx'    => true,
			'cy'    => true,
			'r'     => true,
			'style' => true,
		),
		'path'     => array(
			'd'               => true,
			'fill'            => true,
			'class'           => true,
			'style'           => true,
			'fill-rule'       => true,
			'shape-rendering' => true,
			'opacity'         => true,

		),
		'clippath' => array(
			'id' => true,
		),
		'defs'     => array(),
		'style'    => array(),
	);

	$kses_post = array_merge( $kses_post, $svg_args );

	/**
	 * Add fallback support for WP < 6.9 for the popover attribute
	 */
	$kses_post['div'] = array_merge(
		isset( $kses_post['div'] ) ? $kses_post['div'] : array(),
		array(
			'popover' => true,
		)
	);

	/**
	 * Add fallback support for WP < 6.9 for missing svg inline styles
	 */
	add_filter(
		'safe_style_css',
		function ( $props ) {
			return array_merge(
				$props,
				array(
					'fill',
					'fill-opacity',
					'fill-rule',
					'stroke',
					'stroke-dasharray',
					'stroke-linecap',
					'stroke-linejoin',
					'stroke-miterlimit',
					'stroke-opacity',
					'stroke-width',
					'font-variation-settings',
					'shape-rendering',
				)
			);
		},
		9991
	);

	$html = wp_kses( $html, $kses_post );

	remove_all_filters( 'safe_style_css', 9991 );

	$html = str_replace( 'viewbox', 'viewBox', $html ); // Somehow WP does not handle viewBox attribute in the right way

	return $html;
}

function wc_gzd_shop_needs_eu_labels_by_default() {
	$base_country              = wc_gzd_get_base_country();
	$eu_countries              = WC()->countries ? WC()->countries->get_european_union_countries() : array();
	$is_eu_base_country        = WC()->countries ? in_array( $base_country, $eu_countries, true ) : ( 'CH' !== $base_country );
	$selling_to_eu_countries   = WC()->countries && is_callable( array( WC()->countries, 'get_allowed_countries' ) ) ? array_intersect( array_keys( WC()->countries->get_allowed_countries() ), WC()->countries->get_european_union_countries() ) : array();
	$profiler_data             = get_option( 'woocommerce_onboarding_profile', array() );
	$product_types             = isset( $profiler_data['product_types'] ) ? $profiler_data['product_types'] : array();
	$downloads_only            = array( 'downloads' ) === $product_types;
	$has_virtual_products_only = get_transient( 'wc_gzd_has_virtual_products_only' );

	if ( false === $has_virtual_products_only ) {
		if ( function_exists( 'wc_get_products' ) ) {
			$non_virtual_products = wc_get_products(
				array(
					'limit'   => 1,
					'virtual' => false,
					'status'  => 'publish',
					'return'  => 'ids',
				)
			);

			/**
			 * A shop without any (published) products, e.g. a fresh install, does not sell virtual products only.
			 */
			$has_products = ! empty( $non_virtual_products ) || ! empty(
				wc_get_products(
					array(
						'limit'  => 1,
						'status' => 'publish',
						'return' => 'ids',
					)
				)
			);

			$has_virtual_products_only = ( $has_products && empty( $non_virtual_products ) ) ? 'yes' : 'no';

			set_transient( 'wc_gzd_has_virtual_products_only', $has_virtual_products_only, DAY_IN_SECONDS );
		} else {
			$has_virtual_products_only = 'no';
		}
	}

	return ( $is_eu_base_country || ! empty( $selling_to_eu_countries ) ) && ! $downloads_only && ! wc_string_to_bool( $has_virtual_products_only );
}
