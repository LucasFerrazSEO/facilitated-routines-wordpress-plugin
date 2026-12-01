<?php
/**
 * Where an image may be in use.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Media;

use FacilitatedRoutines\Security\UploadsPath;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every table of the site, including the ones of other plugins, and the files that may mention an
 * image. A table is read by pieces: each piece has a fingerprint, and only what changed is read again.
 */
class Sources {

	const PIECE      = 100;
	const MAX_ROWS   = 300000;
	const MAX_WHOLE  = 20000;
	const MAX_FILES  = 4000;
	const MAX_SIZE   = 3145728;
	const MAX_FOLDER = 20000;

	/**
	 * Custom fields that describe the attachment itself, or the editor.
	 */
	const OWN_META = array( '_wp_attached_file', '_wp_attachment_metadata', '_wp_attachment_backup_sizes', '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_old_date', '_menu_item_menu_item_parent', '_wp_trash_meta_time', '_wp_trash_meta_status' );

	/**
	 * Custom fields with numbers that are not ids.
	 */
	const NUMBERS = array( '_price', '_regular_price', '_sale_price', '_stock', '_low_stock_amount', 'total_sales', '_weight', '_length', '_width', '_height', '_wc_review_count', '_wc_average_rating', '_wc_rating_count', '_product_version', '_download_limit', '_download_expiry', '_elementor_version', '_elementor_pro_version', '_faciro_held', 'rating', 'verified' );

	/**
	 * Options of WordPress with numbers that are not ids, or with nothing of the site.
	 */
	const OPTIONS = array( 'cron', 'rewrite_rules', 'active_plugins', 'recently_activated', 'uninstall_plugins', 'user_roles', 'posts_per_page', 'posts_per_rss', 'rss_use_excerpt', 'thumbnail_size_w', 'thumbnail_size_h', 'thumbnail_crop', 'medium_size_w', 'medium_size_h', 'medium_large_size_w', 'medium_large_size_h', 'large_size_w', 'large_size_h', 'image_default_size', 'comments_per_page', 'thread_comments_depth', 'close_comments_days_old', 'comment_max_links', 'start_of_week', 'gmt_offset', 'default_category', 'default_link_category', 'default_email_category', 'default_post_format', 'db_version', 'initial_db_version', 'fresh_site', 'users_can_register', 'use_balanceTags', 'use_smilies', 'require_name_email', 'comments_notify', 'comment_moderation', 'moderation_notify', 'blog_charset', 'blog_public', 'default_ping_status', 'comment_registration', 'html_type', 'use_trackback', 'uploads_use_yearmonth_folders', 'show_avatars', 'default_role', 'mailserver_port', 'admin_email_lifespan', 'finished_splitting_shared_terms', 'finished_updating_comment_type', 'can_compress_scripts', 'auto_update_core_dev', 'auto_update_core_minor', 'auto_update_core_major', 'wp_force_deactivated_plugins', 'https_detection_errors', 'recovery_keys', 'wp_notes_notify', 'wp_collaboration_enabled' );

	/**
	 * Keys of the user with numbers that are not ids.
	 */
	const USER_META = array( 'session_tokens', 'rich_editing', 'syntax_highlighting', 'comment_shortcuts', 'use_ssl', 'show_admin_bar_front', 'show_welcome_panel', 'dismissed_wp_pointers', 'last_update', 'community-events-location', 'wc_last_active', '_woocommerce_persistent_cart' );

	/**
	 * Beginnings of the names of tables with copies, statistics or records of visits.
	 */
	const NOT_READ = array( 'actionscheduler_', 'woocommerce_sessions', 'woocommerce_log', 'wc_admin_note', 'wc_webhooks', 'wc_rate_limits', 'wc_order_stats', 'wc_download_log', 'yoast_', 'rank_math_analytics', 'rank_math_internal', 'rank_math_404', 'wfls_', 'wfhits', 'wfblock', 'wflog', 'wfissues', 'wfstatus', 'wffile', 'wfknown', 'wfsn', 'wflive', 'wfcrawl', 'wfnotif', 'wfpending', 'wfreverse', 'wftraffic', 'wfwaf', 'wfaudit', 'wfsecurity', 'wfconfig', 'wfscan', 'wfnet', 'wfhoover', 'wfbad', 'wflock', 'wfthrottle', 'statistics_', 'redirection_404', 'redirection_logs', 'e_events', 'simple_history', 'aiowps_', 'itsec_', 'wsal_', 'matomo_', 'burst_', 'koko_analytics', 'icl_translation_batches', 'e_notes' );

	/**
	 * Words in the name of a number column that may hold the id of an image.
	 */
	const COLUMNS = array( 'image', 'img', 'attach', 'media', 'thumb', 'logo', 'photo', 'picture', 'icon', 'banner', 'avatar', 'cover', 'poster', 'gallery', 'file', 'background' );

