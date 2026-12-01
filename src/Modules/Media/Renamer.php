<?php
/**
 * Change of the name of the files of an image.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Media;

use FacilitatedRoutines\Modules\Links\ContentEditor;
use FacilitatedRoutines\Security\UploadsPath;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renames what exists, generates nothing: the original, the sizes, the other formats and the copies of
 * the editor. The addresses in the content of the posts follow; in any other place, the image is left
 * alone. The guid and the slug of the attachment never change.
 */
class Renamer {

	const MAX_NAME = 80;

	/**
	 * What would be done, or why not.
	 *
	 * @param int $attachment Attachment.
	 * @param int $post_id    Post that gives the name.
	 * @return array{from: string, to: string, pairs: array<string, string>}|\WP_Error
	 */
	public static function propose( $attachment, $post_id ) {
		$post = get_post( $post_id );
		$file = get_post( $attachment );
		if ( ! $post || ! $file || 'attachment' !== $file->post_type || 0 !== strpos( (string) $file->post_mime_type, 'image/' ) || Usage::HELD === $file->post_status ) {
			return self::no( __( 'There is no image to rename.', 'facilitated-routines' ) );
		}
		$slug = self::slug( $post );
		if ( '' === $slug ) {
			return self::no( __( 'The title does not give a name of file.', 'facilitated-routines' ) );
		}
		$files = Files::of( $attachment );
		if ( ! $files || ! Files::has_main( $attachment ) ) {
			return self::no( __( 'The file is not on this server.', 'facilitated-routines' ) );
		}
		$folder = Files::folder( $files[0] );
		$stem   = self::stem( $files[0] );
		if ( '' === $stem || 1 === preg_match( '/^' . preg_quote( $slug, '/' ) . '(?:-r?\d+)?$/', $stem ) ) {
			return self::no( __( 'The file already has this name.', 'facilitated-routines' ) );
		}
		foreach ( $files as $path ) {
			if ( ! Text::is_plain( wp_basename( $path ) ) ) {
				return self::no( __( 'The name of the file has characters that cannot be looked for with certainty.', 'facilitated-routines' ) );
			}
		}
		for ( $i = 0; $i < 200; $i++ ) {
			$new   = $i ? $slug . '-' . $i : $slug;
			$pairs = self::pairs( $files, $folder, $stem, $new );
			if ( self::is_free( $pairs, $folder, $new, $attachment ) ) {
				return array(
					'from'  => $files[0],
					'to'    => $pairs[ $files[0] ],
					'pairs' => $pairs,
				);
			}
		}
		return self::no( __( 'There is no free name.', 'facilitated-routines' ) );
	}

