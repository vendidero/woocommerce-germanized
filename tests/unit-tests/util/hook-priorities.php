<?php

/**
 * Class Hook_Priorities.
 * @package WooCommerce\Tests\Util
 */
class WC_GZD_Tests_Util_Hook_Priorities extends WC_GZD_Unit_Test_Case {

	protected $hook = 'wc_gzd_test_hook_priorities';

	public function tear_down() {
		remove_all_actions( $this->hook );
		delete_transient( 'woocommerce_gzd_hook_priorities' );

		parent::tear_down();
	}

	protected function get_instance( $cached_priorities = array() ) {
		$instance             = new WC_GZD_Hook_Priorities();
		$instance->priorities = array_merge( $instance->default_priorities, array( $this->hook => $cached_priorities ) );

		return $instance;
	}

	protected function force_order( $instance ) {
		$instance->force_hook_order(
			$this->hook,
			array(
				array(
					'function'     => 'wc_gzd_test_payment',
					'new_priority' => 'wc_gzd_test_review',
				),
				array(
					'function'     => 'wc_gzd_test_review',
					'new_priority' => 'wc_gzd_test_payment',
				),
			)
		);
	}

	public function test_force_hook_order() {
		add_action( $this->hook, 'wc_gzd_test_review', 10 );
		add_action( $this->hook, 'wc_gzd_test_payment', 20 );

		$instance = $this->get_instance(
			array(
				'wc_gzd_test_review'  => 10,
				'wc_gzd_test_payment' => 20,
			)
		);

		$this->force_order( $instance );

		$this->assertEquals( 10, has_action( $this->hook, 'wc_gzd_test_payment' ) );
		$this->assertEquals( 20, has_action( $this->hook, 'wc_gzd_test_review' ) );
		$this->assertEquals( 20, $instance->get_priority( $this->hook, 'wc_gzd_test_payment', 10, true ) );
		$this->assertEquals( 10, $instance->get_priority( $this->hook, 'wc_gzd_test_review', 10, true ) );
	}

	/**
	 * An outdated cache (e.g. containing already switched priorities) must not prevent moving the callbacks.
	 */
	public function test_force_hook_order_outdated_cache() {
		add_action( $this->hook, 'wc_gzd_test_review', 10 );
		add_action( $this->hook, 'wc_gzd_test_payment', 20 );

		$instance = $this->get_instance(
			array(
				'wc_gzd_test_review'  => 20,
				'wc_gzd_test_payment' => 10,
			)
		);

		$this->force_order( $instance );

		$this->assertEquals( 10, has_action( $this->hook, 'wc_gzd_test_payment' ) );
		$this->assertEquals( 20, has_action( $this->hook, 'wc_gzd_test_review' ) );

		// A third-party removing the callback at its default priority must not remove it.
		remove_action( $this->hook, 'wc_gzd_test_payment', 20 );
		$this->assertEquals( 10, has_action( $this->hook, 'wc_gzd_test_payment' ) );
	}

	/**
	 * Applying the queue multiple times (e.g. force_hook_order() called during after_setup_theme)
	 * must not revert the switched priorities.
	 */
	public function test_force_hook_order_queue_applied_once() {
		add_action( $this->hook, 'wc_gzd_test_review', 10 );
		add_action( $this->hook, 'wc_gzd_test_payment', 20 );

		$instance = $this->get_instance(
			array(
				'wc_gzd_test_review'  => 10,
				'wc_gzd_test_payment' => 20,
			)
		);

		$this->force_order( $instance );
		$instance->force_hook_order_queued();

		$this->assertEquals( 10, has_action( $this->hook, 'wc_gzd_test_payment' ) );
		$this->assertEquals( 20, has_action( $this->hook, 'wc_gzd_test_review' ) );
	}
}
