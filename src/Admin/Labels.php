<?php
/**
 * Names shown to people.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Admin;

use FacilitatedRoutines\Settings\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What is stored is a key; this is what is shown in its place. An unknown key is shown as it is.
 */
class Labels {

	/**
	 * Settings: title and note.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function settings() {
		return array(
			'rename_on_upload'               => array( __( 'Give the featured image the name of the post', 'facilitated-routines' ), __( 'Renames the file of each new featured image to the slug of its post, once. Old addresses redirect.', 'facilitated-routines' ) ),
			'fill_image_title'               => array( __( 'Fill the image title', 'facilitated-routines' ), __( 'Uses the post title. Only an empty field is filled.', 'facilitated-routines' ) ),
			'fill_image_description'         => array( __( 'Fill the image description', 'facilitated-routines' ), __( 'Uses the post title. Only an empty field is filled.', 'facilitated-routines' ) ),
			'fill_image_caption'             => array( __( 'Fill the image caption', 'facilitated-routines' ), __( 'Uses the excerpt, or the first words of the post. Only an empty field is filled.', 'facilitated-routines' ) ),
			'remove_metadata'                => array( __( 'Remove the location from images', 'facilitated-routines' ), __( 'Erases the GPS location of JPEG, WebP and PNG files on upload and when the featured image is processed. The image is not compressed again and the other data stays.', 'facilitated-routines' ) ),
			'hide_wp_version'                => array( __( 'Hide the WordPress version', 'facilitated-routines' ), __( 'Removes the WordPress version from the source code of the pages.', 'facilitated-routines' ) ),
			'disable_heartbeat'              => array( __( 'Disable Heartbeat on the public pages', 'facilitated-routines' ), __( 'The editor and the dashboard keep it.', 'facilitated-routines' ) ),
			'disable_dashicons_front'        => array( __( 'Disable Dashicons on the public pages', 'facilitated-routines' ), __( 'Visitors no longer load the icon font of the dashboard.', 'facilitated-routines' ) ),
			'remove_shortlink'               => array( __( 'Remove the shortlink', 'facilitated-routines' ), __( 'Removes the shortlink of WordPress from the pages.', 'facilitated-routines' ) ),
			'disable_embed'                  => array( __( 'Disable embeds', 'facilitated-routines' ), __( 'URLs pasted in existing content (videos, posts) stop becoming players.', 'facilitated-routines' ) ),
			'disable_xmlrpc'                 => array( __( 'Disable XML-RPC', 'facilitated-routines' ), __( 'Applications and services that connect through XML-RPC stop working.', 'facilitated-routines' ) ),
			'remove_rsd'                     => array( __( 'Remove the RSD link', 'facilitated-routines' ), __( 'Removes the Really Simple Discovery link from the pages.', 'facilitated-routines' ) ),
			'remove_fse_global_styles'       => array( __( 'Remove the global styles', 'facilitated-routines' ), wp_is_block_theme() ? __( 'The active theme is a block theme and depends on these styles: keep this option off.', 'facilitated-routines' ) : __( 'Removes the global styles of the site editor. Block themes depend on them.', 'facilitated-routines' ) ),
			'remove_emojis'                  => array( __( 'Remove the emoji scripts', 'facilitated-routines' ), __( 'Removes the emoji scripts and styles of WordPress.', 'facilitated-routines' ) ),
			'remove_header_info'             => array( __( 'Clean the header of the pages', 'facilitated-routines' ), __( 'Removes links that most sites do not use from the header.', 'facilitated-routines' ) ),
			'strip_version_assets'           => array( __( 'Remove the version from CSS and JS addresses', 'facilitated-routines' ), __( 'Removes ver= from CSS and JS files of this site on the public pages. Browsers may keep old files after an update.', 'facilitated-routines' ) ),
			'hide_login_errors'              => array( __( 'Hide login errors', 'facilitated-routines' ), __( 'Uses the same message whether the account exists or not. Messages of other plugins stay.', 'facilitated-routines' ) ),
			'feed_block'                     => array( __( 'Block RSS and Atom feeds', 'facilitated-routines' ), __( 'Answers 410 to the feeds of WordPress and removes their links. Feeds of other plugins stay.', 'facilitated-routines' ) ),
			'hide_admin_bar'                 => array( __( 'Hide the admin bar on the public pages', 'facilitated-routines' ), __( 'Hides it for everyone, except for the roles checked below.', 'facilitated-routines' ) ),
			'admin_bar_roles'                => array( __( 'Roles that keep the admin bar', 'facilitated-routines' ), '' ),
			'prevent_multisite_signup'       => array( __( 'Block the multisite signup page', 'facilitated-routines' ), __( 'Visitors can no longer open the signup page of the network.', 'facilitated-routines' ) ),
			'remove_x_pingback'              => array( __( 'Remove the X-Pingback header', 'facilitated-routines' ), __( 'Removes the header from the answers of the pages.', 'facilitated-routines' ) ),
			'disable_rankmath_sitemap_cache' => array( __( 'Disable the sitemap cache of Rank Math', 'facilitated-routines' ), __( 'Only for sites with Rank Math.', 'facilitated-routines' ) ),
			'sec_uploads_htaccess'           => array( __( 'Block PHP files in the uploads folder', 'facilitated-routines' ), __( 'Writes an .htaccess rule in the uploads folder. A file that this plugin did not write is never changed.', 'facilitated-routines' ) ),
			'sec_remove_readme'              => array( __( 'Remove the WordPress readme.html file', 'facilitated-routines' ), __( 'The file shows the WordPress version.', 'facilitated-routines' ) ),
			'seo_alt_title_images'           => array( __( 'Alternative text of images', 'facilitated-routines' ), __( 'Uses the alternative text saved in the media library when an image in the content has no alt attribute. Images with an empty alt stay as they are. Once turned off, this option no longer appears.', 'facilitated-routines' ) ),
			'seo_noreferrer_external'        => array( __( 'Add noreferrer, noopener and external to external links', 'facilitated-routines' ), __( 'Adds rel="noreferrer noopener external" to the external links of the public pages.', 'facilitated-routines' ) ),
			'seo_nofollow_external'          => array( __( 'Add nofollow to external links', 'facilitated-routines' ), __( 'Adds rel="nofollow" to the external links of the public pages.', 'facilitated-routines' ) ),
			'seo_external_new_tabs'          => array( __( 'Open external links in a new tab', 'facilitated-routines' ), __( 'Adds target="_blank" to the external links of the public pages.', 'facilitated-routines' ) ),
			'404_monitor_enabled'            => array( __( 'Count the addresses that do not exist (404)', 'facilitated-routines' ), '' ),
			'ia_track_enabled'               => array( __( 'Count AI agents and people sent by AI sites', 'facilitated-routines' ), '' ),
			'sitemap_enabled'                => array( __( 'Sitemap of this plugin', 'facilitated-routines' ), '' ),
			'journal_days'                   => array( __( 'Days to undo a change', 'facilitated-routines' ), __( 'From 7 to 365. After that, the previous value is deleted.', 'facilitated-routines' ) ),
			'quarantine_days'                => array( __( 'Days of a file in quarantine that has a deadline', 'facilitated-routines' ), __( 'From 7 to 365. After that, and 7 days after the notice in the panel, the file is deleted. Media and files you send to the quarantine have no deadline: they stay until you restore them. The copy made before the location is erased follows the days of the history.', 'facilitated-routines' ) ),
			'schedule'                       => array( __( 'Schedule of the routines', 'facilitated-routines' ), '' ),
		);
	}

	/**
	 * Title of a setting.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	public static function setting( $key ) {
		$all = self::settings();
		return isset( $all[ $key ] ) ? $all[ $key ][0] : $key;
	}

	/**
	 * Operations, and what is only noted in the history.
	 *
	 * @return array<string, string>
	 */
	public static function operations() {
		return array(
			'settings'       => __( 'Settings', 'facilitated-routines' ),
			'content'        => __( 'Content of a post', 'facilitated-routines' ),
			'featured'       => __( 'Broken featured images', 'facilitated-routines' ),
			'root_file'      => __( 'Files of the site', 'facilitated-routines' ),
			'database'       => __( 'Database cleanup', 'facilitated-routines' ),
			'media_clean'    => __( 'Unused media', 'facilitated-routines' ),
			'media_rename'   => __( 'Rename featured images', 'facilitated-routines' ),
			'orphan_files'   => __( 'Files unknown to the library', 'facilitated-routines' ),
			'image_fields'   => __( 'Image fields', 'facilitated-routines' ),
			'image_location' => __( 'Location of images', 'facilitated-routines' ),
			'alt'            => __( 'Alternative text', 'facilitated-routines' ),
			'broken_links'   => __( 'Broken links', 'facilitated-routines' ),
			'broken_images'  => __( 'Broken images', 'facilitated-routines' ),
			'migration'      => __( 'Migration', 'facilitated-routines' ),
			'log_404'        => __( '404 log', 'facilitated-routines' ),
		);
	}

