<?php
namespace Vendidero\Germanized\Blocks;

use Vendidero\Germanized\Package;
use Vendidero\Germanized\PluginsHelper;

final class MiniCart {

	public function __construct() {
		$this->register_style();
		$this->register_integrations();
		$this->adjust_markup();
	}

	private function register_style() {
		/**
		 * Register the (iAPI) script module early as block themes render the template (incl. the mini cart) before
		 * wp_enqueue_scripts is fired.
		 */
		add_action(
			'init',
			function () {
				$assets = Package::container()->get( Assets::class );
				$assets->register_script_module( 'woocommerce-germanized/mini-cart', 'build/modules/mini-cart.js', array( self::get_cart_store_module_id() ) );
			},
			20
		);

		add_action(
			'wp_enqueue_scripts',
			function () {
				$assets = Package::container()->get( Assets::class );
				$assets->register_style( 'wc-gzd-blocks-mini-cart-frontend', $assets->get_block_asset_build_path( 'style-mini-cart', 'css' ) );
			}
		);

		add_filter(
			'render_block',
			function ( $content, $block ) {
				if ( ! empty( $block['blockName'] ) && 'woocommerce/mini-cart' === $block['blockName'] ) {
					wp_enqueue_style( 'wc-gzd-blocks-mini-cart-frontend' );
				}

				return $content;
			},
			5,
			2
		);
	}

	/**
	 * The script module containing the cart state of the (shared) woocommerce store. WooCommerce 10.4 - 11.3
	 * registers the cart store as a separate module (@woocommerce/stores/woocommerce/cart), as of WooCommerce 11.4
	 * the cart state is part of the base store module (@woocommerce/stores/woocommerce).
	 *
	 * @return string
	 */
	public static function get_cart_store_module_id() {
		$module_id = '@woocommerce/stores/woocommerce/cart';

		if ( defined( 'WC_VERSION' ) && version_compare( WC_VERSION, '11.4.0-dev', '>=' ) ) {
			$module_id = '@woocommerce/stores/woocommerce';
		}

		/**
		 * Filter the script module id of the WooCommerce cart store the mini cart notices depend on.
		 *
		 * @param string $module_id The script module id.
		 *
		 * @since 4.2.3
		 */
		return apply_filters( 'woocommerce_gzd_mini_cart_cart_store_module_id', $module_id );
	}

	private function adjust_markup() {
		add_filter(
			'render_block',
			function ( $content, $block ) {
				/**
				 * Whether to disable the (structural) adjustments applied to the WooCommerce (react) mini cart block.
				 *
				 * @param boolean Whether to disable the mini cart adjustments or not.
				 *
				 * @since 3.15.4
				 */
				if ( 'woocommerce/mini-cart' === $block['blockName'] && ! apply_filters( 'woocommerce_gzd_disable_mini_cart_block_adjustments', false ) ) {
					$blocks = '<div data-block-name="woocommerce-germanized/mini-cart-notices" class="wp-block-woocommerce-gzd-mini-cart-notices-block"></div>';

					$content = preg_replace( '/(<div data-block-name="woocommerce\/mini-cart-footer-block" class="wp-block-woocommerce-mini-cart-footer-block[\w\s-]*">)(.*)/', '$1' . $blocks . '$2', $content );
				}

				/**
				 * Support new iapi mini cart block
				 */
				if ( 'woocommerce/mini-cart-footer-block' === $block['blockName'] ) {
					$actions_wrapper = '<div class="wc-block-mini-cart__footer-actions">';
					$pos             = strpos( $content, $actions_wrapper );

					if ( false !== $pos ) {
						$content = substr_replace( $content, $this->get_interactive_notices_html(), $pos + strlen( $actions_wrapper ), 0 );
					}
				}

				return $content;
			},
			1000,
			2
		);
	}

