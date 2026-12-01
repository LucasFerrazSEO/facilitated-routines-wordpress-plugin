<?php
/**
 * Tests of the classes that work without WordPress. No dependency, no network, no database.
 *
 * Usage: php tests/run.php
 *
 * @package FacilitatedRoutines
 */

// phpcs:ignoreFile -- Command line, never shipped.

error_reporting( E_ALL );
set_error_handler(
	static function ( $level, $message, $file, $line ) {
		throw new ErrorException( $message, 0, $level, $file, $line );
	}
);

define( 'ABSPATH', __DIR__ . '/' );

// The little of WordPress that these classes ask for.
function wp_check_invalid_utf8( $text, $strip = false ) {
	return 1 === preg_match( '//u', $text ) ? $text : ( $strip ? (string) iconv( 'UTF-8', 'UTF-8//IGNORE', $text ) : '' );
}
function wp_parse_url( $url, $component = -1 ) {
	return parse_url( $url, $component );
}
function home_url( $path = '' ) {
	return 'https://example.com' . $path;
}

require dirname( __DIR__ ) . '/src/autoload.php';

$total  = 0;
$failed = 0;

/**
 * Compares.
 *
 * @param string $name     What is tested.
 * @param mixed  $expected Expected.
 * @param mixed  $actual   Found.
 */
function same( $name, $expected, $actual ) {
	global $total, $failed;
	++$total;
	if ( $expected !== $actual ) {
		++$failed;
		echo "FAIL {$name}\n  expected: " . var_export( $expected, true ) . "\n  found:    " . var_export( $actual, true ) . "\n";
	}
}

foreach ( glob( __DIR__ . '/test-*.php' ) as $file ) {
	$before = $total;
	require $file;
	echo basename( $file ) . ': ' . ( $total - $before ) . "\n";
}
echo "{$total} tests, {$failed} failed\n";
exit( $failed || ! $total ? 1 : 0 );