	/**
	 * Problems found while listing the sources.
	 *
	 * @var array<string, string>
	 */
	public static $problems = array();

	/**
	 * Every table source, by name.
	 *
	 * @return array<string, array{from: string, id: string, place: string, columns: string[], key: string, where: string, skip: string[]}>
	 */
	public static function tables() {
		global $wpdb;
		self::$problems = array();

		$list = array(
			'posts'    => self::table( $wpdb->posts . ' t', 'ID', 't.ID', array( 'post_content', 'post_excerpt', 'post_content_filtered' ), '', "( t.post_type <> 'revision' OR t.post_name LIKE '%-autosave-v1' )" ),
			'postmeta' => self::table( "{$wpdb->postmeta} t INNER JOIN {$wpdb->posts} p ON p.ID = t.post_id", 'meta_id', 't.post_id', array( 'meta_value' ), 'meta_key', "( p.post_type <> 'revision' OR p.post_name LIKE '%-autosave-v1' ) AND t.meta_key NOT IN ( '" . implode( "','", self::OWN_META ) . "' )", self::NUMBERS ),
			'terms'    => self::table( $wpdb->term_taxonomy . ' t', 'term_taxonomy_id', 't.term_id', array( 'description' ) ),
			'termmeta' => self::table( $wpdb->termmeta . ' t', 'meta_id', 't.term_id', array( 'meta_value' ), 'meta_key', '1 = 1', array( 'order', 'product_count_product_cat', 'product_count_product_tag', 'display_type' ) ),
			'usermeta' => self::table( $wpdb->usermeta . ' t', 'umeta_id', 't.user_id', array( 'meta_value' ), 'meta_key', "t.meta_key <> 'session_tokens' AND t.meta_key NOT LIKE '%user\\_level' AND t.meta_key NOT LIKE '%capabilities' AND t.meta_key NOT LIKE '%user-settings%' AND t.meta_key NOT LIKE '%persisted\\_preferences' AND t.meta_key NOT LIKE '%dashboard\\_quick\\_press%'", self::USER_META ),
			'comments' => self::table( $wpdb->comments . ' t', 'comment_ID', 't.comment_post_ID', array( 'comment_content', 'comment_author_url' ) ),
			'cmeta'    => self::table( $wpdb->commentmeta . ' t', 'meta_id', 't.comment_id', array( 'meta_value' ), 'meta_key', '1 = 1', self::NUMBERS ),
			'options'  => self::table( $wpdb->options . ' t', 'option_id', '0', array( 'option_value' ), 'option_name', "t.option_name NOT LIKE '\\_transient\\_%' AND t.option_name NOT LIKE '\\_site\\_transient\\_%' AND t.option_name NOT LIKE 'faciro\\_%' AND t.option_name NOT LIKE '%user\\_roles' AND t.option_name NOT IN ( 'cron', 'rewrite_rules', 'active_plugins', 'recently_activated', 'uninstall_plugins' )", self::OPTIONS ),
			'links'    => self::table( $wpdb->links . ' t', 'link_id', '0', array( 'link_url', 'link_image', 'link_description', 'link_notes' ) ),
			'users'    => self::table( $wpdb->users . ' t', 'ID', 't.ID', array( 'user_url' ), '', '1 = 1', array( '*' ) ),
		);
		if ( is_multisite() ) {
			$list['sitemeta'] = self::table( $wpdb->sitemeta . ' t', 'meta_id', '0', array( 'meta_value' ), 'meta_key', "t.meta_key NOT LIKE '\\_site\\_transient\\_%'", array( '*' ) );
		}
		return $list + self::other_tables();
	}

	/**
	 * Fingerprint of each piece of a table.
	 *
	 * @param array<string, mixed> $source Source.
	 * @return array<int, string>|\WP_Error
	 */
	public static function fingerprints( array $source ) {
		global $wpdb;
		$parts = array();
		foreach ( '' !== $source['key'] ? array_merge( $source['columns'], array( $source['key'] ) ) : $source['columns'] as $column ) {
			$parts[] = "COALESCE( MD5( t.`$column` ), '-' )";
		}
		$id   = '' === $source['id'] ? '0' : "t.`{$source['id']}`";
		$hide = $wpdb->suppress_errors();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Names come from the schema, never from a request.
		$rows  = $wpdb->get_results( "SELECT FLOOR( $id / " . self::PIECE . " ) AS piece, COUNT(*) AS total, SUM( CAST( CONV( SUBSTRING( MD5( CONCAT_WS( '|', $id, " . implode( ', ', $parts ) . " ) ), 1, 12 ), 16, 10 ) AS UNSIGNED ) ) AS mark FROM {$source['from']} WHERE {$source['where']} GROUP BY piece", ARRAY_A );
		$error = $wpdb->last_error;
		$wpdb->suppress_errors( $hide );
		if ( '' !== $error || ! is_array( $rows ) ) {
			return new \WP_Error( 'faciro_index', __( 'A table could not be read.', 'facilitated-routines' ) );
		}
		$out = array();
		foreach ( $rows as $row ) {
			$out[ (int) $row['piece'] ] = $row['total'] . ':' . $row['mark'];
		}
		return $out;
	}

