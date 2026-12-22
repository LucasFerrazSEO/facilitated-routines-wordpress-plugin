<?php
/**
 * Menu, navigation and assets of the panel.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Admin;

use FacilitatedRoutines\Migration\Guard;
use FacilitatedRoutines\Modules;
use FacilitatedRoutines\Security\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One navigation: the sections in the menu of WordPress, and the pages of each section as tabs. The
 * addresses of the previous versions go on working.
 */
class Menu {

	const ROOT = 'facilitated-routines';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		// In the middle of an update of the plugin a file may be missing: the panel must open.
		foreach ( array( Capabilities::class, Ui::class ) as $class_name ) {
			if ( ! class_exists( $class_name ) ) {
				return;
			}
		}
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_head', array( $this, 'hide_tabs' ) );
		add_filter( 'submenu_file', array( $this, 'current' ) );
		add_filter( 'parent_file', array( $this, 'current_parent' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * Pages: section (the page of its first tab), title, name of the tab, capability, class and method.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string, 3: string, 4: string}>
	 */
	public static function pages() {
		$root = self::ROOT;
		return array(
			$root                  => array( $root, __( 'Overview', 'facilitated-routines' ), __( 'Overview', 'facilitated-routines' ), Capabilities::VIEW, Overview::class ),
			$root . '-content'     => array( $root . '-content', __( 'Content audit', 'facilitated-routines' ), __( 'Audit', 'facilitated-routines' ), Capabilities::VIEW, Modules\Content\Screen::class ),
			$root . '-links'       => array( $root . '-content', __( 'Links and images', 'facilitated-routines' ), __( 'Links and images', 'facilitated-routines' ), Capabilities::VIEW, LinksScreen::class ),
			$root . '-checks'      => array( $root . '-checks', __( 'Check of the pages', 'facilitated-routines' ), __( 'Checks', 'facilitated-routines' ), Capabilities::VIEW, Modules\Checks\Screen::class ),
			$root . '-media-tools' => array( $root . '-media-tools', __( 'Media', 'facilitated-routines' ), __( 'Media', 'facilitated-routines' ), Capabilities::RUN, Modules\Media\Screen::class ),
			$root . '-404-monitor' => array( $root . '-404-monitor', __( 'Addresses not found (404)', 'facilitated-routines' ), __( 'Not found (404)', 'facilitated-routines' ), Capabilities::MANAGE, Modules\Traffic\NotFoundScreen::class ),
			$root . '-ia-track'    => array( $root . '-404-monitor', __( 'AI agents and sites', 'facilitated-routines' ), __( 'AI agents', 'facilitated-routines' ), Capabilities::MANAGE, Modules\Bots\Screen::class ),
			$root . '-files'       => array( $root . '-files', __( 'Files of the site', 'facilitated-routines' ), __( 'Files', 'facilitated-routines' ), Capabilities::MANAGE, Modules\Files\FilesScreen::class ),
			$root . '-maintenance' => array( $root . '-maintenance', __( 'Maintenance', 'facilitated-routines' ), __( 'Maintenance', 'facilitated-routines' ), 'manage_options', Modules\Maintenance\Screen::class ),
			$root . '-history'     => array( $root . '-history', __( 'History', 'facilitated-routines' ), __( 'Changes', 'facilitated-routines' ), Capabilities::VIEW, HistoryScreen::class ),
			$root . '-quarantine'  => array( $root . '-history', __( 'Quarantine', 'facilitated-routines' ), __( 'Quarantine', 'facilitated-routines' ), Capabilities::VIEW, QuarantineScreen::class ),
			$root . '-queue'       => array( $root . '-history', __( 'Queue and schedule', 'facilitated-routines' ), __( 'Queue and schedule', 'facilitated-routines' ), Capabilities::VIEW, QueueScreen::class ),
			$root . '-settings'    => array( $root . '-settings', __( 'Settings', 'facilitated-routines' ), __( 'Options', 'facilitated-routines' ), Capabilities::MANAGE, SettingsScreen::class ),
			$root . '-transfer'    => array( $root . '-settings', __( 'Import and export', 'facilitated-routines' ), __( 'Import and export', 'facilitated-routines' ), Capabilities::MANAGE, TransferScreen::class ),
			$root . '-migration'   => array( $root . '-settings', __( 'Migration', 'facilitated-routines' ), __( 'Migration', 'facilitated-routines' ), 'manage_options', MigrationScreen::class ),
		);
	}

	/**
	 * Whether the user may open a page.
	 *
	 * @param string $slug Page.
	 * @return bool
	 */
	public static function may_open( $slug ) {
		$pages = self::pages();
		return isset( $pages[ $slug ] ) && current_user_can( self::opens( $pages[ $slug ][3] ) );
	}

	/**
	 * Names of the sections in the menu.
	 *
	 * @return array<string, string>
	 */
	private static function sections() {
		return array(
			self::ROOT                  => __( 'Overview', 'facilitated-routines' ),
			self::ROOT . '-content'     => __( 'Content', 'facilitated-routines' ),
			self::ROOT . '-checks'      => __( 'Checks', 'facilitated-routines' ),
			self::ROOT . '-media-tools' => __( 'Media', 'facilitated-routines' ),
			self::ROOT . '-404-monitor' => __( 'Traffic', 'facilitated-routines' ),
			self::ROOT . '-files'       => __( 'Files', 'facilitated-routines' ),
			self::ROOT . '-maintenance' => __( 'Maintenance', 'facilitated-routines' ),
			self::ROOT . '-history'     => __( 'History', 'facilitated-routines' ),
			self::ROOT . '-settings'    => __( 'Settings', 'facilitated-routines' ),
		);
	}

	/**
	 * Adds the pages.
	 *
	 * @return void
	 */
	public function menu() {
		$sections = self::sections();
		add_menu_page( __( 'Facilitated Routines', 'facilitated-routines' ), __( 'Facilitated Routines', 'facilitated-routines' ), Capabilities::VIEW, self::ROOT, array( __CLASS__, 'render' ), Ui::menu_icon(), 30 );
		self::mark_menu( self::ROOT );
		foreach ( self::pages() as $slug => $page ) {
			add_submenu_page( self::ROOT, $page[1], isset( $sections[ $slug ] ) ? $sections[ $slug ] : $page[2], self::opens( $page[3] ), $slug, array( __CLASS__, 'render' ) );
		}
	}

	/**
	 * Gives the item of the menu a class of the plugin. With forced colors the symbol, which WordPress paints
	 * white in the current item, would not be seen: the style of the screens puts a dark square behind it.
	 *
	 * @param string $slug Page of the item.
	 * @return void
	 */
	public static function mark_menu( $slug ) {
		global $menu;
		foreach ( (array) $menu as $place => $item ) {
			if ( isset( $item[2], $item[4] ) && $slug === $item[2] ) {
				$menu[ $place ][4] .= ' fr-menu'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Only a class of the item of the plugin.
			}
		}
	}

	/**
	 * Capability that opens a page. In read-only mode nobody runs nor manages, and the screens still open
	 * for who has manage_options; that one is always asked, besides its own, where settings change.
	 *
	 * @param string $cap Capability.
	 * @return string
	 */
	private static function opens( $cap ) {
		if ( ! in_array( $cap, array( Capabilities::RUN, Capabilities::MANAGE ), true ) ) {
			return $cap;
		}
		if ( ( Capabilities::MANAGE === $cap && ! current_user_can( 'manage_options' ) ) || ( class_exists( Guard::class ) && Guard::is_on() ) ) {
			return 'manage_options';
		}
		return $cap;
	}

	/**
	 * Takes the tabs out of the menu, after WordPress checked who may open them.
	 *
	 * @return void
	 */
	public function hide_tabs() {
		foreach ( self::pages() as $slug => $page ) {
			if ( $slug !== $page[0] ) {
				remove_submenu_page( self::ROOT, $slug );
			}
		}
	}

	/**
	 * Section marked in the menu.
	 *
	 * @param mixed $file File.
	 * @return mixed
	 */
	public function current( $file ) {
		$pages = self::pages();
		$slug  = self::slug();
		return isset( $pages[ $slug ] ) ? $pages[ $slug ][0] : $file;
	}

	/**
	 * Menu marked.
	 *
	 * @param mixed $file File.
	 * @return mixed
	 */
	public function current_parent( $file ) {
		return isset( self::pages()[ self::slug() ] ) && ! is_network_admin() ? self::ROOT : $file;
	}

	/**
	 * Page open. The name of the hook has the title of the menu, which may be translated: the address does not.
	 *
	 * @return string
	 */
	public static function slug() {
		return sanitize_key( Ui::query( 'page' ) );
	}

	/**
	 * Loads the style and the script, only on the pages of the plugin.
	 *
	 * @return void
	 */
	public static function assets() {
		$slug = self::slug();
		if ( ! isset( self::pages()[ $slug ] ) && self::ROOT . '-network' !== $slug ) {
			return;
		}
		wp_enqueue_style( 'faciro-admin', FACIRO_URL . 'assets/admin.css', array(), FACIRO_VERSION );
		// Not "admin.js": the tools that make the translations of scripts read "min.js" in that name.
		wp_enqueue_script( 'faciro-admin', FACIRO_URL . 'assets/screens.js', array( 'wp-a11y', 'wp-api-fetch', 'wp-i18n' ), FACIRO_VERSION, true );
		wp_set_script_translations( 'faciro-admin', 'facilitated-routines', FACIRO_DIR . 'languages' );
	}

	/**
	 * Prints the page open.
	 *
	 * @return void
	 */
	public static function render() {
		$pages = self::pages();
		$slug  = self::slug();
		if ( ! isset( $pages[ $slug ] ) || ! current_user_can( self::opens( $pages[ $slug ][3] ) ) ) {
			return;
		}
		self::open( $slug );
		Ui::part( $pages[ $slug ][4] );
		echo '</div>';
	}

	/**
	 * Title and tabs.
	 *
	 * @param string $slug Page.
	 * @return void
	 */
	private static function open( $slug ) {
		$pages = self::pages();
		$tabs  = array();
		foreach ( $pages as $other => $page ) {
			if ( $page[0] === $pages[ $slug ][0] && current_user_can( self::opens( $page[3] ) ) ) {
				$tabs[] = array(
					'url'  => admin_url( 'admin.php?page=' . $other ),
					'text' => $page[2],
					'on'   => $other === $slug,
				);
			}
		}
		$good = class_exists( Heads::class );
		$head = $good ? Heads::of( $slug ) : array( esc_html( $pages[ $slug ][1] ), '', '' );
		echo '<div class="wrap fr-wrap">';
		Ui::header( $head[0], $head[1], $head[2], count( $tabs ) > 1 ? $tabs : array(), $good ? Heads::actions( $slug ) : '' );
		echo '<hr class="wp-header-end">';
		Ui::said();
		settings_errors();
	}
}
