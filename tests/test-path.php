<?php
// phpcs:ignoreFile -- Never shipped.
// The 404 log keeps the address without what could identify the visitor.

use FacilitatedRoutines\Modules\Traffic\Path;

$cases = array(
	'/page/'                                            => '/page/',
	'/page'                                             => '/page',
	''                                                  => '/',
	'https://example.com/a/b/?email=a@example.com#top'  => '/a/b/',
	'/a//b'                                             => '/a/b',
	'/a%2Fb'                                            => '/a/b',
	'/user/ana@example.com/'                            => '/user/[hidden]/',
	'/user/ana%2540example.com'                         => '/user/[hidden]',
	'/from/192.0.2.10/x'                                => '/from/[hidden]/x',
	'/call/+55 31 99999-0000'                           => '/call/+[hidden]',
	'/doc/123.456.789-09'                               => '/doc/[hidden]',
	'/2026/11/30/post'                                  => '/2026/11/30/post',
	'/photo-20261130.jpg'                               => '/photo-20261130.jpg',
	'/token/3f2504e0-4f89-11d3-9a0c-0305e82c3301'       => '/token/[hidden]',
	'/author/maria/page/2'                              => '/author/[hidden]',
	'/search/private words/more'                        => '/search/[hidden]',
	'/a;session=1'                                      => '/a',
	'/wp-content/uploads/image-300x200.jpg'             => '/wp-content/uploads/image-300x200.jpg',
);
foreach ( $cases as $from => $to ) {
	same( "path {$from}", $to, Path::clean( $from ) );
}
same( 'path not text', '/', Path::clean( null ) );
same( 'path length', Path::CHARS, mb_strlen( Path::clean( '/' . str_repeat( 'word-', 400 ) ) ) );
same( 'path bytes that are not text', 1, preg_match( '//u', Path::clean( "/a\xff\xfe" ) ) );
