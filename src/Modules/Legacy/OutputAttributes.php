<?php
/**
 * Attributes added to the rendered content on sites that chose it.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Legacy;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds rel and target to external links and the attachment's own alternative text
 * to images without an alt attribute. Everything else stays byte for byte as it was.
 */
class OutputAttributes {

	/**
	 * Enabled options, read once per request.
	 *
	 * @var array<string,bool>|null
	 */
	private $settings = null;

	/**
	 * Host of the site, without www.
	 *
	 * @var string|null
	 */
	private $site_host = null;

	/**
	 * Uploads URL without scheme.
	 *
	 * @var string|null
	 */
	private $uploads_base = null;

	/**
	 * Attachment id by path relative to uploads.
	 *
	 * @var array<string,int>
	 */
	private $ids_by_path = array();

	/**
	 * Registers the start of the module.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'wp_loaded', array( $this, 'init' ) );
	}

	/**
	 * Hooks the filters on the front end when some option is on.
	 *
	 * @return void
	 */
	public function init() {
		if ( is_admin() || ! in_array( true, $this->settings(), true ) ) {
			return;
		}
		add_filter( 'the_content', array( $this, 'process_content' ), 20 );
		add_filter( 'widget_text', array( $this, 'process_content' ), 20 );
		add_filter( 'widget_custom_html_content', array( $this, 'process_content' ), 20 );
	}

	/**
	 * Filters a piece of rendered HTML.
	 *
	 * @param string $content Rendered HTML.
	 * @return string
	 */
	public function process_content( $content ) {
		if ( ! is_string( $content ) || '' === $content || is_admin() || is_feed() ) {
			return $content;
		}
		$settings = $this->settings();
		$links    = $settings['noreferrer'] || $settings['nofollow'] || $settings['new_tab'];
		$links    = $links && false !== stripos( $content, '<a' );
		$images   = $settings['image_alt'] && false !== stripos( $content, '<img' );
		if ( ! $links && ! $images ) {
			return $content;
		}

		$alts      = $images ? $this->alts_for_images_without_alt( $content ) : array();
		$position  = 0;
		$processor = new \WP_HTML_Tag_Processor( $content );
		while ( $processor->next_tag() ) {
			$tag = $processor->get_tag();
			if ( 'A' === $tag && $links ) {
				$this->update_link( $processor );
			} elseif ( 'IMG' === $tag ) {
				if ( isset( $alts[ $position ] ) ) {
					$processor->set_attribute( 'alt', $alts[ $position ] );
				}
				++$position;
			}
		}
		return $processor->get_updated_html();
	}

	/**
	 * Reads the options once.
	 *
	 * @return array<string,bool>
	 */
	private function settings() {
		if ( null === $this->settings ) {
			$this->settings = array(
				'image_alt'  => (bool) get_option( 'faciro_seo_alt_title_images', 0 ),
				'noreferrer' => (bool) get_option( 'faciro_seo_noreferrer_external', 0 ),
				'nofollow'   => (bool) get_option( 'faciro_seo_nofollow_external', 0 ),
				'new_tab'    => (bool) get_option( 'faciro_seo_external_new_tabs', 0 ),
			);
		}
		return $this->settings;
	}