	/**
	 * Notices for the Interactivity API (iAPI) mini cart (Woo >= 10.4). The notices are rendered server-side
	 * and shown/hidden on the client based on the (Store API) cart data of the shared woocommerce store,
	 * e.g. after adding items to or removing items from the cart.
	 *
	 * @see assets/js/modules/mini-cart/view.js
	 *
	 * @return string
	 */
	private function get_interactive_notices_html() {
		$is_small_business             = wc_gzd_is_small_business();
		$tax_notice_enabled            = apply_filters( 'woocommerce_gzd_show_mini_cart_totals_tax_notice', ! $is_small_business );
		$force_tax_notice              = false;
		$shipping_costs_notice         = wc_gzd_get_shipping_costs_text();
		$shipping_costs_notice_enabled = ! empty( $shipping_costs_notice );
		$cart                          = wc()->cart;
		$tax_notice                    = ( ! $cart || $cart->display_prices_including_tax() ) ? __( 'incl. VAT', 'woocommerce-germanized' ) : __( 'excl. VAT', 'woocommerce-germanized' );
		$small_business_notice         = '';

		if ( $is_small_business ) {
			$small_business_notice = wp_strip_all_tags( wc_get_template_html( 'global/small-business-info.php' ) );

			if ( apply_filters( 'woocommerce_gzd_small_business_show_total_vat_notice', false ) ) {
				$tax_notice_enabled = true;
				$force_tax_notice   = true;
				$tax_notice         = __( 'incl. VAT', 'woocommerce-germanized' );
			}
		}

		$show_tax_notice            = $tax_notice_enabled && ( $force_tax_notice || ( $cart && $cart->get_total_tax() > 0 ) );
		$show_shipping_costs_notice = $shipping_costs_notice_enabled && $cart && woocommerce_gzd_mini_cart_show_shipping_costs_notice();
		$namespace                  = 'woocommerce-germanized/mini-cart';

		wp_interactivity_config(
			$namespace,
			array(
				'taxNoticeEnabled'               => (bool) $tax_notice_enabled,
				'forceTaxNotice'                 => (bool) $force_tax_notice,
				'shippingCostsNoticeEnabled'     => (bool) $shipping_costs_notice_enabled,
				'initialShowTaxNotice'           => (bool) $show_tax_notice,
				'initialShowShippingCostsNotice' => (bool) $show_shipping_costs_notice,
			)
		);

		wp_interactivity_state(
			$namespace,
			array(
				'showTaxNotice'           => (bool) $show_tax_notice,
				'showShippingCostsNotice' => (bool) $show_shipping_costs_notice,
			)
		);

		if ( function_exists( 'wp_enqueue_script_module' ) ) {
			wp_enqueue_script_module( $namespace );
		}

		$notice_html = '';

		if ( ! empty( $small_business_notice ) ) {
			$notice_html .= '<div class="wc-gzd-block-mini-cart-notices__notice wc-gzd-block-mini-cart-notices__small-business-notice">' . wp_kses_post( $small_business_notice ) . '</div>';
		}

		$notice_html .= '<div class="wc-gzd-block-mini-cart-notices__notice-wrap">';

		if ( $tax_notice_enabled ) {
			$notice_html .= '<div class="wc-gzd-block-mini-cart-notices__notice wc-gzd-block-mini-cart-notices__tax-notice" data-wp-bind--hidden="!state.showTaxNotice"' . ( $show_tax_notice ? '' : ' hidden' ) . '>' . wp_kses_post( $tax_notice ) . '</div>';
		}

		if ( $shipping_costs_notice_enabled ) {
			$notice_html .= '<div class="wc-gzd-block-mini-cart-notices__notice wc-gzd-block-mini-cart-notices__shipping-notice" data-wp-bind--hidden="!state.showShippingCostsNotice"' . ( $show_shipping_costs_notice ? '' : ' hidden' ) . '>' . wp_kses_post( $shipping_costs_notice ) . '</div>';
		}

		$notice_html .= '</div>';

		return '<div class="wc-gzd-block-mini-cart-notices" data-wp-interactive="' . esc_attr( $namespace ) . '">' . $notice_html . '</div>';
	}

	private function register_integrations() {
		add_action(
			'woocommerce_blocks_mini-cart_block_registration',
			function ( $integration_registry ) {
				$woo_version = PluginsHelper::get_plugin_version( 'woocommerce' );

				/**
				 * Woo mini cart interactivity api is the default since 10.4. Do only register fallback react
				 * implementation for Woo < 10.4.
				 */
				if ( version_compare( $woo_version, '10.4', '<' ) ) {
					$integration_registry->register( new \Vendidero\Germanized\Blocks\Integrations\MiniCart() );
				}
			}
		);
	}
}
