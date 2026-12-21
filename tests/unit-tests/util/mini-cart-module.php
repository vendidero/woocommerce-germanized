<?php

/**
 * Class Mini_Cart_Module.
 *
 * The mini cart notices script module depends on the WooCommerce cart store module which has been renamed
 * (WooCommerce 10.4 - 11.3: @woocommerce/stores/woocommerce/cart, 11.4+: @woocommerce/stores/woocommerce).
 *
 * @package WooCommerce\Tests\Util
 */
class WC_GZD_Tests_Util_Mini_Cart_Module extends WC_GZD_Unit_Test_Case {

	public function test_cart_store_module_is_registered_by_woocommerce() {
		$assets_file = WP_PLUGIN_DIR . '/woocommerce/assets/client/blocks/interactivity-blocks-frontend-assets.php';

		if ( ! file_exists( $assets_file ) || version_compare( WC_VERSION, '10.4.0', '<' ) ) {
			$this->markTestSkipped( 'WooCommerce version without the Interactivity API mini cart.' );
		}

		$module_id = \Vendidero\Germanized\Blocks\MiniCart::get_cart_store_module_id();
		$modules   = include $assets_file;

		$this->assertIsArray( $modules );
		$this->assertArrayHasKey( $module_id . '.js', $modules, sprintf( 'WooCommerce %s does not register the %s script module.', WC_VERSION, $module_id ) );
	}

	public function test_cart_store_module_id_is_filterable() {
		$filter = function () {
			return '@custom/cart';
		};

		add_filter( 'woocommerce_gzd_mini_cart_cart_store_module_id', $filter );
		$module_id = \Vendidero\Germanized\Blocks\MiniCart::get_cart_store_module_id();
		remove_filter( 'woocommerce_gzd_mini_cart_cart_store_module_id', $filter );

		$this->assertSame( '@custom/cart', $module_id );
	}
}
