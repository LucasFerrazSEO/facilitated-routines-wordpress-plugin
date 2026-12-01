<?php
/**
 * Operations that exist.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Operations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Operations by id.
 */
class Registry {

	const OWN = array(
		'settings'       => SettingsOperation::class,
		'content'        => ContentOperation::class,
		'featured'       => FeaturedOperation::class,
		'root_file'      => FileOperation::class,
		'database'       => DatabaseOperation::class,
		'media_clean'    => MediaCleanOperation::class,
		'media_rename'   => MediaRenameOperation::class,
		'orphan_files'   => OrphanFilesOperation::class,
		'image_fields'   => ImageFieldsOperation::class,
		'image_location' => ImageLocationOperation::class,
		'alt'            => AltOperation::class,
		'broken_links'   => BrokenLinksOperation::class,
		'broken_images'  => BrokenImagesOperation::class,
	);

	/**
	 * An operation, or null.
	 *
	 * @param string $id Identifier.
	 * @return Operation|null
	 */
	public static function get( $id ) {
		$all = self::all();
		return isset( $all[ $id ] ) ? $all[ $id ] : null;
	}

	/**
	 * Every operation. The ones of the plugin cannot be replaced.
	 *
	 * @return array<string, Operation>
	 */
	public static function all() {
		$all = array();
		foreach ( self::OWN as $id => $class_name ) {
			$all[ $id ] = new $class_name();
		}

		/**
		 * More operations.
		 *
		 * @since 2.7.0
		 *
		 * @param Operation[] $more Operations.
		 */
		$more = apply_filters( 'faciro_operations', array() );
		foreach ( is_array( $more ) ? $more : array() as $operation ) {
			if ( $operation instanceof Operation && preg_match( '/^[a-z][a-z0-9_]{0,39}$/', $operation->id() ) && ! isset( $all[ $operation->id() ] ) ) {
				$all[ $operation->id() ] = $operation;
			}
		}
		return $all;
	}
}
