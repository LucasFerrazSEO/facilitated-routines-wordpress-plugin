<?php
/**
 * What loads, and when.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines;

use FacilitatedRoutines\Cli\Commands;
use FacilitatedRoutines\Health\SiteHealth;
use FacilitatedRoutines\Jobs\Runner;
use FacilitatedRoutines\Rest\Api;
use FacilitatedRoutines\Security\Capabilities;
use FacilitatedRoutines\Security\Privacy;
use FacilitatedRoutines\Settings\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * On the public pages only what is on loads its files. The panel, WP-Cron and the command line load everything.
 */
class Plugin {

	/**
	 * Options of the adjustments of WordPress.
	 */
	const ADJUSTMENTS = array(
		'faciro_hide_wp_version',
		'faciro_disable_heartbeat',
		'faciro_disable_dashicons_front',
		'faciro_remove_shortlink',
		'faciro_disable_embed',
		'faciro_disable_xmlrpc',
		'faciro_remove_rsd',
		'faciro_remove_fse_global_styles',
		'faciro_remove_emojis',
		'faciro_remove_header_info',
		'faciro_strip_version_assets',
		'faciro_hide_login_errors',
		'faciro_hide_admin_bar',
		'faciro_prevent_multisite_signup',
		'faciro_remove_x_pingback',
		'faciro_disable_rankmath_sitemap_cache',
	);

	/**
	 * Modules, in the order they start: file or class, label, and options that turn it on. Without
	 * options, it is only of the panel.
	 */
	const MODULES = array(
		array( Admin\Menu::class, '', array() ),
		array( Admin\SettingsScreen::class, '', array() ),
		array( Admin\PlanForm::class, '', array() ),
		array( Admin\Actions::class, '', array() ),
		array( Admin\HeldPicture::class, '', array() ),
		array( 'includes/rename-on-save.php', 'rename-on-save', array() ),
		array( Modules\Media\Upload::class, '', array( 'faciro_rename_on_upload', 'faciro_remove_metadata', 'faciro_fill_image_title', 'faciro_fill_image_description', 'faciro_fill_image_caption' ) ),
		array( Modules\Files\FilesScreen::class, '', array() ),
		array( Modules\Legacy\Adjustments::class, '', self::ADJUSTMENTS ),
		array( Modules\Legacy\FeedBlock::class, '', array( 'faciro_feed_block' ) ),
		array( Modules\Files\UploadsHtaccess::class, '', array() ),
		array( Modules\Legacy\Sitemap::class, '', array( 'faciro_sitemap_enabled' ) ),
		array( Modules\Legacy\OutputAttributes::class, '', array( 'faciro_seo_alt_title_images', 'faciro_seo_noreferrer_external', 'faciro_seo_nofollow_external', 'faciro_seo_external_new_tabs' ) ),
		array( Modules\Traffic\NotFound::class, '', array( 'faciro_404_monitor_enabled' ) ),
		array( Modules\Traffic\NotFoundScreen::class, '', array() ),
		array( Modules\Content\Screen::class, '', array() ),
		array( Modules\Checks\Screen::class, '', array() ),
		array( Modules\Bots\Recorder::class, '', array( 'faciro_ia_track_enabled' ) ),
		array( Modules\Maintenance\Screen::class, '', array() ),
		array( Modules\Network\Screen::class, '', array() ),
	);

	/**
	 * Modules that change content without anyone asking. A module like these is declared here.
	 */
	const WRITERS = array( Modules\Media\Upload::class );

	/**
	 * Modules already started.
	 *
	 * @var array<string, bool>
	 */
	private static $started = array();

	/**
	 * Hooks that stand for a module that did not load, by module.
	 *
	 * @var array<string, array<int, array{0: string, 1: callable, 2: int}>>
	 */
	private static $stand_ins = array();

