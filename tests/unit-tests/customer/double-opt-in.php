<?php

/**
 * Double opt-in activation codes and the cleanup of unactivated accounts.
 */
class WC_GZD_Tests_Customer_Double_Opt_In extends WC_GZD_Unit_Test_Case {

	public function setUp(): void {
		parent::setUp();

		update_option( 'woocommerce_gzd_customer_activation', 'yes' );
		update_option( 'woocommerce_gzd_customer_cleanup_interval', 7 );
	}

	public function tearDown(): void {
		delete_option( 'woocommerce_gzd_customer_activation' );
		delete_option( 'woocommerce_gzd_customer_cleanup_interval' );

		parent::tearDown();
	}

	protected function create_customer( $registered = null ) {
		$user_id = self::factory()->user->create(
			array(
				'role'            => 'customer',
				'user_registered' => $registered ? $registered : gmdate( 'Y-m-d H:i:s' ),
			)
		);

		return $user_id;
	}

	protected function helper() {
		return WC_GZD_Customer_Helper::instance();
	}

	public function test_activation_code_is_stored_and_deleted() {
		$user_id = $this->create_customer();
		$code    = $this->helper()->get_customer_activation_meta( $user_id, true );

		$this->assertNotEmpty( $code );
		$this->assertSame( $code, wc_gzd_get_customer_activation_code( $user_id ) );
		$this->assertSame( $code, get_user_meta( $user_id, wc_gzd_get_customer_activation_meta_key(), true ) );
		$this->assertFalse( wc_gzd_is_customer_activated( $user_id ) );

		wc_gzd_delete_customer_activation_code( $user_id );

		$this->assertTrue( wc_gzd_is_customer_activated( $user_id ) );
	}

	public function test_single_site_keeps_legacy_meta_key() {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'Single site only.' );
		}

		$this->assertSame( '_woocommerce_activation', wc_gzd_get_customer_activation_meta_key() );
	}

	public function test_multisite_uses_site_specific_meta_key_with_legacy_fallback() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}

		$this->assertNotSame( '_woocommerce_activation', wc_gzd_get_customer_activation_meta_key() );

		$user_id = $this->create_customer();
		update_user_meta( $user_id, '_woocommerce_activation', 'legacy-code' );

		$this->assertSame( 'legacy-code', wc_gzd_get_customer_activation_code( $user_id ) );
		$this->assertFalse( wc_gzd_is_customer_activated( $user_id ) );

		// A new code replaces the legacy, global one.
		$code = $this->helper()->get_customer_activation_meta( $user_id, true );

		$this->assertSame( $code, wc_gzd_get_customer_activation_code( $user_id ) );
		$this->assertEmpty( get_user_meta( $user_id, '_woocommerce_activation', true ) );

		// A code pending on another site does not affect the current site.
		$blog_id = self::factory()->blog->create();
		add_user_to_blog( $blog_id, $user_id, 'customer' );
		switch_to_blog( $blog_id );

		$this->assertTrue( wc_gzd_is_customer_activated( $user_id ) );

		restore_current_blog();
	}

	public function test_activation_by_code() {
		$user_id = $this->create_customer();
		$code    = $this->helper()->get_customer_activation_meta( $user_id, true );

		$result = $this->helper()->customer_account_activate( $code );

		$this->assertSame( $user_id, $result );
		$this->assertTrue( wc_gzd_is_customer_activated( $user_id ) );
	}

	public function test_legacy_code_activation() {
		$user_id = $this->create_customer();
		$code    = $this->helper()->get_customer_activation_meta( $user_id, true );

		// Simulate a code stored before site-specific codes were introduced.
		delete_user_meta( $user_id, wc_gzd_get_customer_activation_meta_key() );
		update_user_meta( $user_id, '_woocommerce_activation', $code );

		$this->assertSame( $user_id, $this->helper()->customer_account_activate( $code ) );
		$this->assertTrue( wc_gzd_is_customer_activated( $user_id ) );
	}

	public function test_cleanup_deletes_unactivated_customers() {
		$old_unactivated = $this->create_customer( gmdate( 'Y-m-d H:i:s', strtotime( '-10 days' ) ) );
		$new_unactivated = $this->create_customer();
		$old_activated   = $this->create_customer( gmdate( 'Y-m-d H:i:s', strtotime( '-10 days' ) ) );
		$old_legacy      = $this->create_customer( gmdate( 'Y-m-d H:i:s', strtotime( '-10 days' ) ) );

		$this->helper()->get_customer_activation_meta( $old_unactivated, true );
		$this->helper()->get_customer_activation_meta( $new_unactivated, true );
		update_user_meta( $old_legacy, '_woocommerce_activation', 'legacy-code' );

		$this->helper()->account_cleanup();

		// Within a multisite, users without any other site must be deleted from the network.
		$this->assertFalse( get_userdata( $old_unactivated ) );
		$this->assertFalse( get_userdata( $old_legacy ) );
		$this->assertInstanceOf( WP_User::class, get_userdata( $new_unactivated ) );
		$this->assertInstanceOf( WP_User::class, get_userdata( $old_activated ) );
	}

	public function test_cleanup_keeps_users_of_other_sites() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}

		$user_id = $this->create_customer( gmdate( 'Y-m-d H:i:s', strtotime( '-10 days' ) ) );
		$this->helper()->get_customer_activation_meta( $user_id, true );

		$blog_id = self::factory()->blog->create();
		add_user_to_blog( $blog_id, $user_id, 'subscriber' );

		$this->helper()->account_cleanup();

		$this->assertInstanceOf( WP_User::class, get_userdata( $user_id ) );
		$this->assertFalse( is_user_member_of_blog( $user_id, get_current_blog_id() ) );
		$this->assertTrue( is_user_member_of_blog( $user_id, $blog_id ) );
		// The site-specific code has been removed along with the site membership.
		$this->assertEmpty( wc_gzd_get_customer_activation_code( $user_id ) );
	}
}
