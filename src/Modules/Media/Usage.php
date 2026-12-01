<?php
/**
 * Whether an image is in use.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Media;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Asks the index. "free" means that nothing that may point to the image was found, "unsure" that
 * nothing was found but the place of the image gives a reason to look before, and "used" the rest.
 */
class Usage {

	const HELD = 'faciro_held';

	/**
	 * Answers for a group of images, with the same number of queries whatever its size.
	 *
	 * @param int[] $ids Attachments.
	 * @return array<int, array{state: string, reason: string}>
	 */
	public static function of( array $ids ) {
		global $wpdb;
		$out = array();
		$ids = array_values( array_unique( array_map( 'intval', $ids ) ) );
		if ( ! $ids ) {
			return $out;
		}
		_prime_post_caches( $ids, false, true );
		$keys    = array();
		$mains   = array();
		$parents = array();
		$slugs   = array();
		$ceiling = Index::ceiling();
		foreach ( $ids as $id ) {
			$post  = get_post( $id );
			$files = Files::of( $id );
			if ( ! $post || 'attachment' !== $post->post_type || ! $files || $id > $ceiling ) {
				$out[ $id ] = self::answer( 'used', __( 'It has no file on this server, or it is too recent.', 'facilitated-routines' ) );
				continue;
			}
			$reason = self::by_itself( $post, $files );
			if ( '' !== $reason ) {
				$out[ $id ] = self::answer( 'used', $reason );
				continue;
			}
			foreach ( $files as $file ) {
				$keys[ $id ][ Text::key( wp_basename( $file ) ) ] = true;
			}
			$mains[ $id ] = $files[0];
			if ( $post->post_parent ) {
				$parents[ $id ] = (int) $post->post_parent;
			}
			$slugs[ $id ] = strtolower( rawurldecode( $post->post_name ) );
		}
		if ( ! $mains ) {
			return $out;
		}
		$by_id   = self::group( Index::find( 'i', array_map( 'strval', array_keys( $mains ) ) ) );
		$by_slug = self::group( Index::find( 's', $slugs ) );
		$gallery = $parents ? self::group( Index::find( 'g', array_map( 'strval', $parents ) ) ) : array();
		$all     = array();
		foreach ( $keys as $list ) {
			$all += $list;
		}
		$exact = self::group( Index::find( 'k', array_keys( $all ) ) );
		$near  = Index::beginning( array_map( 'strval', array_keys( $all ) ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- One placeholder for each value; the answer must be current.
		$shared = (array) $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value IN (" . implode( ',', array_fill( 0, count( $mains ), '%s' ) ) . ') GROUP BY meta_value HAVING COUNT(*) > 1', array_values( $mains ) ) );

		foreach ( $mains as $id => $main ) {
			$place = self::other( isset( $by_id[ $id ] ) ? $by_id[ $id ] : array(), $id );
			foreach ( array_keys( $keys[ $id ] ) as $key ) {
				if ( '' === $place ) {
					$place = self::other( isset( $exact[ $key ] ) ? $exact[ $key ] : array(), $id );
				}
			}
			if ( '' === $place && '' !== $slugs[ $id ] ) {
				$place = self::other( isset( $by_slug[ $slugs[ $id ] ] ) ? $by_slug[ $slugs[ $id ] ] : array(), $id );
			}
			if ( '' === $place && isset( $parents[ $id ], $gallery[ $parents[ $id ] ] ) ) {
				$place = self::other( $gallery[ $parents[ $id ] ], $id );
			}
			if ( '' === $place && in_array( $main, $shared, true ) ) {
				$place = __( 'another attachment with the same file', 'facilitated-routines' );
			}
			if ( '' === $place && null !== $near ) {
				foreach ( $near as $row ) {
					if ( self::is_near( (string) $row['ref'], $keys[ $id ] ) ) {
						$place = self::other( array( $row ), $id );
						if ( '' !== $place ) {
							break;
						}
					}
				}
			}
			if ( '' !== $place ) {
				/* translators: %s: where the image is in use. */
				$out[ $id ] = self::answer( 'used', sprintf( __( 'In use: %s.', 'facilitated-routines' ), $place ) );
			} elseif ( null === $near ) {
				$out[ $id ] = self::answer( 'unsure', __( 'The name of the file is too common to be sure.', 'facilitated-routines' ) );
			} elseif ( isset( $parents[ $id ] ) && get_post( $parents[ $id ] ) ) {
				/* translators: %s: title of a post. */
				$out[ $id ] = self::answer( 'unsure', sprintf( __( 'Nothing points to it, but it was uploaded to "%s" and the theme may list the images of a post.', 'facilitated-routines' ), get_the_title( $parents[ $id ] ) ) );
			} else {
				$out[ $id ] = self::answer( 'free', __( 'Nothing in this site points to it. Other sites, e-mails and feeds cannot be checked.', 'facilitated-routines' ) );
			}
		}
		return $out;
	}

	/**
	 * One image.
	 *
	 * @param int $id Attachment.
	 * @return array{state: string, reason: string}
	 */
	public static function one( $id ) {
		return self::of( array( $id ) )[ $id ];
	}

	/**
	 * Reasons of the attachment itself.
	 *
	 * @param \WP_Post $post  Attachment.
	 * @param string[] $files Files.
	 * @return string
	 */
	private static function by_itself( $post, array $files ) {
		if ( 'inherit' !== $post->post_status && 'private' !== $post->post_status ) {
			return __( 'It is in the trash or in the quarantine.', 'facilitated-routines' );
		}
		if ( strtotime( $post->post_date_gmt . ' UTC' ) > time() - DAY_IN_SECONDS && '0000-00-00 00:00:00' !== $post->post_date_gmt ) {
			return __( 'It was uploaded less than a day ago.', 'facilitated-routines' );
		}
		foreach ( $files as $file ) {
			if ( ! Text::is_plain( wp_basename( $file ) ) || ! in_array( strtolower( pathinfo( $file, PATHINFO_EXTENSION ) ), Text::EXTENSIONS, true ) ) {
				return __( 'The name of the file has characters that cannot be looked for with certainty.', 'facilitated-routines' );
			}
		}
		foreach ( array( '_wp_attachment_context', '_wp_attachment_is_custom_header', '_wp_attachment_is_custom_background', 'amazonS3_info' ) as $key ) {
			if ( '' !== (string) wp_json_encode( get_post_meta( $post->ID, $key, true ) ) && get_post_meta( $post->ID, $key, true ) ) {
				return __( 'It was made for the theme or is kept in another server.', 'facilitated-routines' );
			}
		}
		if ( (int) get_option( 'site_icon' ) === $post->ID || (int) get_theme_mod( 'custom_logo' ) === $post->ID ) {
			return __( 'It is the icon or the logo of the site.', 'facilitated-routines' );
		}
		return '';
	}

	/**
	 * Where the image is, besides itself.
	 *
	 * @param array<int, array{source: string, place: int, ref: string}> $rows Rows.
	 * @param int                                                        $id   Attachment.
	 * @return string
	 */
	private static function other( array $rows, $id ) {
		foreach ( $rows as $row ) {
			if ( in_array( $row['source'], array( 'posts', 'postmeta' ), true ) && $row['place'] === $id ) {
				continue;
			}
			if ( 'comments' === $row['source'] && $row['place'] === $id ) {
				continue;
			}
			return $row['source'] . ( $row['place'] ? ' ' . $row['place'] : '' );
		}
		return '';
	}

	/**
	 * Whether a key found is a variation of one of these.
	 *
	 * @param string              $found Key found.
	 * @param array<string, true> $keys  Keys.
	 * @return bool
	 */
	private static function is_near( $found, array $keys ) {
		foreach ( array_keys( $keys ) as $key ) {
			if ( Text::is_variation( $found, (string) $key ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Rows by value.
	 *
	 * @param array<int, array{source: string, place: int, ref: string}> $rows Rows.
	 * @return array<int|string, array<int, array{source: string, place: int, ref: string}>>
	 */
	private static function group( array $rows ) {
		$out = array();
		foreach ( $rows as $row ) {
			$out[ strtolower( (string) $row['ref'] ) ][] = $row;
		}
		return $out;
	}

	/**
	 * An answer.
	 *
	 * @param string $state  State.
	 * @param string $reason Reason.
	 * @return array{state: string, reason: string}
	 */
	private static function answer( $state, $reason ) {
		return array(
			'state'  => $state,
			'reason' => $reason,
		);
	}
}
