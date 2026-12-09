<?php

defined( 'ABSPATH' ) || exit;

/**
 * WPML Helper
 *
 * Specific configuration for WPML
 *
 * @class        WC_GZD_WPML_Helper
 * @category    Class
 * @author        vendidero
 */
class WC_GZD_Compatibility_WooCommerce_Subscriptions extends WC_GZD_Compatibility {

	public static function get_name() {
		return 'WooCommerce Subscriptions';
	}

	public static function get_path() {
		return 'woocommerce-subscriptions/woocommerce-subscriptions.php';
	}

	public static function get_version_data() {
		return static::parse_version_data(
			array(
				'version'           => get_option( 'woocommerce_subscriptions_active_version', '1.0.0' ),
				'requires_at_least' => '2.0',
			)
		);
	}

	public function load() {
		$wcs_core_version = '1.0.0';

		if ( class_exists( 'WC_Subscriptions_Core_Plugin' ) && is_callable( array( WC_Subscriptions_Core_Plugin::instance(), 'get_library_version' ) ) ) {
			$wcs_core_version = WC_Subscriptions_Core_Plugin::instance()->get_library_version();
		}

		add_filter( 'wcs_cart_totals_order_total_html', array( $this, 'set_tax_notice' ), 50, 2 );
		add_filter( 'woocommerce_gzd_product_classname', array( $this, 'product_classname' ), 10, 2 );
		add_filter(
			'woocommerce_gzd_product_types_supporting_unit_prices',
			array(
				$this,
				'enable_unit_prices',
			),
			10,
			1
		);

		add_filter( 'woocommerce_gzd_replace_email_title_for_textdomain', array( $this, 'replace_email_titles' ), 10, 2 );

		/**
		 * Subscriptions recalculates the cart total amount by summing up
		 * all total amounts (including rounded shipping amount). That may lead to
		 * rounding issues when the split tax option is enabled.
		 */
		add_filter( 'woocommerce_subscriptions_calculated_total', array( $this, 'adjust_subscription_rounded_shipping' ), 100, 1 );

		if ( version_compare( $wcs_core_version, '5.2.0', '>=' ) ) {
			add_filter( 'wc_subscriptions_renewal_order_data', array( $this, 'exclude_meta' ), 10 );
		} else {
			add_filter( 'wcs_renewal_order_meta', array( $this, 'exclude_meta' ), 10 );
		}

		add_filter( 'woocommerce_gzd_enable_force_pay_order', array( $this, 'stop_forced_redirect' ), 10, 2 );
		add_filter( 'wcs_place_subscription_order_text', array( $this, 'override_order_button_text' ), 10 );

		add_filter( 'woocommerce_gzd_customer_double_opt_in_supported_user_roles', array( $this, 'register_doi_role' ) );
	}

	/**
	 * SEPA direct debit: Support automatic renewals and payment method changes.
	 * Register the hooks early as payment gateways may be loaded before init.
	 */
	public function after_plugins_loaded() {
		add_filter( 'woocommerce_gzd_direct_debit_supports', array( $this, 'direct_debit_supports' ) );
		add_filter( 'woocommerce_gzd_direct_debit_order_mandate_type', array( $this, 'direct_debit_order_mandate_type' ), 10, 2 );
		add_filter( 'woocommerce_gzd_direct_debit_checkout_mandate_type', array( $this, 'direct_debit_checkout_mandate_type' ), 10, 2 );
		add_filter( 'woocommerce_gzd_direct_debit_ajax_url', array( $this, 'direct_debit_ajax_url' ) );
		add_filter( 'woocommerce_gzd_direct_debit_is_payment_method_change', array( $this, 'direct_debit_is_payment_method_change' ), 10, 2 );
		add_filter( 'woocommerce_gzd_direct_debit_order_mandate_id', array( $this, 'direct_debit_subscription_mandate_id' ), 10, 2 );
		add_action( 'woocommerce_subscription_payment_method_updated_to_direct-debit', array( $this, 'direct_debit_payment_method_updated' ), 10, 1 );
		add_action( 'woocommerce_gzd_direct_debit_order_data_updated', array( $this, 'direct_debit_sync_subscriptions' ), 10, 1 );
		add_action( 'woocommerce_gzd_direct_debit_validate_fields', array( $this, 'direct_debit_validate_change_payment_method' ) );
		add_action( 'woocommerce_subscriptions_change_payment_before_submit', array( $this, 'direct_debit_render_change_payment_method_checkbox' ) );
		add_action( 'woocommerce_scheduled_subscription_payment_direct-debit', array( $this, 'direct_debit_process_renewal' ), 10, 2 );
		add_filter( 'woocommerce_subscription_payment_meta', array( $this, 'direct_debit_payment_meta' ), 10, 2 );
	}

