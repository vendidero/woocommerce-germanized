<?php

use Digitick\Sepa\PaymentInformation;

/**
 * Direct debit admin fields (mandate type and date).
 */
class WC_GZD_Tests_Order_Direct_Debit extends WC_GZD_Unit_Test_Case {

	/**
	 * @var WC_GZD_Gateway_Direct_Debit
	 */
	protected $gateway;

	public function setUp(): void {
		parent::setUp();

		update_option( 'timezone_string', 'Europe/Berlin' );

		$this->gateway = new WC_GZD_Gateway_Direct_Debit();
	}

	public function tearDown(): void {
		$_POST = array();
		update_option( 'timezone_string', '' );

		parent::tearDown();
	}

	protected function create_order( $meta = array() ) {
		$order = wc_create_order();
		$order->set_payment_method( 'direct-debit' );
		$order->set_billing_country( 'DE' );
		$order->set_date_created( '2026-03-10 10:00:00' );

		foreach ( $meta as $key => $value ) {
			$order->update_meta_data( $key, $value );
		}

		$order->save();

		return wc_get_order( $order->get_id() );
	}

	protected function save_admin_fields( $order, $fields ) {
		$_POST = array_merge( array( 'woocommerce_meta_nonce' => wp_create_nonce( 'woocommerce_save_data' ) ), $fields );

		$this->gateway->save_debit_fields( $order );
		$order->save();

		return wc_get_order( $order->get_id() );
	}

	public function test_defaults() {
		$order = $this->create_order();

		$this->assertSame( PaymentInformation::S_ONEOFF, $this->gateway->get_mandate_type( $order ) );
		$this->assertSame( '2026-03-10', $this->gateway->get_mandate_sign_datetime( $order )->date( 'Y-m-d' ) );
	}

	public function test_save_mandate_type_and_date() {
		$order = $this->save_admin_fields(
			$this->create_order(),
			array(
				'_direct_debit_mandate_type' => PaymentInformation::S_RECURRING,
				'_direct_debit_mandate_date' => '2024-01-15',
			)
		);

		$this->assertSame( PaymentInformation::S_RECURRING, $this->gateway->get_mandate_type( $order ) );
		$this->assertSame( '2024-01-15', $this->gateway->get_mandate_sign_datetime( $order )->date( 'Y-m-d' ) );
		// The SEPA XML export formats the timestamp via date_i18n().
		$this->assertSame( '2024-01-15', date_i18n( 'Y-m-d', $this->gateway->get_mandate_sign_date( $order ) ) );
		$this->assertStringContainsString( 'recurring payments', $this->gateway->generate_mandate_by_order( $order ) );
	}

	public function test_invalid_values_are_ignored() {
		$order = $this->save_admin_fields(
			$this->create_order(),
			array(
				'_direct_debit_mandate_type' => 'INVALID',
				'_direct_debit_mandate_date' => '15.01.2024',
			)
		);

		$this->assertSame( '', $order->get_meta( '_direct_debit_mandate_type' ) );
		$this->assertSame( '', $order->get_meta( '_direct_debit_mandate_date' ) );
	}

	public function test_unchanged_date_keeps_exact_time() {
		$timestamp = wc_string_to_datetime( '2025-06-01 18:30:00' )->getTimestamp();
		$order     = $this->save_admin_fields( $this->create_order( array( '_direct_debit_mandate_date' => $timestamp ) ), array( '_direct_debit_mandate_date' => '2025-06-01' ) );

		$this->assertEquals( $timestamp, $order->get_meta( '_direct_debit_mandate_date' ) );
	}

	public function test_empty_date_falls_back_to_order_date() {
		$order = $this->save_admin_fields( $this->create_order( array( '_direct_debit_mandate_date' => time() ) ), array( '_direct_debit_mandate_date' => '' ) );

		$this->assertSame( '', $order->get_meta( '_direct_debit_mandate_date' ) );
		$this->assertSame( '2026-03-10', $this->gateway->get_mandate_sign_datetime( $order )->date( 'Y-m-d' ) );
	}

	public function test_mandate_type_text() {
		$this->assertSame( 'a single payment', $this->gateway->get_mandate_type_text( PaymentInformation::S_ONEOFF ) );
		$this->assertSame( 'recurring payments', $this->gateway->get_mandate_type_text( PaymentInformation::S_RECURRING ) );
	}

