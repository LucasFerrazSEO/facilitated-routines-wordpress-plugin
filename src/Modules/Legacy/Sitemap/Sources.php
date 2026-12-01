<?php
/**
 * What the sitemap lists.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Legacy\Sitemap;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Each source has one address. Content types and taxonomies with the name of a
 * fixed source, or of each other, get a prefix.
 */
class Sources {

	const RESERVED = array( 'index', 'index_redirect' );

	/**
	 * Sources by the name used in the address.
	 *
	 * @return array<string, array{kind:string, name:string, option:string, old:string, label:string}>
	 */
	public static function all() {
		$all  = array(
			'post'   => self::source( 'post', 'post', 'faciro_sitemap_posts' ),
			'page'   => self::source( 'post', 'page', 'faciro_sitemap_pages' ),
			'author' => self::source( 'author', 'author', 'faciro_sitemap_authors' ),
			'news'   => self::source( 'news', 'news', 'faciro_sitemap_news' ),
		);
		$used = array( 'faciro_sitemap_enabled', 'faciro_sitemap_offer', 'faciro_sitemap_posts', 'faciro_sitemap_pages', 'faciro_sitemap_authors', 'faciro_sitemap_news' );
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $taxonomy ) {
			if ( is_taxonomy_viewable( $taxonomy ) ) {
				self::add( $all, $used, 'taxonomy', $taxonomy->name, $taxonomy->labels->name, 'tax-' );
			}
		}
		foreach ( get_post_types(
			array(
				'public'   => true,
				'_builtin' => false,
			),
			'objects'
		) as $type ) {
			if ( is_post_type_viewable( $type ) ) {
				self::add( $all, $used, 'post', $type->name, $type->labels->name, 'type-' );
			}
		}
		return $all;
	}

	/**
	 * Whether a source is on. The default is on.
	 *
	 * @param array{kind:string, name:string, option:string, old:string, label:string} $source Source.
	 * @return bool
	 */
	public static function is_on( array $source ) {
		$value = get_option( $source['option'], null );
		if ( null === $value && '' !== $source['old'] ) {
			$value = get_option( $source['old'], null );
		}
		return null === $value ? true : (bool) (int) $value;
	}

	/**
	 * Adds a type or taxonomy.
	 *
	 * @param array<string, array<string, string>> $all    Sources.
	 * @param string[]                             $used   Options in use.
	 * @param string                               $kind   Kind.
	 * @param string                               $name   Name.
	 * @param string                               $label  Label.
	 * @param string                               $prefix Prefix.
	 * @return void
	 */
	private static function add( array &$all, array &$used, $kind, $name, $label, $prefix ) {
		$slug = $name;
		while ( isset( $all[ $slug ] ) || in_array( $slug, self::RESERVED, true ) ) {
			$slug = $prefix . $slug;
		}
		$option = 'faciro_sitemap_' . $name;
		$old    = '';
		if ( in_array( $option, $used, true ) ) {
			$old    = 'faciro_sitemap_enabled' === $option || 'faciro_sitemap_offer' === $option ? '' : $option;
			$option = 'faciro_sitemap_' . $prefix . $name;
		}
		$used[]       = $option;
		$all[ $slug ] = self::source( $kind, $name, $option, $old, (string) $label );
	}

	/**
	 * A source.
	 *
	 * @param string $kind   Kind.
	 * @param string $name   Name.
	 * @param string $option Option.
	 * @param string $old    Option shared up to 2.6.48.
	 * @param string $label  Label.
	 * @return array{kind:string, name:string, option:string, old:string, label:string}
	 */
	private static function source( $kind, $name, $option, $old = '', $label = '' ) {
		return array(
			'kind'   => $kind,
			'name'   => $name,
			'option' => $option,
			'old'    => $old,
			'label'  => $label,
		);
	}
}