	/**
	 * Value of a setting, stored as JSON.
	 *
	 * @param string $key  Key.
	 * @param string $json Value.
	 * @return string
	 */
	public static function value( $key, $json ) {
		if ( in_array( Schema::type( $key ), array( 'switch', 'choice' ), true ) && in_array( $json, array( '0', '1', '"ask"' ), true ) ) {
			return '"ask"' === $json ? __( 'Waiting for an answer', 'facilitated-routines' ) : ( '1' === $json ? __( 'On', 'facilitated-routines' ) : __( 'Off', 'facilitated-routines' ) );
		}
		return $json;
	}

	/**
	 * Name of an operation.
	 *
	 * @param string $id Identifier.
	 * @return string
	 */
	public static function operation( $id ) {
		return self::pick( self::operations(), $id );
	}

	/**
	 * Statuses of the history.
	 *
	 * @return array<string, string>
	 */
	public static function entries() {
		return array(
			'done'    => __( 'Done', 'facilitated-routines' ),
			'undone'  => __( 'Undone', 'facilitated-routines' ),
			'failed'  => __( 'Failed, nothing changed', 'facilitated-routines' ),
			'review'  => __( 'Needs review', 'facilitated-routines' ),
			'note'    => __( 'Noted, without undo', 'facilitated-routines' ),
			'pending' => __( 'Started, not finished', 'facilitated-routines' ),
			'undoing' => __( 'Being undone', 'facilitated-routines' ),
		);
	}

