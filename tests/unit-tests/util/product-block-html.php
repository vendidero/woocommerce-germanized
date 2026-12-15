<?php

/**
 * Class Product_Block_Html.
 *
 * Germanized inserts the output of hooks (e.g. the shipping costs notice) into rendered product blocks.
 * The (author-controlled) block markup must stay byte-for-byte unchanged.
 *
 * @package WooCommerce\Tests\Util
 */
class WC_GZD_Tests_Util_Product_Block_Html extends WC_GZD_Unit_Test_Case {

	protected $hook_prefix = 'wc_gzd_test_product_block_after_';

	public function tear_down() {
		remove_all_actions( $this->hook_prefix . 'price' );
		remove_all_actions( $this->hook_prefix . 'title' );

		parent::tear_down();
	}

	protected function get_x_paths() {
		return array(
			'price' => "//div[contains(@class, 'wc-block-featured-product__price')]",
			'title' => "//div[contains(@class, 'wc-block-featured-product__title')]",
		);
	}

	protected function render( $html ) {
		return wc_gzd_register_hooks_in_product_block_html( $html, $this->get_x_paths(), WC_GZD_Helper_Product::create_simple_product(), $this->hook_prefix );
	}

	public function test_inserts_hook_output_after_element() {
		add_action(
			$this->hook_prefix . 'price',
			function () {
				echo '<p class="wc-gzd-additional-info">Shipping</p>';
			}
		);

		$html     = '<div class="wp-block-woocommerce-featured-product"><div class="wc-block-featured-product__title">Mug</div><div class="wc-block-featured-product__price"><span><div>nested</div></span></div><p>after</p></div>';
		$expected = '<div class="wp-block-woocommerce-featured-product"><div class="wc-block-featured-product__title">Mug</div><div class="wc-block-featured-product__price"><span><div>nested</div></span></div><p class="wc-gzd-additional-info">Shipping</p><p>after</p></div>';

		$this->assertSame( $expected, $this->render( $html ) );
	}

	public function test_multiple_locations() {
		add_action(
			$this->hook_prefix . 'price',
			function () {
				echo '<p>price-info</p>';
			}
		);

		add_action(
			$this->hook_prefix . 'title',
			function () {
				echo '<p>title-info</p>';
			}
		);

		$html     = '<div><div class="wc-block-featured-product__title">Mug</div><div class="wc-block-featured-product__price">1 €</div></div>';
		$expected = '<div><div class="wc-block-featured-product__title">Mug</div><p>title-info</p><div class="wc-block-featured-product__price">1 €</div><p>price-info</p></div>';

		$this->assertSame( $expected, $this->render( $html ) );
	}

	public function test_no_output_leaves_html_unchanged() {
		$html = '<div class="wp-block-woocommerce-featured-product"><div class="wc-block-featured-product__price">From</div><span title="&amp;{&gt;}">Mug</span></div>';

		$this->assertSame( $html, $this->render( $html ) );
	}

	/**
	 * Patchstack report: DOMDocument::saveHTML() turned the kses-clean attribute value &amp;{&gt;}
	 * into &{>} (raw >), which wptexturize then treated as the end of the tag.
	 */
	public function test_sanitized_markup_is_not_reserialized() {
		add_action(
			$this->hook_prefix . 'price',
			function () {
				echo '<p class="wc-gzd-additional-info">Shipping</p>';
			}
		);

		$inner = '<span title="&amp;{&gt;}">Mug of the week</span><b title=" tabindex=1 id=YWxlcnQoMSk= autofocus onfocus=eval(atob(this.id)) ">Order now</b>';
		$html  = '<div class="wp-block-woocommerce-featured-product"><div class="wc-block-featured-product__price">From the shop</div>' . $inner . '</div>';

		$this->assertSame( $inner, wp_kses_post( $inner ) );

		$result = $this->render( $html );

		$this->assertSame( '<div class="wp-block-woocommerce-featured-product"><div class="wc-block-featured-product__price">From the shop</div><p class="wc-gzd-additional-info">Shipping</p>' . $inner . '</div>', $result );
		$this->assertStringNotContainsString( '&{>}', $result );

		$texturized = wptexturize( $result );

		$this->assertStringContainsString( '<span title="&amp;{&gt;}">', $texturized );
		$this->assertStringNotContainsString( '&#8221;', $texturized );
	}