	public function test_order_mandate_type_filter() {
		$filter = function () {
			return PaymentInformation::S_RECURRING;
		};

		add_filter( 'woocommerce_gzd_direct_debit_order_mandate_type', $filter );

		$_POST = array(
			'direct_debit_account_holder' => 'Max Mustermann',
			'direct_debit_account_iban'   => 'DE89 3704 0044 0532 0130 00',
			'direct_debit_account_bic'    => 'COBADEFFXXX',
		);

		$order = $this->create_order();
		$this->gateway->set_order_meta( $order );
		$order = wc_get_order( $order->get_id() );

		remove_filter( 'woocommerce_gzd_direct_debit_order_mandate_type', $filter );

		$this->assertSame( PaymentInformation::S_RECURRING, $this->gateway->get_mandate_type( $order ) );
		$this->assertSame( 'DE89370400440532013000', $this->gateway->maybe_decrypt( $order->get_meta( '_direct_debit_iban' ) ) );
	}

	public function test_payment_method_change_does_not_update_status() {
		$filter = '__return_true';
		add_filter( 'woocommerce_gzd_direct_debit_is_payment_method_change', $filter );

		$_POST = array(
			'direct_debit_account_holder' => 'Erika Neu',
			'direct_debit_account_iban'   => 'DE89370400440532013000',
			'direct_debit_account_bic'    => 'COBADEFFXXX',
		);

		$order = $this->create_order();
		$order->set_status( 'processing' );
		$order->save();

		$result = $this->gateway->process_payment( $order->get_id() );
		$order  = wc_get_order( $order->get_id() );

		remove_filter( 'woocommerce_gzd_direct_debit_is_payment_method_change', $filter );

		$this->assertSame( 'success', $result['result'] );
		$this->assertSame( 'processing', $order->get_status() );
		$this->assertSame( 'Erika Neu', $order->get_meta( '_direct_debit_holder' ) );
	}

	public function test_customer_sepa_data_from_latest_order() {
		$customer_id = $this->factory->user->create( array( 'role' => 'customer' ) );

		$older = $this->create_order(
			array(
				'_direct_debit_holder'       => 'Old Holder',
				'_direct_debit_iban'         => $this->gateway->maybe_encrypt( 'DE02120300000000202051' ),
				'_direct_debit_mandate_id'   => 'MANDAT-OLD',
			)
		);
		$older->set_customer_id( $customer_id );
		$older->set_date_created( '2025-01-01 10:00:00' );
		$older->save();

		$latest = $this->create_order(
			array(
				'_direct_debit_holder'       => 'Max Mustermann',
				'_direct_debit_iban'         => $this->gateway->maybe_encrypt( 'DE89370400440532013000' ),
				'_direct_debit_bic'          => $this->gateway->maybe_encrypt( 'COBADEFFXXX' ),
				'_direct_debit_mandate_id'   => 'MANDAT-1',
				'_direct_debit_mandate_type' => PaymentInformation::S_FIRST,
				'_direct_debit_mandate_date' => wc_string_to_datetime( '2024-01-15 12:00:00' )->getTimestamp(),
			)
		);
		$latest->set_customer_id( $customer_id );
		$latest->save();

		// Orders without account data (e.g. the order currently being edited) are skipped.
		$current = $this->create_order();
		$current->set_customer_id( $customer_id );
		$current->save();

		$data = $this->gateway->get_customer_sepa_data( $customer_id, $current->get_id() );

		$this->assertSame( $latest->get_id(), $data['source'] );
		$this->assertSame( 'DE89370400440532013000', $data['iban'] );
		$this->assertSame( 'COBADEFFXXX', $data['bic'] );
		$this->assertSame( 'MANDAT-1', $data['mandate_id'] );
		$this->assertSame( PaymentInformation::S_RECURRING, $data['mandate_type'] );
		$this->assertSame( '2024-01-15', $data['mandate_date'] );

		$this->assertFalse( $this->gateway->get_customer_sepa_data( $this->factory->user->create() ) );
	}

	public function test_copy_order_data() {
		$from = $this->create_order(
			array(
				'_direct_debit_holder'       => 'Max Mustermann',
				'_direct_debit_mandate_id'   => 'MANDAT-1',
				'_direct_debit_mandate_type' => PaymentInformation::S_RECURRING,
			)
		);
		$to   = $this->create_order( array( '_direct_debit_bic' => 'OLD' ) );

		$this->gateway->copy_order_data( $from, $to );
		$to->save();
		$to = wc_get_order( $to->get_id() );

		$this->assertSame( 'Max Mustermann', $to->get_meta( '_direct_debit_holder' ) );
		$this->assertSame( 'MANDAT-1', $to->get_meta( '_direct_debit_mandate_id' ) );
		$this->assertSame( '', $to->get_meta( '_direct_debit_bic' ) );
	}

