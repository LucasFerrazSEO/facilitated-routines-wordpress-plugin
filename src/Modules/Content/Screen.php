<?php
/**
 * Screen of the content audit.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Content;

use FacilitatedRoutines\Admin\LinksScreen;
use FacilitatedRoutines\Admin\Menu;
use FacilitatedRoutines\Admin\Ui;
use FacilitatedRoutines\Jobs\Runner;
use FacilitatedRoutines\Jobs\Scheduler;
use FacilitatedRoutines\Jobs\Store;
use FacilitatedRoutines\Modules\Links\Index;
use FacilitatedRoutines\Modules\Links\Report;
use FacilitatedRoutines\Operations\AltOperation;
use FacilitatedRoutines\Security\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lists with filters, CSV, alternative text of the library and the tasks of the index of links.
 */
class Screen {

	const PAGE  = 'facilitated-routines-content';
	const COUNT = 'faciro_content_counts';

	/**
	 * Registers.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_post_faciro_content_csv', array( $this, 'csv' ) );
		add_action( 'admin_post_faciro_content_task', array( $this, 'task' ) );
		add_action( 'admin_post_faciro_content_alt', array( $this, 'alt' ) );
	}

	/**
	 * Downloads the CSV of the list.
	 *
	 * @return void
	 */
	public function csv() {
		$this->authorize( Capabilities::VIEW, 'faciro_content_csv' );
		$args = $this->filters();
		if ( ! in_array( $args['issue'], Audit::ISSUES, true ) ) {
			wp_die( esc_html__( 'Unknown filter.', 'facilitated-routines' ), '', array( 'response' => 400 ) );
		}
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: attachment; filename="content-audit-' . $args['issue'] . '-' . gmdate( 'Y-m-d' ) . '.csv"' );
		Audit::csv( $args );
		exit;
	}

	/**
	 * Starts a task, or advances one for some seconds.
	 *
	 * @return void
	 */
	public function task() {
		$this->authorize( Capabilities::RUN, 'faciro_content_task' );
		$task  = $this->field( 'task' );
		$tasks = Scheduler::tasks();
		$id    = new \WP_Error( 'faciro_unknown_task', __( 'This routine does not exist.', 'facilitated-routines' ) );
		if ( in_array( $task, LinksScreen::TASKS, true ) && isset( $tasks[ $task ] ) ) {
			$id = Store::open_id( $tasks[ $task ]['type'], $tasks[ $task ]['args'] );
			$id = $id ? Runner::run( $id ) : Runner::enqueue( $tasks[ $task ]['type'], $tasks[ $task ]['args'], get_current_user_id() );
		}
		$back = sanitize_key( $this->field( 'back' ) );
		$this->back( $id, array( 'page' => isset( Menu::pages()[ $back ] ) ? $back : self::PAGE ) );
	}

	/**
	 * Saves the alternative text of an image.
	 *
	 * @return void
	 */
	public function alt() {
		$id = (int) $this->field( 'attachment' );
		$this->authorize( Capabilities::RUN, 'faciro_content_alt_' . $id );
		$this->back(
			AltOperation::save( $id, $this->field( 'alt' ), get_current_user_id() ),
			array(
				'page'  => self::PAGE,
				'issue' => 'attachment_alt',
				'paged' => (string) max( 1, (int) $this->field( 'paged' ) ),
			)
		);
	}

	/**
	 * Prints the screen.
	 *
	 * @return void
	 */
	public function render() {
		$args = $this->filters();
		$name = $this->tabs( $args );
		Ui::card( 'faciro-list', $name );
		if ( 'attachment_alt' === $args['issue'] ) {
			$this->attachments( $args, $name );
		} else {
			$this->posts( $args, $name );
		}
		Ui::card_end();
		LinksScreen::index( Report::summary(), self::PAGE );
	}