	/**
	 * Status of an entry of the history.
	 *
	 * @param string $id Status.
	 * @return string
	 */
	public static function entry( $id ) {
		return self::pick( self::entries(), $id );
	}

	/**
	 * Status of a task or of a step.
	 *
	 * @param string $id Status.
	 * @return string
	 */
	public static function status( $id ) {
		return self::pick(
			array(
				'pending'   => __( 'Waiting', 'facilitated-routines' ),
				'running'   => __( 'Running', 'facilitated-routines' ),
				'ready'     => __( 'Waiting for confirmation', 'facilitated-routines' ),
				'done'      => __( 'Done', 'facilitated-routines' ),
				'failed'    => __( 'Failed', 'facilitated-routines' ),
				'stopped'   => __( 'Stopped by errors', 'facilitated-routines' ),
				'cancelled' => __( 'Cancelled', 'facilitated-routines' ),
				'expired'   => __( 'Expired', 'facilitated-routines' ),
			),
			$id
		);
	}

	/**
	 * Type of a task.
	 *
	 * @param string $id Type.
	 * @return string
	 */
	public static function task( $id ) {
		return self::pick(
			array(
				'plan'        => __( 'Plan', 'facilitated-routines' ),
				'cleanup'     => __( 'Cleanup', 'facilitated-routines' ),
				'digest'      => __( 'Summary by e-mail', 'facilitated-routines' ),
				'links_index' => __( 'Index of links', 'facilitated-routines' ),
				'links_check' => __( 'Check of links and images', 'facilitated-routines' ),
				'media_name'  => __( 'Rename of a featured image', 'facilitated-routines' ),
				'page_check'  => __( 'Reading of the pages', 'facilitated-routines' ),
				'page_checks' => __( 'Check of the pages', 'facilitated-routines' ),
			),
			$id
		);
	}

	/**
	 * How often a routine runs.
	 *
	 * @return array<string, string>
	 */
	public static function every() {
		return array(
			'off'    => __( 'Off', 'facilitated-routines' ),
			'daily'  => __( 'Every day', 'facilitated-routines' ),
			'weekly' => __( 'Every week', 'facilitated-routines' ),
		);
	}

