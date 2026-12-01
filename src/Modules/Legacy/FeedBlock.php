<?php
/**
 * Optional block of the WordPress feeds.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Legacy;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Answers 410 to the feeds of WordPress. The old option (faciro_disable_feeds)
 * was on by default and never blocked /feed/, so its value is not read here:
 * sites that have it on are asked first.
 */
class FeedBlock {

	const OPTION = 'faciro_feed_block';
	const OLD    = 'faciro_disable_feeds';
	const ACTION = 'faciro_feed_answer';
	const ASK    = 'ask';
	const TYPES  = array( 'rdf', 'rss', 'rss2', 'atom' );

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_init', array( $this, 'setting' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'answer' ) );
		add_action( 'admin_notices', array( $this, 'notice' ) );
		if ( 1 !== (int) get_option( self::OPTION, 0 ) ) {
			return;
		}
		add_action( 'parse_request', array( $this, 'drop_conditions' ) );
		add_action( 'wp_head', array( $this, 'drop_links' ), 0 );
		add_filter( 'exit_on_http_head', array( $this, 'answer_head' ) );
		foreach ( self::TYPES as $type ) {
			add_action( 'do_feed_' . $type, array( $this, 'block' ), 1 );
		}
	}

	/**
	 * Creates the option. Feeds stay on the air until someone answers.
	 *
	 * @return void
	 */
	public static function install() {
		if ( null === get_option( self::OPTION, null ) ) {
			update_option( self::OPTION, (int) get_option( self::OLD, 0 ) ? self::ASK : 0, true );
		}
	}

	/**
	 * Registers the checkbox.
	 *
	 * @return void
	 */
	public function setting() {
		register_setting( 'faciro_settings_wp', self::OPTION, array( 'sanitize_callback' => array( $this, 'sanitize' ) ) );
	}

	/**
	 * An unchecked box does not answer the question.
	 *
	 * @param mixed $value Value sent.
	 * @return int|string
	 */
	public function sanitize( $value ) {
		if ( self::ASK === $value ) {
			return self::ASK;
		}
		if ( 'keep' === $value ) {
			return 0;
		}
		if ( 1 === (int) $value ) {
			return 1;
		}
		return self::ASK === get_option( self::OPTION, 0 ) ? self::ASK : 0;
	}

	/**
	 * Stores the answer given in the notice.
	 *
	 * @return void
	 */
	public function answer() {
		check_admin_referer( self::ACTION );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized', 'facilitated-routines' ), '', array( 'response' => 403 ) );
		}
		$answer = isset( $_POST['faciro_feed'] ) ? sanitize_key( wp_unslash( $_POST['faciro_feed'] ) ) : '';
		if ( in_array( $answer, array( 'keep', 'block' ), true ) ) {
			update_option( self::OPTION, 'block' === $answer ? 1 : 'keep', true );
		}
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url( 'plugins.php' ) );
		exit;
	}

	/**
	 * Asks what to do, on the plugin screens and on Plugins.
	 *
	 * @return void
	 */
	public function notice() {
		if ( self::ASK !== get_option( self::OPTION, 0 ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ( 'plugins' !== $screen->id && false === strpos( $screen->id, 'facilitated-routines' ) ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		wp_nonce_field( self::ACTION );
		echo '<p><strong>' . esc_html__( 'Facilitated Routines', 'facilitated-routines' ) . ':</strong> ' . esc_html__( 'This site has the option that disables feeds turned on. In previous versions it was on by default and did not block the main feed. The feeds are on the air. What should be done?', 'facilitated-routines' ) . '</p>';
		echo '<p><button class="button button-primary" name="faciro_feed" value="keep">' . esc_html__( 'Keep the feeds', 'facilitated-routines' ) . '</button> ';
		echo '<button class="button" name="faciro_feed" value="block">' . esc_html__( 'Block the feeds', 'facilitated-routines' ) . '</button></p></form></div>';
	}

	/**
	 * Without this, WordPress answers 304 to a conditional request before the block.
	 *
	 * @param \WP $wp Request.
	 * @return void
	 */
	public function drop_conditions( $wp ) {
		if ( isset( $wp->query_vars['feed'] ) && $this->blocks( $wp->query_vars['feed'] ) ) {
			unset( $_SERVER['HTTP_IF_MODIFIED_SINCE'], $_SERVER['HTTP_IF_NONE_MATCH'] );
		}
	}

	/**
	 * WordPress ends a HEAD request with 200 before the feed; here it answers as GET does.
	 *
	 * @param bool $leave Whether WordPress ends the request.
	 * @return bool
	 */
	public function answer_head( $leave ) {
		return is_feed() && $this->blocks( get_query_var( 'feed' ) ) ? false : $leave;
	}

	/**
	 * Whether a feed is one of those blocked.
	 *
	 * @param mixed $feed Feed asked.
	 * @return bool
	 */
	private function blocks( $feed ) {
		$feed = is_string( $feed ) ? str_replace( 'comments-', '', $feed ) : '';
		if ( '' === $feed ) {
			return false;
		}
		$feed = ltrim( $feed, '_' ); // As do_feed() does.
		return in_array( '' === $feed || 'feed' === $feed ? get_default_feed() : $feed, self::TYPES, true );
	}

	/**
	 * Removes the feed links of the head.
	 *
	 * @return void
	 */
	public function drop_links() {
		remove_action( 'wp_head', 'feed_links', 2 );
		remove_action( 'wp_head', 'feed_links_extra', 3 );
	}

	/**
	 * Answers the feed.
	 *
	 * @return void
	 */
	public function block() {
		/* translators: %s is the homepage URL. */
		$message = sprintf( __( 'No feed available, please visit our <a href="%s">homepage</a>!', 'facilitated-routines' ), esc_url( home_url( '/' ) ) );
		wp_die( wp_kses_post( $message ), '', array( 'response' => 410 ) );
	}
}