	/**
	 * Reads one piece of a table, a few rows at a time.
	 *
	 * @param array<string, mixed> $source   Source.
	 * @param int                  $piece    Piece.
	 * @param callable             $callback Receives the place, the key and the values of each row.
	 * @return bool
	 */
	public static function read( array $source, $piece, $callback ) {
		global $wpdb;
		$has_id  = '' !== $source['id'];
		$id      = $has_id ? "t.`{$source['id']}`" : '0';
		$offset  = 0;
		$columns = '';
		foreach ( $source['columns'] as $index => $column ) {
			$columns .= ", t.`$column` AS c$index";
		}
		$key  = '' !== $source['key'] ? "t.`{$source['key']}`" : "''";
		$last = $piece * self::PIECE - 1;
		$end  = ( $piece + 1 ) * self::PIECE;
		do {
			$hide = $wpdb->suppress_errors();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Names come from the schema, never from a request; numbers are integers.
			$rows    = $wpdb->get_results( "SELECT $id AS row_id, {$source['place']} AS place, $key AS name $columns FROM {$source['from']} WHERE " . ( $has_id ? "$id > " . (int) $last . " AND $id < " . (int) $end : '1 = 1' ) . " AND {$source['where']} " . ( $has_id ? "ORDER BY $id LIMIT 20" : 'LIMIT 20 OFFSET ' . (int) $offset ), ARRAY_A );
			$offset += 20;
			$error   = $wpdb->last_error;
			$wpdb->suppress_errors( $hide );
			if ( '' !== $error || ! is_array( $rows ) ) {
				return false;
			}
			foreach ( $rows as $row ) {
				$values = array();
				foreach ( array_keys( $source['columns'] ) as $index ) {
					$values[] = (string) $row[ "c$index" ];
				}
				$callback( (int) $row['place'], (string) $row['name'], $values );
				$last = (int) $row['row_id'];
			}
			$more = 20 === count( $rows );
		} while ( $more );
		return true;
	}

	/**
	 * Files of the themes and what page builders write in uploads.
	 *
	 * @return array<string, string> Path and fingerprint.
	 */
	public static function files() {
		$out   = array();
		$count = 0;
		$theme = array( 'php', 'css', 'html', 'htm', 'json', 'js', 'svg' );
		$roots = array();
		foreach ( array( get_stylesheet_directory(), get_template_directory() ) as $folder ) {
			$roots[ wp_normalize_path( $folder ) ] = $theme;
		}
		$roots[ wp_normalize_path( WPMU_PLUGIN_DIR ) ] = $theme;

		$base = UploadsPath::base();
		if ( ! is_wp_error( $base ) ) {
			$roots[ $base ] = array( 'css', 'html', 'htm', 'json', 'js' );
		}
		foreach ( $roots as $root => $extensions ) {
			if ( is_dir( $root ) ) {
				self::walk( $root, $extensions, $base === $root, $out, $count );
			}
		}
		if ( count( $out ) > self::MAX_FILES || $count > self::MAX_FOLDER ) {
			self::$problems['files'] = __( 'There are too many files in the themes or in the uploads folder to check all of them.', 'facilitated-routines' );
		}
		return array_slice( $out, 0, self::MAX_FILES, true );
	}