	public function test_order_mandate_id_filter() {
		$filter = function () {
			return 'MANDAT-NEW';
		};

		add_filter( 'woocommerce_gzd_direct_debit_order_mandate_id', $filter );

		$_POST = array(
			'direct_debit_account_holder' => 'Max Mustermann',
			'direct_debit_account_iban'   => 'DE89370400440532013000',
			'direct_debit_account_bic'    => 'COBADEFFXXX',
		);

		$order = $this->create_order( array( '_direct_debit_mandate_id' => 'MANDAT-OLD' ) );
		$this->gateway->set_order_meta( $order );
		$order = wc_get_order( $order->get_id() );

		remove_filter( 'woocommerce_gzd_direct_debit_order_mandate_id', $filter );

		$this->assertSame( 'MANDAT-NEW', $order->get_meta( '_direct_debit_mandate_id' ) );
	}

	public function test_generate_mandate_id_by_reference() {
		$this->assertSame( 'MANDAT123-2', $this->gateway->generate_mandate_id_by_reference( '123-2' ) );
	}

	public function test_order_status_defaults_to_on_hold() {
		$order  = $this->create_order();
		$result = $this->gateway->process_payment( $order->get_id() );
		$order  = wc_get_order( $order->get_id() );

		$this->assertSame( 'success', $result['result'] );
		$this->assertSame( 'on-hold', $order->get_status() );
		$this->assertNull( $order->get_date_paid() );
	}

	public function test_order_status_mark_as_paid() {
		$settings                 = get_option( 'woocommerce_direct-debit_settings', array() );
		$settings                 = is_array( $settings ) ? $settings : array();
		$settings['order_status'] = 'processing';
		update_option( 'woocommerce_direct-debit_settings', $settings );

		$gateway = new WC_GZD_Gateway_Direct_Debit();
		$order   = $this->create_order();
		$order->add_product( WC_Helper_Product::create_simple_product() );
		$order->calculate_totals();
		$order->save();

		$this->assertSame( 'processing', $gateway->get_default_order_status( $order ) );

		$gateway->process_payment( $order->get_id() );
		$order = wc_get_order( $order->get_id() );

		$settings['order_status'] = 'on-hold';
		update_option( 'woocommerce_direct-debit_settings', $settings );

		$this->assertSame( 'processing', $order->get_status() );
		$this->assertNotNull( $order->get_date_paid() );
	}

	protected function set_order_status_setting( $status ) {
		$settings                 = get_option( 'woocommerce_direct-debit_settings', array() );
		$settings                 = is_array( $settings ) ? $settings : array();
		$settings['order_status'] = $status;
		update_option( 'woocommerce_direct-debit_settings', $settings );

		return new WC_GZD_Gateway_Direct_Debit();
	}

	protected function create_mandate_order( $mandate_id, $iban, $status = 'pending', $meta = array() ) {
		$order = $this->create_order(
			array_merge(
				array(
					'_direct_debit_mandate_id' => $mandate_id,
					'_direct_debit_iban'       => $this->gateway->maybe_encrypt( $iban ),
				),
				$meta
			)
		);

		$order->set_status( $status );
		$order->save();

		return $order;
	}

	public function test_order_status_confirmed_mandate() {
		$gateway = $this->set_order_status_setting( 'confirmed' );

		// New mandate: on-hold
		$first = $this->create_mandate_order( 'MANDAT-1', 'DE89370400440532013000' );
		$this->assertSame( 'on-hold', $gateway->get_default_order_status( $first ) );

		// Manually confirmed (marked as paid)
		$first->set_status( 'processing' );
		$first->save();

		$renewal = $this->create_mandate_order( 'MANDAT-1', 'DE89370400440532013000' );
		$this->assertSame( 'processing', $gateway->get_default_order_status( $renewal ) );

		// Same mandate id, different account
		$other_account = $this->create_mandate_order( 'MANDAT-1', 'DE02120300000000202051' );
		$this->assertSame( 'on-hold', $gateway->get_default_order_status( $other_account ) );

		// Returned debit (failed) does not confirm the mandate any longer
		$first->set_status( 'failed' );
		$first->save();

		$this->assertSame( 'on-hold', $gateway->get_default_order_status( $renewal ) );

		$this->set_order_status_setting( 'on-hold' );
	}

