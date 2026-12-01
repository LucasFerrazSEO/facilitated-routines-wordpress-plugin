<?php
// phpcs:ignoreFile -- Never shipped.
// Addresses are read as a browser would, and the address of an internal network is never public.

use FacilitatedRoutines\Modules\Links\AddressPolicy;
use FacilitatedRoutines\Modules\Links\Url;

same( 'url clean', 'https://example.com/a', Url::clean( " https://exam\nple.com/a " ) );
foreach ( array( '' => 'special', '#top' => 'special', 'mailto:a@example.com' => 'special', 'TEL:123' => 'special', 'data:image/png,x' => 'special', '/a' => 'http', 'a/b' => 'http', '//example.org/a' => 'http', 'HTTPS://example.org' => 'http', 'http://' => 'invalid' ) as $url => $kind ) {
	same( "url kind {$url}", $kind, Url::kind( $url ) );
}
foreach ( array( '/a' => true, 'a' => true, 'https://example.com/a' => true, 'https://www.example.com' => true, '//EXAMPLE.com./a' => true, 'https://example.com.evil.test/' => false, 'https://notexample.com' => false, 'https://sub.example.com' => false ) as $url => $inside ) {
	same( "url internal {$url}", $inside, Url::is_internal( $url ) );
}
foreach ( array( 'a/b' => true, '../a' => true, '/a' => false, 'https://example.com' => false, '' => false ) as $url => $relative ) {
	same( "url relative {$url}", $relative, Url::is_path_relative( $url ) );
}

foreach ( array( '8.8.8.8', '1.1.1.1', '2606:4700:4700::1111' ) as $ip ) {
	same( "public {$ip}", true, AddressPolicy::is_public( $ip ) );
}
foreach ( array( '127.0.0.1', '10.0.0.1', '172.16.0.1', '192.168.1.1', '169.254.1.1', '100.64.0.1', '0.0.0.0', '224.0.0.1', '255.255.255.255', '::1', '::', 'fe80::1', 'fd00::1', '::ffff:127.0.0.1', 'not-an-address', '' ) as $ip ) {
	same( "not public {$ip}", false, AddressPolicy::is_public( $ip ) );
}
