<?php

/**
 * Legal page attachments within the email footer.
 */
class WC_GZD_Tests_Email_Footer_Attachments extends WC_GZD_Unit_Test_Case {

	protected $instances = array();

	protected $terms_page_id = 0;

	public function setUp(): void {
		parent::setUp();

		$this->terms_page_id = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'Terms',
				'post_content' => 'GZD test terms content',
			)
		);

		update_option( 'woocommerce_terms_page_id', $this->terms_page_id );
		update_option( 'woocommerce_gzd_mail_attach_terms', array( 'customer_processing_order' ) );
	}

	public function tearDown(): void {
		foreach ( $this->instances as $instance ) {
			$this->remove_instance_hooks( $instance );
		}

		$this->instances = array();

		delete_option( 'woocommerce_terms_page_id' );
		delete_option( 'woocommerce_gzd_mail_attach_terms' );

		parent::tearDown();
	}

	/**
	 * Remove every callback bound to a test instance to not affect other tests.
	 */
	protected function remove_instance_hooks( $instance ) {
		global $wp_filter;

		foreach ( $wp_filter as $hook_name => $hook ) {
			foreach ( $hook->callbacks as $priority => $callbacks ) {
				foreach ( $callbacks as $callback ) {
					if ( is_array( $callback['function'] ) && $callback['function'][0] === $instance ) {
						remove_filter( $hook_name, $callback['function'], $priority );
					}
				}
			}
		}
	}

	protected function create_emails_instance() {
		$instance          = new WC_GZD_Emails();
		$this->instances[] = $instance;

		return $instance;
	}

	public function test_email_hooks_registered_in_case_mailer_was_loaded_before() {
		$mailer = WC()->mailer();

		$this->assertGreaterThan( 0, did_action( 'woocommerce_email' ) );

		$instance = $this->create_emails_instance();

		$this->assertNotFalse( has_action( 'woocommerce_email_footer', array( $instance, 'add_template_footers' ) ) );
		$this->assertNotFalse( has_action( 'woocommerce_germanized_email_footer_customer_processing_order', array( $instance, 'hook_mail_footer' ) ) );
		$this->assertNotFalse( has_action( 'woocommerce_germanized_email_footer_customer_new_account', array( $instance, 'hook_mail_footer' ) ) );

		$emails = $mailer->get_emails();
		$this->assertArrayHasKey( 'bcc', $emails['WC_Email_Customer_Processing_Order']->form_fields );
	}

	public function test_legal_page_attached_to_footer() {
		$mailer   = WC()->mailer();
		$instance = $this->create_emails_instance();
		$emails   = $mailer->get_emails();

		ob_start();
		$instance->hook_mail_footer( $emails['WC_Email_Customer_Processing_Order'] );
		$html = ob_get_clean();

		$this->assertStringContainsString( 'wc-gzd-email-attach-post', $html );
		$this->assertStringContainsString( 'GZD test terms content', $html );

		ob_start();
		$instance->hook_mail_footer( $emails['WC_Email_Customer_Completed_Order'] );
		$html = ob_get_clean();

		$this->assertStringNotContainsString( 'wc-gzd-email-attach-post', $html );
	}
}
