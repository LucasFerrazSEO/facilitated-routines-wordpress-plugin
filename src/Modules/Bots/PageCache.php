<?php
/**
 * Page caches in front of WordPress.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Bots;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Looks only at what the site already knows, without requests.
 */
class PageCache {

	const PLUGINS = array(
		'wp-super-cache/wp-cache.php'                => 'WP Super Cache',
		'w3-total-cache/w3-total-cache.php'          => 'W3 Total Cache',
		'litespeed-cache/litespeed-cache.php'        => 'LiteSpeed Cache',
		'wp-rocket/wp-rocket.php'                    => 'WP Rocket',
		'wp-fastest-cache/wpFastestCache.php'        => 'WP Fastest Cache',
		'cache-enabler/cache-enabler.php'            => 'Cache Enabler',
		'breeze/breeze.php'                          => 'Breeze',
		'sg-cachepress/sg-cachepress.php'            => 'SiteGround Speed Optimizer',
		'hummingbird-performance/wp-hummingbird.php' => 'Hummingbird',
		'wp-optimize/wp-optimize.php'                => 'WP-Optimize',
		'comet-cache/comet-cache.php'                => 'Comet Cache',
		'nitropack/main.php'                         => 'NitroPack',
		'surge/surge.php'                            => 'Surge',
		'swift-performance-lite/performance.php'     => 'Swift Performance',
		'nginx-helper/nginx-helper.php'              => 'Nginx Helper',
		'wp-cloudflare-page-cache/wp-cloudflare-super-page-cache.php' => 'Super Page Cache',
	);

	const HEADERS = array(
		'HTTP_CF_RAY'          => 'Cloudflare',
		'HTTP_X_VARNISH'       => 'Varnish',
		'HTTP_FASTLY_CLIENT'   => 'Fastly',
		'HTTP_FASTLY_FF'       => 'Fastly',
		'HTTP_X_AMZ_CF_ID'     => 'CloudFront',
		'HTTP_X_SUCURI_CLIENT' => 'Sucuri',
		'HTTP_CDN_LOOP'        => 'CDN',
	);

	/**
	 * Names of what was found.
	 *
	 * @return string[]
	 */
	public static function found() {
		$names  = array();
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		foreach ( self::PLUGINS as $file => $name ) {
			if ( in_array( $file, $active, true ) ) {
				$names[] = $name;
			}
		}
		if ( ! $names && defined( 'WP_CACHE' ) && constant( 'WP_CACHE' ) && file_exists( WP_CONTENT_DIR . '/advanced-cache.php' ) ) {
			$names[] = 'advanced-cache.php';
		}
		foreach ( self::HEADERS as $key => $name ) {
			if ( isset( $_SERVER[ $key ] ) ) {
				$names[] = $name;
			}
		}
		return array_values( array_unique( $names ) );
	}
}