	/**
	 * Adds rel and target to the current link when it is external.
	 *
	 * @param \WP_HTML_Tag_Processor $processor Processor stopped on an A tag.
	 * @return void
	 */
	private function update_link( $processor ) {
		$href = $processor->get_attribute( 'href' );
		if ( ! is_string( $href ) || ! $this->is_external( $href ) ) {
			return;
		}
		$settings = $this->settings();
		$add      = $settings['noreferrer'] ? array( 'noreferrer', 'noopener', 'external' ) : array();
		if ( $settings['nofollow'] ) {
			$add[] = 'nofollow';
		}
		if ( $settings['new_tab'] ) {
			$target = $processor->get_attribute( 'target' );
			if ( ! is_string( $target ) || '' === trim( $target ) ) {
				$processor->set_attribute( 'target', '_blank' );
				$add[] = 'noopener';
			}
		}

		$rel     = $processor->get_attribute( 'rel' );
		$tokens  = is_string( $rel ) ? (array) preg_split( '/[ \t\r\n\f]+/', $rel, -1, PREG_SPLIT_NO_EMPTY ) : array();
		$present = array_map( 'strtolower', $tokens );
		$missing = array_diff( array_unique( $add ), $present );
		if ( in_array( 'opener', $present, true ) ) {
			$missing = array_diff( $missing, array( 'noopener' ) );
		}
		if ( $missing ) {
			$processor->set_attribute( 'rel', implode( ' ', array_merge( $tokens, $missing ) ) );
		}
	}