	/**
	 * Hooks that exist in every request. None of them loads a file before being needed.
	 *
	 * @return void
	 */
	public static function boot() {
		add_filter(
			'user_has_cap',
			static function ( $allcaps ) {
				return ! empty( $allcaps['manage_options'] ) && class_exists( Capabilities::class ) ? Capabilities::grant( $allcaps ) : $allcaps;
			}
		);
		add_action( 'rest_api_init', self::safe( Api::class, 'register' ) );
		if ( self::is_read_only() ) {
			self::safe( Migration\Guard::class, 'register' )();
		} else {
			add_action( 'faciro_run_jobs', self::safe( Runner::class, 'cron' ) );
		}
		add_action( 'admin_init', self::safe( Repository::class, 'adopt' ), 4 );
		add_action( 'admin_init', self::safe( Migration\Migrator::class, 'panel' ), 5 );
		add_action( 'admin_notices', self::safe( Migration\Screen::class, 'show' ) );
		add_action( 'admin_post_faciro_migration', self::safe( Migration\Screen::class, 'handle' ) );
		add_filter( 'wpmu_drop_tables', self::safe( Storage\Inventory::class, 'site_tables' ), 10, 2 );
		add_filter( 'site_status_tests', self::safe( SiteHealth::class, 'tests' ) );
		add_filter( 'debug_information', self::safe( SiteHealth::class, 'info' ) );
		add_filter( 'wp_privacy_personal_data_exporters', self::safe( Privacy::class, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', self::safe( Privacy::class, 'erasers' ) );
		add_action( 'admin_init', self::safe( Privacy::class, 'policy' ) );
		add_action( 'admin_notices', self::safe( Security\Notice::class, 'show' ) );
		add_action( 'wp_abilities_api_categories_init', self::safe( Modules\Abilities\ReadAbilities::class, 'category' ) );
		add_action( 'wp_abilities_api_init', self::safe( Modules\Abilities\ReadAbilities::class, 'register' ) );
		add_filter( 'wp_privacy_personal_data_exporters', self::safe( Modules\Digest\Digest::class, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', self::safe( Modules\Digest\Digest::class, 'erasers' ) );
		add_action( 'admin_init', self::safe( Modules\Digest\Digest::class, 'policy' ) );
		add_action( 'deleted_user', self::safe( Modules\Digest\Digest::class, 'unsubscribe' ) );
		add_action( 'remove_user_from_blog', self::safe( Modules\Digest\Digest::class, 'unsubscribe' ) );
		add_action( 'upgrader_process_complete', self::safe( Modules\Updates\Check::class, 'updated' ) );
		if ( isset( $_GET['faciro_unsubscribe'] ) && ! is_admin() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The key of the link is checked there.
			add_action( 'init', self::safe( Modules\Digest\Digest::class, 'answer' ) );
		}
		add_filter( 'wp_unique_filename', self::safe( Modules\Media\Moves::class, 'reserve' ), 10, 3 );
		add_action(
			'template_redirect',
			static function () {
				if ( is_404() ) {
					call_user_func( self::safe( Modules\Media\Moves::class, 'redirect' ) );
				}
			},
			0
		);
		add_action(
			'init',
			static function () {
				// Attachments whose files are in the quarantine: out of every list, and with a name in the panel.
				register_post_status(
					'faciro_held',
					array(
						'label'    => __( 'In quarantine', 'facilitated-routines' ),
						'internal' => true,
					)
				);
			}
		);
		add_action( 'updated_option', array( __CLASS__, 'option_updated' ), 10, 3 );
		add_action( 'added_option', array( __CLASS__, 'option_added' ), 10, 2 );
		self::follow_links();
		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( Commands::class ) ) {
			Commands::register();
		}
	}

	/**
	 * Hooks of the index of links: a post may be saved in any kind of request.
	 *
	 * @return void
	 */
	private static function follow_links() {
		$index = Modules\Links\Index::class;
		add_action( 'save_post', self::safe( $index, 'saved' ), 10, 2 );
		add_action( 'deleted_post', self::safe( $index, 'deleted' ) );
		add_action( 'transition_post_status', self::safe( $index, 'moved' ), 10, 3 );
		add_action( 'post_updated', self::safe( $index, 'updated' ), 10, 3 );
		foreach ( array( 'permalink_structure', 'show_on_front', 'page_on_front', 'home' ) as $option ) {
			add_action( 'update_option_' . $option, self::safe( $index, 'addresses_changed' ) );
		}
		foreach ( array( 'added', 'updated', 'deleted' ) as $moment ) {
			add_action(
				$moment . '_post_meta',
				static function ( $meta, $post_id, $key ) use ( $index ) {
					if ( '_thumbnail_id' === $key ) {
						call_user_func( self::safe( $index, 'featured' ), $post_id );
					}
				},
				10,
				3
			);
		}
	}

	/**
	 * Starts the modules of this request.
	 *
	 * @return void
	 */
	public static function load() {
		$everything = is_admin() || wp_doing_cron() || 'cli' === PHP_SAPI || ( defined( 'WP_CLI' ) && WP_CLI );
		foreach ( self::MODULES as $module ) {
			if ( ( $everything || self::is_on( $module[2] ) ) && ! self::is_held( $module[0] ) ) {
				self::start( $module );
			}
		}
		if ( ! $everything ) {
			self::listen();
		}
	}

	/**
	 * Starts every module. For requests that are not of the panel and change settings.
	 *
	 * @return void
	 */
	public static function load_all() {
		foreach ( self::MODULES as $module ) {
			if ( ! self::is_held( $module[0] ) ) {
				self::start( $module );
			}
		}
	}

	/**
	 * Whether the migration failed, read without loading its files.
	 *
	 * @return bool
	 */
	private static function is_read_only() {
		$state = get_option( 'faciro_migration', array() );
		return is_array( $state ) && isset( $state['status'] ) && 'failed' === $state['status'];
	}

	/**
	 * Whether a module does not start: in read-only mode, the ones that change content by themselves.
	 *
	 * @param string $module Module.
	 * @return bool
	 */
	private static function is_held( $module ) {
		return in_array( $module, self::WRITERS, true ) && self::is_read_only();
	}

	/**
	 * Hook of updated_option.
	 *
	 * @param mixed $option Option.
	 * @param mixed $before Before.
	 * @param mixed $after  After.
	 * @return void
	 */
	public static function option_updated( $option, $before, $after ) {
		if ( is_string( $option ) && 0 === strpos( $option, 'faciro_' ) && 'faciro_settings' !== $option ) {
			call_user_func( self::safe( Repository::class, 'changed' ), $option, $before, $after );
		}
	}

	/**
	 * Hook of added_option.
	 *
	 * @param mixed $option Option.
	 * @param mixed $after  After.
	 * @return void
	 */
	public static function option_added( $option, $after ) {
		if ( is_string( $option ) && 0 === strpos( $option, 'faciro_' ) && 'faciro_settings' !== $option ) {
			call_user_func( self::safe( Repository::class, 'changed' ), $option, null, $after );
		}
	}

	/**
	 * What the modules that did not load would do if one of their options changed in this request.
	 *
	 * @return void
	 */
	private static function listen() {
		$htaccess = Modules\Files\UploadsHtaccess::class;
		if ( ! isset( self::$started[ $htaccess ] ) ) {
			foreach ( array(
				'faciro_sec_uploads_htaccess' => 'saved',
				'faciro_sec_remove_readme'    => 'readme_saved',
			) as $option => $method ) {
				self::stand_in(
					$htaccess,
					'pre_update_option_' . $option,
					static function ( $value ) use ( $htaccess, $method ) {
						return class_exists( $htaccess ) ? call_user_func( array( new $htaccess(), $method ), $value ) : $value;
					}
				);
			}
			self::stand_in(
				$htaccess,
				'_core_updated_successfully',
				static function () use ( $htaccess ) {
					if ( class_exists( $htaccess ) ) {
						( new $htaccess() )->core_updated();
					}
				}
			);
		}
		foreach ( self::MODULES as $module ) {
			if ( isset( self::$started[ $module[0] ] ) || Modules\Legacy\Adjustments::class === $module[0] || ! $module[2] ) {
				continue;
			}
			foreach ( $module[2] as $option ) {
				$start = static function () use ( $module ) {
					if ( self::is_on( $module[2] ) && ! self::is_held( $module[0] ) ) {
						self::start( $module );
					}
				};
				add_action( 'add_option_' . $option, $start, 1 );
				add_action( 'update_option_' . $option, $start, 1 );
			}
		}
		if ( ! isset( self::$started[ Modules\Legacy\Adjustments::class ] ) ) {
			self::stand_in(
				Modules\Legacy\Adjustments::class,
				'sanitize_option_faciro_remove_fse_global_styles',
				static function ( $value ) {
					return class_exists( Modules\Legacy\Adjustments::class ) ? ( new Modules\Legacy\Adjustments() )->sanitize_global_styles( $value ) : $value;
				},
				20
			);
		}
	}

	/**
	 * A callback that does nothing when a file of the plugin is missing. Filters keep their value.
	 *
	 * @param string $class_name Class.
	 * @param string $method     Method.
	 * @return callable
	 */
	private static function safe( $class_name, $method ) {
		return static function ( ...$args ) use ( $class_name, $method ) {
			try {
				if ( class_exists( $class_name ) ) {
					return call_user_func_array( array( $class_name, $method ), $args );
				}
			} catch ( \Error $error ) {
				// Only a class that is missing; any other error is not hidden. PHP 7.4 writes the name in single quotes.
				if ( ! preg_match( '/^(Class|Interface) ["\']?FacilitatedRoutines.+ not found$/', $error->getMessage() ) ) {
					throw $error;
				}
			}
			return $args ? $args[0] : null;
		};
	}

	/**
	 * Hooks something in the place of a module, until the module starts.
	 *
	 * @param string   $module   Module.
	 * @param string   $hook     Hook.
	 * @param callable $callback Callback.
	 * @param int      $priority Priority.
	 * @return void
	 */
	private static function stand_in( $module, $hook, $callback, $priority = 10 ) {
		self::$stand_ins[ $module ][] = array( $hook, $callback, $priority );
		add_filter( $hook, $callback, $priority );
	}

	/**
	 * Whether one of the options is on.
	 *
	 * @param string[] $options Options.
	 * @return bool
	 */
	private static function is_on( array $options ) {
		foreach ( $options as $option ) {
			if ( (int) get_option( $option, 0 ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Starts a module once.
	 *
	 * @param array{0: string, 1: string, 2: string[]} $module Module.
	 * @return void
	 */
	private static function start( array $module ) {
		if ( isset( self::$started[ $module[0] ] ) ) {
			return;
		}
		self::$started[ $module[0] ] = true;
		foreach ( isset( self::$stand_ins[ $module[0] ] ) ? self::$stand_ins[ $module[0] ] : array() as $hook ) {
			remove_filter( $hook[0], $hook[1], $hook[2] );
		}
		if ( '' !== $module[1] ) {
			faciro_safe_include( $module[0], $module[1] );
		} else {
			faciro_start_module( $module[0] );
		}
	}
}