	/**
	 * @return WC_GZD_Gateway_Direct_Debit|false
	 */
	protected function get_direct_debit_gateway() {
		if ( ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
			return false;
		}

		$gateways = WC()->payment_gateways()->payment_gateways();

		return isset( $gateways['direct-debit'] ) && is_a( $gateways['direct-debit'], 'WC_GZD_Gateway_Direct_Debit' ) ? $gateways['direct-debit'] : false;
	}

	public function direct_debit_supports( $supports ) {
		return array_unique(
			array_merge(
				$supports,
				array(
					'subscriptions',
					'subscription_cancellation',
					'subscription_suspension',
					'subscription_reactivation',
					'subscription_amount_changes',
					'subscription_date_changes',
					'subscription_payment_method_change',
					'subscription_payment_method_change_customer',
					'subscription_payment_method_change_admin',
					'multiple_subscriptions',
				)
			)
		);
	}

	/**
	 * @param WC_Order|false $order
	 *
	 * @return bool
	 */
	protected function is_subscription_related_order( $order ) {
		if ( ! $order || ! function_exists( 'wcs_is_subscription' ) ) {
			return false;
		}

		return wcs_is_subscription( $order ) || wcs_order_contains_subscription( $order, 'any' );
	}

	/**
	 * Mandates issued for subscriptions (or orders containing subscriptions) are recurring mandates.
	 *
	 * @param string $mandate_type
	 * @param WC_Order $order
	 *
	 * @return string
	 */
	public function direct_debit_order_mandate_type( $mandate_type, $order ) {
		if ( $this->is_subscription_related_order( $order ) ) {
			$mandate_type = \Digitick\Sepa\PaymentInformation::S_RECURRING;
		}

		return $mandate_type;
	}