	/**
	 * Tells whether an address leaves the site. Relative addresses never do.
	 *
	 * @param string $href Address, already decoded.
	 * @return bool
	 */
	private function is_external( $href ) {
		// Browsers drop these characters before resolving the address.
		$href = trim( str_replace( array( "\t", "\r", "\n" ), '', $href ), " \f\0" );
		if ( ! preg_match( '#^(?:https?:)?//#i', $href ) ) {
			return false;
		}
		$host = wp_parse_url( 0 === strpos( $href, '//' ) ? 'https:' . $href : $href, PHP_URL_HOST );
		if ( ! is_string( $host ) || '' === $host ) {
			return false;
		}
		if ( null === $this->site_host ) {
			$this->site_host = $this->normalize_host( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		}
		return $this->normalize_host( $host ) !== $this->site_host;
	}

	/**
	 * Lower case, without www and without the final dot.
	 *
	 * @param string $host Host name.
	 * @return string
	 */
	private function normalize_host( $host ) {
		return (string) preg_replace( '/^www\./', '', rtrim( strtolower( $host ), '.' ) );
	}

	/**
	 * Alternative text for each image without the alt attribute, by its order in the content.
	 *
	 * @param string $content Rendered HTML.
	 * @return array<int,string>
	 */
	private function alts_for_images_without_alt( $content ) {
		$images    = array();
		$position  = -1;
		$processor = new \WP_HTML_Tag_Processor( $content );
		while ( $processor->next_tag( 'img' ) ) {
			++$position;
			if ( null !== $processor->get_attribute( 'alt' ) ) {
				continue;
			}
			$path = $this->upload_path( $processor->get_attribute( 'src' ) );
			if ( '' === $path ) {
				continue;
			}
			$class               = $processor->get_attribute( 'class' );
			$images[ $position ] = array(
				'path' => $path,
				'id'   => is_string( $class ) && preg_match( '/(?:^|\s)wp-image-(\d+)(?:\s|$)/', $class, $match ) ? (int) $match[1] : 0,
			);
		}
		if ( ! $images ) {
			return array();
		}

		$ids = array_unique( array_filter( wp_list_pluck( $images, 'id' ) ) );
		if ( $ids ) {
			update_meta_cache( 'post', $ids );
		}
		$found   = array();
		$unknown = array();
		foreach ( $images as $position => $image ) {
			if ( $this->class_id_matches( $image['id'], $image['path'] ) ) {
				$found[ $position ] = $image['id'];
			} else {
				$unknown[ $position ] = $image['path'];
			}
		}
		$by_path = $this->find_attachments( array_unique( $unknown ) );
		foreach ( $unknown as $position => $path ) {
			if ( ! empty( $by_path[ $path ] ) ) {
				$found[ $position ] = $by_path[ $path ];
			}
		}
		if ( array_diff( $found, $ids ) ) {
			update_meta_cache( 'post', array_unique( $found ) );
		}

		$alts = array();
		foreach ( $found as $position => $id ) {
			$alt = get_post_meta( $id, '_wp_attachment_image_alt', true );
			if ( is_string( $alt ) && '' !== trim( $alt ) ) {
				$alts[ $position ] = trim( $alt );
			}
		}
		return $alts;
	}

	/**
	 * Path relative to uploads, or an empty string for any other address.
	 *
	 * @param mixed $src Value of the src attribute.
	 * @return string
	 */
	private function upload_path( $src ) {
		if ( ! is_string( $src ) || '' === $src ) {
			return '';
		}
		if ( null === $this->uploads_base ) {
			$uploads            = wp_get_upload_dir();
			$this->uploads_base = preg_replace( '#^https?:#i', '', $uploads['baseurl'] ) . '/';
		}
		$src = (string) preg_replace( array( '/[?#].*$/s', '#^https?:#i' ), '', trim( $src ) );
		if ( 0 === strpos( $src, '/' ) && 0 !== strpos( $src, '//' ) ) {
			$src = preg_replace( '#^(//[^/]+).*$#', '$1', $this->uploads_base ) . $src;
		}
		return 0 === stripos( $src, $this->uploads_base ) ? rawurldecode( substr( $src, strlen( $this->uploads_base ) ) ) : '';
	}

	/**
	 * The id of the wp-image class only counts when the file is the same.
	 *
	 * @param int    $class_id Id found in the class, or 0.
	 * @param string $path     Path relative to uploads.
	 * @return bool
	 */
	private function class_id_matches( $class_id, $path ) {
		if ( ! $class_id ) {
			return false;
		}
		$file = get_post_meta( $class_id, '_wp_attached_file', true );
		return is_string( $file ) && '' !== $file && $this->file_stem( $file ) === $this->file_stem( $path );
	}

	/**
	 * Path without the size, scale and extension added by WordPress.
	 *
	 * @param string $path Path relative to uploads.
	 * @return string
	 */
	private function file_stem( $path ) {
		$stem = (string) preg_replace( '/\.[^.\/]+$/', '', ltrim( $path, '/' ) );
		return (string) preg_replace( '/-(?:\d+x\d+|scaled|rotated)$/', '', $stem );
	}

	/**
	 * Finds the attachment of each path with a single query for all of them.
	 *
	 * @param string[] $paths Paths relative to uploads.
	 * @return array<string,int> Id by path; 0 when there is none.
	 */
	private function find_attachments( $paths ) {
		global $wpdb;
		$names = array();
		foreach ( $paths as $path ) {
			if ( isset( $this->ids_by_path[ $path ] ) ) {
				continue;
			}
			$cached = wp_cache_get( 'attachment_' . md5( $path ), 'facilitated-routines' );
			if ( false !== $cached ) {
				$this->ids_by_path[ $path ] = (int) $cached;
				continue;
			}
			// The exact name wins over the names with the suffixes of WordPress.
			$extension      = '.' . pathinfo( $path, PATHINFO_EXTENSION );
			$stem           = $this->file_stem( $path );
			$names[ $path ] = array( $path, $stem . $extension, $stem . '-scaled' . $extension, $stem . '-rotated' . $extension );
		}
		if ( ! $names ) {
			return $this->ids_by_path;
		}

		$files = array_values( array_unique( array_merge( ...array_values( $names ) ) ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- One query for every image; the list holds only placeholders; cached below.
		$list = implode( ',', array_fill( 0, count( $files ), '%s' ) );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value IN ( $list ) ORDER BY post_id DESC", $files ) );
		// phpcs:enable
		$ids = wp_list_pluck( $rows, 'post_id', 'meta_value' );
		foreach ( $names as $path => $candidates ) {
			$id = 0;
			foreach ( $candidates as $candidate ) {
				if ( isset( $ids[ $candidate ] ) ) {
					$id = (int) $ids[ $candidate ];
					break;
				}
			}
			$this->ids_by_path[ $path ] = $id;
			wp_cache_set( 'attachment_' . md5( $path ), $id, 'facilitated-routines', HOUR_IN_SECONDS );
		}
		return $this->ids_by_path;
	}
}
