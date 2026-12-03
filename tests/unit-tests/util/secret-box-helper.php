<?php

/**
 * Auto-inserting the encryption key into the wp-config.php must never produce a broken file.
 */
class WC_GZD_Tests_Util_Secret_Box_Helper extends WC_GZD_Unit_Test_Case {

	protected $constant = 'WC_GZD_TEST_ENCRYPTION_KEY';

	protected $key = 'abcdef0123456789';

	protected function insert( $config ) {
		return WC_GZD_Secret_Box_Helper::insert_key_into_config( $config, $this->constant, $this->key );
	}

	protected function assertValidConfig( $content ) {
		$this->assertIsString( $content );

		// Throws a ParseError in case the contents are not valid PHP.
		token_get_all( $content, TOKEN_PARSE );

		$this->assertSame( 1, substr_count( $content, "define( '{$this->constant}', '{$this->key}' );" ) );
	}

	public function test_default_config() {
		$config = "<?php\ndefine( 'DB_NAME', 'wp' );\n\$table_prefix = 'wp_';\n\n/* That's all, stop editing! Happy publishing. */\n\n/** Absolute path to the WordPress directory. */\nif ( ! defined( 'ABSPATH' ) ) {\n\tdefine( 'ABSPATH', __DIR__ . '/' );\n}\n\nrequire_once ABSPATH . 'wp-settings.php';\n";
		$result = $this->insert( $config );

		$this->assertValidConfig( $result );
		$this->assertStringContainsString( "define( '{$this->constant}', '{$this->key}' );\n/* That's all, stop editing!", $result );
	}

	public function test_line_endings_are_kept() {
		$config = "<?php\r\ndefine( 'DB_NAME', 'wp' );\r\n/* That's all, stop editing! Happy publishing. */\r\nrequire_once ABSPATH . 'wp-settings.php';\r\n";
		$result = $this->insert( $config );

		$this->assertValidConfig( $result );
		$this->assertStringNotContainsString( "\n", str_replace( "\r\n", '', $result ) );
	}

	/**
	 * The stop editing comment may be translated or missing: fall back to the line loading WordPress. Inserting after
	 * the last line starting with define( (as done before) breaks multi-line statements.
	 */
	public function test_config_without_stop_editing_comment() {
		$config = "<?php\ndefine( 'DB_NAME', 'wp' );\ndefine( 'WP_HOME', 'https://' .\n\t\$_SERVER['HTTP_HOST'] );\n/* Das war’s, Schluss mit dem Bearbeiten! Viel Spaß. */\nrequire_once ABSPATH . 'wp-settings.php';\n";
		$result = $this->insert( $config );

		$this->assertValidConfig( $result );
		$this->assertStringContainsString( "define( '{$this->constant}', '{$this->key}' );\nrequire_once ABSPATH . 'wp-settings.php';", $result );

		// The comment is part of a multi-line comment: the constant must not end up within the comment.
		$config = "<?php\ndefine( 'DB_NAME', 'wp' );\n/*\n * That's all, stop editing! Happy publishing.\n */\nrequire_once( ABSPATH . 'wp-settings.php' );\n";
		$result = $this->insert( $config );

		$this->assertValidConfig( $result );
		$this->assertStringContainsString( "*/\ndefine( '{$this->constant}'", $result );
	}

	public function test_unsafe_configs_are_left_untouched() {
		// Already defined.
		$this->assertFalse( $this->insert( "<?php\ndefine( '{$this->constant}', 'x' );\n" ) );
		// Invalid PHP.
		$this->assertFalse( $this->insert( "<?php\ndefine( 'DB_NAME', 'wp'\n" ) );
		// Custom configs without a known place to insert the constant.
		$this->assertFalse( $this->insert( "<?php\ndefine( 'DB_NAME', 'wp' );\nrequire __DIR__ . '/config/base.php';\n" ) );
		// The result would not be valid PHP.
		$this->assertFalse( $this->insert( "<?php\ndefine( 'A', array(\n/* That's all, stop editing! Happy publishing. */\n) );\n" ) );
		$this->assertFalse( $this->insert( '' ) );
	}
}
