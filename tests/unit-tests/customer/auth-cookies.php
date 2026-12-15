<?php

/**
 * Class Auth_Cookies.
 *
 * Third-party plugins (e.g. 2FA plugins) may apply the send_auth_cookies filter with fewer arguments than core.
 *
 * @package WooCommerce\Tests\Customer
 */
class WC_GZD_Tests_Customer_Auth_Cookies extends WC_GZD_Unit_Test_Case {

	/**
	 * The WP test suite prevents sending auth cookies via __return_false.
	 *
	 * @var int|false
	 */
	protected $return_false_priority = false;

	public function set_up() {
		parent::set_up();

		$this->return_false_priority = has_filter( 'send_auth_cookies', '__return_false' );

		if ( false !== $this->return_false_priority ) {
			remove_filter( 'send_auth_cookies', '__return_false', $this->return_false_priority );
		}
	}

	public function tear_down() {
		remove_filter( 'send_auth_cookies', array( WC_GZD_Customer_Helper::instance(), 'maybe_disable_auth_cookies' ), 10 );

		if ( false !== $this->return_false_priority ) {
			add_filter( 'send_auth_cookies', '__return_false', $this->return_false_priority );
		}

		parent::tear_down();
	}

	public function test_filter_applied_with_one_argument() {
		add_filter( 'send_auth_cookies', array( WC_GZD_Customer_Helper::instance(), 'maybe_disable_auth_cookies' ), 10, 4 );

		$this->assertTrue( apply_filters( 'send_auth_cookies', true ) );
		$this->assertFalse( apply_filters( 'send_auth_cookies', false ) );
	}

	public function test_without_user_id() {
		$this->assertTrue( WC_GZD_Customer_Helper::instance()->maybe_disable_auth_cookies( true ) );
		$this->assertTrue( WC_GZD_Customer_Helper::instance()->maybe_disable_auth_cookies( true, 0, 0, 0 ) );
	}

	public function test_activated_customer_keeps_auth_cookies() {
		$user_id = $this->factory->user->create( array( 'role' => 'customer' ) );

		$this->assertTrue( WC_GZD_Customer_Helper::instance()->maybe_disable_auth_cookies( true, 0, 0, $user_id ) );
	}
}
