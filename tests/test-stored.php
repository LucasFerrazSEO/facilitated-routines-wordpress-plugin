<?php
// phpcs:ignoreFile -- Never shipped.
// Stored values are read without creating objects.

use FacilitatedRoutines\Modules\Media\Stored;

$data = array( 'a' => 1, 'b' => array( 2, null, 1.5, 'text with "quotes"; and {braces}' ), 3 => 'ação' );
same( 'stored array', $data['b'], Stored::read( serialize( $data ) )['b'] );
same( 'stored text', 'ação', Stored::read( serialize( $data ) )[3] );
same( 'stored empty', array(), Stored::read( serialize( array() ) ) );
foreach ( array( '', 'text', 'a:1:{', 'a:1:{i:0;s:9:"x";}', 'a:99999999:{}', serialize( 'text' ) ) as $bad ) {
	same( 'stored refuses ' . $bad, null, Stored::read( $bad ) );
}
$deep = 'i:1;';
for ( $i = 0; $i < 200; $i++ ) {
	$deep = 'a:1:{i:0;' . $deep . '}';
}
same( 'stored refuses too deep', null, Stored::read( $deep ) );
class Faciro_Never_Created {
	public static $count = 0;
	public $x = 1;
	public function __wakeup() {
		++self::$count;
	}
	public function __destruct() {}
}
Stored::read( serialize( array( new Faciro_Never_Created() ) ) );
same( 'stored creates no object', 0, Faciro_Never_Created::$count );
