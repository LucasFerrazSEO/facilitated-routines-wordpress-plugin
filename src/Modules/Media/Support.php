<?php
/**
 * What this site lets the media routines do.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Media;

use FacilitatedRoutines\Security\UploadsPath;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Where files cannot be moved, or where there is a page builder the index does not know, the media is
 * only listed.
 */
class Support {

	/**
	 * Page builders whose content the index reads, by the folder of the plugin or theme. WooCommerce and
	 * ACF are here because they keep images in their own fields.
	 */
	const KNOWN = array( 'woocommerce', 'elementor', 'elementor-pro', 'advanced-custom-fields', 'advanced-custom-fields-pro', 'secure-custom-fields', 'gutenberg' );

	/**
	 * Page builders and sliders it does not know.
	 */
	const UNKNOWN = array( 'js_composer', 'divi-builder', 'divi', 'extra', 'bb-plugin', 'beaver-builder-lite-version', 'bricks', 'oxygen', 'breakdance', 'brizy', 'brizy-pro', 'visualcomposer', 'siteorigin-panels', 'thrive-visual-editor', 'thrive-theme', 'fusion-builder', 'avada', 'cornerstone', 'pro', 'x', 'zion-builder', 'zionbuilder', 'live-composer-page-builder', 'themify-builder', 'nimble-builder', 'kingcomposer', 'coming-soon', 'betheme', 'enfold', 'revslider', 'smart-slider-3', 'nextend-smart-slider3-pro', 'layerslider', 'nextgen-gallery', 'motopress-content-editor', 'mailpoet', 'droip', 'etch' );

	/**
	 * Plugins that keep the files elsewhere.
	 */
	const CLOUD = array( 'amazon-s3-and-cloudfront', 'amazon-s3-and-cloudfront-pro', 'ilab-media-tools', 'wp-stateless', 'advanced-media-offloader', 'media-cloud-sync', 'next3-offload', 'gcs', 'optimole-wp' );

	/**
	 * Reasons to only list. Empty when the routines may act.
	 *
	 * @return string[]
	 */
	public static function reasons() {
		return array_merge( self::storage(), self::builders() );
	}

	/**
	 * Reasons of the storage.
	 *
	 * @return string[]
	 */
	public static function storage() {
		$base = UploadsPath::base();
		if ( is_wp_error( $base ) ) {
			return array( $base->get_error_message() );
		}
		$out = array();
		require_once ABSPATH . 'wp-admin/includes/file.php';
		if ( ! wp_is_writable( $base ) || 'direct' !== get_filesystem_method( array(), $base ) ) {
			$out[] = __( 'WordPress cannot write files in the uploads folder of this server.', 'facilitated-routines' );
		}
		foreach ( array_keys( self::active() ) as $slug ) {
			if ( in_array( $slug, self::CLOUD, true ) ) {
				/* translators: %s: folder of a plugin. */
				$out[] = sprintf( __( 'The plugin %s keeps media in another server.', 'facilitated-routines' ), $slug );
			}
		}
		return $out;
	}

	/**
	 * Reasons of the page builders.
	 *
	 * @return string[]
	 */
	public static function builders() {
		$known = self::KNOWN;
		foreach ( Index::custom()['sources'] as $source ) {
			if ( isset( $source['builders'] ) && is_array( $source['builders'] ) ) {
				$known = array_merge( $known, array_map( 'strtolower', array_filter( $source['builders'], 'is_string' ) ) );
			}
		}
		$out = array();
		foreach ( self::active() as $slug => $about ) {
			if ( in_array( $slug, $known, true ) ) {
				continue;
			}
			if ( in_array( $slug, self::UNKNOWN, true ) || preg_match( '/\b(?:page|site|website|theme|visual)[ -]builder\b|construtor de (?:p[aá]ginas|sites)/iu', $about ) ) {
				/* translators: %s: folder of a plugin or theme. */
				$out[] = sprintf( __( 'The index does not know how %s stores images.', 'facilitated-routines' ), $slug );
			}
		}
		return $out;
	}

	/**
	 * Whether something may serve the WebP files next to the originals.
	 *
	 * @return bool
	 */
	public static function webp_is_served() {
		global $is_nginx, $is_iis7;
		if ( $is_nginx || $is_iis7 ) {
			return true; // Its rules cannot be read from here.
		}
		foreach ( array_keys( self::active() ) as $slug ) {
			if ( false !== strpos( $slug, 'webp' ) || in_array( $slug, array( 'ewww-image-optimizer', 'imagify', 'shortpixel-image-optimiser', 'wp-smushit', 'performance-lab', 'compressx', 'optimole-wp', 'litespeed-cache' ), true ) ) {
				return true;
			}
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$base  = UploadsPath::base();
		$files = array( get_home_path() . '.htaccess', WP_CONTENT_DIR . '/.htaccess' );
		if ( ! is_wp_error( $base ) ) {
			$files[] = $base . '/.htaccess';
		}
		foreach ( $files as $file ) {
			if ( is_file( $file ) && ( ! is_readable( $file ) || false !== stripos( (string) file_get_contents( $file ), 'webp' ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
				return true;
			}
		}
		return false;
	}

	/**
	 * Active plugins and themes: folder and what they say about themselves.
	 *
	 * @return array<string, string>
	 */
	private static function active() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$out   = array();
		$files = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$files = array_merge( $files, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$all = get_plugins();
		foreach ( $files as $file ) {
			if ( ! is_string( $file ) ) {
				continue;
			}
			$slug = strtolower( false === strpos( $file, '/' ) ? basename( $file, '.php' ) : dirname( $file ) );
			if ( dirname( plugin_basename( FACIRO_DIR . 'x.php' ) ) === $slug ) {
				continue;
			}
			$out[ $slug ] = isset( $all[ $file ] ) ? $all[ $file ]['Name'] . ' ' . $all[ $file ]['Description'] : '';
		}
		foreach ( array( get_stylesheet(), get_template() ) as $theme ) {
			$slug = strtolower( $theme );
			if ( ! isset( $out[ $slug ] ) ) {
				$out[ $slug ] = in_array( $slug, array_map( 'strtolower', array( 'hello-elementor' ) ), true ) ? '' : (string) wp_get_theme( $theme )->get( 'Name' );
			}
		}
		return $out;
	}
}
