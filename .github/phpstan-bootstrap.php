<?php
/**
 * Names that exist only when WordPress or WP-CLI is running, for the static analysis. Never shipped.
 *
 * @package FacilitatedRoutines
 */

// phpcs:ignoreFile

namespace {

define( 'FACIRO_VERSION', '0.0.0' );
define( 'FACIRO_FILE', '' );
define( 'FACIRO_DIR', '' );
define( 'FACIRO_URL', '' );
define( 'FACIRO_MIN_WP', '' );
define( 'FACIRO_MIN_PHP', '' );
define( 'WPINC', 'wp-includes' );

class WP_CLI {
	public static function line( string $message ): void {}
	public static function warning( string $message ): void {}
	public static function success( string $message ): void {}
	/** @return never */
	public static function error( string $message ): void {
		exit;
	}
	/** @param mixed $callback */
	public static function add_command( string $name, $callback ): void {}
}

}

namespace WP_CLI\Utils {

/**
 * @param string                           $format
 * @param array<int, array<string, mixed>> $items
 * @param string[]                         $fields
 */
function format_items( $format, $items, $fields ): void {}

}
