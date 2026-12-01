<?php
/**
 * Cards of ads.txt, robots.txt and llms.txt.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Files;

use FacilitatedRoutines\Admin\Diff;
use FacilitatedRoutines\Admin\PlanForm;
use FacilitatedRoutines\Admin\Ui;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Saves with a redirect, shows the notices and the editors.
 */
class FilesScreen {

	const ACTION = 'faciro_root_file';
	const PAGE   = 'facilitated-routines-files';

	/**
	 * Bytes compared on the screen, of the two contents.
	 */
	const MAX_COMPARED = 200000;

	/**
	 * Plugins that may answer for each file, by folder.
	 */
	const KNOWN = array(
		'ads'  => array( 'ads-txt', 'ads-txt-admin', 'advanced-ads' ),
		'llms' => array( 'wordpress-seo', 'all-in-one-seo-pack', 'seo-by-rank-math', 'wp-seopress', 'website-llms-txt' ),
	);

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
	}

	/**
	 * Whether the user can change files shared by the whole installation.
	 *
	 * @return bool
	 */
	public static function allowed() {
		if ( is_multisite() ) {
			return is_main_site() && current_user_can( 'manage_network_options' );
		}
		return current_user_can( 'manage_options' );
	}

	/**
	 * Makes the plan of what the form asked: nothing is written before it is confirmed.
	 *
	 * @return void
	 */
	public function handle() {
		$name = isset( $_POST['faciro_file'] ) ? sanitize_key( wp_unslash( $_POST['faciro_file'] ) ) : '';
		if ( ! in_array( $name, RootFile::NAMES, true ) ) {
			wp_die( esc_html__( 'Unknown file.', 'facilitated-routines' ), '', array( 'response' => 400 ) );
		}
		check_admin_referer( self::ACTION . '_' . $name );
		if ( ! self::allowed() ) {
			wp_die( esc_html__( 'Unauthorized', 'facilitated-routines' ), '', array( 'response' => 403 ) );
		}
		$file     = new RootFile( $name );
		$do       = isset( $_POST['faciro_do'] ) ? sanitize_key( wp_unslash( $_POST['faciro_do'] ) ) : 'save';
		$expected = isset( $_POST['faciro_hash'] ) ? sanitize_text_field( wp_unslash( $_POST['faciro_hash'] ) ) : '';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The file keeps the bytes typed; RootFile refuses what is not UTF-8 text.
		$text = isset( $_POST['faciro_content'] ) && is_string( $_POST['faciro_content'] ) ? wp_unslash( $_POST['faciro_content'] ) : '';
		$args = array(
			'do'   => in_array( $do, array( 'remove', 'restore' ), true ) ? $do : 'save',
			'file' => $name,
		);
		delete_transient( $this->draft_key( $name ) );
		if ( 'restore' === $do ) {
			$args['version'] = isset( $_POST['faciro_version'] ) ? sanitize_text_field( wp_unslash( $_POST['faciro_version'] ) ) : '';
		} elseif ( 'save' === $args['do'] ) {
			$args['text'] = $text;
			if ( '' !== trim( $text ) && strlen( $text ) <= RootFile::MAX_BYTES ) {
				set_transient( $this->draft_key( $name ), $text, 10 * MINUTE_IN_SECONDS );
			}
		}
		if ( ! hash_equals( $file->hash(), $expected ) ) {
			Ui::outcome( $file->changed(), '' );
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE ) );
			exit;
		}
		PlanForm::start( 'root_file', $args );
	}

	/**
	 * Prints the three cards.
	 *
	 * @return void
	 */
	public function render() {
		if ( 'root_file' === Ui::query( 'faciro_op' ) && self::allowed() ) {
			PlanForm::render( 'root_file', __( 'Change being checked', 'facilitated-routines' ), '' );
		}
		echo '<div class="fr-grid">';
		foreach ( RootFile::NAMES as $name ) {
			$this->card( $name );
		}
		echo '</div>';
	}

	/**
	 * Prints one card.
	 *
	 * @param string $name File.
	 * @return void
	 */
	private function card( $name ) {
		$file = new RootFile( $name );
		echo '<section class="fr-section fr-file" aria-labelledby="faciro-file-' . esc_attr( $name ) . '"><div class="fr-routine-head">' . Ui::tile( 'file' ) . '<div><h2 id="faciro-file-' . esc_attr( $name ) . '">' . esc_html( $file->label() ) . '</h2><p>' . esc_html( $this->description( $name ) ) . '</p></div>' . ( $file->exists() ? Ui::tag( __( 'On the server', 'facilitated-routines' ), 'ok', 'check' ) : Ui::tag( __( 'No file yet', 'facilitated-routines' ) ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed lines.
		if ( self::allowed() ) {
			$this->comparison( $name, $file );
		}
		if ( ! self::allowed() ) {
			echo '<p>' . esc_html__( 'This file belongs to the whole installation. Only the network administrator can change it, on the main site.', 'facilitated-routines' ) . '</p></section>';
			return;
		}
		$this->notes( $name, $file );
		if ( '' === $file->blocked() ) {
			$this->checks( $name, $file );
			$this->form( $name, $file );
		} else {
			echo '<p><strong>' . esc_html( $file->blocked() ) . '</strong></p>';
			$this->versions_form( $name, $file );
		}
		echo '</section>';
	}

	/**
	 * Prints the editor.
	 *
	 * @param string   $name File.
	 * @param RootFile $file File.
	 * @return void
	 */
	private function form( $name, $file ) {
		$text  = $file->text();
		$draft = get_transient( $this->draft_key( $name ) );
		if ( is_string( $draft ) && $file->prepare( $draft ) === $file->bytes() ) {
			delete_transient( $this->draft_key( $name ) );
			$draft = false;
		}
		$suggested = $this->wants_suggestion( $name );
		if ( $suggested ) {
			$text = $this->suggestion( $name );
			echo '<p class="faciro-suggested">' . Ui::tag( __( 'Suggested content, not saved yet. Review it and save.', 'facilitated-routines' ), 'undo', 'alert' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in tag().
		} elseif ( is_string( $draft ) && '' !== $draft ) {
			$text = $draft;
			echo '<p><strong>' . esc_html__( 'This is the text you typed. It was not saved.', 'facilitated-routines' ) . '</strong></p>';
		}
		$this->open_form( $name, $file );
		echo '<p><label class="fr-label" for="faciro-' . esc_attr( $name ) . '">' . esc_html__( 'Content', 'facilitated-routines' ) . '<span class="screen-reader-text">: ' . esc_html( $file->label() ) . '</span></label>';
		// The parser drops the first line break after the tag.
		echo '<textarea id="faciro-' . esc_attr( $name ) . '" name="faciro_content" rows="12" spellcheck="false" class="large-text code">' . "\n" . esc_textarea( $text ) . '</textarea></p>';
		echo '<p class="fr-buttons"><button type="submit" name="faciro_do" value="save" class="button button-primary">' . esc_html__( 'Simulate', 'facilitated-routines' ) . $this->about( $file ) . '</button> '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by about().
		echo '<a class="button button-secondary" href="' . esc_url( $this->suggest_url( $name ) ) . '">' . esc_html__( 'Suggest content', 'facilitated-routines' ) . $this->about( $file ) . '</a> '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by about().
		if ( $file->is_ours() ) {
			echo '<button type="submit" name="faciro_do" value="remove" class="button button-secondary">' . esc_html__( 'Simulate the removal', 'facilitated-routines' ) . $this->about( $file ) . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by about().
		}
		echo '</p></form>';
		$this->versions_form( $name, $file );
	}

	/**
	 * Prints the list of versions.
	 *
	 * @param string   $name File.
	 * @param RootFile $file File.
	 * @return void
	 */
	private function versions_form( $name, $file ) {
		$versions = $file->versions();
		if ( ! $versions ) {
			return;
		}
		$this->open_form( $name, $file );
		echo '<p class="fr-buttons"><label>' . esc_html__( 'Previous versions', 'facilitated-routines' ) . ' <select name="faciro_version">';
		foreach ( $versions as $version ) {
			$user = get_userdata( (int) $version['user'] );
			echo '<option value="' . esc_attr( $version['id'] ) . '">' . esc_html( wp_date( get_option( 'date_format' ) . ' H:i:s', (int) $version['time'] ) . ', ' . size_format( (int) $version['size'] ) . ( $user ? ', ' . $user->display_name : '' ) ) . '</option>';
		}
		echo '</select></label> <button type="submit" name="faciro_do" value="restore" class="button button-secondary">' . esc_html__( 'Simulate the restoration', 'facilitated-routines' ) . $this->about( $file ) . '</button></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by about().
		echo '</form>';
		echo '<p class="fr-label">' . esc_html__( 'Compare with the current content:', 'facilitated-routines' ) . '</p><ul class="fr-inline">';
		foreach ( $versions as $version ) {
			echo '<li><a href="' . esc_url( $this->compare_url( $name, (string) $version['id'] ) ) . '">' . esc_html( wp_date( get_option( 'date_format' ) . ' H:i:s', (int) $version['time'] ) ) . '</a></li>';
		}
		echo '</ul>';
	}

	/**
	 * Name of the file after the text of a button, for screen readers.
	 *
	 * @param RootFile $file File.
	 * @return string Escaped.
	 */
	private function about( $file ) {
		return '<span class="screen-reader-text">: ' . esc_html( $file->label() ) . '</span>';
	}

	/**
	 * Address that compares a version.
	 *
	 * @param string $name File.
	 * @param string $id   Version.
	 * @return string
	 */
	private function compare_url( $name, $id ) {
		return wp_nonce_url( admin_url( 'admin.php?page=' . self::PAGE . '&faciro_compare=' . $name . '&faciro_version=' . $id ), 'faciro_compare_' . $name ) . '#faciro-compare-' . $name;
	}

	/**
	 * Prints what restoring a version would change, when the screen was opened for that.
	 *
	 * @param string   $name File.
	 * @param RootFile $file File.
	 * @return void
	 */
	private function comparison( $name, $file ) {
		if ( ! isset( $_GET['faciro_compare'], $_GET['faciro_version'], $_GET['_wpnonce'] ) || sanitize_key( wp_unslash( $_GET['faciro_compare'] ) ) !== $name || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'faciro_compare_' . $name ) ) {
			return;
		}
		$bytes = $file->version( sanitize_text_field( wp_unslash( $_GET['faciro_version'] ) ) );
		echo '<div id="faciro-compare-' . esc_attr( $name ) . '" class="fr-scroll" tabindex="0" role="region" aria-label="' . esc_attr__( 'Comparison', 'facilitated-routines' ) . '"><h3>' . esc_html__( 'Comparison', 'facilitated-routines' ) . '</h3>';
		if ( is_wp_error( $bytes ) ) {
			echo '<p>' . esc_html( $bytes->get_error_message() ) . '</p></div>';
			return;
		}
		$current = (string) $file->bytes();
		if ( strlen( $current ) + strlen( $bytes ) > self::MAX_COMPARED ) {
			echo '<p>' . esc_html__( 'The contents are too large to be compared here.', 'facilitated-routines' ) . '</p></div>';
			return;
		}
		$diff = Diff::html( $current, $bytes );
		echo '<p class="fr-small">' . esc_html__( 'What would change in the current content, if this version were restored.', 'facilitated-routines' ) . '</p>';
		if ( $current === $bytes ) {
			echo '<p>' . esc_html__( 'The version is equal to the current content.', 'facilitated-routines' ) . '</p>';
		} elseif ( '' === (string) $diff ) {
			echo '<p>' . esc_html__( 'Only line breaks or bytes that are not text are different.', 'facilitated-routines' ) . '</p>';
		} else {
			echo $diff; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in html().
		}
		echo '</div>';
	}

	/**
	 * Prints the points of the content on the server worth a second look.
	 *
	 * @param string   $name File.
	 * @param RootFile $file File.
	 * @return void
	 */
	private function checks( $name, $file ) {
		$found = $file->exists() ? self::warnings( $name, $file->text() ) : array();
		if ( $found ) {
			echo '<div class="faciro-checks fr-hint"><p>' . esc_html__( 'Check the content on the server:', 'facilitated-routines' ) . '</p><ul>';
			foreach ( $found as $warning ) {
				echo '<li>' . esc_html( $warning ) . '</li>';
			}
			echo '</ul></div>';
		}
	}

	/**
	 * Opens a form of the card.
	 *
	 * @param string   $name File.
	 * @param RootFile $file File.
	 * @return void
	 */
	private function open_form( $name, $file ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="faciro_file" value="' . esc_attr( $name ) . '"><input type="hidden" name="faciro_hash" value="' . esc_attr( $file->hash() ) . '">';
		Ui::nonce( self::ACTION . '_' . $name );
	}

	/**
	 * Prints what the user should know before editing.
	 *
	 * @param string   $name File.
	 * @param RootFile $file File.
	 * @return void
	 */
	private function notes( $name, $file ) {
		if ( ! $file->exists() ) {
			echo '<p>' . esc_html( 'robots' === $name ? __( 'There is no robots.txt file: WordPress answers with its own version.', 'facilitated-routines' ) : __( 'The file does not exist yet.', 'facilitated-routines' ) ) . '</p>';
		}
		if ( '' !== trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' ) ) {
			echo '<p>' . esc_html__( 'This site is in a subfolder. Robots and ad systems only read these files in the root of the domain.', 'facilitated-routines' ) . '</p>';
		}
		$controllers = self::controllers( $name );
		if ( $controllers ) {
			/* translators: %s: plugin names */
			echo '<p class="faciro-controller fr-hint">' . esc_html( sprintf( __( 'Another component may also answer for this file: %s. A file saved here usually takes precedence over it.', 'facilitated-routines' ), implode( ', ', $controllers ) ) ) . '</p>';
		}
	}

	/**
	 * Other components that answer for the file.
	 *
	 * @param string $name File.
	 * @return string[]
	 */
	public static function controllers( $name ) {
		$found = array();
		if ( 'robots' === $name ) {
			global $wp_filter;
			$callbacks = isset( $wp_filter['robots_txt'] ) ? $wp_filter['robots_txt']->callbacks : array();
			foreach ( $callbacks as $list ) {
				foreach ( $list as $callback ) {
					$found[] = self::owner( $callback['function'] );
				}
			}
		} else {
			foreach ( (array) get_option( 'active_plugins', array() ) as $plugin ) {
				$folder = strtok( (string) $plugin, '/' );
				if ( in_array( $folder, self::KNOWN[ $name ], true ) ) {
					$found[] = $folder;
				}
			}
		}
		return array_values( array_unique( array_filter( $found ) ) );
	}

	/**
	 * Folder or file that declares a callback, outside the core.
	 *
	 * @param mixed $callback Callback.
	 * @return string Empty for the core and for this plugin.
	 */
	private static function owner( $callback ) {
		try {
			if ( is_string( $callback ) && false !== strpos( $callback, '::' ) ) {
				$callback = explode( '::', $callback, 2 );
			}
			if ( is_array( $callback ) && isset( $callback[0], $callback[1] ) ) {
				$reflection = new \ReflectionMethod( $callback[0], $callback[1] );
			} elseif ( is_object( $callback ) && ! ( $callback instanceof \Closure ) ) {
				$reflection = new \ReflectionMethod( $callback, '__invoke' );
			} elseif ( is_string( $callback ) || $callback instanceof \Closure ) {
				$reflection = new \ReflectionFunction( $callback );
			} else {
				return '';
			}
		} catch ( \Throwable $error ) { // A callback that is not valid.
			return '';
		}
		$path = wp_normalize_path( (string) $reflection->getFileName() );
		foreach ( array( WP_PLUGIN_DIR, WPMU_PLUGIN_DIR, get_theme_root() ) as $base ) {
			$base = trailingslashit( wp_normalize_path( $base ) );
			if ( '' !== $path && 0 === strpos( $path, $base ) ) {
				$folder = preg_replace( '/\.php$/', '', (string) strtok( substr( $path, strlen( $base ) ), '/' ) );
				return 0 === strpos( wp_normalize_path( FACIRO_DIR ), $base . $folder . '/' ) ? '' : $folder;
			}
		}
		return '';
	}

	/**
	 * Points of a saved content worth a second look.
	 *
	 * @param string $name File.
	 * @param string $text Content.
	 * @return string[]
	 */
	public static function warnings( $name, $text ) {
		$lines = (array) preg_split( '/\r\n|\r|\n/', $text );
		$out   = array();
		if ( 'robots' === $name ) {
			$all    = false;
			$agents = false;
			foreach ( $lines as $line ) {
				$line = trim( (string) preg_replace( '/#.*/', '', $line ) );
				if ( preg_match( '/^user-agent\s*:\s*(.*)$/i', $line, $match ) ) {
					$all    = ( $agents && $all ) || '*' === $match[1];
					$agents = true;
				} elseif ( '' !== $line ) {
					$agents = false;
					if ( $all && preg_match( '/^disallow\s*:\s*\/\*?$/i', $line ) ) {
						$out[] = __( 'the whole site is blocked for every robot that has no group of its own.', 'facilitated-routines' );
						break;
					}
				}
			}
			$out = array_merge( $out, self::robots_lines( $lines ) );
		} elseif ( 'ads' === $name ) {
			foreach ( $lines as $index => $line ) {
				$line = trim( (string) preg_replace( '/#.*/', '', $line ) );
				if ( '' !== $line && ! preg_match( '/^[a-z]+\s*=/i', $line ) && ! preg_match( '/^[^,\s]+\s*,\s*[^,\s]+\s*,\s*(direct|reseller)\s*(,\s*[^,\s]+)?\s*(;.*)?$/i', $line ) ) {
					/* translators: %d: line number */
					$out[] = sprintf( __( 'line %d does not have the fields of an ads.txt record.', 'facilitated-routines' ), $index + 1 );
					if ( count( $out ) >= 5 ) {
						break;
					}
				}
			}
		} elseif ( ! preg_match( '/^\s*# \S/', $text ) ) {
			$out[] = __( 'the first line should be a title that starts with "# ".', 'facilitated-routines' );
		}
		return $out;
	}

	/**
	 * Lines of a robots.txt that robots ignore.
	 *
	 * @param string[] $lines Lines.
	 * @return string[]
	 */
	private static function robots_lines( array $lines ) {
		$out   = array();
		$group = false;
		foreach ( $lines as $index => $line ) {
			$line = trim( (string) preg_replace( '/#.*/', '', $line ) );
			if ( '' === $line ) {
				continue;
			}
			$part  = explode( ':', $line, 2 );
			$field = strtolower( trim( $part[0] ) );
			$value = isset( $part[1] ) ? trim( $part[1] ) : '';
			$group = $group || 'user-agent' === $field;
			if ( ! isset( $part[1] ) ) {
				/* translators: %d: line number */
				$out[] = sprintf( __( 'line %d has no ":" and is ignored.', 'facilitated-routines' ), $index + 1 );
			} elseif ( ! $group && in_array( $field, array( 'allow', 'disallow' ), true ) ) {
				/* translators: %d: line number */
				$out[] = sprintf( __( 'line %d is a rule before any User-agent and is ignored.', 'facilitated-routines' ), $index + 1 );
			} elseif ( 'sitemap' === $field && ! preg_match( '~^<?https?://~i', $value ) ) {
				/* translators: %d: line number */
				$out[] = sprintf( __( 'line %d needs the complete address of the sitemap.', 'facilitated-routines' ), $index + 1 );
			}
			if ( count( $out ) >= 5 ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Description of a file.
	 *
	 * @param string $name File.
	 * @return string
	 */
	private function description( $name ) {
		if ( 'ads' === $name ) {
			return __( 'Create or edit the ads.txt file for your website. This file helps advertisers verify authorized digital sellers for your website.', 'facilitated-routines' );
		}
		if ( 'robots' === $name ) {
			return __( 'Create or edit the robots.txt file for your website. This file tells search engines how to crawl your site.', 'facilitated-routines' );
		}
		return __( 'Create or edit the llms.txt file for your website. This file provides information about your site for AI tools and language models.', 'facilitated-routines' );
	}

	/**
	 * Key of the text refused in the last attempt of the user.
	 *
	 * @param string $name File.
	 * @return string
	 */
	private function draft_key( $name ) {
		return 'faciro_draft_' . $name . '_' . get_current_user_id();
	}

	/**
	 * Address that opens the screen with suggested content.
	 *
	 * @param string $name File.
	 * @return string
	 */
	private function suggest_url( $name ) {
		return wp_nonce_url( admin_url( 'admin.php?page=' . self::PAGE . '&faciro_suggest=' . $name ), 'faciro_suggest_' . $name );
	}

	/**
	 * Whether the screen was opened to show suggested content.
	 *
	 * @param string $name File.
	 * @return bool
	 */
	private function wants_suggestion( $name ) {
		return isset( $_GET['faciro_suggest'], $_GET['_wpnonce'] )
			&& sanitize_key( wp_unslash( $_GET['faciro_suggest'] ) ) === $name
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'faciro_suggest_' . $name );
	}

	/**
	 * Suggested content. Nothing is written.
	 *
	 * @param string $name File.
	 * @return string
	 */
	private function suggestion( $name ) {
		if ( 'robots' === $name ) {
			$path = (string) wp_parse_url( site_url(), PHP_URL_PATH );
			$text = "User-agent: *\nDisallow: $path/wp-admin/\nAllow: $path/wp-admin/admin-ajax.php\n";
			if ( (int) get_option( 'faciro_sitemap_enabled', 0 ) ) {
				$text .= "\nSitemap: " . home_url( '/sitemap-index.xml' ) . "\n";
			} elseif ( wp_sitemaps_get_server()->sitemaps_enabled() ) {
				$text .= "\nSitemap: " . get_sitemap_url( 'index' ) . "\n";
			}
			return $text;
		}
		return 'llms' === $name ? $this->llms() : '';
	}

	/**
	 * Suggested llms.txt from the published content.
	 *
	 * @return string
	 */
	private function llms() {
		$text    = '# ' . $this->line( get_bloginfo( 'name', 'raw' ) ) . "\n";
		$tagline = $this->line( get_bloginfo( 'description', 'raw' ) );
		if ( '' !== $tagline ) {
			$text .= "\n> $tagline\n";
		}
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( 'attachment' === $type->name ) {
				continue;
			}
			$posts = get_posts(
				array(
					'post_type'    => $type->name,
					'numberposts'  => 50,
					'post_status'  => 'publish',
					'has_password' => false,
				)
			);
			if ( ! $posts ) {
				continue;
			}
			$text .= "\n## " . $this->line( $type->labels->name ) . "\n\n";
			foreach ( $posts as $post ) {
				$summary = '' !== trim( $post->post_excerpt ) ? $post->post_excerpt : wp_trim_words( strip_shortcodes( $post->post_content ), 20 );
				$title   = str_replace( array( '[', ']' ), array( '(', ')' ), $this->line( $post->post_title ) );
				$summary = $this->line( $summary );
				$text   .= '- [' . ( '' === $title ? '#' . $post->ID : $title ) . '](' . get_permalink( $post ) . ')' . ( '' === $summary ? '' : ': ' . $summary ) . "\n";
			}
		}
		return $text;
	}

	/**
	 * Plain text in one line.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private function line( $text ) {
		$text = html_entity_decode( wp_strip_all_tags( $text, true ), ENT_QUOTES, 'UTF-8' );
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}
}