	public function brace_payload_provider() {
		return array(
			'named'   => array( '&amp;{&gt;}' ),
			'decimal' => array( '&#38;&#123;&#62;&#125;' ),
			'hex'     => array( '&#x26;&#x7b;&#x3e;&#x7d;' ),
			'no-semi' => array( '&#38&#123&#62}' ),
			'lbrace'  => array( '&amp;&lbrace;&gt;}' ),
			'lcub'    => array( '&amp;&lcub;&gt;}' ),
		);
	}

	/**
	 * Fallback for WordPress versions without WP_HTML_Tag_Processor: the document is re-serialized
	 * but sanitized attribute values must never end up containing a raw > (or &{).
	 *
	 * @dataProvider brace_payload_provider
	 */
	public function test_dom_fallback_does_not_unescape_attributes( $title ) {
		add_action(
			$this->hook_prefix . 'price',
			function () {
				echo '<p class="wc-gzd-additional-info">Shipping</p>';
			}
		);

		$html   = '<div class="wp-block-woocommerce-featured-product"><div class="wc-block-featured-product__price">From the shop</div><span title="' . $title . '">Mug of the week</span><b title=" tabindex=1 autofocus onfocus=alert(1) ">Order now</b></div>';
		$result = wc_gzd_register_hooks_in_product_block_html_via_dom( $html, $this->get_x_paths(), WC_GZD_Helper_Product::create_simple_product(), $this->hook_prefix );

		$this->assertStringContainsString( '<p class="wc-gzd-additional-info">Shipping</p>', $result );
		$this->assertStringNotContainsString( '&{', $result );
		$this->assertDoesNotMatchRegularExpression( '/title="[^"]*>/', $result );

		$texturized = wptexturize( $result );

		$this->assertStringNotContainsString( '&#8221;', $texturized );
		$this->assertDoesNotMatchRegularExpression( '/<span[^>]*onfocus/', $texturized );
	}

	/**
	 * The exact serialization depends on the libxml version (e.g. libxml 2.13+ always uses double quotes
	 * and &quot; within attributes) - compare the parsed result instead.
	 */
	public function test_dom_document_html_preserves_braces() {
		$dom  = wc_gzd_get_dom_document( '<div data-json="{&quot;a&quot;:1}">{ text }</div>' );
		$html = wc_gzd_get_dom_document_html( $dom );

		$this->assertIsString( $html );
		$this->assertStringNotContainsString( 'wcgzdbrace', $html );

		$parsed = new DOMDocument( '1.0', 'utf-8' );
		libxml_use_internal_errors( true );
		$parsed->loadHTML( '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . trim( $html ), LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
		libxml_clear_errors();

		$div = $parsed->getElementsByTagName( 'div' )->item( 0 );

		$this->assertNotNull( $div );
		$this->assertSame( '{"a":1}', $div->getAttribute( 'data-json' ) );
		$this->assertSame( '{ text }', $div->textContent ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
	}

	public function test_element_not_found_in_original_html() {
		add_action(
			$this->hook_prefix . 'price',
			function () {
				echo '<p>info</p>';
			}
		);

		$html = '<div class="wp-block-woocommerce-featured-product"><div class="other">x</div></div>';

		$this->assertSame( $html, $this->render( $html ) );
	}

	public function test_same_class_occurrence() {
		add_action(
			$this->hook_prefix . 'price',
			function () {
				echo '<p>info</p>';
			}
		);

		$x_paths  = array( 'price' => "(//div[contains(@class, 'wc-block-featured-product__price')])[2]" );
		$html     = '<div><div class="wc-block-featured-product__price">1</div><div class="wc-block-featured-product__price">2</div></div>';
		$expected = '<div><div class="wc-block-featured-product__price">1</div><div class="wc-block-featured-product__price">2</div><p>info</p></div>';

		$this->assertSame( $expected, wc_gzd_register_hooks_in_product_block_html( $html, $x_paths, WC_GZD_Helper_Product::create_simple_product(), $this->hook_prefix ) );
	}
}
