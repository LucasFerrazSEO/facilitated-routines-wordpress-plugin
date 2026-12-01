<?php
/**
 * WordPress adjustments, all optional.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Legacy;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Each thing WordPress prints is removed in a single place.
 */
class Adjustments {

	const ROLES = 'faciro_admin_bar_roles';

	/**
	 * Login errors that tell whether an account exists.
	 */
	const LOGIN_CODES = array( 'invalid_username', 'invalid_email', 'incorrect_password', 'invalidcombo' );

	/**
	 * Messages of the last refused login.
	 *
	 * @var string[]
	 */
	private $login_messages = array();

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_init', array( $this, 'setting' ) );
		add_filter( 'sanitize_option_faciro_remove_fse_global_styles', array( $this, 'sanitize_global_styles' ), 20 );
		$this->head();
		$this->front();
		$this->embeds();
		$this->login();

		if ( $this->on( 'hide_admin_bar' ) ) {
			add_filter( 'show_admin_bar', array( $this, 'admin_bar' ), 100 );
		}
		if ( $this->on( 'prevent_multisite_signup' ) ) {
			add_action( 'before_signup_header', array( $this, 'leave_signup' ), 1 );
		}
		if ( $this->on( 'disable_rankmath_sitemap_cache' ) ) {
			add_filter( 'rank_math/sitemap/enable_caching', '__return_false', 99 );
		}
	}

	/**
	 * Creates the list of roles that keep the admin bar.
	 *
	 * @return void
	 */
	public static function install() {
		if ( null === get_option( self::ROLES, null ) ) {
			update_option( self::ROLES, array(), true );
		}
	}

	/**
	 * Registers the list of roles.
	 *
	 * @return void
	 */
	public function setting() {
		register_setting( 'faciro_settings_wp', self::ROLES, array( 'sanitize_callback' => array( $this, 'sanitize_roles' ) ) );
	}

	/**
	 * Keeps only roles that exist.
	 *
	 * @param mixed $value Value sent.
	 * @return string[]
	 */
	public function sanitize_roles( $value ) {
		$value = is_array( $value ) ? array_filter( $value, 'is_string' ) : array();
		return array_values( array_intersect( array_keys( wp_roles()->roles ), $value ) );
	}

	/**
	 * Block themes need the global styles.
	 *
	 * @param mixed $value Value already sanitized.
	 * @return mixed
	 */
	public function sanitize_global_styles( $value ) {
		if ( 1 === (int) $value && wp_is_block_theme() && ! $this->on( 'remove_fse_global_styles' ) ) {
			if ( function_exists( 'add_settings_error' ) ) {
				add_settings_error( 'faciro_remove_fse_global_styles', 'block_theme', __( 'Global styles were kept: the active theme is a block theme and depends on them.', 'facilitated-routines' ) );
			}
			return 0;
		}
		return $value;
	}

	/**
	 * Head links, version and headers.
	 *
	 * @return void
	 */
	private function head() {
		$cleanup = $this->on( 'remove_header_info' );
		if ( $cleanup || $this->on( 'hide_wp_version' ) ) {
			remove_action( 'wp_head', 'wp_generator' );
			add_filter( 'the_generator', '__return_empty_string', 99 );
		}
		if ( $cleanup || $this->on( 'remove_rsd' ) ) {
			remove_action( 'wp_head', 'rsd_link' );
		}
		if ( $cleanup ) {
			remove_action( 'wp_head', 'feed_links_extra', 3 );
			remove_action( 'wp_head', 'wlwmanifest_link' );
			remove_action( 'wp_head', 'adjacent_posts_rel_link_wp_head', 10 );
		}
		if ( $this->on( 'remove_shortlink' ) ) {
			remove_action( 'wp_head', 'wp_shortlink_wp_head', 10 );
			remove_action( 'template_redirect', 'wp_shortlink_header', 11 );
		}
		if ( $this->on( 'disable_xmlrpc' ) ) {
			add_filter( 'xmlrpc_enabled', '__return_false', 99 );
		}
		if ( $this->on( 'disable_xmlrpc' ) || $this->on( 'remove_x_pingback' ) ) {
			add_filter( 'wp_headers', array( $this, 'drop_pingback' ) );
		}
	}

	/**
	 * Scripts and styles.
	 *
	 * @return void
	 */
	private function front() {
		if ( $this->on( 'disable_heartbeat' ) ) {
			add_action( 'wp_enqueue_scripts', array( $this, 'drop_heartbeat' ), 100 );
		}
		if ( $this->on( 'disable_dashicons_front' ) ) {
			add_action( 'wp_enqueue_scripts', array( $this, 'drop_dashicons' ), 100 );
		}
		if ( $this->on( 'remove_fse_global_styles' ) ) {
			add_action( 'init', array( $this, 'drop_global_styles' ), 1 );
		}
		if ( $this->on( 'strip_version_assets' ) ) {
			add_filter( 'style_loader_src', array( $this, 'strip_version' ), 9999 );
			add_filter( 'script_loader_src', array( $this, 'strip_version' ), 9999 );
		}
		if ( $this->on( 'remove_emojis' ) ) {
			remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
			remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
			remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
			remove_action( 'admin_enqueue_scripts', 'wp_enqueue_emoji_styles' );
			remove_action( 'wp_print_styles', 'print_emoji_styles' );
			remove_action( 'admin_print_styles', 'print_emoji_styles' );
			remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
			remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
			remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
			add_filter( 'tiny_mce_plugins', array( $this, 'drop_emoji_plugin' ) );
		}
	}

	/**
	 * Embeds.
	 *
	 * @return void
	 */
	private function embeds() {
		if ( $this->on( 'disable_embed' ) ) {
			add_action( 'init', array( $this, 'drop_embeds' ), 1 );
			add_action( 'wp_footer', array( $this, 'drop_embed_script' ), 1 );
		}
	}

	/**
	 * Login messages.
	 *
	 * @return void
	 */
	private function login() {
		if ( $this->on( 'hide_login_errors' ) ) {
			add_action( 'wp_login_failed', array( $this, 'remember_login_error' ), 10, 2 );
			add_filter( 'wp_login_errors', array( $this, 'hide_login_codes' ), 9999 );
			add_filter( 'login_errors', array( $this, 'hide_login_messages' ) );
			add_filter( 'shake_error_codes', array( $this, 'shake' ) );
		}
	}

	/**
	 * Whether an adjustment is on.
	 *
	 * @param string $name Option without prefix.
	 * @return bool
	 */
	private function on( $name ) {
		return 1 === (int) get_option( 'faciro_' . $name, 0 );
	}

	/**
	 * Removes the pingback header.
	 *
	 * @param array<string,string> $headers Headers.
	 * @return array<string,string>
	 */
	public function drop_pingback( $headers ) {
		unset( $headers['X-Pingback'] );
		return $headers;
	}

	/**
	 * Heartbeat leaves the front end only; the editor depends on it.
	 *
	 * @return void
	 */
	public function drop_heartbeat() {
		wp_dequeue_script( 'heartbeat' );
	}

	/**
	 * Dashicons leave the pages of visitors.
	 *
	 * @return void
	 */
	public function drop_dashicons() {
		if ( ! is_user_logged_in() ) {
			wp_deregister_style( 'dashicons' );
			wp_dequeue_style( 'dashicons' );
		}
	}

	/**
	 * Global styles.
	 *
	 * @return void
	 */
	public function drop_global_styles() {
		remove_action( 'wp_enqueue_scripts', 'wp_enqueue_global_styles' );
		remove_action( 'wp_body_open', 'wp_global_styles_render_svg_filters' );
		remove_action( 'admin_enqueue_scripts', 'wp_enqueue_global_styles' );
	}

	/**
	 * Embed links, script and automatic players.
	 *
	 * @return void
	 */
	public function drop_embeds() {
		add_filter( 'embed_oembed_discover', '__return_false' );
		remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
		remove_action( 'wp_head', 'wp_oembed_add_discovery_links', 4 );
		remove_action( 'wp_head', 'wp_oembed_add_host_js' );
		if ( isset( $GLOBALS['wp_embed'] ) ) {
			remove_filter( 'the_content', array( $GLOBALS['wp_embed'], 'autoembed' ), 8 );
		}
	}

	/**
	 * Embed script.
	 *
	 * @return void
	 */
	public function drop_embed_script() {
		wp_deregister_script( 'wp-embed' );
		wp_dequeue_script( 'wp-embed' );
	}

	/**
	 * Editor plugin of the emojis.
	 *
	 * @param mixed $plugins Editor plugins.
	 * @return array<int|string,mixed>
	 */
	public function drop_emoji_plugin( $plugins ) {
		return is_array( $plugins ) ? array_diff( $plugins, array( 'wpemoji' ) ) : array();
	}

	/**
	 * Removes ver= from the files of this site, on the front end.
	 *
	 * @param mixed $src Address.
	 * @return mixed
	 */
	public function strip_version( $src ) {
		if ( ! is_string( $src ) || false === strpos( $src, 'ver=' ) || is_admin() || is_login() || ! $this->is_local( $src ) ) {
			return $src;
		}
		$hash  = strpos( $src, '#' );
		$end   = false === $hash ? '' : substr( $src, $hash );
		$parts = explode( '?', false === $hash ? $src : substr( $src, 0, $hash ), 2 );
		if ( ! isset( $parts[1] ) ) {
			return $src;
		}
		$keep = array();
		foreach ( explode( '&', $parts[1] ) as $pair ) {
			if ( 0 !== strpos( $pair, 'ver=' ) ) {
				$keep[] = $pair;
			}
		}
		return $parts[0] . ( $keep ? '?' . implode( '&', $keep ) : '' ) . $end;
	}

	/**
	 * Whether the address belongs to this site.
	 *
	 * @param string $src Address.
	 * @return bool
	 */
	private function is_local( $src ) {
		static $hosts = null;
		if ( null === $hosts ) {
			$hosts = array();
			foreach ( array( home_url(), site_url(), content_url() ) as $url ) {
				$hosts[] = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
			}
		}
		$host = wp_parse_url( $src, PHP_URL_HOST );
		return null === $host || ( is_string( $host ) && in_array( strtolower( $host ), $hosts, true ) );
	}

	/**
	 * Text that does not tell whether the account exists.
	 *
	 * @return string
	 */
	private function neutral() {
		return '<strong>' . __( 'Error:', 'facilitated-routines' ) . '</strong> ' . __( 'The login details are not valid.', 'facilitated-routines' );
	}

	/**
	 * Keeps the messages of a refused login, for forms of other plugins.
	 *
	 * @param string         $username User name.
	 * @param \WP_Error|null $error    Error.
	 * @return void
	 */
	public function remember_login_error( $username, $error = null ) {
		unset( $username );
		$this->login_messages = array_merge( $this->login_messages, $this->revealing( $error ) );
	}

	/**
	 * Messages that tell whether the account exists.
	 *
	 * @param mixed $error Error.
	 * @return string[]
	 */
	private function revealing( $error ) {
		$list = array();
		if ( is_wp_error( $error ) ) {
			foreach ( self::LOGIN_CODES as $code ) {
				$list = array_merge( $list, $error->get_error_messages( $code ) );
			}
		}
		return $list;
	}

	/**
	 * Whether the screen is the registration one, where the errors are about what was typed.
	 *
	 * @return bool
	 */
	private function registering() {
		return isset( $GLOBALS['action'] ) && 'register' === $GLOBALS['action'];
	}

	/**
	 * On the login screen the code changes too: it decides whether the typed name comes back.
	 *
	 * @param mixed $errors Errors.
	 * @return mixed
	 */
	public function hide_login_codes( $errors ) {
		if ( ! $this->registering() && $this->revealing( $errors ) ) {
			foreach ( self::LOGIN_CODES as $code ) {
				$errors->remove( $code );
			}
			$errors->add( 'faciro_login', $this->neutral() );
		}
		return $errors;
	}

	/**
	 * Replaces only the messages that reveal; errors of other plugins stay.
	 *
	 * @param mixed $html Messages.
	 * @return mixed
	 */
	public function hide_login_messages( $html ) {
		if ( ! is_string( $html ) || $this->registering() ) {
			return $html;
		}
		$list = array_merge( $this->login_messages, $this->revealing( isset( $GLOBALS['errors'] ) ? $GLOBALS['errors'] : null ) );
		foreach ( array_unique( array_filter( $list ) ) as $message ) {
			$html = str_replace( $message, $this->neutral(), $html );
		}
		return $html;
	}

	/**
	 * Keeps the visual signal of the login form.
	 *
	 * @param mixed $codes Codes.
	 * @return array<int|string,mixed>
	 */
	public function shake( $codes ) {
		$codes   = (array) $codes;
		$codes[] = 'faciro_login';
		return $codes;
	}

	/**
	 * Hides the bar, except for the chosen roles.
	 *
	 * @param bool $show Whether WordPress shows it.
	 * @return bool
	 */
	public function admin_bar( $show ) {
		$roles = get_option( self::ROLES, array() );
		return is_array( $roles ) && array_intersect( $roles, (array) wp_get_current_user()->roles ) ? $show : false;
	}

	/**
	 * Sends the signup page to the home.
	 *
	 * @return void
	 */
	public function leave_signup() {
		wp_safe_redirect( home_url() );
		exit;
	}
}
