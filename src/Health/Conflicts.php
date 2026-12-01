<?php
/**
 * Other plugins and services that do the same, or stand in front of WordPress.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Health;

use FacilitatedRoutines\Modules\Bots\PageCache;
use FacilitatedRoutines\Modules\Legacy\Sitemap;
use FacilitatedRoutines\Settings\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Looks only at what the site already knows: active plugins, constants and headers of this request.
 * No request leaves.
 */
class Conflicts {

	const SEO = array(
		'wordpress-seo/wp-seo.php'                        => 'Yoast SEO',
		'wordpress-seo-premium/wp-seo-premium.php'        => 'Yoast SEO Premium',
		'seo-by-rank-math/rank-math.php'                  => 'Rank Math SEO',
		'all-in-one-seo-pack/all_in_one_seo_pack.php'     => 'All in One SEO',
		'all-in-one-seo-pack-pro/all_in_one_seo_pack.php' => 'All in One SEO Pro',
		'wp-seopress/seopress.php'                        => 'SEOPress',
		'autodescription/autodescription.php'             => 'The SEO Framework',
		'slim-seo/slim-seo.php'                           => 'Slim SEO',
		'squirrly-seo/squirrly.php'                       => 'Squirrly SEO',
		'google-sitemap-generator/sitemap.php'            => 'XML Sitemap Generator for Google',
	);

	const OVERLAP = array(
		'redirection/redirection.php'                 => array( 'Redirection', '404' ),
		'404-to-301/404-to-301.php'                   => array( '404 to 301', '404' ),
		'broken-link-checker/broken-link-checker.php' => array( 'Broken Link Checker', 'links' ),
		'media-cleaner/media-cleaner.php'             => array( 'Media Cleaner', 'media' ),
		'media-file-renamer/media-file-renamer.php'   => array( 'Media File Renamer', 'rename' ),
		'admin-site-enhancements/admin-site-enhancements.php' => array( 'Admin and Site Enhancements', 'adjustments' ),
		'disable-feeds/disable-feeds.php'             => array( 'Disable Feeds', 'feeds' ),
		'wp-rocket/wp-rocket.php'                     => array( 'WP Rocket', 'adjustments' ),
		'perfmatters/perfmatters.php'                 => array( 'Perfmatters', 'adjustments' ),
	);

	const HOSTS = array(
		'WPE_APIKEY'                 => 'WP Engine',
		'KINSTAMU_VERSION'           => 'Kinsta',
		'PANTHEON_ENVIRONMENT'       => 'Pantheon',
		'VIP_GO_APP_ENVIRONMENT'     => 'WordPress VIP',
		'FLYWHEEL_CONFIG_DIR'        => 'Flywheel',
		'WPCOMSH_VERSION'            => 'WordPress.com',
		'GD_SYSTEM_PLUGIN_DIR'       => 'GoDaddy',
		'O2SWITCH_VARNISH_PURGE_URL' => 'o2switch',
	);

	/**
	 * Everything found.
	 *
	 * @return array{seo: string[], cache: string[], cdn: string[], hosts: string[], overlap: array<int, array{name: string, area: string}>}
	 */
	public static function found() {
		$active = self::active();
		$front  = PageCache::found();
		$cdn    = array_values( array_intersect( $front, array_values( PageCache::HEADERS ) ) );
		$out    = array(
			'seo'     => array(),
			'cache'   => array_values( array_diff( $front, $cdn ) ),
			'cdn'     => $cdn,
			'hosts'   => array(),
			'overlap' => array(),
		);
		foreach ( self::SEO as $file => $name ) {
			if ( in_array( $file, $active, true ) ) {
				$out['seo'][] = $name;
			}
		}
		foreach ( self::HOSTS as $constant => $name ) {
			if ( defined( $constant ) ) {
				$out['hosts'][] = $name;
			}
		}
		foreach ( self::OVERLAP as $file => $other ) {
			if ( in_array( $file, $active, true ) ) {
				$out['overlap'][] = array(
					'name' => $other[0],
					'area' => $other[1],
				);
			}
		}
		return $out;
	}

	/**
	 * What to do about it, only for features that are on.
	 *
	 * @return array<int, array{id: string, message: string}>
	 */
	public static function advice() {
		$found  = self::found();
		$advice = array();
		if ( $found['seo'] && Sitemap::is_on() ) {
			$advice[] = array(
				'id'      => 'sitemap',
				/* translators: %s: names of plugins. */
				'message' => sprintf( __( '%s may also publish a sitemap. Keep only one of them.', 'facilitated-routines' ), implode( ', ', $found['seo'] ) ),
			);
		}
		if ( array_intersect( array( 'Rank Math SEO', 'SEOPress', 'All in One SEO', 'All in One SEO Pro' ), $found['seo'] ) && ( Repository::get( 'seo_nofollow_external' ) || Repository::get( 'seo_external_new_tabs' ) || Repository::get( 'seo_noreferrer_external' ) ) ) {
			$advice[] = array(
				'id'      => 'external_links',
				/* translators: %s: names of plugins. */
				'message' => sprintf( __( '%s can also change external links. Keep the option in only one of them.', 'facilitated-routines' ), implode( ', ', $found['seo'] ) ),
			);
		}
		if ( ( $found['cache'] || $found['cdn'] || $found['hosts'] ) && ( Repository::get( 'ia_track_enabled' ) || Repository::get( '404_monitor_enabled' ) ) ) {
			$advice[] = array(
				'id'      => 'cache',
				/* translators: %s: names of services or plugins. */
				'message' => sprintf( __( 'There is a page cache in front of WordPress (%s). The logs only see what reaches WordPress.', 'facilitated-routines' ), implode( ', ', array_merge( $found['cache'], $found['cdn'], $found['hosts'] ) ) ),
			);
		}
		$areas = array(
			'404'         => 'on' === self::state( '404_monitor_enabled' ),
			'links'       => true,
			'media'       => true,
			'rename'      => 'on' === self::state( 'rename_on_upload' ),
			'feeds'       => 1 === Repository::get( 'feed_block' ),
			'adjustments' => self::any_adjustment(),
		);
		foreach ( $found['overlap'] as $other ) {
			if ( ! empty( $areas[ $other['area'] ] ) ) {
				$advice[] = array(
					'id'      => 'overlap_' . $other['area'],
					/* translators: %s: name of a plugin. */
					'message' => sprintf( __( '%s does part of what this plugin does. Keep each feature in only one of them.', 'facilitated-routines' ), $other['name'] ),
				);
			}
		}
		return $advice;
	}

	/**
	 * Active plugins, including the ones of the network.
	 *
	 * @return string[]
	 */
	private static function active() {
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		return array_filter( $active, 'is_string' );
	}

	/**
	 * State of a switch.
	 *
	 * @param string $key Setting.
	 * @return string
	 */
	private static function state( $key ) {
		return Repository::get( $key ) ? 'on' : 'off';
	}

	/**
	 * Whether any adjustment of WordPress is on.
	 *
	 * @return bool
	 */
	private static function any_adjustment() {
		foreach ( \FacilitatedRoutines\Plugin::ADJUSTMENTS as $option ) {
			if ( (int) get_option( $option, 0 ) ) {
				return true;
			}
		}
		return false;
	}
}