	/**
	 * Walks through a folder.
	 *
	 * @param string                $root       Folder.
	 * @param string[]              $extensions Extensions.
	 * @param bool                  $is_uploads Whether it is uploads: the folders of the months only have media.
	 * @param array<string, string> $out        Files found.
	 * @param int                   $count      Entries seen.
	 * @return void
	 */
	private static function walk( $root, array $extensions, $is_uploads, array &$out, &$count ) {
		$wait = array( $root );
		while ( $wait ) {
			$folder = array_pop( $wait );
			$list   = @scandir( $folder ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A folder that cannot be read is a problem, below.
			if ( false === $list ) {
				self::$problems['files'] = __( 'A folder of the themes or of uploads cannot be read.', 'facilitated-routines' );
				continue;
			}
			foreach ( $list as $name ) {
				if ( '.' === $name[0] || ++$count > self::MAX_FOLDER || count( $out ) > self::MAX_FILES ) {
					continue;
				}
				$path = $folder . '/' . $name;
				if ( is_link( $path ) ) {
					continue;
				}
				if ( is_dir( $path ) ) {
					if ( ! in_array( $name, array( 'node_modules', 'vendor', 'wc-logs', 'woocommerce_uploads', 'backups', 'cache' ), true ) && ! ( $is_uploads && preg_match( '/^(?:\d+|faciro-[a-f0-9]{32}|sites)$/', $name ) ) ) {
						$wait[] = $path;
					}
					continue;
				}
				if ( ! in_array( strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ), $extensions, true ) ) {
					continue;
				}
				$size = (int) filesize( $path );
				if ( $size > self::MAX_SIZE ) {
					self::$problems['files'] = __( 'A file of the themes or of uploads is too large to check.', 'facilitated-routines' );
					continue;
				}
				$out[ $path ] = $size . ':' . (int) filemtime( $path );
			}
		}
	}

	/**
	 * Tables of other plugins.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function other_tables() {
		global $wpdb;
		$core = array_map( 'strtolower', $wpdb->tables( 'all' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema of the site.
		$rows   = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT TABLE_NAME AS tab, COLUMN_NAME AS col, DATA_TYPE AS kind, COLUMN_KEY AS cle FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE %s ORDER BY TABLE_NAME, ORDINAL_POSITION', $wpdb->esc_like( $wpdb->prefix ) . '%' ), ARRAY_A );
		$tables = array();
		foreach ( $rows as $row ) {
			$name  = (string) $row['tab'];
			$short = strtolower( substr( $name, strlen( $wpdb->prefix ) ) );
			if ( in_array( strtolower( $name ), $core, true ) || 0 === strpos( $short, 'faciro_' ) || ! preg_match( '/^[A-Za-z0-9_$]+$/', $name ) || ! preg_match( '/^[A-Za-z0-9_$]+$/', (string) $row['col'] ) ) {
				continue;
			}
			if ( is_multisite() && preg_match( '/^\d+_/', $short ) ) {
				continue; // Another site of the network.
			}
			foreach ( self::NOT_READ as $start ) {
				if ( 0 === strpos( $short, $start ) ) {
					continue 2;
				}
			}
			if ( preg_match( '/(?:_|^)(?:log|logs|sessions?|visits?|hits|stats|statistics|queue|jobs)$/', $short ) ) {
				continue;
			}
			$tables[ $name ][] = $row;
		}
		$out = array();
		foreach ( $tables as $name => $columns ) {
			$id    = array();
			$texts = array();
			foreach ( $columns as $column ) {
				$kind      = strtolower( (string) $column['kind'] );
				$is_number = false !== strpos( $kind, 'int' );
				if ( 'PRI' === $column['cle'] ) {
					$id[] = $is_number ? (string) $column['col'] : '';
					continue;
				}
				if ( preg_match( '/text|char|json|blob/', $kind ) ) {
					$texts[] = (string) $column['col'];
				} elseif ( $is_number && preg_match( '/' . implode( '|', self::COLUMNS ) . '/i', (string) $column['col'] ) ) {
					$texts[] = (string) $column['col'];
				}
			}
			if ( ! $texts ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table of another plugin, only counted.
			$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $name ) );
			if ( 0 === $total ) {
				continue;
			}
			$whole = 1 !== count( $id ) || '' === $id[0];
			if ( $total > ( $whole ? self::MAX_WHOLE : self::MAX_ROWS ) ) {
				/* translators: %s: name of a table. */
				self::$problems[ 'table ' . $name ] = sprintf( __( 'The table %s cannot be checked by parts.', 'facilitated-routines' ), $name );
				continue;
			}
			$out[ 't:' . substr( $name, strlen( $wpdb->prefix ) ) ] = self::table( "`$name` t", $whole ? '' : $id[0], '0', $texts );
		}
		return $out;
	}

	/**
	 * A source.
	 *
	 * @param string   $from    Table.
	 * @param string   $id      Column of the number of the row.
	 * @param string   $place   What the row belongs to.
	 * @param string[] $columns Columns with text.
	 * @param string   $key     Column with the name of the value.
	 * @param string   $where   Condition.
	 * @param string[] $skip    Names whose numbers are not ids; an asterisk for all.
	 * @return array{from: string, id: string, place: string, columns: string[], key: string, where: string, skip: string[]}
	 */
	private static function table( $from, $id, $place, array $columns, $key = '', $where = '1 = 1', array $skip = array() ) {
		return array(
			'from'    => $from,
			'id'      => $id,
			'place'   => $place,
			'columns' => $columns,
			'key'     => $key,
			'where'   => $where,
			'skip'    => $skip,
		);
	}
}