	public function test_order_status_confirmed_mandate_ignores_automatically_paid_orders() {
		$gateway = $this->set_order_status_setting( 'confirmed' );
		$paid    = $this->create_mandate_order( 'MANDAT-2', 'DE89370400440532013000', 'processing' );
		$paid->update_meta_data( '_direct_debit_paid_automatically', $paid->get_id() );
		$paid->save();

		$renewal = $this->create_mandate_order( 'MANDAT-2', 'DE89370400440532013000' );
		$this->assertSame( 'on-hold', $gateway->get_default_order_status( $renewal ) );

		// A flag copied from another order (e.g. duplicated order) is ignored.
		$duplicate = $this->create_mandate_order( 'MANDAT-2', 'DE89370400440532013000', 'completed', array( '_direct_debit_paid_automatically' => $paid->get_id() ) );
		$this->assertSame( 'processing', $gateway->get_default_order_status( $renewal ) );

		$this->set_order_status_setting( 'on-hold' );
	}

	public function test_order_status_confirmed_mandate_marks_renewal_as_paid() {
		$gateway = $this->set_order_status_setting( 'confirmed' );
		$this->create_mandate_order( 'MANDAT-3', 'DE89370400440532013000', 'completed' );

		$renewal = $this->create_mandate_order( 'MANDAT-3', 'DE89370400440532013000' );
		$renewal->add_product( WC_Helper_Product::create_simple_product() );
		$renewal->calculate_totals();
		$renewal->save();

		$gateway->update_order_status( $renewal );
		$renewal = wc_get_order( $renewal->get_id() );

		$this->assertSame( 'processing', $renewal->get_status() );
		$this->assertEquals( $renewal->get_id(), $renewal->get_meta( '_direct_debit_paid_automatically' ) );

		$this->set_order_status_setting( 'on-hold' );
	}

	public function test_order_status_defaults_to_confirmed_mandates_for_new_installs() {
		delete_option( 'woocommerce_direct-debit_settings' );

		$gateway = new WC_GZD_Gateway_Direct_Debit();
		$this->create_mandate_order( 'MANDAT-4', 'DE89370400440532013000', 'processing' );

		$this->assertSame( 'on-hold', $gateway->get_default_order_status( $this->create_mandate_order( 'MANDAT-5', 'DE89370400440532013000' ) ) );
		$this->assertSame( 'processing', $gateway->get_default_order_status( $this->create_mandate_order( 'MANDAT-4', 'DE89370400440532013000' ) ) );
	}

	public function test_existing_installs_keep_on_hold_order_status() {
		update_option( 'woocommerce_direct-debit_settings', array( 'enabled' => 'yes' ) );
		WC_GZD_Install::keep_legacy_direct_debit_order_status();

		$settings = get_option( 'woocommerce_direct-debit_settings' );
		$this->assertSame( 'on-hold', $settings['order_status'] );

		// An explicitly chosen status is kept.
		update_option( 'woocommerce_direct-debit_settings', array( 'order_status' => 'processing' ) );
		WC_GZD_Install::keep_legacy_direct_debit_order_status();

		$settings = get_option( 'woocommerce_direct-debit_settings' );
		$this->assertSame( 'processing', $settings['order_status'] );

		// Never configured: the new default applies.
		delete_option( 'woocommerce_direct-debit_settings' );
		WC_GZD_Install::keep_legacy_direct_debit_order_status();

		$this->assertFalse( get_option( 'woocommerce_direct-debit_settings' ) );
	}

	protected function create_export_order( $mandate_id, $mandate_type, $date_created, $mandate_date ) {
		$order = $this->create_order(
			array(
				'_direct_debit_holder'       => 'Max Mustermann',
				'_direct_debit_iban'         => $this->gateway->maybe_encrypt( 'DE89370400440532013000' ),
				'_direct_debit_bic'          => $this->gateway->maybe_encrypt( 'COBADEFFXXX' ),
				'_direct_debit_mandate_id'   => $mandate_id,
				'_direct_debit_mandate_type' => $mandate_type,
				'_direct_debit_mandate_date' => wc_string_to_datetime( $mandate_date . ' 12:00:00' )->getTimestamp(),
			)
		);
		$order->set_billing_address_1( 'Musterstr. 1' );
		$order->set_billing_postcode( '12345' );
		$order->set_billing_city( 'Berlin' );
		$order->add_product( WC_Helper_Product::create_simple_product() );
		$order->set_date_created( $date_created );
		$order->calculate_totals();
		$order->save();

		return wc_get_order( $order->get_id() );
	}

