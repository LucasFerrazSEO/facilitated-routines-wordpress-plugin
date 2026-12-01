<?php
/**
 * Checks that every place that states the version of the plugin agrees.
 *
 * Usage: php .github/scripts/check-metadata.php [folder] [expected version]
 *
 * @package FacilitatedRoutines
 */

// phpcs:disable WordPress -- Command line tool that runs outside WordPress and is never shipped.

$dir      = rtrim( isset( $argv[1] ) && '' !== $argv[1] ? $argv[1] : dirname( __DIR__, 2 ), '/\\' );
$expected = isset( $argv[2] ) ? $argv[2] : '';
$main     = @file_get_contents( $dir . '/facilitated-routines.php' );
$readme   = @file_get_contents( $dir . '/readme.txt' );
$errors   = array();

if ( false === $main || false === $readme ) {
	fwrite( STDERR, "facilitated-routines.php or readme.txt not found in {$dir}\n" );
	exit( 2 );
}

$find = static function ( $label, $pattern, $text ) use ( &$errors ) {
	$total = preg_match_all( $pattern, $text, $found );
	if ( 1 !== $total ) {
		$errors[] = "{$label}: expected once, found {$total} times";
		return '';
	}
	return trim( $found[1][0] );
};

// Only the first comment of the main file and the header of readme.txt are read by WordPress.org.
$header = preg_match( '~/\*\*.*?\*/~s', $main, $m ) ? $m[0] : '';
$parts  = preg_split( '/^== /m', $readme, 2 );
$top    = $parts[0];

$field    = static function ( $name ) {
	return '/^[ \t\/*#@]*' . preg_quote( $name, '/' ) . ':[ \t]*(\S.*)$/m';
};
$constant = static function ( $name ) {
	return '/^\s*define\(\s*[\'"]' . $name . '[\'"]\s*,\s*[\'"]([^\'"]+)[\'"]\s*\)/m';
};

$version = array(
	'header Version'          => $find( 'header Version', $field( 'Version' ), $header ),
	'constant FACIRO_VERSION' => $find( 'constant FACIRO_VERSION', $constant( 'FACIRO_VERSION' ), $main ),
	'readme Stable tag'       => $find( 'readme Stable tag', $field( 'Stable tag' ), $top ),
);
$wp      = array(
	'header Requires at least' => $find( 'header Requires at least', $field( 'Requires at least' ), $header ),
	'constant FACIRO_MIN_WP'   => $find( 'constant FACIRO_MIN_WP', $constant( 'FACIRO_MIN_WP' ), $main ),
	'readme Requires at least' => $find( 'readme Requires at least', $field( 'Requires at least' ), $top ),
);
$php     = array(
	'header Requires PHP'     => $find( 'header Requires PHP', $field( 'Requires PHP' ), $header ),
	'constant FACIRO_MIN_PHP' => $find( 'constant FACIRO_MIN_PHP', $constant( 'FACIRO_MIN_PHP' ), $main ),
	'readme Requires PHP'     => $find( 'readme Requires PHP', $field( 'Requires PHP' ), $top ),
);
$names   = array(
	'header Plugin Name' => $find( 'header Plugin Name', $field( 'Plugin Name' ), $header ),
	'readme title'       => $find( 'readme title', '/^=== (.+) ===\s*$/m', $top ),
);
$domain  = $find( 'header Text Domain', $field( 'Text Domain' ), $header );
$tested  = $find( 'readme Tested up to', $field( 'Tested up to' ), $top );

if ( '' !== $expected ) {
	$version['expected version'] = preg_replace( '/^v/', '', $expected );
}

foreach ( array( $version, $wp, $php, $names ) as $group ) {
	if ( count( array_unique( $group ) ) > 1 ) {
		$line = array();
		foreach ( $group as $label => $value ) {
			$line[] = "{$label} = {$value}";
		}
		$errors[] = 'different values: ' . implode( '; ', $line );
	}
}

$current = $version['header Version'];
if ( ! preg_match( '/^\d+\.\d+\.\d+$/', $current ) ) {
	$errors[] = "version {$current} is not in the form 1.2.3";
}
if ( 'facilitated-routines' !== $domain ) {
	$errors[] = "text domain is {$domain}";
}
if ( '' !== $tested && '' !== $wp['readme Requires at least'] && version_compare( $tested, $wp['readme Requires at least'], '<' ) ) {
	$errors[] = "Tested up to {$tested} is lower than Requires at least {$wp['readme Requires at least']}";
}

// The changelog must open with the current version and have at least one line of text.
$log = preg_match( '/^== Changelog ==\s*$(.*?)(?=^== |\z)/ms', $readme, $m ) ? $m[1] : '';
if ( ! preg_match( '/^= ([^=\r\n]+?) =[ \t]*\r?$(.*?)(?=^= |\z)/ms', $log, $m ) ) {
	$errors[] = 'readme.txt has no changelog entry';
} elseif ( $m[1] !== $current ) {
	$errors[] = "the first changelog entry is {$m[1]}, the version is {$current}";
} elseif ( ! preg_match( '/^\s*[*-] \S/m', $m[2] ) ) {
	$errors[] = "the changelog entry of {$current} is empty";
}

if ( 'trunk' === strtolower( $version['readme Stable tag'] ) ) {
	$errors[] = 'Stable tag must be a version, not trunk';
}

// The panel shows the notice of the new version, so an old one at the top is a forgotten text. WordPress.org cuts it at 300 characters.
$notice = preg_match( '/^== Upgrade Notice ==\s*$(.*?)(?=^== |\z)/ms', $readme, $m ) ? $m[1] : '';
if ( ! preg_match( '/^= ([^=\r\n]+?) =[ \t]*\r?$(.*?)(?=^= |\z)/ms', $notice, $m ) ) {
	$errors[] = 'readme.txt has no upgrade notice';
} elseif ( $m[1] !== $current ) {
	$errors[] = "the first upgrade notice is {$m[1]}, the version is {$current}";
} elseif ( '' === trim( $m[2] ) ) {
	$errors[] = "the upgrade notice of {$current} is empty";
} elseif ( strlen( trim( $m[2] ) ) > 300 ) {
	$errors[] = "the upgrade notice of {$current} has more than 300 characters";
}

// Header of the template of translations, in the form written by wp i18n make-pot.
$pot   = (string) @file_get_contents( $dir . '/languages/facilitated-routines.pot' );
$parts = preg_split( '/\r?\n[ \t]*\r?\n/', $pot, 2 );
$find  = array(
	'Project-Id-Version' => $names['header Plugin Name'] . ' ' . $current,
	'X-Domain'           => 'facilitated-routines',
);
foreach ( $find as $key => $value ) {
	$found = preg_match( '/^"' . $key . ': (.*?)\\\\n"\r?$/m', $parts[0], $m ) ? $m[1] : 'missing';
	if ( $found !== $value ) {
		$errors[] = "{$key} in the .pot is {$found}, expected {$value}";
	}
}

if ( $errors ) {
	foreach ( $errors as $error ) {
		fwrite( STDERR, "ERROR: {$error}\n" );
	}
	exit( 1 );
}
echo "OK: version {$current}, WordPress {$wp['readme Requires at least']} to {$tested}, PHP {$php['readme Requires PHP']} or later\n";