	public function direct_debit_checkout_mandate_type( $mandate_type, $order ) {
		$is_recurring = false;

		if ( $order ) {
			$is_recurring = $this->is_subscription_related_order( $order );
		} elseif ( isset( $_REQUEST['subscription_payment_change'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$is_recurring = true;
		} elseif ( class_exists( 'WC_Subscriptions_Cart' ) && is_callable( array( 'WC_Subscriptions_Cart', 'cart_contains_subscription' ) ) && WC()->cart ) {
			$is_recurring = WC_Subscriptions_Cart::cart_contains_subscription();
		}

		if ( $is_recurring ) {
			$mandate_type = \Digitick\Sepa\PaymentInformation::S_RECURRING;
		}

		return $mandate_type;
	}

	public function direct_debit_ajax_url( $url ) {
		if ( isset( $_GET['change_payment_method'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$url = add_query_arg( array( 'subscription_payment_change' => 1 ), $url );
		}

		return $url;
	}

	/**
	 * Subscriptions calls process_payment() with the subscription id in case the customer changes
	 * the payment method of a subscription.
	 *
	 * @param bool $is_change
	 * @param WC_Order $order
	 *
	 * @return bool
	 */
	public function direct_debit_is_payment_method_change( $is_change, $order ) {
		if ( function_exists( 'wcs_is_subscription' ) && wcs_is_subscription( $order ) ) {
			$is_change = true;
		}

		return $is_change;
	}

	/**
	 * Issues a new mandate id for a subscription, e.g. after the customer changed the account data.
	 * Using the existing mandate id with different account data would require a mandate amendment.
	 *
	 * @param WC_Subscription $subscription
	 *
	 * @return string The new mandate id or an empty string in case mandate ids are not generated automatically.
	 */
	protected function get_new_subscription_mandate_id( $subscription ) {
		if ( ! $gateway = $this->get_direct_debit_gateway() ) {
			return '';
		}

		$revision = absint( $subscription->get_meta( '_direct_debit_mandate_revision' ) ) + 1;
		$subscription->update_meta_data( '_direct_debit_mandate_revision', $revision );

		return $gateway->generate_mandate_id_by_reference( $subscription->get_order_number() . ( $revision > 1 ? '-' . $revision : '' ) );
	}

	/**
	 * The customer issued a new mandate for a subscription (payment method change).
	 *
	 * @param string $mandate_id
	 * @param WC_Order $order
	 *
	 * @return string
	 */
	public function direct_debit_subscription_mandate_id( $mandate_id, $order ) {
		if ( function_exists( 'wcs_is_subscription' ) && wcs_is_subscription( $order ) ) {
			$mandate_id = $this->get_new_subscription_mandate_id( $order );
		}

		return $mandate_id;
	}

	/**
	 * In case the customer applies the new account data to all of the subscriptions, each subscription
	 * receives the new account data (via the payment meta) and needs a new mandate id too. The subscription
	 * the customer is changing the payment method for is handled within process_payment().
	 *
	 * @param WC_Subscription $subscription
	 */
	public function direct_debit_payment_method_updated( $subscription ) {
		if ( ! $this->is_change_payment_method_request() ) {
			return;
		}

		$changing_id = isset( $_POST['woocommerce_change_payment'] ) ? absint( wp_unslash( $_POST['woocommerce_change_payment'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing

		if ( $subscription->get_id() === $changing_id ) {
			return;
		}

		$subscription->update_meta_data( '_direct_debit_mandate_id', $this->get_new_subscription_mandate_id( $subscription ) );
		$subscription->save();
	}

	/**
	 * Make sure the account data and mandate are stored within the subscriptions of an order
	 * as Subscriptions may have created the subscriptions before the direct debit data
	 * has been stored (e.g. within the checkout block).
	 *
	 * @param WC_Order $order
	 */
	public function direct_debit_sync_subscriptions( $order ) {
		if ( ! function_exists( 'wcs_get_subscriptions_for_order' ) || wcs_is_subscription( $order ) || ! $order->get_id() ) {
			return;
		}

		if ( ! $gateway = $this->get_direct_debit_gateway() ) {
			return;
		}

		foreach ( wcs_get_subscriptions_for_order( $order, array( 'order_type' => array( 'parent' ) ) ) as $subscription ) {
			if ( $subscription->get_payment_method() !== $gateway->id ) {
				continue;
			}

			$gateway->copy_order_data( $order, $subscription );
			$subscription->save();
		}
	}

	protected function is_change_payment_method_request() {
		return isset( $_POST['woocommerce_change_payment'], $_POST['payment_method'] ) && 'direct-debit' === wc_clean( wp_unslash( $_POST['payment_method'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}

	public function direct_debit_render_change_payment_method_checkbox() {
		if ( $checkbox = wc_gzd_get_legal_checkbox( 'sepa' ) ) {
			if ( $checkbox->is_enabled() ) {
				$checkbox->render();
			}
		}
	}

	public function direct_debit_validate_change_payment_method() {
		if ( ! $this->is_change_payment_method_request() ) {
			return;
		}

		if ( $checkbox = wc_gzd_get_legal_checkbox( 'sepa' ) ) {
			if ( $checkbox->is_enabled() && empty( $_POST['direct_debit_legal'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
				wc_add_notice( $checkbox->get_error_message(), 'error' );
			}
		}
	}

	/**
	 * Expose the account data and mandate as subscription payment meta (frontend only) to allow
	 * Subscriptions to apply a new payment method to all the customer's subscriptions.
	 * Within the admin the data is edited within the SEPA section of the subscription.
	 *
	 * @param array $payment_meta
	 * @param WC_Subscription $subscription
	 *
	 * @return array
	 */
	public function direct_debit_payment_meta( $payment_meta, $subscription ) {
		if ( is_admin() ) {
			return $payment_meta;
		}

		if ( ! $gateway = $this->get_direct_debit_gateway() ) {
			return $payment_meta;
		}

		$meta = array();

		foreach ( array_diff( $gateway->get_order_meta_keys(), array( '_direct_debit_mandate_id' ) ) as $meta_key ) {
			$meta[ $meta_key ] = array(
				'value' => $subscription->get_meta( $meta_key ),
				'label' => $meta_key,
			);
		}

		$payment_meta[ $gateway->id ] = array(
			'post_meta' => $meta,
		);

		return $payment_meta;
	}

	/**
	 * Automatic renewal: The renewal order contains the account data and mandate of the subscription.
	 * The renewal receives the default direct debit order status and is included within the SEPA XML export.
	 *
	 * @param float $amount
	 * @param WC_Order $renewal_order
	 */
	public function direct_debit_process_renewal( $amount, $renewal_order ) {
		if ( ! $gateway = $this->get_direct_debit_gateway() ) {
			return;
		}

		if ( empty( $renewal_order->get_meta( '_direct_debit_iban' ) ) ) {
			$renewal_order->update_status( 'failed', __( 'SEPA account data is missing.', 'woocommerce-germanized' ) );
			return;
		}

		$mandate_type = $gateway->get_mandate_type( $renewal_order );

		if ( in_array( $mandate_type, array( \Digitick\Sepa\PaymentInformation::S_ONEOFF, \Digitick\Sepa\PaymentInformation::S_FIRST ), true ) ) {
			/**
			 * Filter to adjust the mandate type used for subscription renewals.
			 *
			 * @param string $mandate_type The mandate type.
			 * @param WC_Order $renewal_order The renewal order.
			 *
			 * @since 4.2.2
			 */
			$renewal_order->update_meta_data( '_direct_debit_mandate_type', apply_filters( 'woocommerce_gzd_direct_debit_renewal_mandate_type', \Digitick\Sepa\PaymentInformation::S_RECURRING, $renewal_order ) );
		}

		/**
		 * Renewals are debited based on the mandate of the subscription (copied to the renewal). Without
		 * a mandate id (e.g. in case mandate ids are not generated automatically and the customer has issued a new mandate)
		 * the renewal cannot be debited until the mandate id has been added manually.
		 */
		if ( empty( $renewal_order->get_meta( '_direct_debit_mandate_id' ) ) ) {
			$renewal_order->update_status( 'on-hold', __( 'The SEPA mandate reference is missing. Please add the mandate reference to this renewal and the subscription before exporting the direct debit.', 'woocommerce-germanized' ) );
			return;
		}

		/**
		 * The renewal is debited based on the existing mandate and receives the
		 * default direct debit order status (on-hold or paid), see the gateway's order status setting.
		 * On-hold renewals suspend the subscription until the payment has been confirmed.
		 */
		$gateway->update_order_status( $renewal_order );
	}

	public function register_doi_role( $user_roles ) {
		$user_roles[] = 'subscriber';

		return $user_roles;
	}

	public function override_order_button_text( $text ) {
		if ( apply_filters( 'woocommerce_gzd_override_subscriptions_signup_button_text', true ) ) {
			$text = get_option( 'woocommerce_gzd_order_submit_btn_text', __( 'Buy Now', 'woocommerce-germanized' ) );
		}

		return $text;
	}

	public function replace_email_titles( $replace_title, $textdomain ) {
		if ( 'woocommerce-subscriptions' === $textdomain ) {
			$replace_title = true;
		}

		return $replace_title;
	}

	public function stop_forced_redirect( $redirect, $order ) {
		/**
		 * Woo Subscription specific payment method change flag.
		 * Always allow changing payment method for subscriptions.
		 */
		if ( isset( $_GET['change_payment_method'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$redirect = false;
		}

		return $redirect;
	}

	public function exclude_meta( $meta ) {
		$excluded = array( '_dhl_services', '_direct_debit_paid_automatically', '_direct_debit_exported', '_direct_debit_exported_date' );

		foreach ( $meta as $index => $meta_data ) {
			if ( ! empty( $meta_data['meta_key'] ) && in_array( $meta_data['meta_key'], $excluded, true ) ) {
				unset( $meta[ $index ] );
			}
		}

		return $meta;
	}

	public function adjust_subscription_rounded_shipping( $total ) {
		if ( ! wc_gzd_enable_additional_costs_split_tax_calculation() && ! wc_gzd_calculate_additional_costs_taxes_based_on_main_service() ) {
			return $total;
		}

		$shipping_methods = WC()->cart->calculate_shipping();
		$shipping_total   = wc_format_decimal( array_sum( wp_list_pluck( $shipping_methods, 'cost' ) ) );
		$total            = max( 0, round( WC()->cart->cart_contents_total + WC()->cart->tax_total + WC()->cart->shipping_tax_total + (float) $shipping_total + WC()->cart->fee_total, WC()->cart->dp ) );

		return $total;
	}

	public function enable_unit_prices( $types ) {
		$types[] = 'subscription';
		$types[] = 'variable-subscription';

		return $types;
	}

	public function product_classname( $classname, $type ) {
		if ( 'variable-subscription' === $type ) {
			return 'WC_GZD_Product_Variable';
		} elseif ( 'subscription_variation' === $type ) {
			return 'WC_GZD_Product_Variation';
		}

		return $classname;
	}

	public function set_tax_notice( $price, $cart ) {
		/**
		 * Filter that allows disabling tax notice for subscription cart prices.
		 *
		 * @param bool $disable Whether to disable tax notice for subscription price or not.
		 *
		 * @since 2.0.0
		 *
		 */
		if ( ! apply_filters( 'woocommerce_gzd_show_tax_for_cart_subscription_price', true ) ) {
			return $price;
		}

		// Tax for inclusive prices
		if ( 'yes' === get_option( 'woocommerce_calc_taxes' ) && 'incl' === wc_gzd_get_cart_tax_display_mode( $cart ) ) {
			$tax_array = wc_gzd_get_cart_taxes( $cart );
			ob_start();
			echo wp_kses_post( $price );

			if ( ! empty( $tax_array ) ) {
				$count = 0;
				foreach ( $tax_array as $tax ) {
					++$count;
					$label = wc_gzd_get_tax_rate_label( $tax['tax']->rate );
					?>
					<small class="wc-gzd-recurring-tax-total">
						<span class="wc-gzd-recurring-tax-total-label"><?php echo wp_kses_post( $label ); ?>:</span>
						<span class="wc-gzd-recurring-tax-total-amount"><?php echo wc_price( $tax['amount'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					</small>
					<?php
				}
			}

			$price = ob_get_clean();
		}

		return $price;
	}
}
