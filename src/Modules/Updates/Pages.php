<?php
/**
 * Pages compared before and after an update.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Updates;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A sample of the site: each kind of page has a template of its own, and that is what an update breaks.
 */
class Pages {

	const LIMIT = 60;
	const EXTRA = 40;

	/**
	 * Addresses of the sample, the ones asked for first.
	 *
	 * @param mixed[] $extra Addresses asked for.
	 * @return string[]|\WP_Error
	 */
	public static function sample( array $extra = array() ) {
		$urls = array( home_url( '/' ) );
		if ( count( $extra ) > self::EXTRA ) {
			/* translators: %d: number of addresses. */
			return new \WP_Error( 'faciro_too_many', sprintf( __( 'At most %d addresses.', 'facilitated-routines' ), self::EXTRA ), array( 'status' => 400 ) );
		}
		foreach ( $extra as $url ) {
			$url = self::own( $url );
			if ( '' === $url ) {
				return new \WP_Error( 'faciro_other_site', __( 'Only addresses of pages of this site, outside the panel, are accepted.', 'facilitated-routines' ), array( 'status' => 400 ) );
			}
			$urls[] = $url;
		}
		foreach ( self::found() as $url ) {
			$url = self::own( $url );
			if ( '' !== $url ) {
				$urls[] = $url;
			}
		}
		return array_slice( array_values( array_unique( $urls ) ), 0, self::LIMIT );
	}

	/**
	 * The address, when it is of a public page of this site; otherwise an empty string.
	 *
	 * @param mixed $url Address.
	 * @return string
	 */
	public static function own( $url ) {
		$url = is_string( $url ) ? trim( $url ) : '';
		if ( '' === $url || strlen( $url ) > 2000 || preg_match( '/[\s\x00-\x1f\\\\]/', $url ) || ! wp_check_invalid_utf8( $url ) ) {
			return '';
		}
		$url   = (string) preg_replace( '/#.*$/', '', $url );
		$parts = wp_parse_url( $url );
		$home  = wp_parse_url( home_url( '/' ) );
		if ( ! is_array( $parts ) || ! is_array( $home ) || ! isset( $parts['scheme'], $parts['host'], $home['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return '';
		}
		$port = isset( $parts['port'] ) ? $parts['port'] : 0;
		$path = isset( $parts['path'] ) ? $parts['path'] : '/';
		$base = isset( $home['path'] ) ? $home['path'] : '/';
		if ( ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) || strtolower( $parts['host'] ) !== strtolower( $home['host'] ) || ( isset( $home['port'] ) ? $home['port'] : 0 ) !== $port || 0 !== strpos( trailingslashit( $path ), trailingslashit( $base ) ) ) {
			return '';
		}
		// Whatever does something, instead of showing a page, stays out.
		if ( preg_match( '#/wp-(admin|login|json|content|includes|cron)\b|\.php$|/\.\.?(/|$)#', strtolower( rawurldecode( $path ) ) ) || preg_match( '/(^|&)(rest_route|action|wc-ajax|add-to-cart|preview|_wpnonce|faciro_[a-z]+)(=|\[|&|$)/i', rawurldecode( isset( $parts['query'] ) ? $parts['query'] : '' ) ) ) {
			return '';
		}
		// The same page with and without the final slash of the host is one page.
		return isset( $parts['path'] ) ? $url : (string) preg_replace( '#^([a-z]+://[^/?]+)#i', '$1/', $url );
	}

	/**
	 * Candidates, the most representative first.
	 *
	 * @return array<int, mixed>
	 */
	private static function found() {
		$urls = array();
		foreach ( array( 'page_for_posts', 'wp_page_for_privacy_policy' ) as $option ) {
			$page = (int) get_option( $option, 0 );
			if ( $page && 'publish' === get_post_status( $page ) ) {
				$urls[] = get_permalink( $page );
			}
		}
		$first = array();
		$more  = array();
		$types = array_diff( array_filter( get_post_types( array( 'public' => true ) ), 'is_post_type_viewable' ), array( 'attachment' ) );
		foreach ( array_slice( array_values( $types ), 0, 20 ) as $type ) {
			$first[] = get_post_type_archive_link( $type );
			$ids     = get_posts(
				array(
					'post_type'    => $type,
					'post_status'  => 'publish',
					'has_password' => false,
					'numberposts'  => 8,
					'orderby'      => 'ID',
					'order'        => 'DESC',
					'fields'       => 'ids',
				)
			);
			foreach ( $ids as $index => $id ) {
				if ( $index < 2 ) {
					$first[] = get_permalink( $id );
				} else {
					$more[] = get_permalink( $id );
				}
			}
		}
		$taxonomies = array_filter( get_taxonomies( array( 'public' => true ) ), 'is_taxonomy_viewable' );
		foreach ( array_slice( array_values( $taxonomies ), 0, 10 ) as $taxonomy ) {
			$terms = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'number'     => 2,
					'orderby'    => 'count',
					'order'      => 'DESC',
					'hide_empty' => true,
				)
			);
			foreach ( is_array( $terms ) ? $terms : array() as $term ) {
				$first[] = get_term_link( $term );
			}
		}
		return array_merge( $urls, $first, $more );
	}
}
