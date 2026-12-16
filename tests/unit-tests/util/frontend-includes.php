<?php

/**
 * Frontend hooks (wc-gzd-template-hooks.php) are deferred until the Pro version has been loaded.
 * An active Pro version which is not loaded (e.g. outdated and incompatible) must not prevent including them.
 */
class WC_GZD_Frontend_Includes_Test extends WC_GZD_Unit_Test_Case {

	private $original_active_plugins = null;

	public function setUp(): void {
		parent::setUp();

		$property = new ReflectionProperty( '\Vendidero\Germanized\PluginsHelper', 'active_plugins' );
		$property->setAccessible( true );

		$this->original_active_plugins = $property->getValue();
	}

	public function tearDown(): void {
		$this->set_active_plugins( $this->original_active_plugins );

		remove_action( 'woocommerce_gzdp_loaded', array( WC_germanized(), 'frontend_includes' ), 5 );
		remove_action( 'plugins_loaded', array( WC_germanized(), 'frontend_includes_without_pro' ), PHP_INT_MAX );

		parent::tearDown();
	}

	private function set_active_plugins( $plugins ) {
		$property = new ReflectionProperty( '\Vendidero\Germanized\PluginsHelper', 'active_plugins' );
		$property->setAccessible( true );
		$property->setValue( null, $plugins );
	}

	private function activate_pro() {
		$this->set_active_plugins( array( 'woocommerce/woocommerce.php', 'woocommerce-germanized/woocommerce-germanized.php', 'woocommerce-germanized-pro/woocommerce-germanized-pro.php' ) );
	}

	public function test_without_pro_includes_directly() {
		$this->set_active_plugins( array( 'woocommerce/woocommerce.php', 'woocommerce-germanized/woocommerce-germanized.php' ) );

		WC_germanized()->maybe_frontend_includes();

		$this->assertFalse( WC_germanized()->is_pro() );
		$this->assertFalse( has_action( 'woocommerce_gzdp_loaded', array( WC_germanized(), 'frontend_includes' ) ) );
		$this->assertFalse( has_action( 'plugins_loaded', array( WC_germanized(), 'frontend_includes_without_pro' ) ) );
	}

	/**
	 * Pro is loaded during plugins_loaded: wait for it but register a fallback in case it does not load.
	 */
	public function test_active_pro_waits_for_pro_with_fallback() {
		global $wp_current_filter;

		$this->activate_pro();
		$this->assertTrue( WC_germanized()->is_pro() );
		$this->assertSame( 0, did_action( 'woocommerce_gzdp_loaded' ) );

		$wp_current_filter[] = 'plugins_loaded';

		try {
			WC_germanized()->maybe_frontend_includes();
		} finally {
			array_pop( $wp_current_filter );
		}

		$this->assertSame( 5, has_action( 'woocommerce_gzdp_loaded', array( WC_germanized(), 'frontend_includes' ) ) );
		$this->assertSame( PHP_INT_MAX, has_action( 'plugins_loaded', array( WC_germanized(), 'frontend_includes_without_pro' ) ) );
	}

	/**
	 * In case plugins_loaded has finished without Pro being loaded, the frontend hooks are included right away
	 * instead of waiting for an action which will never fire.
	 */
	public function test_active_pro_not_loaded_after_plugins_loaded_does_not_wait() {
		$this->activate_pro();
		$this->assertGreaterThan( 0, did_action( 'plugins_loaded' ) );
		$this->assertFalse( doing_action( 'plugins_loaded' ) );

		WC_germanized()->maybe_frontend_includes();

		$this->assertFalse( has_action( 'plugins_loaded', array( WC_germanized(), 'frontend_includes_without_pro' ) ) );
	}
}
