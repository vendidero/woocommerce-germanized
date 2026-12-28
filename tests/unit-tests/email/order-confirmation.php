<?php

/**
 * Instant order confirmation: sent only once per order, e.g. in case of multiple (failed) payment attempts.
 */
class WC_GZD_Tests_Email_Order_Confirmation extends WC_GZD_Unit_Test_Case {

	protected $sent = array();

	public function setUp(): void {
		parent::setUp();

		$this->sent = array();

		WC()->mailer();

		add_action( 'woocommerce_email_sent', array( $this, 'log_email_sent' ), 10, 2 );
	}

	public function tearDown(): void {
		remove_action( 'woocommerce_email_sent', array( $this, 'log_email_sent' ), 10 );

		parent::tearDown();
	}

	public function log_email_sent( $result, $email_id ) {
		$this->sent[] = $email_id;
	}

	protected function create_order() {
		$order = wc_create_order();
		$order->set_billing_email( 'customer' . wp_rand() . '@example.org' );
		$order->set_created_via( 'checkout' );
		$order->save();

		return $order;
	}

	protected function count_sent( $email_id ) {
		return count(
			array_filter(
				$this->sent,
				function ( $id ) use ( $email_id ) {
					return $id === $email_id;
				}
			)
		);
	}

	/**
	 * Simulates the confirmation triggered by separate checkout requests (payment attempts) for the same order.
	 */
	protected function trigger_confirmation( $order ) {
		WC_germanized()->emails->trigger_order_confirmation_emails( $order->get_id(), $order->get_id() );
	}

	public function test_confirmation_sent_once_per_order() {
		$order = $this->create_order();

		$this->trigger_confirmation( $order );
		$this->assertSame( 1, $this->count_sent( 'customer_processing_order' ) );
		$this->assertTrue( WC_germanized()->emails->order_confirmation_has_been_sent( $order->get_id() ) );

		$this->trigger_confirmation( $order );
		$this->trigger_confirmation( $order );

		$this->assertSame( 1, $this->count_sent( 'customer_processing_order' ) );
	}

	public function test_confirmation_sent_for_each_order() {
		$this->trigger_confirmation( $this->create_order() );
		$this->trigger_confirmation( $this->create_order() );

		$this->assertSame( 2, $this->count_sent( 'customer_processing_order' ) );
	}

	public function test_sent_flag_does_not_override_other_order_data() {
		$order = $this->create_order();

		$this->trigger_confirmation( $order );

		$order = wc_get_order( $order->get_id() );

		$this->assertSame( WC_germanized()->emails->get_order_confirmation_hash( $order ), $order->get_meta( '_gzd_order_confirmation_sent' ) );
		$this->assertNotEmpty( $order->get_meta( '_new_order_email_sent' ) );
	}

	public function test_confirmation_not_marked_as_sent_while_email_is_disabled() {
		$order = $this->create_order();

		add_filter( 'woocommerce_email_enabled_customer_processing_order', '__return_false' );
		$this->trigger_confirmation( $order );
		remove_filter( 'woocommerce_email_enabled_customer_processing_order', '__return_false' );

		$this->assertSame( 0, $this->count_sent( 'customer_processing_order' ) );
		$this->assertFalse( WC_germanized()->emails->order_confirmation_has_been_sent( $order->get_id() ) );
	}

	public function test_filter_allows_resending_the_confirmation() {
		$order = $this->create_order();

		$this->trigger_confirmation( $order );

		add_filter( 'woocommerce_germanized_order_email_customer_confirmation_sent', '__return_false' );
		$this->trigger_confirmation( $order );
		remove_filter( 'woocommerce_germanized_order_email_customer_confirmation_sent', '__return_false' );

		$this->assertSame( 2, $this->count_sent( 'customer_processing_order' ) );
	}

	public function test_manual_resend_unaffected() {
		$order = $this->create_order();

		$this->trigger_confirmation( $order );

		$mails = WC()->mailer()->get_emails();
		$mails['WC_Email_Customer_Processing_Order']->trigger( $order->get_id() );

		$this->assertSame( 2, $this->count_sent( 'customer_processing_order' ) );
	}

