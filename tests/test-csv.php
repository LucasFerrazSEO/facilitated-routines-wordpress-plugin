<?php
// phpcs:ignoreFile -- Never shipped.
// No cell of the CSV files can be read as a formula.

use FacilitatedRoutines\Modules\Content\Csv;

same( 'csv plain', '"a","1"' . "\r\n", Csv::line( array( 'a', 1 ) ) );
same( 'csv quotes', '"say ""hi"""' . "\r\n", Csv::line( array( 'say "hi"' ) ) );
same( 'csv line break', '"a b"' . "\r\n", Csv::line( array( "a\r\nb" ) ) );
foreach ( array( '=1+1', '+1', '-1', '@x', '|x', '%x', ' =1', "\t=1", '"=1', "\u{FF1D}1" ) as $text ) {
	same( 'csv formula ' . $text, "'", substr( Csv::line( array( $text ) ), 1, 1 ) );
}
same( 'csv after semicolon', '"a;' . "'" . '=1"' . "\r\n", Csv::line( array( 'a;=1' ) ) );
same( 'csv not scalar', '""' . "\r\n", Csv::line( array( array( 1 ) ) ) );
same( 'csv ordinary text', '"a = b"' . "\r\n", Csv::line( array( 'a = b' ) ) );
