<?php
/**
 * Sitemap of sites that already used it.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Legacy;

use FacilitatedRoutines\Modules\Legacy\Sitemap\Content;
use FacilitatedRoutines\Modules\Legacy\Sitemap\Layout;
use FacilitatedRoutines\Modules\Legacy\Sitemap\Noindex;
use FacilitatedRoutines\Modules\Legacy\Sitemap\Sources;
use FacilitatedRoutines\Modules\Legacy\Sitemap\Xml;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Same addresses of the previous versions. New installations use the sitemap
 * of WordPress or of their SEO plugin.
 */
class Sitemap {

	const ENABLED = 'faciro_sitemap_enabled';
	const OFFER   = 'faciro_sitemap_offer';
	const MAX_AGE = 300;

	/**
	 * Whether the saved layout must be deleted.
	 *
	 * @var bool
	 */
	private $stale = false;

	/**
	 * Page asked.
	 *
	 * @var array{source:array{kind:string, name:string, option:string, old:string, label:string}, slug:string, page:int, stamp:float}|string|null
	 */
	private $target = null;

	/**
	 * Whether caches may keep the answer. With the variable in the query string, a
	 * cache that ignores it would keep the sitemap in the place of the home.
	 *
	 * @var bool
	 */
	private $shared = false;

	/**
	 * Layout.
	 *
	 * @var Layout|null
	 */
	private $layout = null;

	/**
	 * Hooks.
	 *
	 * @return void
	 * @throws \Error When a file of the plugin is missing.
	 */
	public function register() {
		if ( ! self::is_on() && ! is_admin() ) {
			add_action( 'add_option_' . self::ENABLED, array( $this, 'switched' ) );
			add_action( 'update_option_' . self::ENABLED, array( $this, 'switched' ) );
			return;
		}
		foreach ( array( 'Content', 'Layout', 'Noindex', 'Sources', 'Xml' ) as $file ) {
			if ( ! is_readable( __DIR__ . '/Sitemap/' . $file . '.php' ) ) {
				throw new \Error( 'Missing file.' );
			}
		}
		add_action( 'admin_init', array( $this, 'settings' ) );
		add_action( 'add_option_' . self::ENABLED, array( $this, 'switched' ) );
		add_action( 'update_option_' . self::ENABLED, array( $this, 'switched' ) );
		add_filter( 'query_vars', array( $this, 'query_vars' ) );
		add_action( 'init', array( $this, 'rules' ), 9999 );
		add_action( 'parse_request', array( $this, 'find' ) );
		if ( ! self::is_on() ) {
			return;
		}
		add_filter( 'posts_pre_query', array( $this, 'skip_query' ), 10, 2 );
		add_filter( 'pre_handle_404', array( $this, 'is_found' ) );
		add_filter( 'redirect_canonical', array( $this, 'keep_address' ) );
		add_action( 'template_redirect', array( $this, 'serve' ) );
		add_action( 'activated_plugin', array( $this, 'forget_rules' ) );
		add_action( 'deactivated_plugin', array( $this, 'forget_rules' ) );
		foreach ( array( 'save_post', 'deleted_post', 'created_term', 'edited_term', 'delete_term', 'set_object_terms', 'profile_update', 'deleted_user', 'remove_user_from_blog' ) as $hook ) {
			add_action( $hook, array( $this, 'mark' ) );
		}
		foreach ( array( 'post', 'term', 'user' ) as $type ) {
			add_action( "added_{$type}_meta", array( $this, 'mark_meta' ), 10, 3 );
			add_action( "updated_{$type}_meta", array( $this, 'mark_meta' ), 10, 3 );
			add_action( "deleted_{$type}_meta", array( $this, 'mark_meta' ), 10, 3 );
		}
		add_action( 'updated_option', array( $this, 'mark_option' ) );
		add_action( 'added_option', array( $this, 'mark_option' ) );
		add_action( 'shutdown', array( $this, 'forget_layout' ) );
	}

	/**
	 * Whether the sitemap is on.
	 *
	 * @return bool
	 */
	public static function is_on() {
		return (bool) (int) get_option( self::ENABLED, 0 );
	}

	/**
	 * Whether the screen offers it: only on sites that used it.
	 *
	 * @return bool
	 */
	public static function is_offered() {
		return self::is_on() || 1 === (int) get_option( self::OFFER, 0 );
	}

	/**
	 * On install and on update.
	 *
	 * @return void
	 */
	public static function install() {
		// Saving the screen of the previous versions creates the row of the posts.
		if ( self::is_on() || null !== get_option( 'faciro_sitemap_posts', null ) ) {
			update_option( self::OFFER, 1, false );
		}
		if ( self::is_on() ) {
			delete_option( 'rewrite_rules' ); // The next page rebuilds the rules.
		}
	}

