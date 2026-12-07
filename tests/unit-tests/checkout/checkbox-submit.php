<?php

/**
 * Legal checkbox values submitted with the (classic) checkout form.
 */
class WC_GZD_Tests_Checkout_Checkbox_Submit extends WC_GZD_Unit_Test_Case {

	public function setUp(): void {
		parent::setUp();

		WC_GZD_Legal_Checkbox_Manager::instance()->do_register_action();
		$this->reset_checkout_data();
	}

	public function tearDown(): void {
		$_POST = array();
		$this->reset_checkout_data();

		parent::tearDown();
	}

	protected function reset_checkout_data() {
		$cache = new ReflectionProperty( WC_GZD_Checkout::class, 'checkout_data' );
		$cache->setAccessible( true );
		$cache->setValue( WC_GZD_Checkout::instance(), null );
	}

	protected function submit_checkout( $nonce_field ) {
		$_POST = array(
			$nonce_field  => wp_create_nonce( 'woocommerce-process_checkout' ),
			'legal'       => '1',
			'legal-field' => '1',
		);
	}

	public function test_checkbox_checked_with_checkout_nonce() {
		$this->submit_checkout( 'woocommerce-process-checkout-nonce' );

		$this->assertTrue( WC_GZD_Checkout::instance()->checkbox_is_checked( 'terms' ) );
	}

	/**
	 * WooCommerce accepts the legacy _wpnonce field name (e.g. outdated payment.php theme overrides or the
	 * Germanized order submit template in case the payment fragment is missing) too.
	 */
	public function test_checkbox_checked_with_legacy_nonce_within_checkout_process() {
		$this->submit_checkout( '_wpnonce' );

		do_action( 'woocommerce_checkout_process' );

		$this->assertTrue( WC_GZD_Checkout::instance()->checkbox_is_checked( 'terms' ) );
	}

	public function test_checkbox_not_checked_without_checkout_submit() {
		$_POST = array(
			'legal'       => '1',
			'legal-field' => '1',
		);

		$this->assertFalse( WC_GZD_Checkout::instance()->checkbox_is_checked( 'terms' ) );
	}
}
