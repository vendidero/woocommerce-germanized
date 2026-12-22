<?php

use Vendidero\Germanized\Blocks\Products;

/**
 * Class Single_Product_Hook_Compatibility.
 *
 * Woo applies woocommerce_blocks_hook_compatibility_additional_data for every block rendered within a block-based
 * single product template - the shopmark hook data must only be built once per request (see #286).
 *
 * @package WooCommerce\Tests\Util
 */
class WC_GZD_Tests_Util_Single_Product_Hook_Compatibility extends WC_GZD_Unit_Test_Case {

	/**
	 * @var Products|null
	 */
	protected $products = null;

	/**
	 * Blocks are not loaded within the test environment - register the hook compatibility only.
	 */
	public function set_up() {
		parent::set_up();

		$reflection     = new ReflectionClass( Products::class );
		$this->products = $reflection->newInstanceWithoutConstructor();

		remove_all_filters( 'woocommerce_blocks_hook_compatibility_additional_data' );

		$method = $reflection->getMethod( 'register_single_product_hook_compatibility' );
		$method->setAccessible( true );
		$method->invoke( $this->products );
	}

	public function tear_down() {
		remove_all_filters( 'woocommerce_blocks_hook_compatibility_additional_data' );
		remove_action( 'added_option', array( $this->products, 'maybe_reset_single_product_hook_data' ) );
		remove_action( 'updated_option', array( $this->products, 'maybe_reset_single_product_hook_data' ) );
		remove_action( 'deleted_option', array( $this->products, 'maybe_reset_single_product_hook_data' ) );
		delete_option( 'woocommerce_gzd_display_single_product_unit_price_priority' );

		parent::tear_down();
	}

	protected function get_products() {
		return $this->products;
	}

	protected function find_hook_data( $data, $callback ) {
		foreach ( $data as $hook ) {
			if ( $callback === $hook['function'] ) {
				return $hook;
			}
		}

		return null;
	}

	public function test_additional_data_contains_shopmarks() {
		$data      = apply_filters( 'woocommerce_blocks_hook_compatibility_additional_data', array( array( 'hook' => 'foo', 'function' => 'bar', 'priority' => 10 ) ), 'SingleProductTemplateCompatibility' );
		$unit_hook = $this->find_hook_data( $data, 'woocommerce_gzd_template_single_price_unit' );

		$this->assertSame( array( 'hook' => 'foo', 'function' => 'bar', 'priority' => 10 ), $data[0] );
		$this->assertNotNull( $unit_hook );

		foreach ( $data as $hook ) {
			$this->assertNotContains( $hook['hook'], array( 'woocommerce_gzd_single_product_safety_information', 'woocommerce_product_additional_information' ) );
		}
	}

	public function test_shopmarks_are_built_once() {
		$calls  = 0;
		$filter = function ( $priority ) use ( &$calls ) {
			++$calls;
			return $priority;
		};

		$this->get_products()->reset_single_product_hook_data();
		add_filter( 'woocommerce_gzd_shopmark_single_product_unit_price_priority', $filter );

		for ( $i = 0; $i < 5; $i++ ) {
			apply_filters( 'woocommerce_blocks_hook_compatibility_additional_data', array(), 'SingleProductTemplateCompatibility' );
		}

		remove_filter( 'woocommerce_gzd_shopmark_single_product_unit_price_priority', $filter );

		$this->assertSame( 1, $calls );
	}

	public function test_cache_is_reset_on_option_update() {
		$this->get_products()->reset_single_product_hook_data();
		$this->get_products()->get_single_product_hook_data();

		update_option( 'woocommerce_gzd_display_single_product_unit_price_priority', 77 );

		$data      = apply_filters( 'woocommerce_blocks_hook_compatibility_additional_data', array(), 'SingleProductTemplateCompatibility' );
		$unit_hook = $this->find_hook_data( $data, 'woocommerce_gzd_template_single_price_unit' );

		$this->assertNotNull( $unit_hook );
		$this->assertEquals( 77, $unit_hook['priority'] );
	}
}