	/**
	 * Registers the options.
	 *
	 * @return void
	 */
	public function settings() {
		if ( ! self::is_offered() ) {
			return;
		}
		$args = array(
			'type'              => 'boolean',
			'sanitize_callback' => static function ( $value ) {
				return (int) (bool) $value;
			},
		);
		register_setting( 'faciro_settings_sitemap', self::ENABLED, $args );
		foreach ( Sources::all() as $source ) {
			register_setting( 'faciro_settings_sitemap', $source['option'], $args );
		}
	}

	/**
	 * Variables of the address.
	 *
	 * @param string[] $vars Variables.
	 * @return string[]
	 */
	public function query_vars( $vars ) {
		$vars[] = 'faciro_sitemap';
		$vars[] = 'faciro_sitemap_page';
		return $vars;
	}

	/**
	 * Rules. Added after those of other plugins, which come first.
	 *
	 * @return void
	 */
	public function rules() {
		if ( ! self::is_on() ) {
			return;
		}
		if ( ! self::index_owner() ) {
			add_rewrite_rule( '^sitemap_index\.xml/?$', 'index.php?faciro_sitemap=index_redirect', 'top' );
		}
		add_rewrite_rule( '^sitemap-index\.xml/?$', 'index.php?faciro_sitemap=index', 'top' );
		add_rewrite_rule( '^sitemap-([^/]*[^/0-9])([0-9]+)\.xml/?$', 'index.php?faciro_sitemap=$matches[1]&faciro_sitemap_page=$matches[2]', 'top' );
		add_rewrite_rule( '^sitemap-([^/]+)\.xml/?$', 'index.php?faciro_sitemap=$matches[1]&faciro_sitemap_page=1', 'top' );
	}

	/**
	 * Whether sitemap_index.xml belongs to another plugin.
	 *
	 * @return bool
	 */
	private static function index_owner() {
		$plugins = Noindex::plugins();
		if ( isset( $plugins[ Noindex::YOAST ] ) ) {
			$yoast = get_option( 'wpseo' );
			if ( ! is_array( $yoast ) || ! isset( $yoast['enable_xml_sitemap'] ) || $yoast['enable_xml_sitemap'] ) {
				return true;
			}
		}
		if ( isset( $plugins[ Noindex::RANKMATH ] ) ) {
			$modules = get_option( 'rank_math_modules' );
			return ! is_array( $modules ) || in_array( 'sitemap', $modules, true );
		}
		return false;
	}

	/**
	 * The sitemap was turned on or off.
	 *
	 * @return void
	 */
	public function switched() {
		$this->rules();
		$this->forget_rules();
		delete_transient( Layout::CACHE );
	}

	/**
	 * The next page rebuilds the rules, with those of every plugin.
	 *
	 * @return void
	 */
	public function forget_rules() {
		delete_option( 'rewrite_rules' );
	}

	/**
	 * Finds the page asked. Unknown names become a common 404, so that another plugin may answer.
	 * On the address of another page the variable is ignored.
	 *
	 * @param \WP $wp Request.
	 * @return void
	 */
	public function find( $wp ) {
		if ( ! isset( $wp->query_vars['faciro_sitemap'] ) || '' === $wp->query_vars['faciro_sitemap'] ) {
			return;
		}
		$name = $wp->query_vars['faciro_sitemap'];
		$page = isset( $wp->query_vars['faciro_sitemap_page'] ) ? $wp->query_vars['faciro_sitemap_page'] : '';
		$ours = 0 === strncmp( (string) $wp->matched_query, 'faciro_sitemap=', 15 );
		if ( ( $ours || '' === (string) $wp->request ) && self::is_on() && is_string( $name ) && is_string( $page ) && get_option( 'blog_public' ) ) {
			$this->target = $this->look( $name, $page, $ours ? (string) $wp->matched_rule : '' );
			$this->shared = $ours;
		}
		if ( null === $this->target ) {
			unset( $wp->query_vars['faciro_sitemap'], $wp->query_vars['faciro_sitemap_page'] );
			if ( $ours ) {
				$wp->query_vars['error'] = '404';
			}
		}
	}

