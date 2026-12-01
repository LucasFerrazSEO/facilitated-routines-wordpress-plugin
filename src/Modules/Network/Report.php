<?php
/**
 * State of the plugin in the sites of a network.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Network;

use FacilitatedRoutines\Modules\Media\Stored;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Only reads, one page of sites at a time, without entering each site: at most two queries for each
 * site, by index, and each count stops at a limit.
 */
class Report {

	const PER_PAGE = 20;
	const LIMIT    = 1000;

	/**
	 * One page of sites.
	 *
	 * @param int $page Page.
	 * @return array{total: int, pages: int, page: int, network: bool, sites: array<int, array<string, mixed>>}
	 */
	public static function page( $page = 1 ) {
		$total  = (int) get_sites(
			array(
				'count'      => true,
				'network_id' => get_current_network_id(),
			)
		);
		$pages  = max( 1, (int) ceil( $total / self::PER_PAGE ) );
		$page   = max( 1, min( $pages, (int) $page ) );
		$found  = get_sites(
			array(
				'network_id'             => get_current_network_id(),
				'number'                 => self::PER_PAGE,
				'offset'                 => ( $page - 1 ) * self::PER_PAGE,
				'orderby'                => 'id',
				'order'                  => 'ASC',
				'update_site_meta_cache' => false,
			)
		);
		$plugin = plugin_basename( FACIRO_FILE );
		$wide   = isset( ( (array) get_site_option( 'active_sitewide_plugins', array() ) )[ $plugin ] );
		$sites  = array();
		foreach ( $found as $site ) {
			$sites[] = self::site( $site, $plugin, $wide );
		}
		return array(
			'total'   => $total,
			'pages'   => $pages,
			'page'    => $page,
			'network' => $wide,
			'sites'   => $sites,
		);
	}

	/**
	 * One site.
	 *
	 * @param \WP_Site $site   Site.
	 * @param string   $plugin File of the plugin.
	 * @param bool     $wide   Whether it is active in the whole network.
	 * @return array<string, mixed>
	 */
	private static function site( $site, $plugin, $wide ) {
		global $wpdb;
		$prefix = $wpdb->get_blog_prefix( (int) $site->blog_id );
		$hide   = $wpdb->suppress_errors();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Options of another site of the network, without entering it.
		$options = (array) $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM %i WHERE option_name IN ( 'siteurl', 'active_plugins', 'faciro_db_version', 'faciro_schema' )", $prefix . 'options' ), OBJECT_K );
		$read    = static function ( $name ) use ( $options ) {
			return isset( $options[ $name ] ) ? (string) $options[ $name ]->option_value : '';
		};
		$active  = Stored::read( $read( 'active_plugins' ) );
		$out     = array(
			'id'         => (int) $site->blog_id,
			'address'    => $site->domain . $site->path,
			'panel'      => '' === $read( 'siteurl' ) ? '' : untrailingslashit( $read( 'siteurl' ) ) . '/wp-admin/admin.php?page=facilitated-routines',
			'off'        => (bool) ( (int) $site->deleted || (int) $site->archived || (int) $site->spam ),
			'active'     => $wide || ( is_array( $active ) && in_array( $plugin, $active, true ) ),
			'version'    => $read( 'faciro_db_version' ),
			'read'       => (bool) $options, // The address of the site is always there.
			'tables'     => '' !== $read( 'faciro_schema' ),
			'open'       => null,
			'failed'     => null,
			'history'    => null,
			'review'     => null,
			'quarantine' => null,
		);
		if ( $out['tables'] ) {
			$pieces = array();
			foreach ( array(
				'open'       => array( 'jobs', "status IN ( 'pending', 'running' )" ),
				'failed'     => array( 'jobs', "status IN ( 'failed', 'stopped' )" ),
				'history'    => array( 'journal', '1 = 1' ),
				'review'     => array( 'journal', "status = 'review' AND id > ( SELECT COALESCE( MAX( id ), 0 ) - " . self::LIMIT . ' FROM %i )' ),
				'quarantine' => array( 'quarantine', "status = 'held'" ),
			) as $name => $piece ) {
				$table = $prefix . 'faciro_' . $piece[0];
				$where = 'review' === $name ? $wpdb->prepare( $piece[1], $table ) : $piece[1]; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Constant of this file.
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Conditions are constants of this method.
				$pieces[] = $wpdb->prepare( "( SELECT COUNT(*) FROM ( SELECT 1 FROM %i WHERE $where LIMIT %d ) AS faciro_{$name} ) AS %i", $table, self::LIMIT, $name );
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Pieces prepared above.
			$row = $wpdb->get_row( 'SELECT ' . implode( ', ', $pieces ), ARRAY_A );
			if ( is_array( $row ) ) {
				$out = array_merge( $out, array_map( 'intval', $row ) );
			} else {
				$out['tables'] = false;
			}
		}
		$wpdb->suppress_errors( $hide );
		return $out;
	}
}