	/**
	 * Where the files are mentioned: posts whose content may follow, or the reason to leave them alone.
	 * The index must be current.
	 *
	 * @param int      $attachment Attachment.
	 * @param int      $post_id    Post that gives the name.
	 * @param string[] $files      Files.
	 * @return int[]|\WP_Error
	 */
	public static function mentions( $attachment, $post_id, array $files ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The answer must be current.
		$others = (int) $wpdb->get_var( $wpdb->prepare( "SELECT m.post_id FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = '_thumbnail_id' AND m.meta_value = %s AND m.post_id <> %d AND p.post_type <> 'revision' LIMIT 1", (string) $attachment, $post_id ) );
		if ( $others ) {
			/* translators: %d: number of a post. */
			return self::no( sprintf( __( 'The image is also the featured image of post %d.', 'facilitated-routines' ), $others ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The answer must be current.
		if ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value = %s", $files[0] ) ) > 1 ) {
			return self::no( __( 'Another attachment uses the same file.', 'facilitated-routines' ) );
		}
		$keys = array();
		foreach ( $files as $file ) {
			$keys[ Text::key( wp_basename( $file ) ) ] = true;
		}
		$posts = array();
		$rows  = Index::find( 'k', array_map( 'strval', array_keys( $keys ) ) );
		if ( count( $rows ) >= Index::MANY ) {
			return self::no( __( 'The file is mentioned in too many places.', 'facilitated-routines' ) );
		}
		foreach ( $rows as $row ) {
			if ( in_array( $row['source'], array( 'posts', 'postmeta' ), true ) && $row['place'] === $attachment ) {
				continue;
			}
			if ( 'posts' !== $row['source'] ) {
				/* translators: %s: where the image is in use. */
				return self::no( sprintf( __( 'The address of the file is in a place that cannot follow the change: %s.', 'facilitated-routines' ), $row['source'] . ' ' . $row['place'] ) );
			}
			$posts[ $row['place'] ] = true;
		}
		return array_keys( $posts );
	}

	/**
	 * Renames.
	 *
	 * @param int                   $attachment Attachment.
	 * @param int                   $post_id    Post that gives the name.
	 * @param array<string, string> $pairs      Old and new paths.
	 * @param int                   $user_id    User.
	 * @return true|\WP_Error
	 */
	public static function apply( $attachment, $post_id, array $pairs, $user_id ) {
		$reasons = Support::reasons();
		if ( $reasons ) {
			return new \WP_Error( 'faciro_list_only', $reasons[0], array( 'status' => 409 ) );
		}
		$fresh = Index::refresh();
		if ( is_wp_error( $fresh ) ) {
			return $fresh;
		}
		$problems = Index::problems();
		if ( $problems ) {
			return new \WP_Error( 'faciro_list_only', $problems[0], array( 'status' => 409 ) );
		}
		$posts = self::mentions( $attachment, $post_id, array_map( 'strval', array_keys( $pairs ) ) );
		if ( is_wp_error( $posts ) ) {
			return $posts;
		}
		$changes = array();
		foreach ( $posts as $id ) {
			$change = self::change( $id, $pairs, $user_id );
			if ( is_wp_error( $change ) ) {
				return $change;
			}
			if ( $change ) {
				$changes[ $id ] = $change;
			}
		}
		return self::carry_out( $attachment, $pairs, $changes );
	}

	/**
	 * Puts the previous names back. The content follows the addresses as they are now, so what was
	 * written in the posts after the change is kept.
	 *
	 * @param int                  $attachment Attachment.
	 * @param array<string, mixed> $before     State before: file, meta, backup and files.
	 * @param int                  $user_id    User.
	 * @return true|\WP_Error
	 */
	public static function restore( $attachment, array $before, $user_id ) {
		$now   = Files::of( $attachment );
		$old   = isset( $before['files'] ) && is_array( $before['files'] ) ? array_map( 'strval', array_keys( $before['files'] ) ) : array();
		$pairs = count( $now ) === count( $old ) && $old ? array_combine( $now, $old ) : array();
		if ( ! $pairs ) {
			return new \WP_Error( 'faciro_undo_failed', __( 'The change could not be undone.', 'facilitated-routines' ), array( 'status' => 409 ) );
		}
		Index::stale(); // The addresses written by the change being undone.
		$fresh = Index::refresh();
		if ( is_wp_error( $fresh ) ) {
			return $fresh;
		}
		$keys = array();
		foreach ( $now as $file ) {
			$keys[ Text::key( wp_basename( $file ) ) ] = true;
		}
		$changes = array();
		$blocked = array();
		$rows    = Index::find( 'k', array_map( 'strval', array_keys( $keys ) ) );
		if ( count( $rows ) >= Index::MANY ) {
			return self::no( __( 'The file is mentioned in too many places.', 'facilitated-routines' ) );
		}
		foreach ( $rows as $row ) {
			if ( 'posts' !== $row['source'] || $row['place'] === $attachment || isset( $changes[ $row['place'] ] ) ) {
				continue;
			}
			$change = self::change( $row['place'], $pairs, $user_id );
			if ( is_wp_error( $change ) ) {
				$blocked[] = $change;
			} elseif ( $change ) {
				$changes[ $row['place'] ] = $change;
			}
		}
		if ( $blocked ) {
			return $blocked[0];
		}
		return self::carry_out( $attachment, $pairs, $changes, $before );
	}

	/**
	 * Saves the map, moves the files, saves the metadata and the content. What fails takes everything back; in
	 * a request that dies in the middle, the map leads the old addresses to the files already moved.
	 *
	 * @param int                                              $attachment Attachment.
	 * @param array<string, string>                            $pairs      Old and new paths.
	 * @param array<int, array{before: string, after: string}> $changes    Content of the posts.
	 * @param array<string, mixed>|null                        $state      Metadata to save, when it is an undo.
	 * @return true|\WP_Error
	 */
	private static function carry_out( $attachment, array $pairs, array $changes, $state = null ) {
		$moved = array();
		$error = null;
		$map   = array();
		foreach ( $pairs as $old => $new ) {
			if ( (string) $old !== $new ) {
				$map[ $old ] = $new;
			}
		}
		$lost = Moves::rows( array_values( $map ) );
		if ( ! Moves::add( $attachment, $map ) ) {
			$error = new \WP_Error( 'faciro_moves', __( 'The map of old addresses could not be written. Nothing was changed.', 'facilitated-routines' ), array( 'status' => 500 ) );
		}
		foreach ( $error ? array() : $map as $old => $new ) {
			$old    = (string) $old;
			$target = UploadsPath::free( $new );
			if ( is_wp_error( $target ) ) {
				$error = $target;
				break;
			}
			$origin = UploadsPath::existing( $old );
			if ( is_wp_error( $origin ) && 'faciro_no_file' === $origin->get_error_code() ) {
				continue; // A size that was already missing.
			}
			$done = Files::move( $old, $new );
			if ( is_wp_error( $done ) ) {
				$error = $done;
				break;
			}
			$moved[ $old ] = $new;
		}
		$saved = array();
		$meta  = self::meta( $attachment );
		if ( ! $error ) {
			self::save_meta( $attachment, null === $state ? self::renamed( $attachment, $meta, $pairs ) : $state );
			foreach ( $changes as $id => $change ) {
				clean_post_cache( $id );
				$post = get_post( $id );
				$done = $post && $post->post_content === $change['before'] ? ContentEditor::write( $post, $change['after'] ) : new \WP_Error( 'faciro_content_stale', __( 'A post was edited at the same time. Nothing was changed.', 'facilitated-routines' ), array( 'status' => 409 ) );
				if ( is_wp_error( $done ) ) {
					$error        = $done;
					$saved[ $id ] = $change;
					break;
				}
				$saved[ $id ] = $change;
			}
		}
		if ( ! $error ) {
			return true;
		}
		// Back to where it was, in the opposite order.
		foreach ( array_reverse( $saved, true ) as $id => $change ) {
			clean_post_cache( $id );
			$post = get_post( $id );
			if ( $post && $post->post_content === $change['after'] ) {
				ContentEditor::write( $post, $change['before'] );
			}
		}
		$stuck = array();
		foreach ( array_reverse( $moved, true ) as $old => $new ) {
			if ( is_wp_error( Files::move( $new, (string) $old ) ) ) {
				$stuck[ $old ] = $new; // It stays with the new name: the metadata and the map say so.
			}
		}
		$back = array_diff_key( $map, $stuck );
		if ( null === $state ) {
			Moves::remove( array_keys( $back ) );
		} else {
			Moves::add( $attachment, array_flip( $back ) );
		}
		if ( ! $stuck ) {
			Moves::put_back( $lost );
		}
		self::save_meta( $attachment, $meta );
		if ( $stuck ) {
			self::save_meta( $attachment, self::renamed( $attachment, $meta, $stuck ) );
		}
		return $error;
	}

	/**
	 * New content of a post, or null when it does not change.
	 *
	 * @param int                   $id      Post.
	 * @param array<string, string> $pairs   Old and new paths.
	 * @param int                   $user_id User.
	 * @return array{before: string, after: string}|null|\WP_Error
	 */
	private static function change( $id, array $pairs, $user_id ) {
		clean_post_cache( $id );
		$post = get_post( $id );
		if ( ! $post ) {
			return null;
		}
		$names = array();
		foreach ( array_keys( $pairs ) as $old ) {
			$names[ strtolower( wp_basename( (string) $old ) ) ] = true;
		}
		$after = self::swap( $post->post_content, $pairs );
		$left  = new Text();
		$left->read( $after . "\n" . $post->post_excerpt . "\n" . $post->post_content_filtered, false );
		if ( array_intersect_key( $left->names, $names ) ) {
			/* translators: %d: number of a post. */
			return self::no( sprintf( __( 'Post %d mentions the file in a way that cannot follow the change.', 'facilitated-routines' ), $id ) );
		}
		if ( $after === $post->post_content ) {
			return null;
		}
		if ( ! user_can( $user_id, 'edit_post', $id ) ) {
			/* translators: %d: number of a post. */
			return self::no( sprintf( __( 'The user cannot edit post %d, that mentions the file.', 'facilitated-routines' ), $id ) );
		}
		if ( 'customize_changeset' === $post->post_type || 'revision' === $post->post_type || 'trash' === $post->post_status ) {
			/* translators: %d: number of a post. */
			return self::no( sprintf( __( 'Post %d mentions the file in a way that cannot follow the change.', 'facilitated-routines' ), $id ) );
		}
		return array(
			'before' => $post->post_content,
			'after'  => $after,
		);
	}

	/**
	 * Changes the addresses of the files in a text, byte by byte, only when the whole address is of the
	 * uploads folder of this site.
	 *
	 * @param string                $text  Text.
	 * @param array<string, string> $pairs Old and new paths.
	 * @return string
	 */
	public static function swap( $text, array $pairs ) {
		$uploads = wp_get_upload_dir();
		$base    = (string) preg_replace( '#^https?:#i', '', $uploads['baseurl'] ); // The address of the folder, not the text.
		$path    = (string) wp_parse_url( $uploads['baseurl'], PHP_URL_PATH );
		$out     = $text;
		foreach ( $pairs as $old => $new ) {
			$old = (string) $old;
			if ( $old === $new ) {
				continue;
			}
			foreach ( array( false, true ) as $escaped ) {
				foreach ( array( array( $base, 'host' ), array( $path, 'path' ) ) as $kind ) {
					$from = $kind[0] . '/' . $old;
					$to   = $kind[0] . '/' . $new;
					if ( $escaped ) {
						$from = str_replace( '/', '\/', $from );
						$to   = str_replace( '/', '\/', $to );
					}
					$out = self::replace( $out, $from, $to, $kind[1] );
				}
			}
		}
		return $out;
	}

	/**
	 * Replaces an address where it begins and ends as a whole.
	 *
	 * @param string $text Text.
	 * @param string $from Address.
	 * @param string $to   New address.
	 * @param string $kind host (begins with //) or path.
	 * @return string
	 */
	private static function replace( $text, $from, $to, $kind ) {
		$out      = '';
		$position = 0;
		$size     = strlen( $from );
		// phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- Walks through every occurrence.
		while ( false !== ( $found = strpos( $text, $from, $position ) ) ) {
			$after = substr( $text, $found + $size, 1 );
			$good  = '' === $after || ( ! ctype_alnum( $after ) && ! in_array( $after, array( '_', '-', '@', '%' ), true ) && ord( $after ) < 0x80 );
			if ( $good && '.' === $after ) {
				// The end of a sentence, or another extension?
				$next = substr( $text, $found + $size + 1, 1 );
				$good = '' === $next || ! ctype_alnum( $next );
			}
			$before = $found > 0 ? $text[ $found - 1 ] : '';
			if ( 'path' === $kind ) {
				$good = $good && ( '' === $before || in_array( $before, array( '"', "'", '(', '=', ',', ' ', "\t", "\n", "\r", '>', ';' ), true ) );
			} else {
				$good = $good && ( '' === $before || ':' === $before || ! ctype_alnum( $before ) );
			}
			$out     .= substr( $text, $position, $found - $position ) . ( $good ? $to : $from );
			$position = $found + $size;
		}
		return $out . substr( $text, $position );
	}

	/**
	 * Metadata of an attachment, as it is stored.
	 *
	 * @param int $attachment Attachment.
	 * @return array{file: string, meta: string|null, backup: string|null}
	 */
	public static function meta( $attachment ) {
		global $wpdb;
		$out = array(
			'file'   => '',
			'meta'   => null,
			'backup' => null,
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The stored value is needed, not the cached one.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key IN ( '_wp_attached_file', '_wp_attachment_metadata', '_wp_attachment_backup_sizes' ) ORDER BY meta_id DESC", $attachment ), ARRAY_A );
		foreach ( $rows as $row ) {
			$names                             = array(
				'_wp_attached_file'           => 'file',
				'_wp_attachment_metadata'     => 'meta',
				'_wp_attachment_backup_sizes' => 'backup',
			);
			$out[ $names[ $row['meta_key'] ] ] = (string) $row['meta_value'];
		}
		return $out;
	}

	/**
	 * Saves the metadata.
	 *
	 * @param int                  $attachment Attachment.
	 * @param array<string, mixed> $state      file, meta and backup, as stored.
	 * @return void
	 */
	private static function save_meta( $attachment, array $state ) {
		global $wpdb;
		update_post_meta( $attachment, '_wp_attached_file', wp_slash( (string) $state['file'] ) );
		foreach ( array(
			'_wp_attachment_metadata'     => 'meta',
			'_wp_attachment_backup_sizes' => 'backup',
		) as $key => $name ) {
			if ( isset( $state[ $name ] ) && is_string( $state[ $name ] ) ) {
				// As it was stored, byte by byte; clean_post_cache() below also cleans the fields.
				$wpdb->update( $wpdb->postmeta, array( 'meta_value' => $state[ $name ] ), array( 'post_id' => $attachment, 'meta_key' => $key ) ); // phpcs:ignore
			}
		}
		wp_cache_delete( $attachment, 'post_meta' );
		clean_post_cache( $attachment );
	}

	/**
	 * After a request that died: the metadata of the files that are not where it says, and whose new name
	 * the map knows.
	 *
	 * @param int $attachment Attachment.
	 * @return void
	 */
	public static function mend( $attachment ) {
		$pairs = array();
		clearstatcache();
		foreach ( Files::of( $attachment ) as $file ) {
			$error = UploadsPath::existing( $file );
			$to    = is_wp_error( $error ) && 'faciro_no_file' === $error->get_error_code() ? Moves::target( $file ) : '';
			if ( '' !== $to ) {
				$pairs[ $file ] = $to;
			}
		}
		if ( $pairs ) {
			self::save_meta( $attachment, self::renamed( $attachment, self::meta( $attachment ), $pairs ) );
		}
	}

	/**
	 * Metadata with the new names.
	 *
	 * @param int                   $attachment Attachment, whose metadata is the one of $state.
	 * @param array<string, mixed>  $state      Metadata.
	 * @param array<string, string> $pairs      Old and new paths.
	 * @return array<string, mixed>
	 */
	private static function renamed( $attachment, array $state, array $pairs ) {
		$names = array();
		foreach ( $pairs as $old => $new ) {
			$names[ wp_basename( (string) $old ) ] = wp_basename( $new );
		}
		$main = self::main( $state['file'] );
		if ( isset( $pairs[ $main ] ) ) {
			$state['file'] = substr( $state['file'], 0, strlen( $state['file'] ) - strlen( $main ) ) . $pairs[ $main ];
		}
		foreach ( array( 'meta', 'backup' ) as $part ) {
			if ( ! is_string( $state[ $part ] ) ) {
				continue;
			}
			$data = get_post_meta( $attachment, 'meta' === $part ? '_wp_attachment_metadata' : '_wp_attachment_backup_sizes', true );
			if ( ! is_array( $data ) ) {
				continue;
			}
			if ( 'meta' === $part ) {
				if ( isset( $data['file'] ) && is_string( $data['file'] ) ) {
					$data['file'] = Files::folder( $data['file'] ) . self::pick( $names, wp_basename( $data['file'] ) );
				}
				if ( isset( $data['original_image'] ) && is_string( $data['original_image'] ) ) {
					$data['original_image'] = self::pick( $names, $data['original_image'] );
				}
				$data = self::parts( array( $data ), $names, false )[0];
				if ( isset( $data['sizes'] ) && is_array( $data['sizes'] ) ) {
					$data['sizes'] = self::parts( $data['sizes'], $names, true );
				}
			} else {
				$data = self::parts( $data, $names, true );
			}
			$state[ $part ] = maybe_serialize( $data );
		}
		return $state;
	}

	/**
	 * New names in a list of sizes.
	 *
	 * @param array<int|string, mixed> $parts Sizes.
	 * @param array<string, string>    $names Old and new names.
	 * @param bool                     $file  Whether the file of each size also changes.
	 * @return array<int|string, mixed>
	 */
	private static function parts( array $parts, array $names, $file ) {
		foreach ( $parts as $index => $part ) {
			if ( ! is_array( $part ) ) {
				continue;
			}
			if ( $file && isset( $part['file'] ) && is_string( $part['file'] ) ) {
				$parts[ $index ]['file'] = self::pick( $names, $part['file'] );
			}
			if ( isset( $part['sources'] ) && is_array( $part['sources'] ) ) {
				foreach ( $part['sources'] as $type => $source ) {
					if ( is_array( $source ) && isset( $source['file'] ) && is_string( $source['file'] ) ) {
						$parts[ $index ]['sources'][ $type ]['file'] = self::pick( $names, $source['file'] );
					}
				}
			}
		}
		return $parts;
	}

	/**
	 * New name of a file, or the same.
	 *
	 * @param array<string, string> $names Old and new names.
	 * @param string                $name  Name.
	 * @return string
	 */
	private static function pick( array $names, $name ) {
		return isset( $names[ $name ] ) ? $names[ $name ] : $name;
	}

	/**
	 * Path relative to uploads of a stored file.
	 *
	 * @param string $file File.
	 * @return string
	 */
	private static function main( $file ) {
		if ( path_is_absolute( $file ) ) {
			$relative = UploadsPath::relative( $file );
			return is_wp_error( $relative ) ? $file : $relative;
		}
		return $file;
	}

	/**
	 * Old and new paths of each file.
	 *
	 * @param string[] $files  Files.
	 * @param string   $folder Folder.
	 * @param string   $stem   Beginning of the names.
	 * @param string   $name   New beginning.
	 * @return array<string, string>
	 */
	private static function pairs( array $files, $folder, $stem, $name ) {
		$pairs = array();
		foreach ( $files as $file ) {
			$base           = wp_basename( $file );
			$rest           = 0 === strpos( $base, $stem ) ? substr( $base, strlen( $stem ) ) : null;
			$pairs[ $file ] = null !== $rest && '' !== $rest && in_array( $rest[0], array( '-', '.', '@' ), true ) ? $folder . $name . $rest : $file;
		}
		return $pairs;
	}

	/**
	 * Whether none of the new names is taken.
	 *
	 * @param array<string, string> $pairs      Old and new paths.
	 * @param string                $folder     Folder.
	 * @param string                $name       New beginning.
	 * @param int                   $attachment Attachment.
	 * @return bool
	 */
	private static function is_free( array $pairs, $folder, $name, $attachment ) {
		foreach ( $pairs as $old => $new ) {
			if ( (string) $old !== $new && is_wp_error( UploadsPath::free( $new ) ) ) {
				return false;
			}
		}
		if ( Moves::taken( $folder, $name, $attachment ) ) {
			return false;
		}
		// What WordPress would also refuse: a name that another image would take with its sizes.
		$base = UploadsPath::base();
		if ( is_wp_error( $base ) ) {
			return false;
		}
		$first         = (string) reset( $pairs );
		$plain         = $name . '.' . pathinfo( $first, PATHINFO_EXTENSION );
		Moves::$except = $attachment;
		$unique        = wp_unique_filename( $base . '/' . untrailingslashit( $folder ), $plain );
		Moves::$except = 0;
		return Text::key( $unique ) === Text::key( $plain );
	}

	/**
	 * Name of file of a post: plain letters, cut at a word.
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	public static function slug( $post ) {
		if ( 'auto-draft' === $post->post_status ) {
			return '';
		}
		$slug = sanitize_title( remove_accents( trim( $post->post_title ) ) );
		$slug = trim( (string) preg_replace( '/[^a-z0-9-]+/', '-', false === strpos( $slug, '%' ) ? $slug : (string) preg_replace( '/%[a-f0-9]{2}/', '', $slug ) ), '-' );
		$slug = (string) preg_replace( '/-{2,}/', '-', $slug );
		if ( strlen( $slug ) > self::MAX_NAME ) {
			$slug = substr( $slug, 0, self::MAX_NAME );
			$cut  = strrpos( $slug, '-' );
			$slug = $cut > 20 ? substr( $slug, 0, $cut ) : $slug;
		}
		// A name that looks like a size would be taken as a size.
		return '' !== $slug && Text::key( $slug ) === $slug ? $slug : '';
	}

	/**
	 * Beginning common to the files of an image.
	 *
	 * @param string $file Main file.
	 * @return string
	 */
	private static function stem( $file ) {
		$name = pathinfo( wp_basename( $file ), PATHINFO_FILENAME );
		return (string) preg_replace( '/(?:-scaled|-rotated|-e\d{9,})+$/', '', $name );
	}

	/**
	 * Refusal.
	 *
	 * @param string $message Message.
	 * @return \WP_Error
	 */
	private static function no( $message ) {
		return new \WP_Error( 'faciro_not_renamed', $message, array( 'status' => 409 ) );
	}
}
