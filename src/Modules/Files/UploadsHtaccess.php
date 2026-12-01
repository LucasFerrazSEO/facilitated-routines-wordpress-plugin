<?php
/**
 * Rule that denies PHP in the uploads folder.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Files;

use FacilitatedRoutines\Admin\Labels;
use FacilitatedRoutines\Admin\Ui;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Writes one marked block, only when the option is saved and only where the
 * plugin created the file. The format used up to 2.6.48 is recognised.
 */
class UploadsHtaccess {

	const OPTION = 'faciro_sec_uploads_htaccess';
	const README = 'faciro_sec_remove_readme';
	const ACTION = 'faciro_old_htaccess';
	const BLOCK  = '/^# BEGIN Facilitated Routines\r?\n(?:(?!# (?:BEGIN|END) ).*\n)*# END Facilitated Routines(?:\r?\n|\z)/m';
	const LEGACY = "# Facilitated Routines Security\n<FilesMatch \"\\.(?i:php)$\">\n  <IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n  </IfModule>\n  <IfModule mod_authz_core.c>\n    Require all denied\n  </IfModule>\n</FilesMatch>\n";

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'pre_update_option_' . self::OPTION, array( $this, 'saved' ) );
		add_filter( 'pre_update_option_' . self::README, array( $this, 'readme_saved' ) );
		add_action( '_core_updated_successfully', array( $this, 'core_updated' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'remove_old' ) );
	}

	/**
	 * Whether the user can change files shared by the installation.
	 *
	 * @return bool
	 */
	private static function allowed() {
		return class_exists( __NAMESPACE__ . '\FilesScreen' ) && FilesScreen::allowed();
	}

	/**
	 * Block written.
	 *
	 * @return string
	 */
	public static function block() {
		return "# BEGIN Facilitated Routines\n<FilesMatch \"\\.(?i:php[0-9]?|phtml|pht|phar|phps)$\">\n  <IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n  </IfModule>\n  <IfModule mod_authz_core.c>\n    Require all denied\n  </IfModule>\n</FilesMatch>\n# END Facilitated Routines\n";
	}

	/**
	 * Whether the server reads .htaccess. The command line has no server and the file does no harm elsewhere.
	 *
	 * @return bool
	 */
	public static function supported() {
		$server = isset( $_SERVER['SERVER_SOFTWARE'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) ) : '';
		if ( '' === $server ) {
			return 'cli' === PHP_SAPI;
		}
		return false !== strpos( $server, 'apache' ) || false !== strpos( $server, 'litespeed' );
	}

	/**
	 * Uploads file of the current site.
	 *
	 * @return string
	 */
	private static function path() {
		$uploads = wp_get_upload_dir();
		return trailingslashit( wp_normalize_path( $uploads['basedir'] ) ) . '.htaccess';
	}

	/**
	 * Files shared by the installation, written up to 2.6.48.
	 *
	 * @return string[]
	 */
	private static function old_paths() {
		return array(
			'wp-content'  => trailingslashit( wp_normalize_path( WP_CONTENT_DIR ) ) . '.htaccess',
			'wp-includes' => trailingslashit( wp_normalize_path( ABSPATH ) ) . WPINC . '/.htaccess',
		);
	}

	/**
	 * Content of a file.
	 *
	 * @param string $path File.
	 * @return string|null Null when it cannot be read.
	 */
	private static function read( $path ) {
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			return null;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
		$bytes = file_get_contents( $path );
		return false === $bytes ? null : $bytes;
	}

	/**
	 * Content without what the plugin wrote.
	 *
	 * @param string $bytes Content.
	 * @return string
	 */
	private static function without_ours( $bytes ) {
		if ( 0 === strpos( $bytes, self::LEGACY ) ) {
			$bytes = substr( $bytes, strlen( self::LEGACY ) );
		}
		$clean = preg_replace( self::BLOCK, '', $bytes );
		return null === $clean ? $bytes : $clean;
	}

	/**
	 * Replaces a file at once.
	 *
	 * @param string $path  File.
	 * @param string $bytes Content.
	 * @return bool
	 */
	private static function put( $path, $bytes ) {
		$dir = dirname( $path );
		if ( ! is_dir( $dir ) || ! wp_is_writable( $dir ) || ( file_exists( $path ) && ! wp_is_writable( $path ) ) ) {
			return false;
		}
		$mode = file_exists( $path ) ? fileperms( $path ) & 0777 : 0644;
		$temp = $path . '-faciro-' . wp_generate_password( 8, false );
		// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors.Discouraged -- Local file, replaced at once; every result is checked.
		$done = @file_put_contents( $temp, $bytes ) === strlen( $bytes ) && @chmod( $temp, $mode ) && @rename( $temp, $path );
		// phpcs:enable
		if ( ! $done && file_exists( $temp ) ) {
			wp_delete_file( $temp );
		}
		clearstatcache( true, $path );
		return $done && self::read( $path ) === $bytes;
	}

	/**
	 * Writes the block.
	 *
	 * @return string Empty, or the reason: foreign, denied.
	 */
	public static function write() {
		$path = self::path();
		if ( ! file_exists( $path ) && ! is_link( $path ) ) {
			return wp_mkdir_p( dirname( $path ) ) && self::put( $path, self::block() ) ? '' : 'denied';
		}
		$bytes = self::read( $path );
		if ( null === $bytes ) {
			return 'denied';
		}
		if ( 0 === strpos( $bytes, self::LEGACY ) ) {
			return '';
		}
		if ( ! preg_match( self::BLOCK, $bytes, $found ) ) {
			return 'foreign';
		}
		if ( rtrim( str_replace( "\r\n", "\n", $found[0] ) ) === rtrim( self::block() ) ) {
			return '';
		}
		return self::put( $path, str_replace( $found[0], self::block(), $bytes ) ) ? '' : 'denied';
	}

	/**
	 * Takes out of a file only what the plugin wrote.
	 *
	 * @param string $path File.
	 * @return bool False when something of ours stayed.
	 */
	private static function clean( $path ) {
		$bytes = self::read( $path );
		if ( null === $bytes ) {
			return true;
		}
		$rest = self::without_ours( $bytes );
		if ( $rest === $bytes ) {
			return true;
		}
		if ( '' === trim( $rest ) && ! is_link( $path ) ) {
			wp_delete_file( $path );
			clearstatcache( true, $path );
			return ! file_exists( $path );
		}
		return self::put( $path, $rest );
	}

	/**
	 * Takes the block out of the uploads of the current site.
	 *
	 * @return bool
	 */
	public static function remove() {
		return self::clean( self::path() );
	}

	/**
	 * Takes the old files out of wp-content and wp-includes.
	 *
	 * @return bool
	 */
	public static function remove_shared() {
		$done = true;
		foreach ( self::old_paths() as $path ) {
			$done = self::clean( $path ) && $done;
		}
		return $done;
	}

	/**
	 * Folders that still have an old file.
	 *
	 * @return string[]
	 */
	private static function old_folders() {
		$list = array();
		foreach ( self::old_paths() as $name => $path ) {
			$bytes = self::read( $path );
			if ( null !== $bytes && self::without_ours( $bytes ) !== $bytes ) {
				$list[] = $name;
			}
		}
		return $list;
	}

	/**
	 * Runs on every save of the option, even when the value stays the same.
	 *
	 * @param mixed $value New value.
	 * @return mixed
	 */
	public function saved( $value ) {
		if ( 1 !== (int) $value ) {
			if ( ! self::remove() ) {
				faciro_register_error( __( 'The .htaccess of the uploads folder could not be changed. Check the folder permissions.', 'facilitated-routines' ) );
			}
			return $value;
		}
		$reason = self::supported() ? self::write() : '';
		if ( 'foreign' === $reason ) {
			faciro_register_error( __( 'The uploads folder already has an .htaccess file that was not written by this plugin. It was kept as it is and the option was turned off.', 'facilitated-routines' ) );
		} elseif ( 'denied' === $reason ) {
			faciro_register_error( __( 'The .htaccess of the uploads folder could not be written. Check the folder permissions. The option was turned off.', 'facilitated-routines' ) );
		}
		return '' === $reason ? $value : 0;
	}

	/**
	 * Removes readme.html when the option is saved on.
	 *
	 * @param mixed $value New value.
	 * @return mixed
	 */
	public function readme_saved( $value ) {
		if ( 1 !== (int) $value ) {
			return $value;
		}
		// The file belongs to the whole network.
		if ( ! is_multisite() || self::allowed() ) {
			$this->delete_readme();
		} elseif ( file_exists( ABSPATH . 'readme.html' ) ) {
			faciro_register_error( 'readme.html: ' . __( 'This file belongs to the whole installation. Only the network administrator can change it, on the main site.', 'facilitated-routines' ) );
		}
		return $value;
	}

	/**
	 * A WordPress update brings the file back.
	 *
	 * @return void
	 */
	public function core_updated() {
		if ( is_main_site() && 1 === (int) get_option( self::README, 0 ) ) {
			$this->delete_readme();
		}
	}

	/**
	 * Removes readme.html of WordPress.
	 *
	 * @return void
	 */
	private function delete_readme() {
		$file = ABSPATH . 'readme.html';
		if ( file_exists( $file ) ) {
			wp_delete_file( $file );
			clearstatcache( true, $file );
			if ( file_exists( $file ) ) {
				faciro_register_error( __( 'readme.html could not be removed. Check the folder permissions.', 'facilitated-routines' ) );
			}
		}
	}

	/**
	 * Sites reached by an activation or deactivation.
	 *
	 * @param callable $callback Runs on each one.
	 * @param bool     $network  Whole network.
	 * @return void
	 */
	private static function each_site( $callback, $network ) {
		if ( ! is_multisite() || ! $network ) {
			call_user_func( $callback );
			return;
		}
		$sites = get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		);
		foreach ( $sites as $site ) {
			switch_to_blog( $site );
			call_user_func( $callback );
			restore_current_blog();
		}
	}

	/**
	 * Deactivation: what the plugin wrote leaves the server.
	 *
	 * @param bool $network Whole network.
	 * @return void
	 */
	public static function deactivated( $network ) {
		self::each_site( array( __CLASS__, 'remove' ), $network );
		if ( ! is_multisite() || $network ) {
			self::remove_shared();
		}
	}

	/**
	 * Activation: writes uploads again where the option is on.
	 *
	 * @param bool $network Whole network.
	 * @return void
	 */
	public static function activated( $network ) {
		self::each_site( array( __CLASS__, 'restore' ), $network );
	}

	/**
	 * Writes the block of the current site if its option is on.
	 *
	 * @return void
	 */
	public static function restore() {
		if ( 1 === (int) get_option( self::OPTION, 0 ) && self::supported() ) {
			self::write();
		}
	}

	/**
	 * Removes the old files, by the button on the screen.
	 *
	 * @return void
	 */
	public function remove_old() {
		check_admin_referer( self::ACTION );
		if ( ! self::allowed() ) {
			wp_die( esc_html__( 'Unauthorized', 'facilitated-routines' ), '', array( 'response' => 403 ) );
		}
		if ( self::remove_shared() ) {
			add_settings_error( self::ACTION, 'removed', __( 'The rules were removed.', 'facilitated-routines' ), 'success' );
		} else {
			add_settings_error( self::ACTION, 'denied', __( 'The rules could not be removed. Check the folder permissions.', 'facilitated-routines' ) );
		}
		set_transient( 'settings_errors', get_settings_errors(), 30 );
		wp_safe_redirect( admin_url( 'admin.php?page=facilitated-routines-settings&tab=security&settings-updated=true' ) );
		exit;
	}

	/**
	 * Prints the checkbox.
	 *
	 * @return void
	 */
	public static function field() {
		$on        = 1 === (int) get_option( self::OPTION, 0 );
		$supported = self::supported();
		$names     = Labels::settings();
		echo '<div class="fr-option"><input type="hidden" name="' . esc_attr( self::OPTION ) . '" value="' . ( $supported || ! $on ? '0' : '1' ) . '">';
		echo '<input type="checkbox" id="' . esc_attr( self::OPTION ) . '" aria-describedby="' . esc_attr( self::OPTION ) . '-note" name="' . esc_attr( self::OPTION ) . '" value="1" ' . checked( $on, true, false ) . disabled( $supported, false, false ) . '>';
		echo '<div><label for="' . esc_attr( self::OPTION ) . '">' . esc_html( $names['sec_uploads_htaccess'][0] ) . '</label><p class="description" id="' . esc_attr( self::OPTION ) . '-note">' . esc_html( $names['sec_uploads_htaccess'][1] ) . '</p>';
		if ( ! $supported ) {
			$uploads = wp_get_upload_dir();
			$path    = trailingslashit( (string) wp_parse_url( $uploads['baseurl'], PHP_URL_PATH ) );
			echo '<p>' . esc_html__( 'This server does not read .htaccess. On Nginx, put these lines in the site configuration, before the PHP location:', 'facilitated-routines' ) . '</p>';
			echo '<pre>' . esc_html( 'location ~* ^' . str_replace( '.', '\\.', $path ) . ".*\\.(php[0-9]?|phtml|pht|phar|phps)$ {\n\tdeny all;\n}" ) . '</pre>';
		} elseif ( $on ) {
			$bytes = self::read( self::path() );
			if ( null === $bytes || self::without_ours( $bytes ) === $bytes ) {
				echo '<p>' . esc_html__( 'The option is on, but the rule is not in the folder. Save to write it.', 'facilitated-routines' ) . '</p>';
			}
		}
		echo '</div></div>';
	}

	/**
	 * Prints the button that removes the old files.
	 *
	 * @return void
	 */
	public static function old_form() {
		$folders = self::old_folders();
		if ( ! $folders || ! self::allowed() ) {
			return;
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		Ui::nonce( self::ACTION );
		/* translators: %s: folder names */
		echo '<p>' . esc_html( sprintf( __( 'A previous version wrote .htaccess rules that deny PHP in: %s. They can break plugins and themes and are no longer offered.', 'facilitated-routines' ), implode( ', ', $folders ) ) ) . '</p>';
		echo '<p><button class="button">' . esc_html__( 'Remove these rules', 'facilitated-routines' ) . '</button></p></form>';
	}
}
