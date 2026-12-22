<?php
/**
 * Determines the newest automattic/jetpack-autoloader major versions a plugin may ship, based on the
 * "Requires PHP" and "Requires at least" (WordPress) headers of its main plugin file.
 *
 * composer.json files require the autoloader via a wide range (e.g. ^2.11.18 || ^3.0 || ^4.0 || ^5.0 || ^6.0)
 * so that packages bundled within other plugins never restrict the autoloader version of the bundling plugin.
 * Builds (release, CI) narrow the range to the versions supporting the minimum requirements of the plugin
 * via --apply, the headers stay the single source of truth:
 *
 * - 2.x: any PHP version
 * - 3.x: PHP >= 7.0
 * - 4.x: PHP >= 7.2
 * - 5.x: PHP >= 7.2, WordPress >= 6.6 (Composer >= 2.2)
 * - 6.x: PHP >= 7.4, WordPress >= 6.6
 *
 * Usage: php bin/jetpack-autoloader-constraint.php [plugin-dir] [--apply]
 *
 * Prints the constraint. --apply additionally runs `composer require automattic/jetpack-autoloader:{constraint} --no-update`
 * within the plugin directory (modifies its composer.json, build only).
 */

$args       = array_slice( $argv, 1 );
$apply      = in_array( '--apply', $args, true );
$args       = array_values( array_diff( $args, array( '--apply' ) ) );
$plugin_dir = rtrim( isset( $args[0] ) ? $args[0] : getcwd(), '/' );

function jac_fail( $message ) {
	fwrite( STDERR, $message . PHP_EOL );
	exit( 1 );
}

function jac_header( $content, $header ) {
	if ( preg_match( '/^[ \t\/*#@]*' . preg_quote( $header, '/' ) . ':(.*)$/mi', $content, $match ) ) {
		return trim( $match[1] );
	}

	return '';
}

if ( ! is_dir( $plugin_dir ) || ! file_exists( $plugin_dir . '/composer.json' ) ) {
	jac_fail( "No composer.json found within {$plugin_dir}." );
}

$main_file = '';

foreach ( glob( $plugin_dir . '/*.php' ) as $file ) {
	$content = file_get_contents( $file, false, null, 0, 8192 );

	if ( '' !== jac_header( $content, 'Plugin Name' ) ) {
		$main_file = $file;
		break;
	}
}

// Packages without a main plugin file (e.g. libraries) fall back to readme.txt or the most restrictive assumption.
$content  = ! empty( $main_file ) ? file_get_contents( $main_file, false, null, 0, 8192 ) : '';
$min_php  = jac_header( $content, 'Requires PHP' );
$min_wp   = jac_header( $content, 'Requires at least' );
$readme   = $plugin_dir . '/readme.txt';
$readme_c = file_exists( $readme ) ? file_get_contents( $readme, false, null, 0, 8192 ) : '';

// Fall back to readme.txt, then to the most restrictive assumption.
$min_php = '' !== $min_php ? $min_php : jac_header( $readme_c, 'Requires PHP' );
$min_wp  = '' !== $min_wp ? $min_wp : jac_header( $readme_c, 'Requires at least' );
$min_php = '' !== $min_php ? $min_php : '5.6';
$min_wp  = '' !== $min_wp ? $min_wp : '0';

$majors = array( '^2.11.18' );

if ( version_compare( $min_php, '7.0', '>=' ) ) {
	$majors[] = '^3.0';
}

if ( version_compare( $min_php, '7.2', '>=' ) ) {
	$majors[] = '^4.0';

	if ( version_compare( $min_wp, '6.6', '>=' ) ) {
		$majors[] = '^5.0';

		if ( version_compare( $min_php, '7.4', '>=' ) ) {
			$majors[] = '^6.0';
		}
	}
}

$constraint = implode( ' || ', $majors );

fwrite( STDERR, sprintf( '%s: Requires PHP %s, WordPress %s -> automattic/jetpack-autoloader %s', ! empty( $main_file ) ? basename( $main_file ) : basename( realpath( $plugin_dir ) ), $min_php, $min_wp, $constraint ) . PHP_EOL );

if ( $apply ) {
	$command = sprintf( 'composer require %s --no-update --no-interaction --working-dir=%s', escapeshellarg( 'automattic/jetpack-autoloader:' . $constraint ), escapeshellarg( $plugin_dir ) );

	passthru( $command, $status );

	if ( 0 !== $status ) {
		exit( $status ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}

echo $constraint . PHP_EOL; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
