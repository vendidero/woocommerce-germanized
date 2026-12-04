<?php

/**
 * Country specific (DE, AT, CH/LI) behaviour.
 *
 * @package Germanized/Tests
 */
class WC_GZD_Tests_Countries extends WC_GZD_Unit_Test_Case {

	protected $base_country = '';

	public function setUp(): void {
		parent::setUp();

		$this->base_country = get_option( 'woocommerce_default_country' );
	}

	public function tearDown(): void {
		update_option( 'woocommerce_default_country', $this->base_country );
		delete_option( 'woocommerce_gzd_small_enterprise_text' );

		parent::tearDown();
	}

	protected function set_base_country( $country ) {
		update_option( 'woocommerce_default_country', $country );
	}

	public function test_swiss_vat_area() {
		$this->set_base_country( 'CH' );
		$this->assertTrue( wc_gzd_base_country_is_swiss_vat_area() );

		$this->set_base_country( 'LI' );
		$this->assertTrue( wc_gzd_base_country_is_swiss_vat_area() );

		$this->set_base_country( 'AT' );
		$this->assertFalse( wc_gzd_base_country_is_swiss_vat_area() );
	}

	public function test_small_business_notice_by_country() {
		delete_option( 'woocommerce_gzd_small_enterprise_text' );

		$this->set_base_country( 'DE:BE' );
		$this->assertStringContainsString( '§19 (1) UStG', wc_gzd_get_small_business_notice() );

		$this->set_base_country( 'AT' );
		$this->assertStringContainsString( '§ 6 (1) no. 27 UStG', wc_gzd_get_small_business_notice() );

		$this->set_base_country( 'CH:ZH' );
		$this->assertSame( 'We are not registered for VAT, therefore no VAT is charged.', wc_gzd_get_small_business_notice() );

		$this->set_base_country( 'FR' );
		$this->assertStringContainsString( '§19 (1) UStG', wc_gzd_get_small_business_notice() );
	}

	public function test_small_business_notice_replaces_foreign_default() {
		// German default stored on install before the base country was set to Austria.
		update_option( 'woocommerce_gzd_small_enterprise_text', 'Value added tax is not collected, as small businesses according to §19 (1) UStG.' );

		$this->set_base_country( 'AT' );
		$this->assertStringContainsString( '§ 6 (1) no. 27 UStG', wc_gzd_get_small_business_notice() );

		$this->set_base_country( 'DE' );
		$this->assertStringContainsString( '§19 (1) UStG', wc_gzd_get_small_business_notice() );
	}

	public function test_small_business_notice_keeps_custom_text() {
		update_option( 'woocommerce_gzd_small_enterprise_text', 'My custom notice' );
		$this->set_base_country( 'CH' );
		$this->assertSame( 'My custom notice', wc_gzd_get_small_business_notice() );

		update_option( 'woocommerce_gzd_small_enterprise_text', '' );
		$this->assertSame( '', wc_gzd_get_small_business_notice() );
	}

	public function test_small_business_legal_reference() {
		$this->set_base_country( 'AT' );
		$this->assertStringContainsString( 'ris.bka.gv.at', wc_gzd_get_small_business_legal_reference()['url'] );

		$this->set_base_country( 'LI' );
		$this->assertSame( 'Art. 10 MWSTG', wc_gzd_get_small_business_legal_reference()['title'] );
	}

	public function test_swiss_default_settings() {
		$this->set_base_country( 'CH:ZH' );

		delete_option( 'woocommerce_specific_ship_to_countries' );
		delete_option( 'woocommerce_specific_allowed_countries' );

		WC_GZD_Install::set_default_settings();

		$this->assertSame( array( 'CH', 'LI', 'DE', 'AT' ), get_option( 'woocommerce_specific_allowed_countries' ) );
		$this->assertSame( array( 'CH', 'LI', 'DE', 'AT' ), get_option( 'woocommerce_specific_ship_to_countries' ) );
		$this->assertSame( 'CHF', get_option( 'woocommerce_currency' ) );
		$this->assertSame( "'", get_option( 'woocommerce_price_thousand_sep' ) );
		$this->assertSame( '.', get_option( 'woocommerce_price_decimal_sep' ) );
	}

	public function test_eu_default_settings() {
		$this->set_base_country( 'AT' );

		delete_option( 'woocommerce_specific_ship_to_countries' );
		delete_option( 'woocommerce_specific_allowed_countries' );

		WC_GZD_Install::set_default_settings();

		$allowed = get_option( 'woocommerce_specific_allowed_countries' );

		$this->assertContains( 'AT', $allowed );
		$this->assertContains( 'LI', $allowed );
		$this->assertNotContains( 'CH', $allowed );
		$this->assertSame( 'EUR', get_option( 'woocommerce_currency' ) );
	}

	public function test_swiss_tax_rates() {
		$this->set_base_country( 'CH' );

		WC_GZD_Install::create_tax_rates();
		// Importing twice must not create duplicates.
		WC_GZD_Install::create_tax_rates();

		$slugs = \Vendidero\EUTaxHelper\Helper::get_tax_class_slugs();

		$standard = $this->get_rates_by_country( '' );
		$reduced  = $this->get_rates_by_country( $slugs['reduced'] );

		$this->assertSame( array( 8.1 ), $standard['CH'] );
		$this->assertSame( array( 8.1 ), $standard['LI'] );
		$this->assertSame( array( 2.6 ), $reduced['CH'] );
		$this->assertArrayNotHasKey( 'DE', $standard );
	}

	protected function get_rates_by_country( $tax_class ) {
		$rates = array();

		foreach ( WC_Tax::get_rates_for_tax_class( $tax_class ) as $rate ) {
			$rates[ $rate->tax_rate_country ][] = (float) $rate->tax_rate;
		}

		return $rates;
	}
}