	/**
	 * Page of a name.
	 *
	 * @param string $name Name.
	 * @param string $page Page.
	 * @param string $rule Rule that matched, if any.
	 * @return array{source:array{kind:string, name:string, option:string, old:string, label:string}, slug:string, page:int, stamp:float}|string|null
	 */
	private function look( $name, $page, $rule ) {
		if ( 'index_redirect' === $name ) {
			return self::index_owner() ? null : $name;
		}
		$this->layout = new Layout();
		if ( 'index' === $name && '' === $page ) {
			return $name;
		}
		if ( '' === $rule ) {
			return $this->layout->target( $name, '' === $page ? 1 : $page );
		}
		// The rules cut the digits at the end, which can be part of the name.
		return $this->layout->resolve( false === strpos( $rule, '([0-9]+)' ) ? $name : $name . $page );
	}

	/**
	 * The list of posts of the request is not used.
	 *
	 * @param \WP_Post[]|null $posts Posts.
	 * @param \WP_Query       $query Query.
	 * @return \WP_Post[]|null
	 */
	public function skip_query( $posts, $query ) {
		return null !== $this->target && $query->is_main_query() ? array() : $posts;
	}

	/**
	 * An empty list of posts is not a 404 here.
	 *
	 * @param bool $handled Whether the 404 was handled.
	 * @return bool
	 */
	public function is_found( $handled ) {
		return null !== $this->target ? true : $handled;
	}

	/**
	 * No redirect for the addresses of the sitemap.
	 *
	 * @param string|false $redirect Destination.
	 * @return string|false
	 */
	public function keep_address( $redirect ) {
		return null === $this->target ? $redirect : false;
	}

	/**
	 * Answers.
	 *
	 * @return void
	 */
	public function serve() {
		if ( null === $this->target ) {
			return;
		}
		if ( 'index_redirect' === $this->target ) {
			wp_safe_redirect( home_url( '/sitemap-index.xml' ), 301 );
			exit;
		}
		if ( is_array( $this->target ) ) {
			$xml = Xml::page( Content::entries( $this->target['source'], $this->target['page'], $this->target['stamp'] ), 'news' === $this->target['source']['kind'] );
		} else {
			$xml = Xml::index( $this->layout ? $this->layout->index() : array() );
		}
		$etag = '"' . md5( $xml ) . '"';
		foreach ( array( 'Expires', 'Pragma', 'Last-Modified' ) as $header ) {
			header_remove( $header );
		}
		header( 'Content-Type: application/xml; charset=utf-8' );
		header( 'Cache-Control: ' . ( $this->shared ? 'public, max-age=' . self::MAX_AGE : 'private, no-store' ) );
		header( 'ETag: ' . $etag );
		if ( $this->is_same( $etag ) ) {
			status_header( 304 );
			exit;
		}
		status_header( 200 );
		echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML escaped in Xml::tag().
		exit;
	}

	/**
	 * Whether the visitor already has this version. Servers that compress add a suffix to the mark.
	 *
	 * @param string $etag Mark.
	 * @return bool
	 */
	private function is_same( $etag ) {
		$sent = isset( $_SERVER['HTTP_IF_NONE_MATCH'] ) && is_string( $_SERVER['HTTP_IF_NONE_MATCH'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_IF_NONE_MATCH'] ) ) : '';
		if ( '*' === trim( $sent ) ) {
			return true;
		}
		return (bool) preg_match( '/"' . preg_quote( trim( $etag, '"' ), '/' ) . '(-[a-z]+)?"/', $sent );
	}

	/**
	 * Content changed.
	 *
	 * @return void
	 */
	public function mark() {
		$this->stale = true;
	}

	/**
	 * A field changed.
	 *
	 * @param int|int[] $id  Row.
	 * @param int       $obj Object.
	 * @param string    $key Field.
	 * @return void
	 */
	public function mark_meta( $id, $obj, $key ) {
		unset( $id, $obj );
		if ( in_array( $key, Noindex::META, true ) ) {
			$this->stale = true;
		}
	}

	/**
	 * An option changed.
	 *
	 * @param string $option Option.
	 * @return void
	 */
	public function mark_option( $option ) {
		if ( 'wpseo' === $option || 'rank_math_modules' === $option ) {
			$this->forget_rules();
		}
		if ( ( 0 === strncmp( (string) $option, 'faciro_sitemap_', 15 ) && Layout::LOCK !== $option ) || in_array( $option, Noindex::OPTIONS, true ) || in_array( $option, array( 'show_on_front', 'blog_public', 'active_plugins' ), true ) ) {
			$this->stale = true;
		}
	}

	/**
	 * Marks the saved layout as old.
	 *
	 * @return void
	 */
	public function forget_layout() {
		if ( $this->stale ) {
			$this->stale = false;
			set_transient( Layout::CHANGED, microtime( true ), DAY_IN_SECONDS );
		}
	}
}
