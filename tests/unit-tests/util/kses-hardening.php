<?php

/**
 * Class Kses_Hardening.
 *
 * Output which is inserted as HTML must be sanitized consistently, see e.g. the classic templates.
 *
 * @package WooCommerce\Tests\Util
 */
class WC_GZD_Tests_Util_Kses_Hardening extends WC_GZD_Unit_Test_Case {

	public function test_page_shortcode_escapes_text_attribute() {
		$html = _wc_gzd_page_shortcode(
			array(
				'url'  => 'https://example.com/agb',
				'text' => '<img src=x onerror=alert(1)>AGB',
			)
		);

		$this->assertSame( '<a href="https://example.com/agb" target="_blank">&lt;img src=x onerror=alert(1)&gt;AGB</a>', $html );
	}

	public function test_page_shortcode_sanitizes_content() {
		$html = _wc_gzd_page_shortcode( array( 'url' => 'https://example.com/agb' ), '<strong>AGB</strong><img src=x onerror=alert(1)>' );

		$this->assertStringContainsString( '<strong>AGB</strong>', $html );
		$this->assertStringNotContainsString( 'onerror', $html );
	}

	public function test_page_shortcode_default_title() {
		$page_id = $this->factory->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'AGB & Widerruf',
			)
		);

		$html = _wc_gzd_page_shortcode( array( 'id' => $page_id ) );

		$this->assertSame( '<a href="' . esc_url( get_permalink( $page_id ) ) . '" target="_blank">' . get_the_title( $page_id ) . '</a>', $html );
	}

	public function test_prepare_html_for_editor() {
		// Legacy (entity-encoded) values are shown as markup within the editor.
		$this->assertSame( '<strong>Achtung</strong> heiß', wc_gzd_prepare_html_for_editor( '&lt;strong&gt;Achtung&lt;/strong&gt; heiß' ) );
		$this->assertSame( '<p>Text</p>', wc_gzd_prepare_html_for_editor( '<p>Text</p>' ) );

		// Markup created by decoding sanitized plain text is sanitized.
		$prepared = wc_gzd_prepare_html_for_editor( '&lt;img src=x onerror=alert(1)&gt;' );

		$this->assertStringNotContainsString( 'onerror', $prepared );
		$this->assertSame( '', wc_gzd_prepare_html_for_editor( '' ) );
	}

	public function test_legal_checkbox_locations_are_validated_on_save() {
		$checkbox = wc_gzd_get_legal_checkbox( 'terms' );

		$this->assertNotEmpty( $checkbox );

		$supported = $checkbox->get_supporting_locations();
		$name      = $checkbox->get_form_field_id_prefix() . 'locations';

		$checkbox->pre_update_option( array( $supported[0], '" onmouseover="alert(1)', 'unknown' ), array(), $name );

		$this->assertSame( array( $supported[0] ), array_values( $checkbox->get_option( 'locations' ) ) );

		$data = $checkbox->get_data();

		$this->assertSame( array( $supported[0] ), array_keys( $data['location_titles'] ) );
	}

	public function test_variation_options_are_sanitized() {
		$product   = WC_GZD_Helper_Product::create_variation_product();
		$variation = wc_get_product( current( $product->get_children() ) );

		$filter = function () {
			return '<span class="wc-gzd-nutri-score-value">A</span><img src=x onerror=alert(1)>';
		};

		add_filter( 'woocommerce_gzd_product_formatted_nutri_score', $filter );
		$variation->update_meta_data( '_is_food', 'yes' );

		$options = woocommerce_gzd_add_variation_options( array(), $product, $variation );

		remove_filter( 'woocommerce_gzd_product_formatted_nutri_score', $filter );

		$this->assertStringContainsString( '<span class="wc-gzd-nutri-score-value">A</span>', $options['nutri_score'] );
		$this->assertStringNotContainsString( 'onerror', $options['nutri_score'] );
	}
}