	/**
	 * Certainty of an item.
	 *
	 * @param string $id Certainty.
	 * @return string
	 */
	public static function certainty( $id ) {
		return self::pick(
			array(
				'certain'   => __( 'Certain', 'facilitated-routines' ),
				'likely'    => __( 'Likely', 'facilitated-routines' ),
				'uncertain' => __( 'Uncertain: check it first', 'facilitated-routines' ),
			),
			$id
		);
	}

	/**
	 * Type of the items of a plan.
	 *
	 * @param string $id Type.
	 * @return string
	 */
	public static function type( $id ) {
		return self::pick(
			array(
				'revision'   => __( 'Old revisions', 'facilitated-routines' ),
				'trash'      => __( 'Content in the trash', 'facilitated-routines' ),
				'comment'    => __( 'Comments in the trash', 'facilitated-routines' ),
				'transient'  => __( 'Expired transients', 'facilitated-routines' ),
				'post'       => __( 'Posts', 'facilitated-routines' ),
				'attachment' => __( 'Images', 'facilitated-routines' ),
				'file'       => __( 'Files', 'facilitated-routines' ),
				'setting'    => __( 'Settings', 'facilitated-routines' ),
				'log'        => __( 'Records', 'facilitated-routines' ),
			),
			$id
		);
	}

	/**
	 * Kind of address.
	 *
	 * @param string $id Kind.
	 * @return string
	 */
	public static function kind( $id ) {
		return self::pick(
			array(
				'internal' => __( 'Internal link', 'facilitated-routines' ),
				'external' => __( 'External link', 'facilitated-routines' ),
				'image'    => __( 'Image', 'facilitated-routines' ),
				'featured' => __( 'Featured image', 'facilitated-routines' ),
				'invalid'  => __( 'Invalid address', 'facilitated-routines' ),
			),
			$id
		);
	}

	/**
	 * State of an address.
	 *
	 * @param string $id State.
	 * @return string
	 */
	public static function state( $id ) {
		return self::pick(
			array(
				''              => __( 'Not checked', 'facilitated-routines' ),
				'ok'            => __( 'Working', 'facilitated-routines' ),
				'not_found'     => __( 'Not found (404)', 'facilitated-routines' ),
				'gone'          => __( 'Removed (410)', 'facilitated-routines' ),
				'dns'           => __( 'The domain does not exist', 'facilitated-routines' ),
				'invalid'       => __( 'Invalid address', 'facilitated-routines' ),
				'dns_temporary' => __( 'The domain could not be looked up', 'facilitated-routines' ),
				'connection'    => __( 'Connection refused or interrupted', 'facilitated-routines' ),
				'tls'           => __( 'Certificate or secure connection error', 'facilitated-routines' ),
				'timeout'       => __( 'No answer in time', 'facilitated-routines' ),
				'blocked'       => __( 'The site refuses automatic checks', 'facilitated-routines' ),
				'rate_limited'  => __( 'Too many requests (429)', 'facilitated-routines' ),
				'server_error'  => __( 'Server error (5xx)', 'facilitated-routines' ),
				'redirects'     => __( 'Too many redirects', 'facilitated-routines' ),
				'unsafe'        => __( 'Internal network address, not requested', 'facilitated-routines' ),
				'unsupported'   => __( 'This address cannot be checked from here', 'facilitated-routines' ),
				'client_error'  => __( 'Refused by the server', 'facilitated-routines' ),
				'unpublished'   => __( 'Post of this site that visitors do not see yet', 'facilitated-routines' ),
			),
			$id
		);
	}

	/**
	 * Step of the migration.
	 *
	 * @param string $id Step.
	 * @return string
	 */
	public static function step( $id ) {
		return self::pick(
			array(
				'tables'       => __( 'Create the tables', 'facilitated-routines' ),
				'options'      => __( 'Copy the settings', 'facilitated-routines' ),
				'translations' => __( 'Remove old copies of translations', 'facilitated-routines' ),
				'log_404'      => __( 'Add up the old 404 log', 'facilitated-routines' ),
				'log_ai'       => __( 'Add up the old AI log', 'facilitated-routines' ),
			),
			$id
		);
	}

	/**
	 * A name, or the key itself.
	 *
	 * @param array<string, string> $names Names.
	 * @param string                $id    Key.
	 * @return string
	 */
	private static function pick( array $names, $id ) {
		return isset( $names[ $id ] ) ? $names[ $id ] : $id;
	}
}