	public function test_sepa_xml_groups_by_sequence_type_and_collection_date() {
		update_option(
			'woocommerce_direct-debit_settings',
			array(
				'company_account_holder'        => 'Test GmbH',
				'company_account_iban'          => 'DE02120300000000202051',
				'company_account_bic'           => 'BYLADEM1001',
				'company_identification_number' => 'DE98ZZZ09999999999',
				'debit_days'                    => 5,
			)
		);

		$gateway  = new WC_GZD_Gateway_Direct_Debit();
		$today    = current_time( 'Y-m-d' );
		$in_5     = gmdate( 'Y-m-d', strtotime( $today . ' +5 days' ) );
		$tomorrow = gmdate( 'Y-m-d', strtotime( $today . ' +1 day' ) );

		$one_off = $this->create_export_order( 'MANDAT-1', PaymentInformation::S_ONEOFF, $today . ' 10:00:00', $today );
		$renewal = $this->create_export_order( 'MANDAT-SUB', PaymentInformation::S_RECURRING, $today . ' 10:00:00', '2024-01-15' );
		$other   = $this->create_export_order( 'MANDAT-SUB2', PaymentInformation::S_RECURRING, $today . ' 11:00:00', '2024-02-01' );
		$old     = $this->create_export_order( 'MANDAT-OLD', PaymentInformation::S_RECURRING, gmdate( 'Y-m-d', strtotime( $today . ' -30 days' ) ) . ' 10:00:00', '2023-05-17' );

		$this->assertSame( $tomorrow, $gateway->get_collection_date( $old ) );

		$xml = new DOMDocument();
		$xml->loadXML( $gateway->get_sepa_xml( array( $old, $one_off, $renewal, $other ) ) );
		$path = new DOMXPath( $xml );
		$path->registerNamespace( 's', $xml->documentElement->namespaceURI );

		$this->assertSame( '4', $path->evaluate( 'string(//s:GrpHdr/s:NbOfTxs)' ) );

		$groups = array();

		foreach ( $path->query( '//s:PmtInf' ) as $payment ) {
			$mandates = array();

			foreach ( $path->query( './/s:DrctDbtTxInf', $payment ) as $transaction ) {
				$mandates[ $path->evaluate( 'string(.//s:MndtId)', $transaction ) ] = $path->evaluate( 'string(.//s:DtOfSgntr)', $transaction );
			}

			$groups[] = array(
				'type'     => $path->evaluate( 'string(.//s:SeqTp)', $payment ),
				'date'     => $path->evaluate( 'string(s:ReqdColltnDt)', $payment ),
				'mandates' => $mandates,
			);
		}

		$this->assertSame(
			array(
				array(
					'type'     => 'RCUR',
					'date'     => $tomorrow,
					'mandates' => array( 'MANDAT-OLD' => '2023-05-17' ),
				),
				array(
					'type'     => 'OOFF',
					'date'     => $in_5,
					'mandates' => array( 'MANDAT-1' => $today ),
				),
				array(
					'type'     => 'RCUR',
					'date'     => $in_5,
					'mandates' => array(
						'MANDAT-SUB'  => '2024-01-15',
						'MANDAT-SUB2' => '2024-02-01',
					),
				),
			),
			$groups
		);
	}

	public function test_mark_orders_exported() {
		$order = $this->create_order();
		$this->assertFalse( $this->gateway->is_exported( $order ) );
		$this->assertNull( $this->gateway->get_export_date( $order ) );

		$this->gateway->mark_orders_exported( array( $order ) );
		$order = wc_get_order( $order->get_id() );

		$this->assertTrue( $this->gateway->is_exported( $order ) );
		$this->assertNotNull( $this->gateway->get_export_date( $order ) );

		// A flag copied from another order (e.g. duplicated order) is ignored.
		$duplicate = $this->create_order(
			array(
				'_direct_debit_exported'      => $order->get_id(),
				'_direct_debit_exported_date' => time(),
			)
		);

		$this->assertFalse( $this->gateway->is_exported( $duplicate ) );
	}

	public function test_pre_notification_contains_mandate_reference_and_creditor_id() {
		update_option(
			'woocommerce_direct-debit_settings',
			array(
				'enabled'                       => 'yes',
				'enable_pre_notification'       => 'yes',
				'company_identification_number' => 'DE98 ZZZ0 9999 9999 99',
			)
		);

		$gateway = new WC_GZD_Gateway_Direct_Debit();
		$order   = $this->create_order(
			array(
				'_direct_debit_holder'     => 'Max Mustermann',
				'_direct_debit_iban'       => $gateway->maybe_encrypt( 'DE89370400440532013000' ),
				'_direct_debit_mandate_id' => 'MANDAT-77',
			)
		);

		ob_start();
		$gateway->email_sepa( $order, false, false );
		$customer_html = ob_get_clean();

		$this->assertStringContainsString( 'MANDAT-77', $customer_html );
		$this->assertStringContainsString( 'DE98ZZZ09999999999', $customer_html );
		$this->assertStringContainsString( 'pre-notification', $customer_html );

		update_option(
			'woocommerce_direct-debit_settings',
			array(
				'enabled'                       => 'yes',
				'enable_pre_notification'       => 'no',
				'company_identification_number' => 'DE98ZZZ09999999999',
			)
		);

		$gateway = new WC_GZD_Gateway_Direct_Debit();

		ob_start();
		$gateway->email_sepa( $order, false, false );
		$customer_html = ob_get_clean();

		$this->assertStringNotContainsString( 'MANDAT-77', $customer_html );
		$this->assertStringNotContainsString( 'pre-notification', $customer_html );
	}