	protected function create_order_with_items() {
		$product = WC_Helper_Product::create_simple_product();
		$order   = $this->create_order();

		$order->add_product( $product, 2 );
		$order->calculate_totals();
		$order->save();

		return wc_get_order( $order->get_id() );
	}

	public function test_confirmation_resent_in_case_items_change() {
		$order = $this->create_order_with_items();

		$this->trigger_confirmation( $order );
		$this->trigger_confirmation( $order );
		$this->assertSame( 1, $this->count_sent( 'customer_processing_order' ) );

		// Quantity changed, e.g. the customer adjusted the cart between two payment attempts.
		$order = wc_get_order( $order->get_id() );

		foreach ( $order->get_items() as $item ) {
			$item->set_quantity( 3 );
			$item->set_subtotal( 30 );
			$item->set_total( 30 );
			$item->save();
		}

		$order->calculate_totals();
		$order->save();

		$this->assertFalse( WC_germanized()->emails->order_confirmation_has_been_sent( $order->get_id() ) );

		$this->trigger_confirmation( $order );
		$this->trigger_confirmation( $order );
		$this->assertSame( 2, $this->count_sent( 'customer_processing_order' ) );
	}

	public function test_confirmation_resent_in_case_items_are_recreated_with_other_products() {
		$order = $this->create_order_with_items();

		$this->trigger_confirmation( $order );

		// WooCommerce removes and recreates the items in case the cart hash changes.
		$order = wc_get_order( $order->get_id() );
		$order->remove_order_items( 'line_item' );
		$order->add_product( WC_Helper_Product::create_simple_product(), 1 );
		$order->calculate_totals();
		$order->save();

		$this->trigger_confirmation( $order );
		$this->assertSame( 2, $this->count_sent( 'customer_processing_order' ) );
	}

	public function test_confirmation_not_resent_in_case_items_are_recreated_unchanged() {
		$product = WC_Helper_Product::create_simple_product();
		$order   = $this->create_order();

		$order->add_product( $product, 2 );
		$order->calculate_totals();
		$order->save();

		$this->trigger_confirmation( $order );

		// Same cart contents, new item ids.
		$order = wc_get_order( $order->get_id() );
		$order->remove_order_items( 'line_item' );
		$order->add_product( $product, 2 );
		$order->calculate_totals();
		$order->save();

		$this->trigger_confirmation( $order );
		$this->assertSame( 1, $this->count_sent( 'customer_processing_order' ) );
	}

	public function test_confirmation_resent_in_case_totals_change() {
		$order = $this->create_order_with_items();

		$this->trigger_confirmation( $order );

		// E.g. a payment gateway fee.
		$order = wc_get_order( $order->get_id() );
		$fee   = new WC_Order_Item_Fee();
		$fee->set_name( 'Gateway fee' );
		$fee->set_total( 2 );
		$order->add_item( $fee );
		$order->calculate_totals();
		$order->save();

		$this->trigger_confirmation( $order );
		$this->assertSame( 2, $this->count_sent( 'customer_processing_order' ) );
	}

	public function test_confirmation_resent_in_case_address_changes() {
		$order = $this->create_order_with_items();

		$this->trigger_confirmation( $order );
		$this->trigger_confirmation( $order );
		$this->assertSame( 1, $this->count_sent( 'customer_processing_order' ) );

		$order = wc_get_order( $order->get_id() );
		$order->set_shipping_address_1( 'Teststraße 12' );
		$order->save();

		$this->trigger_confirmation( $order );
		$this->assertSame( 2, $this->count_sent( 'customer_processing_order' ) );

		$order = wc_get_order( $order->get_id() );
		$order->set_billing_postcode( '12207' );
		$order->save();

		$this->trigger_confirmation( $order );
		$this->assertSame( 3, $this->count_sent( 'customer_processing_order' ) );
	}
}
