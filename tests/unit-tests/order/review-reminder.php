<?php

/**
 * Review reminder consent (incl. withdrawal via the opt-out link).
 */
class WC_GZD_Tests_Order_Review_Reminder extends WC_GZD_Unit_Test_Case {

	public function setUp(): void {
		parent::setUp();

		WC_GZD_Legal_Checkbox_Manager::instance()->do_register_action();
		wc_gzd_get_legal_checkbox( 'review_reminder' )->set_is_enabled( true );
	}

	public function tearDown(): void {
		$_GET = array();

		parent::tearDown();
	}

	protected function create_order( $meta = array() ) {
		$order = wc_create_order();

		foreach ( $meta as $key => $value ) {
			$order->update_meta_data( $key, $value );
		}

		$order->save();

		return wc_get_order( $order->get_id() );
	}

	protected function should_send( $order ) {
		return (bool) apply_filters( 'woocommerce_should_send_review_request', true, $order );
	}

	public function test_consent_stored_by_germanized() {
		$this->assertTrue( $this->should_send( $this->create_order( array( '_review_reminder_opted_in' => 'yes' ) ) ) );
		$this->assertFalse( $this->should_send( $this->create_order( array( '_review_reminder_opted_in' => 'no' ) ) ) );
		$this->assertFalse( $this->should_send( $this->create_order() ) );
	}

	public function test_consent_stored_by_germanized_pro() {
		$this->assertTrue( $this->should_send( $this->create_order( array( '_checkbox_review_reminder' => 'yes' ) ) ) );
		$this->assertFalse( $this->should_send( $this->create_order( array( '_checkbox_review_reminder' => 'no' ) ) ) );
	}

	public function test_review_request_unaffected_in_case_checkbox_is_disabled() {
		wc_gzd_get_legal_checkbox( 'review_reminder' )->set_is_enabled( false );

		$this->assertTrue( $this->should_send( $this->create_order() ) );
	}

	public function test_withdraw_consent_stored_by_germanized() {
		$order = $this->create_order( array( '_review_reminder_opted_in' => 'yes' ) );

		WC_GZD_Legal_Checkbox_Manager::instance()->withdraw_review_reminder_consent( $order );

		$this->assertFalse( $this->should_send( wc_get_order( $order->get_id() ) ) );
	}

	/**
	 * Germanized Pro stores the consent within _checkbox_review_reminder (besides _review_reminder_opted_in)
	 * which takes precedence while reading the consent.
	 */
	public function test_withdraw_consent_stored_by_germanized_pro() {
		$order = $this->create_order(
			array(
				'_review_reminder_opted_in' => 'yes',
				'_checkbox_review_reminder' => 'yes',
			)
		);

		$this->assertTrue( $this->should_send( $order ) );

		WC_GZD_Legal_Checkbox_Manager::instance()->withdraw_review_reminder_consent( $order );

		$order = wc_get_order( $order->get_id() );

		$this->assertFalse( $this->should_send( $order ) );
		$this->assertFalse( WC_GZD_Legal_Checkbox_Manager::instance()->is_checked( 'review_reminder', $order ) );
	}

	public function test_withdraw_fires_action() {
		$order = $this->create_order( array( '_checkbox_review_reminder' => 'yes' ) );
		$fired = did_action( 'woocommerce_gzd_review_reminder_consent_withdrawn' );

		WC_GZD_Legal_Checkbox_Manager::instance()->withdraw_review_reminder_consent( $order );

		$this->assertSame( $fired + 1, did_action( 'woocommerce_gzd_review_reminder_consent_withdrawn' ) );
	}

	public function test_opt_out_link_with_invalid_order_key_keeps_consent() {
		$order = $this->create_order( array( '_checkbox_review_reminder' => 'yes' ) );

		$_GET = array(
			'cancel_review_reminder' => 'wc_order_invalid',
			'order_id'               => $order->get_id(),
		);

		WC_GZD_Legal_Checkbox_Manager::instance()->cancel_review_reminder_check();

		$this->assertTrue( $this->should_send( wc_get_order( $order->get_id() ) ) );
	}
}