	public function test_individual_collection_date() {
		$future = gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' +20 days' ) );
		$order  = $this->save_admin_fields( $this->create_order(), array( '_direct_debit_collection_date' => $future ) );

		$this->assertSame( $future, $order->get_meta( '_direct_debit_collection_date' ) );
		$this->assertSame( $future, date_i18n( 'Y-m-d', $this->gateway->get_debit_date( $order ) ) );
		$this->assertSame( $future, $this->gateway->get_collection_date( $order ) );

		// Collection dates in the past are moved to the next day.
		$order    = $this->save_admin_fields( $order, array( '_direct_debit_collection_date' => '2024-01-15' ) );
		$tomorrow = gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' +1 day' ) );

		$this->assertSame( $tomorrow, $this->gateway->get_collection_date( $order ) );

		// Invalid values are ignored.
		$order = $this->save_admin_fields( $order, array( '_direct_debit_collection_date' => '15.01.2024' ) );
		$this->assertSame( '2024-01-15', $order->get_meta( '_direct_debit_collection_date' ) );

		// An empty value falls back to the order date plus debit days.
		$order = $this->save_admin_fields( $order, array( '_direct_debit_collection_date' => '' ) );
		$this->assertSame( '', $order->get_meta( '_direct_debit_collection_date' ) );
		$this->assertSame( '2026-03-15', date_i18n( 'Y-m-d', $this->gateway->get_debit_date( $order ) ) );
	}

	public function test_sepa_xml_references_are_stored_on_export() {
		update_option(
			'woocommerce_direct-debit_settings',
			array(
				'company_account_holder'        => 'Test GmbH',
				'company_account_iban'          => 'DE02120300000000202051',
				'company_account_bic'           => 'BYLADEM1001',
				'company_identification_number' => 'DE98 ZZZ0 9999 9999 99',
			)
		);

		$gateway = new WC_GZD_Gateway_Direct_Debit();
		$today   = current_time( 'Y-m-d' );
		$first   = $this->create_export_order( 'MANDAT-A', PaymentInformation::S_ONEOFF, $today . ' 10:00:00', $today );
		$second  = $this->create_export_order( 'MANDAT-B', PaymentInformation::S_ONEOFF, $today . ' 10:00:00', $today );

		$this->assertSame( 'DE98ZZZ09999999999', $gateway->get_creditor_id() );
		$this->assertSame( 'ORDER-' . $first->get_order_number(), $gateway->get_end_to_end_id( $first ) );

		$xml = new DOMDocument();
		$xml->loadXML( $gateway->get_sepa_xml( array( $first, $second ) ) );
		$path = new DOMXPath( $xml );
		$path->registerNamespace( 's', $xml->documentElement->namespaceURI );

		$this->assertSame( 'ORDER-' . $first->get_order_number(), $path->evaluate( 'string(//s:DrctDbtTxInf[1]/s:PmtId/s:EndToEndId)' ) );
		$this->assertSame( 'ORDER-' . $second->get_order_number(), $path->evaluate( 'string(//s:DrctDbtTxInf[2]/s:PmtId/s:EndToEndId)' ) );
		// Bank default: no batch booking element.
		$this->assertSame( 0, $path->query( '//s:BtchBookg' )->length );

		$msg_id     = $path->evaluate( 'string(//s:GrpHdr/s:MsgId)' );
		$payment_id = $path->evaluate( 'string(//s:PmtInf/s:PmtInfId)' );

		$gateway->mark_orders_exported( array( $first, $second ) );

		foreach ( array( $first, $second ) as $order ) {
			$order = wc_get_order( $order->get_id() );

			$this->assertSame( $msg_id, $order->get_meta( '_direct_debit_message_id' ) );
			$this->assertSame( $payment_id, $order->get_meta( '_direct_debit_payment_id' ) );
			$this->assertSame( 'ORDER-' . $order->get_order_number(), $order->get_meta( '_direct_debit_end_to_end_id' ) );
			$this->assertSame( wc_format_decimal( $order->get_total(), 2 ), $order->get_meta( '_direct_debit_amount' ) );
		}

		// The exported date is the same for all orders of an export.
		$this->assertSame( wc_get_order( $first->get_id() )->get_meta( '_direct_debit_exported_date' ), wc_get_order( $second->get_id() )->get_meta( '_direct_debit_exported_date' ) );
	}

	public function test_mark_orders_exported_with_stored_references() {
		update_option(
			'woocommerce_direct-debit_settings',
			array(
				'company_account_holder'        => 'Test GmbH',
				'company_account_iban'          => 'DE02120300000000202051',
				'company_account_bic'           => 'BYLADEM1001',
				'company_identification_number' => 'DE98ZZZ09999999999',
			)
		);

		$gateway = new WC_GZD_Gateway_Direct_Debit();
		$order   = $this->create_export_order( 'MANDAT-LATER', PaymentInformation::S_ONEOFF, current_time( 'Y-m-d' ) . ' 10:00:00', current_time( 'Y-m-d' ) );

		$gateway->get_sepa_xml( array( $order ) );
		$references = $gateway->get_sepa_references();

		$this->assertArrayHasKey( $order->get_id(), $references );

		// E.g. after the bank accepted the direct debits within a later request.
		$other = new WC_GZD_Gateway_Direct_Debit();
		$other->mark_orders_exported( array( $order ), $references, 'Submitted to the bank.' );

		$order = wc_get_order( $order->get_id() );
		$notes = wc_get_order_notes( array( 'order_id' => $order->get_id() ) );

		$this->assertTrue( $other->is_exported( $order ) );
		$this->assertSame( $references[ $order->get_id() ]['payment_id'], $order->get_meta( '_direct_debit_payment_id' ) );
		$this->assertSame( 'ORDER-' . $order->get_order_number(), $order->get_meta( '_direct_debit_end_to_end_id' ) );
		$this->assertSame( 'Submitted to the bank.', $notes[0]->content );
	}

	public function test_export_skip_reason() {
		$order  = $this->create_order();
		$filter = function ( $reason, $skip_order ) use ( $order ) {
			return $skip_order->get_id() === $order->get_id() ? ' Already submitted to the bank. ' : $reason;
		};

		$this->assertSame( '', $this->gateway->get_export_skip_reason( $order ) );

		add_filter( 'woocommerce_gzd_direct_debit_export_skip_reason', $filter, 10, 2 );
		$reason = $this->gateway->get_export_skip_reason( $order );
		$other  = $this->gateway->get_export_skip_reason( $this->create_order() );
		remove_filter( 'woocommerce_gzd_direct_debit_export_skip_reason', $filter, 10 );

		$this->assertSame( 'Already submitted to the bank.', $reason );
		$this->assertSame( '', $other );
	}

	public function test_sepa_xml_end_to_end_id_filter() {
		$order  = $this->create_order();
		$filter = function () {
			return 'Ünzulässig/€-0123456789012345678901234567890123456789';
		};

		add_filter( 'woocommerce_gzd_direct_debit_sepa_xml_end_to_end_id', $filter );
		$end_to_end_id = $this->gateway->get_end_to_end_id( $order );
		remove_filter( 'woocommerce_gzd_direct_debit_sepa_xml_end_to_end_id', $filter );

		$this->assertSame( 'nzulssig/-0123456789012345678901234', $end_to_end_id );
		$this->assertSame( 35, strlen( $end_to_end_id ) );
	}

	public function test_sepa_xml_batch_booking() {
		$settings = array(
			'company_account_holder'        => 'Test GmbH',
			'company_account_iban'          => 'DE02120300000000202051',
			'company_account_bic'           => 'BYLADEM1001',
			'company_identification_number' => 'DE98ZZZ09999999999',
		);

		foreach ( array(
			'no'  => 'false',
			'yes' => 'true',
		) as $setting => $expected ) {
			update_option( 'woocommerce_direct-debit_settings', array_merge( $settings, array( 'batch_booking' => $setting ) ) );

			$gateway = new WC_GZD_Gateway_Direct_Debit();
			$order   = $this->create_export_order( 'MANDAT-BATCH', PaymentInformation::S_ONEOFF, current_time( 'Y-m-d' ) . ' 10:00:00', current_time( 'Y-m-d' ) );

			$xml = new DOMDocument();
			$xml->loadXML( $gateway->get_sepa_xml( array( $order ) ) );
			$path = new DOMXPath( $xml );
			$path->registerNamespace( 's', $xml->documentElement->namespaceURI );

			$this->assertSame( $expected, $path->evaluate( 'string(//s:PmtInf/s:BtchBookg)' ) );
		}
	}

	public function test_sepa_xml_without_bic() {
		update_option(
			'woocommerce_direct-debit_settings',
			array(
				'company_account_holder'        => 'Test GmbH',
				'company_account_iban'          => 'DE02120300000000202051',
				'company_account_bic'           => '',
				'company_identification_number' => 'DE98ZZZ09999999999',
				'pain_format'                   => 'pain.008.001.08',
			)
		);

		$gateway = new WC_GZD_Gateway_Direct_Debit();
		$order   = $this->create_export_order( 'MANDAT-NOBIC', PaymentInformation::S_ONEOFF, current_time( 'Y-m-d' ) . ' 10:00:00', current_time( 'Y-m-d' ) );
		$order->update_meta_data( '_direct_debit_bic', '' );
		$order->save();

		$xml = new DOMDocument();
		$xml->loadXML( $gateway->get_sepa_xml( array( $order ) ) );
		$path = new DOMXPath( $xml );
		$path->registerNamespace( 's', $xml->documentElement->namespaceURI );

		$this->assertSame( 0, $path->query( '//s:BICFI|//s:BIC' )->length );
		$this->assertSame( 'NOTPROVIDED', $path->evaluate( 'string(//s:DbtrAgt/s:FinInstnId/s:Othr/s:Id)' ) );
		$this->assertSame( 'NOTPROVIDED', $path->evaluate( 'string(//s:CdtrAgt/s:FinInstnId/s:Othr/s:Id)' ) );
	}

	public function test_bic_required_outside_eea_only() {
		// EU and EEA (EFTA except Switzerland), incl. territories using their own IBAN country code.
		$this->assertFalse( $this->gateway->is_bic_required( 'DE89 3704 0044 0532 0130 00' ) );
		$this->assertFalse( $this->gateway->is_bic_required( 'AT611904300234573201' ) );
		$this->assertFalse( $this->gateway->is_bic_required( 'NO9386011117947' ) );
		$this->assertFalse( $this->gateway->is_bic_required( 'LI21088100002324013AA' ) );
		$this->assertFalse( $this->gateway->is_bic_required( 'IS140159260076545510730339' ) );
		$this->assertFalse( $this->gateway->is_bic_required( 'GP1120041010050500013M02606' ) );

		// SEPA countries outside the EEA.
		$this->assertTrue( $this->gateway->is_bic_required( 'CH9300762011623852957' ) );
		$this->assertTrue( $this->gateway->is_bic_required( 'GB29NWBK60161331926819' ) );
		$this->assertTrue( $this->gateway->is_bic_required( 'MC5811222000010123456789030' ) );
		$this->assertTrue( $this->gateway->is_bic_required( 'SM86U0322509800000000270100' ) );
		$this->assertTrue( $this->gateway->is_bic_required( '' ) );
	}

	public function test_bic_required_for_legacy_pain_format() {
		update_option( 'woocommerce_direct-debit_settings', array( 'pain_format' => 'pain.008.002.02' ) );

		$gateway = new WC_GZD_Gateway_Direct_Debit();

		$this->assertTrue( $gateway->is_bic_required( 'DE89370400440532013000' ) );
		$this->assertSame( array(), $gateway->get_bic_optional_countries() );
	}

	public function test_bic_required_filter() {
		add_filter( 'woocommerce_gzd_direct_debit_bic_optional_countries', '__return_empty_array' );

		$this->assertTrue( $this->gateway->is_bic_required( 'DE89370400440532013000' ) );

		remove_filter( 'woocommerce_gzd_direct_debit_bic_optional_countries', '__return_empty_array' );
	}

	public function test_bic_optional_countries() {
		$countries = $this->gateway->get_bic_optional_countries();

		$this->assertContains( 'DE', $countries );
		$this->assertContains( 'NO', $countries );
		$this->assertNotContains( 'CH', $countries );
		$this->assertNotContains( 'GB', $countries );
	}

	public function test_mandate_text_without_bic() {
		$text = $this->gateway->generate_mandate_text(
			array(
				'account_holder' => 'Max Mustermann',
				'account_iban'   => 'DE89370400440532013000',
				'account_swift'  => '',
			)
		);

		$this->assertStringNotContainsString( 'BIC', $text );
		$this->assertStringContainsString( 'IBAN: DE89370400440532013000', $text );
		$this->assertStringContainsString( 'Max Mustermann', $text );

		$text = $this->gateway->generate_mandate_text( array( 'account_swift' => 'COBADEFFXXX' ) );
		$this->assertStringContainsString( 'BIC: COBADEFFXXX', $text );
	}
}