	/**
	 * Stops who cannot.
	 *
	 * @param string $cap    Capability.
	 * @param string $action Action of the nonce.
	 * @return void
	 */
	private function authorize( $cap, $action ) {
		if ( ! Capabilities::allows( get_current_user_id(), $cap ) ) {
			wp_die( esc_html__( 'Unauthorized', 'facilitated-routines' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	/**
	 * A field of the request.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	private function field( $name ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce checked in authorize(); who uses the value validates it.
		return isset( $_REQUEST[ $name ] ) && is_string( $_REQUEST[ $name ] ) ? wp_unslash( $_REQUEST[ $name ] ) : '';
	}

	/**
	 * Filters of the request.
	 *
	 * @return array{issue: string, status: string, type: string, page: int, per_page: int}
	 */
	private function filters() {
		$issue = $this->field( 'issue' );
		return array(
			'issue'    => in_array( $issue, array_merge( Audit::ISSUES, array( 'attachment_alt' ) ), true ) ? $issue : 'no_featured',
			'status'   => 'any' === $this->field( 'post_state' ) ? 'any' : 'publish',
			'type'     => sanitize_key( $this->field( 'type' ) ),
			'page'     => max( 1, (int) $this->field( 'paged' ) ),
			'per_page' => 20,
		);
	}

	/**
	 * Returns to the page.
	 *
	 * @param mixed                 $result Error, or anything else.
	 * @param array<string, string> $args   Parameters.
	 * @return never
	 */
	private function back( $result, array $args ) {
		delete_transient( self::COUNT );
		Ui::outcome( $result, __( 'Done.', 'facilitated-routines' ) );
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Lists that exist.
	 *
	 * @param array<string, mixed> $args Filters.
	 * @return string Name of the list open.
	 */
	private function tabs( array $args ) {
		$names  = array(
			'no_featured'    => __( 'Without featured image', 'facilitated-routines' ),
			'no_internal'    => __( 'Without internal links', 'facilitated-routines' ),
			'no_external'    => __( 'Without external links', 'facilitated-routines' ),
			'orphan'         => __( 'Orphans', 'facilitated-routines' ),
			'no_alt'         => __( 'Images without alt in the text', 'facilitated-routines' ),
			'attachment_alt' => __( 'Images of the library without alt', 'facilitated-routines' ),
			'no_title'       => __( 'Links without title', 'facilitated-routines' ),
			'same_title'     => __( 'Link titles equal to the text', 'facilitated-routines' ),
		);
		$counts = get_transient( self::COUNT );
		if ( ! is_array( $counts ) ) {
			$counts = Audit::counts(); // Expensive on a large site: kept for one minute.
			set_transient( self::COUNT, $counts, MINUTE_IN_SECONDS );
		}
		$links = array();
		foreach ( $names as $issue => $name ) {
			$links[] = array(
				'url'  => $this->url( array( 'issue' => $issue ) ),
				'text' => $name . ( isset( $counts[ $issue ] ) ? ' (' . number_format_i18n( $counts[ $issue ] ) . ')' : '' ),
				'on'   => $issue === $args['issue'],
			);
		}
		echo '<div class="fr-tiles">';
		Ui::filters( __( 'Lists of the audit', 'facilitated-routines' ), $links );
		echo '</div>';
		return $names[ $args['issue'] ];
	}

	/**
	 * Address of the page.
	 *
	 * @param array<string, mixed> $args Parameters.
	 * @return string
	 */
	private function url( array $args ) {
		return add_query_arg( array( 'page' => self::PAGE ) + array_map( 'rawurlencode', array_map( 'strval', array_filter( $args ) ) ), admin_url( 'admin.php' ) );
	}

	/**
	 * List of posts.
	 *
	 * @param array<string, mixed> $args Filters.
	 * @param string               $name Name of the list.
	 * @return void
	 */
	private function posts( array $args, $name ) {
		$found = Audit::search( $args );
		if ( is_wp_error( $found ) ) {
			Ui::notice( 'error', $found->get_error_message() );
			return;
		}
		$chosen = array(
			'issue'      => $args['issue'],
			'post_state' => 'any' === $args['status'] ? 'any' : '',
			'type'       => $args['type'],
		);
		echo '<form method="get" class="fr-form fr-bar" action="' . esc_url( admin_url( 'admin.php' ) ) . '"><input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '"><input type="hidden" name="issue" value="' . esc_attr( $args['issue'] ) . '">';
		echo '<label for="faciro-type">' . esc_html__( 'Type', 'facilitated-routines' ) . '</label> <select id="faciro-type" name="type"><option value="">' . esc_html__( 'All', 'facilitated-routines' ) . '</option>';
		foreach ( Index::types() as $type ) {
			echo '<option value="' . esc_attr( $type ) . '" ' . selected( $type, $args['type'], false ) . '>' . esc_html( self::type( $type ) ) . '</option>';
		}
		echo '</select> <label><input type="checkbox" name="post_state" value="any" ' . checked( 'any', $args['status'], false ) . '> ' . esc_html__( 'Also what is not published', 'facilitated-routines' ) . '</label> <button type="submit" class="button">' . esc_html__( 'Filter', 'facilitated-routines' ) . '</button> ';
		echo '<a class="button" href="' . esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'faciro_content_csv' ) + array_filter( $chosen ), admin_url( 'admin-post.php' ) ), 'faciro_content_csv' ) ) . '">' . esc_html__( 'Download CSV', 'facilitated-routines' ) . '</a></form>';
		$rows = array();
		foreach ( $found['items'] as $item ) {
			$edit   = current_user_can( 'edit_post', $item['id'] ) ? (string) get_edit_post_link( $item['id'], 'raw' ) : '';
			$title  = '' === $item['title'] ? '#' . $item['id'] : $item['title'];
			$status = get_post_status_object( $item['status'] );
			$rows[] = array(
				array( 'html' => '' === $edit ? esc_html( $title ) : '<a href="' . esc_url( $edit ) . '">' . esc_html( $title ) . '</a>' ),
				self::type( $item['type'] ) . ( '' === $item['status'] ? '' : ', ' . ( $status ? $status->label : $item['status'] ) ),
				self::count( $item['internal'] ),
				self::count( $item['external'] ),
				self::count( $item['inbound'] ) . ( $item['in_menu'] ? ' ' . __( '(in a menu)', 'facilitated-routines' ) : '' ),
				self::count( $item['no_alt'] ),
				self::count( $item['no_title'] ),
				self::count( $item['same_title'] ),
			);
		}
		Ui::table( $name, array( __( 'Title', 'facilitated-routines' ), __( 'Type', 'facilitated-routines' ), __( 'Internal links', 'facilitated-routines' ), __( 'External links', 'facilitated-routines' ), __( 'Posts that link to it', 'facilitated-routines' ), __( 'Images without alt', 'facilitated-routines' ), __( 'Links without title', 'facilitated-routines' ), __( 'Titles equal to the text', 'facilitated-routines' ) ), $rows, 'faciro-audit' );
		Ui::pages( $found['total'], $args['page'], $args['per_page'], $this->url( $chosen ) );
	}

	/**
	 * A count, or a dash when it is of a post the user may not open.
	 *
	 * @param int|null $value Count.
	 * @return string
	 */
	private static function count( $value ) {
		return null === $value ? '-' : (string) (int) $value;
	}

	/**
	 * Name of a type of post.
	 *
	 * @param string $type Type.
	 * @return string
	 */
	private static function type( $type ) {
		$about = get_post_type_object( $type );
		return $about ? $about->labels->singular_name : $type;
	}

	/**
	 * List of images of the library.
	 *
	 * @param array<string, mixed> $args Filters.
	 * @param string               $name Name of the list.
	 * @return void
	 */
	private function attachments( array $args, $name ) {
		$found = Audit::attachments_without_alt( $args['page'], $args['per_page'] );
		$run   = Capabilities::allows( get_current_user_id(), Capabilities::RUN );
		$rows  = array();
		echo '<p class="fr-about">' . esc_html__( 'The text is saved in the library. The content of the posts is not changed, and an image already inserted keeps the text it has there.', 'facilitated-routines' ) . '</p>';
		foreach ( $found['items'] as $item ) {
			$title = '' === $item['title'] ? '#' . $item['id'] : $item['title'];
			$html  = '';
			if ( $run && $item['editable'] ) {
				$field = 'faciro-alt-' . $item['id'];
				ob_start();
				$sent = array(
					'attachment' => $item['id'],
					'paged'      => $args['page'],
				);
				Ui::form( 'faciro_content_alt', $sent, 'faciro_content_alt_' . $item['id'] );
				echo '<label class="screen-reader-text" for="' . esc_attr( $field ) . '">' . esc_html__( 'Alternative text', 'facilitated-routines' ) . ': ' . esc_html( $title ) . '</label><input type="text" id="' . esc_attr( $field ) . '" name="alt" maxlength="' . (int) AltOperation::MAX . '" required> <button type="submit" class="button">' . esc_html__( 'Save', 'facilitated-routines' ) . '<span class="screen-reader-text">: ' . esc_html( $title ) . '</span></button></form>';
				$html = (string) ob_get_clean();
			}
			$rows[] = array(
				$title,
				array( 'html' => wp_get_attachment_image( $item['id'], array( 60, 60 ), false, array( 'alt' => '' ) ) ),
				array( 'html' => $html ),
			);
		}
		Ui::table( $name, array( __( 'Title', 'facilitated-routines' ), __( 'Image', 'facilitated-routines' ), __( 'Alternative text', 'facilitated-routines' ) ), $rows, 'faciro-alt' );
		Ui::pages( $found['total'], $args['page'], $args['per_page'], $this->url( array( 'issue' => 'attachment_alt' ) ) );
	}
}
