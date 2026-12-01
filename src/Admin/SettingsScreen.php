<?php
/**
 * Options.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Admin;

use FacilitatedRoutines\Modules\Files\UploadsHtaccess;
use FacilitatedRoutines\Modules\Legacy\Sitemap\Screen as Sitemap;
use FacilitatedRoutines\Security\Capabilities;
use FacilitatedRoutines\Settings\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings API, in panels. Without script every panel is open and the tabs are links to them; the script
 * makes them tabs. Each change goes to the history, where it can be undone.
 */
class SettingsScreen {

	const PAGE = 'facilitated-routines-settings';

	/**
	 * Switches of each group, as registered in the Settings API.
	 */
	const GROUPS = array(
		'faciro_settings'          => array( 'rename_on_upload', 'fill_image_title', 'fill_image_description', 'fill_image_caption', 'remove_metadata' ),
		'faciro_settings_wp'       => array( 'hide_wp_version', 'disable_heartbeat', 'disable_dashicons_front', 'remove_shortlink', 'disable_embed', 'disable_xmlrpc', 'remove_rsd', 'remove_fse_global_styles', 'remove_emojis', 'remove_header_info', 'strip_version_assets', 'hide_login_errors', 'hide_admin_bar', 'prevent_multisite_signup', 'remove_x_pingback', 'disable_rankmath_sitemap_cache' ),
		'faciro_settings_sec'      => array( 'sec_uploads_htaccess', 'sec_remove_readme' ),
		'faciro_settings_seo'      => array( 'seo_alt_title_images', 'seo_noreferrer_external', 'seo_nofollow_external', 'seo_external_new_tabs' ),
		'faciro_settings_404'      => array( '404_monitor_enabled' ),
		'faciro_settings_ia_track' => array( 'ia_track_enabled' ),
	);

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_init', array( $this, 'options' ) );
		foreach ( array_merge( array_keys( self::GROUPS ), array( 'faciro_settings_sitemap' ) ) as $group ) {
			add_filter( 'option_page_capability_' . $group, array( $this, 'capability' ) );
		}
	}

	/**
	 * Registers the options.
	 *
	 * @return void
	 */
	public function options() {
		foreach ( self::GROUPS as $group => $keys ) {
			foreach ( $keys as $key ) {
				register_setting(
					$group,
					'faciro_' . $key,
					array(
						'type'              => 'boolean',
						'default'           => 0,
						'sanitize_callback' => array( __CLASS__, 'on_off' ),
					)
				);
			}
		}
	}

	/**
	 * Saving asks manage_options and the capability of the plugin.
	 *
	 * @param mixed $cap Capability.
	 * @return mixed
	 */
	public function capability( $cap ) {
		return 'manage_options' === $cap && current_user_can( 'manage_options' ) && class_exists( Capabilities::class ) ? Capabilities::MANAGE : $cap;
	}

	/**
	 * On or off.
	 *
	 * @param mixed $value Value.
	 * @return int
	 */
	public static function on_off( $value ) {
		return isset( $value ) ? (int) (bool) $value : 0;
	}

	/**
	 * Prints the screen.
	 *
	 * @return void
	 */
	public function render() {
		$panels = array(
			'adjustments' => __( 'WordPress adjustments', 'facilitated-routines' ),
			'images'      => __( 'Images', 'facilitated-routines' ),
			'links'       => __( 'External links', 'facilitated-routines' ),
			'security'    => __( 'File rules', 'facilitated-routines' ),
			'sitemap'     => __( 'Sitemap', 'facilitated-routines' ),
			'retention'   => __( 'History and quarantine', 'facilitated-routines' ),
		);
		$open   = isset( $panels[ Ui::query( 'tab' ) ] ) ? Ui::query( 'tab' ) : 'adjustments';
		echo '<div class="fr-tabs" data-fr-tabs="' . esc_attr( $open ) . '"><ul class="fr-tablist" aria-label="' . esc_attr__( 'Groups of options', 'facilitated-routines' ) . '">';
		foreach ( $panels as $id => $name ) {
			echo '<li><a href="#fr-panel-' . esc_attr( $id ) . '" id="fr-tab-' . esc_attr( $id ) . '">' . esc_html( $name ) . '</a></li>';
		}
		echo '</ul>';
		foreach ( $panels as $id => $name ) {
			echo '<section id="fr-panel-' . esc_attr( $id ) . '" class="fr-panel" aria-labelledby="fr-tab-' . esc_attr( $id ) . '"><h2>' . esc_html( $name ) . '</h2>';
			$this->{$id}();
			echo '</section>';
		}
		echo '</div>';
	}

	/**
	 * Adjustments of WordPress.
	 *
	 * @return void
	 */
	private function adjustments() {
		$this->open( 'faciro_settings_wp', 'adjustments' );
		echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'WordPress adjustments', 'facilitated-routines' ) . '</legend>';
		foreach ( self::GROUPS['faciro_settings_wp'] as $key ) {
			$this->toggle( $key );
			if ( 'hide_login_errors' === $key ) {
				$this->toggle( 'feed_block' );
			}
		}
		echo '</fieldset><fieldset class="fr-groups fr-section"><legend>' . esc_html( Labels::setting( 'admin_bar_roles' ) ) . '</legend><input type="hidden" name="faciro_admin_bar_roles[]" value="">';
		$roles = (array) get_option( 'faciro_admin_bar_roles', array() );
		foreach ( wp_roles()->role_names as $role => $name ) {
			echo '<label><input type="checkbox" name="faciro_admin_bar_roles[]" value="' . esc_attr( (string) $role ) . '" ' . checked( in_array( $role, $roles, true ), true, false ) . '> ' . esc_html( translate_user_role( $name ) ) . '</label>';
		}
		echo '</fieldset>';
		$this->close();
	}

	/**
	 * Images.
	 *
	 * @return void
	 */
	private function images() {
		$this->open( 'faciro_settings', 'images' );
		$this->group( __( 'Images', 'facilitated-routines' ), self::GROUPS['faciro_settings'] );
		$this->close();
	}

	/**
	 * Attributes of links and images.
	 *
	 * @return void
	 */
	private function links() {
		echo '<p>' . esc_html__( 'Adds attributes to external links in the content shown on the site. The saved content is not changed.', 'facilitated-routines' ) . '</p>';
		$this->open( 'faciro_settings_seo', 'links' );
		$keys = self::GROUPS['faciro_settings_seo'];
		if ( ! get_option( 'faciro_seo_alt_title_images', 0 ) ) {
			$keys = array_diff( $keys, array( 'seo_alt_title_images' ) ); // Only for sites that already use it.
		}
		$this->group( __( 'External links', 'facilitated-routines' ), $keys );
		$this->close();
	}

	/**
	 * Rules written in files.
	 *
	 * @return void
	 */
	private function security() {
		echo '<p>' . esc_html__( 'These options change files of the site.', 'facilitated-routines' ) . '</p>';
		$this->open( 'faciro_settings_sec', 'security' );
		echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'File rules', 'facilitated-routines' ) . '</legend>';
		Ui::part( UploadsHtaccess::class, 'field' );
		$this->toggle( 'sec_remove_readme' );
		echo '</fieldset>';
		$this->close();
		Ui::part( UploadsHtaccess::class, 'old_form' );
	}

	/**
	 * Sitemap of the previous versions.
	 *
	 * @return void
	 */
	private function sitemap() {
		Ui::part( Sitemap::class );
	}

	/**
	 * Days of the history and of the quarantine.
	 *
	 * @return void
	 */
	private function retention() {
		if ( ! class_exists( Actions::class ) || ! class_exists( Repository::class ) ) {
			return;
		}
		$all = Labels::settings();
		Ui::form(
			Actions::ACTION,
			array(
				'do'   => 'days',
				'back' => self::PAGE,
			)
		);
		foreach ( Actions::DAYS as $key ) {
			echo '<div class="fr-option"><div><label for="faciro-' . esc_attr( $key ) . '">' . esc_html( $all[ $key ][0] ) . '</label><p class="description" id="faciro-' . esc_attr( $key ) . '-note">' . esc_html( $all[ $key ][1] ) . '</p></div><input type="number" id="faciro-' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="' . (int) Repository::get( $key ) . '" min="7" max="365" required class="small-text" aria-describedby="faciro-' . esc_attr( $key ) . '-note"></div>';
		}
		$this->close();
	}

	/**
	 * Opens a form of the Settings API that comes back to its panel.
	 *
	 * @param string $group Group.
	 * @param string $panel Panel.
	 * @return void
	 */
	public static function open( $group, $panel ) {
		echo '<form method="post" class="fr-form" action="' . esc_url( admin_url( 'options.php' ) ) . '"><input type="hidden" name="option_page" value=\'' . esc_attr( $group ) . '\'><input type="hidden" name="action" value="update">';
		Ui::nonce( $group . '-options' );
		echo '<input type="hidden" name="_wp_http_referer" value="' . esc_attr( wp_make_link_relative( admin_url( 'admin.php?page=' . self::PAGE . '&tab=' . $panel ) ) ) . '">';
	}

	/**
	 * Closes a form.
	 *
	 * @return void
	 */
	private function close() {
		echo '<p class="fr-save"><span>' . esc_html__( 'Nothing changes before you save.', 'facilitated-routines' ) . '</span> <button type="submit" class="button button-primary">' . esc_html__( 'Save', 'facilitated-routines' ) . '</button></p></form>';
	}

	/**
	 * Switches of a group.
	 *
	 * @param string   $name Name.
	 * @param string[] $keys Keys.
	 * @return void
	 */
	private function group( $name, array $keys ) {
		echo '<fieldset><legend class="screen-reader-text">' . esc_html( $name ) . '</legend>';
		foreach ( $keys as $key ) {
			$this->toggle( $key );
		}
		echo '</fieldset>';
	}

	/**
	 * A switch.
	 *
	 * @param string $key Key.
	 * @return void
	 */
	private function toggle( $key ) {
		$all    = Labels::settings();
		$option = 'faciro_' . $key;
		$on     = 1 === (int) get_option( $option, 0 );
		Ui::toggle( $option, $on, $all[ $key ][0], $all[ $key ][1] );
	}
}
