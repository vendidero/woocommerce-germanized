<?php

/**
 * Structural adjustments of the WooCommerce checkout block markup (render_block).
 */
class WC_GZD_Tests_Checkout_Block_Markup extends WC_GZD_Unit_Test_Case {

	protected $instantiated = false;

	public function setUp(): void {
		parent::setUp();

		$this->instantiated = false;
	}

	/**
	 * Apply the render_block callbacks registered by the Germanized checkout block only.
	 */
	protected function render( $content ) {
		global $wp_filter;

		$block = array(
			'blockName' => 'woocommerce/checkout',
			'attrs'     => array(),
		);
		$found = 0;

		foreach ( $wp_filter['render_block']->callbacks as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				if ( $callback['function'] instanceof Closure ) {
					$reflection = new ReflectionFunction( $callback['function'] );

					if ( '/src/Blocks/Checkout.php' === substr( str_replace( '\\', '/', $reflection->getFileName() ), -strlen( '/src/Blocks/Checkout.php' ) ) ) {
						$content = call_user_func( $callback['function'], $content, $block );
						++$found;
					}
				}
			}
		}

		if ( 0 === $found && ! $this->instantiated ) {
			/**
			 * Blocks are not loaded within the test environment - hooks are restored after each test.
			 */
			new \Vendidero\Germanized\Blocks\Checkout();
			$this->instantiated = true;

			return $this->render( $content );
		}

		$this->assertGreaterThan( 0, $found );

		return $content;
	}

	public function test_submit_markup_inserted_before_checkout_fields() {
		$content = '<div class="wp-block-woocommerce-checkout alignwide wc-block-checkout is-loading"><div class="wp-block-woocommerce-checkout-totals-block"></div>' . "\n" . '<div class="wp-block-woocommerce-checkout-fields-block" data-block-name="woocommerce/checkout-fields-block"></div></div>';
		$html    = $this->render( $content );

		$this->assertStringContainsString( 'wc-gzd-checkout-has-custom-submit', $html );
		$this->assertSame( 1, substr_count( $html, 'wc-gzd-checkout-submit' ) );
		$this->assertStringContainsString( '<div class="wc-gzd-checkout-submit">', $html );
		$this->assertMatchesRegularExpression( '/<\/div><\/div><\/div>\n<div class="wp-block-woocommerce-checkout-fields-block" data-block-name="woocommerce\/checkout-fields-block">/', $html );
	}

	/**
	 * Back-references (e.g. $0) within (post) attribute values must not be expanded.
	 */
	public function test_back_references_in_attributes_are_not_expanded() {
		foreach ( array( '$0', '\\0', '${0}', '$1' ) as $reference ) {
			$fields  = '<div class="a data-gzdmark=1 ' . $reference . ' b" data-block-name="woocommerce/checkout-fields-block">fields</div>';
			$content = '<div class="wp-block-woocommerce-checkout"><div class="first">first</div>' . "\n" . $fields . '</div>';
			$html    = $this->render( $content );

			$this->assertStringContainsString( $fields, $html, $reference );
			$this->assertSame( 1, substr_count( $html, 'data-gzdmark' ), $reference );
			$this->assertSame( 1, substr_count( $html, 'data-block-name="woocommerce/checkout-fields-block"' ), $reference );
		}
	}

	public function test_data_block_name_within_other_attribute_is_ignored() {
		$fields  = '<div class="x data-block-name=&quot;woocommerce/checkout-fields-block&quot; $0" data-a="1">no fields</div>';
		$content = '<div class="wp-block-woocommerce-checkout"><div class="first">first</div>' . "\n" . $fields . '</div>';
		$html    = $this->render( $content );

		// The fields block is not located (legacy layout fallback), the attribute values stay unchanged.
		$this->assertStringNotContainsString( 'wc-gzd-checkout-v2', $html );
		$this->assertStringContainsString( 'first</div>' . "\n" . '<div class="x data-block-name=&quot;woocommerce/checkout-fields-block&quot; $0" data-a="1">no fields', $html );
		$this->assertSame( 1, substr_count( $html, 'data-a="1"' ) );
	}

	public function test_legacy_layout_submit_markup_inserted_at_the_end() {
		$content = '<div class="wp-block-woocommerce-checkout alignwide"><div class="a $0 b">fields</div><div class="wp-block-woocommerce-checkout-totals-block">totals</div>' . "\n" . '</div>';
		$html    = $this->render( $content );

		$this->assertStringContainsString( '<div class="a $0 b">fields</div>', $html );
		$this->assertStringContainsString( 'totals<div class="wc-gzd-checkout-submit">', $html );
		$this->assertStringEndsWith( 'class="wp-block-woocommerce-checkout-actions-block"></div></div></div>' . "\n" . '</div>', $html );
	}

	public function test_empty_terms_block_replaced_with_checkboxes() {
		add_filter( 'woocommerce_gzd_checkout_block_replace_terms_block', '__return_true' );

		$terms   = '<div class="t $0 \\0" data-block-name="woocommerce/checkout-terms-block"> </div>';
		$content = '<div class="wp-block-woocommerce-checkout"><div class="first">first</div><div data-block-name="woocommerce/checkout-fields-block">' . $terms . '<div class="after $1">after</div></div></div>';
		$html    = $this->render( $content );

		$this->assertStringNotContainsString( 'woocommerce/checkout-terms-block', $html );
		$this->assertSame( 1, substr_count( $html, 'data-block-name="woocommerce-germanized/checkout-checkboxes"' ) );
		$this->assertStringContainsString( '<div data-block-name="woocommerce-germanized/checkout-checkboxes" class="wp-block-woocommerce-germanized-checkout-checkboxes"></div><div class="after $1">after</div>', $html );

		// Non-empty terms blocks are kept.
		$terms   = '<div data-block-name="woocommerce/checkout-terms-block"><p>custom</p></div>';
		$content = '<div class="wp-block-woocommerce-checkout"><div data-block-name="woocommerce/checkout-fields-block">' . $terms . '</div></div>';

		$this->assertStringContainsString( $terms, $this->render( $content ) );

		remove_filter( 'woocommerce_gzd_checkout_block_replace_terms_block', '__return_true' );
	}
}
