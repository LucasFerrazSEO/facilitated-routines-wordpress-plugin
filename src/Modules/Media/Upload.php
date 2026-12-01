<?php
/**
 * What happens to an image when it is uploaded and when its post is saved.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Media;

use FacilitatedRoutines\Jobs\Runner;
use FacilitatedRoutines\Operations\ImageFieldsOperation;
use FacilitatedRoutines\Operations\ImageLocationOperation;
use FacilitatedRoutines\Operations\MediaRenameOperation;
use FacilitatedRoutines\Security\Journal;
use FacilitatedRoutines\Settings\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every option here starts turned off. The change of name is done once, for an image uploaded while the
 * option is on, by the queue: saving a post does not wait for it.
 */
class Upload {

	const MARK = '_faciro_new';
	const JOB  = 'media_name';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'add_attachment', array( __CLASS__, 'uploaded' ), 20 );
		add_filter( 'wp_generate_attachment_metadata', array( __CLASS__, 'generated' ), 99, 2 );
		add_action( 'wp_after_insert_post', array( __CLASS__, 'saved' ), 20, 2 );
	}

	/**
	 * A new attachment: marks it and erases the location of what is already there.
	 *
	 * @param int $id Attachment.
	 * @return void
	 */
	public static function uploaded( $id ) {
		$id = (int) $id;
		if ( 0 !== strpos( (string) get_post_mime_type( $id ), 'image/' ) ) {
			return;
		}
		if ( (int) get_option( 'faciro_rename_on_upload', 0 ) ) {
			add_post_meta( $id, self::MARK, 1, true );
		}
		if ( (int) get_option( 'faciro_remove_metadata', 0 ) ) {
			self::erase_location( $id );
		}
	}

	/**
	 * The sizes were generated: they are only known now.
	 *
	 * @param mixed $meta Metadata.
	 * @param mixed $id   Attachment.
	 * @return mixed
	 */
	public static function generated( $meta, $id = 0 ) {
		if ( is_array( $meta ) && (int) get_option( 'faciro_remove_metadata', 0 ) ) {
			self::erase_location( (int) $id, $meta );
		}
		return $meta;
	}

	/**
	 * A post was saved, with its featured image already set.
	 *
	 * @param int   $post_id Post.
	 * @param mixed $post    Post.
	 * @return void
	 */
	public static function saved( $post_id, $post = null ) {
		if ( ! $post instanceof \WP_Post || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || in_array( $post->post_status, array( 'auto-draft', 'trash', 'inherit' ), true ) ) {
			return;
		}
		$image = (int) get_post_thumbnail_id( $post_id );
		if ( ! $image || 'attachment' !== get_post_type( $image ) ) {
			return;
		}
		self::fill( $image, $post );
		if ( (int) get_option( 'faciro_rename_on_upload', 0 ) && '' !== (string) get_post_meta( $image, self::MARK, true ) && current_user_can( 'edit_post', $image ) && current_user_can( 'edit_post', $post_id ) ) {
			Runner::enqueue(
				self::JOB,
				array(
					'image' => $image,
					'post'  => (int) $post_id,
				),
				get_current_user_id()
			);
		}
	}

	/**
	 * The job: one image, once.
	 *
	 * @param array<string, mixed> $job Job.
	 * @return array<string, mixed>
	 */
	public static function step( array $job ) {
		$image = isset( $job['args']['image'] ) ? (int) $job['args']['image'] : 0;
		$post  = isset( $job['args']['post'] ) ? (int) $job['args']['post'] : 0;
		$user  = (int) $job['user_id'];
		$state = array( 'result' => 'skipped' );
		if ( $image && '' !== (string) get_post_meta( $image, self::MARK, true ) && (int) get_post_thumbnail_id( $post ) === $image ) {
			$done = null;
			if ( $user && user_can( $user, 'edit_post', $image ) && user_can( $user, 'edit_post', $post ) ) {
				wp_set_current_user( $user );
				$done            = self::rename( $image, $post, $user );
				$state['result'] = is_wp_error( $done ) ? $done->get_error_message() : 'renamed';
			}
			if ( ! is_wp_error( $done ) || ! in_array( $done->get_error_code(), array( 'faciro_index', 'faciro_index_busy' ), true ) ) {
				delete_post_meta( $image, self::MARK ); // Once, unless the index could not answer.
			}
		}
		return array(
			'state'  => $state,
			'done'   => 1,
			'total'  => 1,
			'status' => 'done',
		);
	}

	/**
	 * Renames one image, with an entry in the history.
	 *
	 * @param int $image   Attachment.
	 * @param int $post_id Post.
	 * @param int $user_id User.
	 * @return true|\WP_Error
	 */
	public static function rename( $image, $post_id, $user_id ) {
		$plan = Renamer::propose( $image, $post_id );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}
		$operation = new MediaRenameOperation();
		$item      = array(
			'type' => 'attachment',
			'id'   => $image,
			'key'  => (string) $post_id,
		);
		$before    = $operation->snapshot( $item );
		if ( is_wp_error( $before ) ) {
			return $before;
		}
		$entry = self::open( 'media_rename', 'attachment', $image, (string) $post_id, wp_basename( $plan['from'] ) . ' > ' . wp_basename( $plan['to'] ), $before, $user_id );
		if ( is_wp_error( $entry ) ) {
			return $entry;
		}
		$done  = Renamer::apply( $image, $post_id, $plan['pairs'], $user_id );
		$after = $operation->snapshot( $item );
		if ( is_wp_error( $done ) || is_wp_error( $after ) ) {
			Journal::close( $entry, $after === $before ? 'failed' : 'review' );
			return is_wp_error( $done ) ? $done : $after;
		}
		Journal::close( $entry, 'done', $after );
		return true;
	}

	/**
	 * Fills the fields that are empty. What is written is never changed.
	 *
	 * @param int      $image Attachment.
	 * @param \WP_Post $post  Post.
	 * @return bool Whether something was filled.
	 */
	public static function fill( $image, $post ) {
		$file = get_post( $image );
		if ( ! $file || 'attachment' !== $file->post_type || Usage::HELD === $file->post_status || ! current_user_can( 'edit_post', $image ) || ! current_user_can( 'edit_post', $post->ID ) ) {
			return false;
		}
		$summary = '' !== trim( $post->post_excerpt ) ? sanitize_textarea_field( $post->post_excerpt ) : '';
		$text    = '' === $summary ? wp_strip_all_tags( strip_shortcodes( excerpt_remove_blocks( $post->post_content ) ) ) : '';
		$wanted  = array();
		if ( (int) get_option( 'faciro_fill_image_title', 0 ) && '' === trim( $file->post_title ) ) {
			$wanted['post_title'] = sanitize_text_field( $post->post_title );
		}
		if ( (int) get_option( 'faciro_fill_image_description', 0 ) && '' === trim( $file->post_content ) ) {
			$wanted['post_content'] = '' !== $summary ? $summary : wp_trim_words( $text, 20 );
		}
		if ( (int) get_option( 'faciro_fill_image_caption', 0 ) && '' === trim( $file->post_excerpt ) ) {
			$wanted['post_excerpt'] = '' !== $summary ? $summary : wp_trim_words( $text, 15 );
		}
		$wanted = array_filter(
			$wanted,
			static function ( $text ) {
				return '' !== $text;
			}
		);
		if ( ! $wanted || '' !== $post->post_password || 'publish' !== $post->post_status ) {
			return false; // The text of a post that is not public does not go to a public field.
		}
		$operation = new ImageFieldsOperation();
		$item      = array(
			'type' => 'attachment',
			'id'   => $image,
			'key'  => '',
		);
		$before    = $operation->snapshot( $item );
		if ( is_wp_error( $before ) ) {
			return false;
		}
		$entry = self::open( 'image_fields', 'attachment', $image, '', implode( ', ', array_keys( $wanted ) ), $before, get_current_user_id() );
		if ( is_wp_error( $entry ) ) {
			return false;
		}
		$wanted['ID'] = $image;
		$done         = wp_update_post( wp_slash( $wanted ), true );
		$after        = $operation->snapshot( $item );
		if ( is_wp_error( $done ) || is_wp_error( $after ) ) {
			Journal::close( $entry, $after === $before ? 'failed' : 'review' );
			return false;
		}
		Journal::close( $entry, 'done', $after );
		return true;
	}

	/**
	 * Erases the location of the files of an image, with a copy of each and an entry in the history.
	 *
	 * @param int        $image Attachment.
	 * @param mixed|null $meta  Metadata, when it is not stored yet.
	 * @return void
	 */
	public static function erase_location( $image, $meta = null ) {
		$operation = new ImageLocationOperation();
		$batch     = Journal::new_batch();
		foreach ( Files::of( $image, $meta ) as $file ) {
			$path = \FacilitatedRoutines\Security\UploadsPath::existing( $file );
			if ( is_wp_error( $path ) || strlen( $file ) > 191 || ! LocationData::has( $path ) ) {
				continue;
			}
			$item   = array(
				'type' => 'file',
				'id'   => $image,
				'key'  => $file,
			);
			$before = $operation->snapshot( $item );
			if ( is_wp_error( $before ) ) {
				continue;
			}
			$entry = self::open( 'image_location', 'file', $image, $file, wp_basename( $file ), $before, get_current_user_id(), $batch );
			if ( is_wp_error( $entry ) ) {
				continue;
			}
			$done  = $operation->apply( $item );
			$after = $operation->snapshot( $item );
			if ( ! is_array( $done ) || is_wp_error( $after ) ) {
				Journal::close( $entry, $after === $before ? 'failed' : 'review' );
				continue;
			}
			Journal::close( $entry, 'done', $after, $done );
		}
	}

	/**
	 * Opens an entry of the history.
	 *
	 * @param string $operation Operation.
	 * @param string $type      Type of object.
	 * @param int    $id        Object.
	 * @param string $key       Key.
	 * @param string $label     Label.
	 * @param string $before    Value before.
	 * @param int    $user_id   User.
	 * @param string $batch     Batch.
	 * @return int|\WP_Error
	 */
	private static function open( $operation, $type, $id, $key, $label, $before, $user_id, $batch = '' ) {
		return Journal::open(
			array(
				'batch'       => $batch,
				'operation'   => $operation,
				'object_type' => $type,
				'object_id'   => $id,
				'object_key'  => $key,
				'label'       => $label,
				'user_id'     => $user_id,
				'before'      => $before,
			)
		);
	}
}
