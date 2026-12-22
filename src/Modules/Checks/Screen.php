<?php
/**
 * Screen of the checks.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Checks;

use FacilitatedRoutines\Admin\Ui;
use FacilitatedRoutines\Jobs\Runner;
use FacilitatedRoutines\Jobs\Store;
use FacilitatedRoutines\Modules\Files\FilesScreen;
use FacilitatedRoutines\Security\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Starts a reading, shows what was found with its proof, and lets each finding be ignored. Works without JavaScript.
 */
class Screen {

	const SLUG     = 'facilitated-routines-checks';
	const ACTION   = 'faciro_checks';
	const PER_PAGE = 20;

	/**
	 * Registers.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
	}

	/**
	 * Does what a form asked.
	 *
	 * @return void
	 */
	public function handle() {
		check_admin_referer( self::ACTION );
		$user = get_current_user_id();
		if ( ! Capabilities::allows( $user, Capabilities::RUN ) ) {
			wp_die( esc_html__( 'Unauthorized', 'facilitated-routines' ), '', array( 'response' => 403 ) );
		}
		$back = array( 'page' => self::SLUG );
		$id   = absint( Ui::sent( 'finding' ) );
		$text = '';
		switch ( Ui::sent( 'do' ) ) {
			case 'start':
				$result = Run::start( Ui::sent( 'scope' ), $user );
				$result = is_wp_error( $result ) ? $result : Runner::run( $result, 2 );
				break;
			case 'run':
				$result = Run::open() ? Runner::run( Run::open() ) : 0;
				break;
			case 'cancel':
				$result = Run::open() ? Runner::cancel( Run::open() ) : 0;
				break;
			case 'ignore':
				$result = Records::ignore( $id, true, $user );
				$text   = __( 'Finding ignored. It comes back by itself if the page changes in this point.', 'facilitated-routines' );
				break;
			case 'reopen':
				$result = Records::ignore( $id, false, $user );
				$text   = __( 'Done.', 'facilitated-routines' );
				break;
			default:
				$result = new \WP_Error( 'faciro_forbidden', __( 'Unauthorized', 'facilitated-routines' ) );
		}
		foreach ( array( 'level', 'code', 'state', 'paged' ) as $name ) {
			if ( '' !== Ui::sent( $name ) ) {
				$back[ $name ] = rawurlencode( Ui::sent( $name ) );
			}
		}
		Ui::outcome( $result, $text );
		wp_safe_redirect( add_query_arg( $back, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Prints the screen.
	 *
	 * @return void
	 */
	public function render() {
		$summary = Records::summary();
		$run     = Capabilities::allows( get_current_user_id(), Capabilities::RUN );
		if ( '' !== $summary['last'] ) {
			$this->numbers( $summary );
		}
		$this->reading( $summary, $run );
		if ( '' !== $summary['last'] ) {
			$this->findings( $summary, $run );
			$this->unread( $summary['unread'] );
		}
	}

	/**
	 * Numbers of each level.
	 *
	 * @param array<string, mixed> $summary Summary.
	 * @return void
	 */
	private function numbers( array $summary ) {
		$notes = array(
			Catalog::BLOCKS   => array( 'alert', 'bad', __( 'The page may stay out of the results', 'facilitated-routines' ) ),
			Catalog::CONFLICT => array( 'swap', 'undo', __( 'Two signals say opposite things', 'facilitated-routines' ) ),
			Catalog::REVIEW   => array( 'eye', 'info', __( 'It depends on your judgment', 'facilitated-routines' ) ),
		);
		echo '<section aria-labelledby="faciro-levels-title"><h2 id="faciro-levels-title" class="screen-reader-text">' . esc_html__( 'Findings by level', 'facilitated-routines' ) . '</h2><ul class="fr-cards fr-cards-4" id="faciro-levels">';
		foreach ( Catalog::levels() as $level => $name ) {
			$count = $summary['levels'][ $level ];
			echo '<li><a class="fr-card fr-stat" href="' . esc_url( self::url( array( 'level' => $level ) ) ) . '#faciro-findings">' . Ui::tile( $notes[ $level ][0], $count ? $notes[ $level ][1] : 'ok' ) . '<span class="fr-stat-name">' . esc_html( $name ) . '</span> <strong>' . esc_html( number_format_i18n( $count ) ) . '</strong> <span class="fr-stat-note">' . esc_html( $notes[ $level ][2] ) . '</span></a></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed lines.
		}
		/* translators: %s: number of pages. */
		$note = sprintf( _n( 'Of %s page', 'Of %s pages', $summary['pages'], 'facilitated-routines' ), number_format_i18n( $summary['pages'] ) );
		echo '<li><div class="fr-card fr-stat">' . Ui::tile( 'doc', $summary['unread'] ? 'undo' : 'ok' ) . '<span class="fr-stat-name">' . esc_html__( 'Not checked', 'facilitated-routines' ) . '</span> <strong>' . esc_html( number_format_i18n( $summary['unread'] ) ) . '</strong> <span class="fr-stat-note">' . esc_html( $note ) . '</span></div></li></ul></section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed lines.
	}

	/**
	 * The reading: the one in course, or the form that starts one.
	 *
	 * @param array<string, mixed> $summary Summary.
	 * @param bool                 $run     Whether the user may start it.
	 * @return void
	 */
	private function reading( array $summary, $run ) {
		Ui::card( 'faciro-reading', __( 'Read the pages', 'facilitated-routines' ), __( 'Opens pages of this site as a visitor would and checks what search engines receive. It works with any SEO plugin, writes no tag and contacts no other site.', 'facilitated-routines' ), 'eye' );
		if ( '' !== $summary['last'] ) {
			/* translators: %s: date. */
			echo '<p>' . esc_html( sprintf( __( 'Last reading: %s.', 'facilitated-routines' ), Ui::date( $summary['last'] ) ) ) . '</p>';
		}
		$open = Run::open();
		$job  = $open ? Store::find( $open ) : null;
		if ( $job ) {
			echo '<p>' . esc_html__( 'It continues by itself here, in WP-Cron, or with the button.', 'facilitated-routines' ) . '</p>';
			Ui::progress( '/jobs/' . $job['id'] . '/run', $job['done'], $job['total'] );
			if ( $run ) {
				echo '<div class="fr-actions">';
				Ui::button( self::ACTION, array( 'do' => 'run' ), __( 'Continue', 'facilitated-routines' ) );
				Ui::button( self::ACTION, array( 'do' => 'cancel' ), __( 'Cancel', 'facilitated-routines' ) );
				echo '</div>';
			}
			Ui::card_end();
			return;
		}
		$this->stopped();
		if ( $run ) {
			$scopes = array(
				'sample'  => __( 'A sample of up to 60 pages of every kind', 'facilitated-routines' ),
				'changed' => __( 'What changed, was not read yet, or had something to correct', 'facilitated-routines' ),
				'all'     => __( 'The whole site', 'facilitated-routines' ),
			);
			Ui::form( self::ACTION, array( 'do' => 'start' ) );
			echo '<fieldset class="fr-groups"><legend>' . esc_html__( 'Which pages', 'facilitated-routines' ) . '</legend>';
			foreach ( $scopes as $scope => $text ) {
				echo '<p><label><input type="radio" name="scope" value="' . esc_attr( $scope ) . '" ' . checked( 'sample', $scope, false ) . '> ' . esc_html( $text ) . '</label></p>';
			}
			echo '</fieldset><p class="description">' . esc_html__( 'At most 30 pages in each minute, and the reading stops by itself if the site gets slow or answers with errors.', 'facilitated-routines' ) . '</p><p><button type="submit" class="button button-primary">' . esc_html__( 'Read now', 'facilitated-routines' ) . '</button></p></form>';
		}
		Ui::card_end();
	}

	/**
	 * Says why the last reading stopped, if it did.
	 *
	 * @return void
	 */
	private function stopped() {
		$last = Store::search(
			array(
				'type'     => Run::JOB,
				'per_page' => 1,
			)
		)['items'];
		if ( $last && 'failed' === $last[0]['status'] ) {
			Ui::notice( 'error', trim( __( 'The task stopped.', 'facilitated-routines' ) . ' ' . ( isset( $last[0]['state']['error'] ) ? (string) $last[0]['state']['error'] : '' ) ) );
		}
	}

	/**
	 * List of findings.
	 *
	 * @param array<string, mixed> $summary Summary.
	 * @param bool                 $run     Whether the user may ignore.
	 * @return void
	 */
	private function findings( array $summary, $run ) {
		$state = 'ignored' === Ui::query( 'state' ) ? 'ignored' : 'open';
		$level = in_array( Ui::query( 'level' ), Catalog::LEVELS, true ) ? Ui::query( 'level' ) : '';
		$code  = 'open' === $state && isset( $summary['codes'][ Ui::query( 'code' ) ] ) ? Ui::query( 'code' ) : '';
		$page  = Ui::page();
		$found = Records::search(
			array(
				'state'    => $state,
				'level'    => $level,
				'code'     => $code,
				'page'     => $page,
				'per_page' => self::PER_PAGE,
			)
		);
		$title = __( 'What was found', 'facilitated-routines' );
		Ui::card( 'faciro-findings', $title );
		$links = array(
			array(
				'url'  => self::url( array() ),
				'text' => __( 'All', 'facilitated-routines' ) . ' (' . number_format_i18n( array_sum( $summary['levels'] ) ) . ')',
				'on'   => 'open' === $state && '' === $level && '' === $code,
			),
		);
		foreach ( $summary['codes'] as $other => $count ) {
			$links[] = array(
				'url'  => self::url( array( 'code' => $other ) ),
				'text' => Catalog::about( (string) $other )['label'] . ' (' . number_format_i18n( $count ) . ')',
				'on'   => $code === $other,
			);
		}
		$links[] = array(
			'url'  => self::url( array( 'state' => 'ignored' ) ),
			'text' => __( 'Ignored', 'facilitated-routines' ) . ' (' . number_format_i18n( $summary['ignored'] ) . ')',
			'on'   => 'ignored' === $state,
		);
		Ui::filters( $title, $links );
		if ( ! $found['total'] ) {
			echo '<p>' . esc_html( 'ignored' === $state ? __( 'Nothing here.', 'facilitated-routines' ) : __( 'Nothing was found in what was read. This does not promise a position in the results: it only says these checks found no problem.', 'facilitated-routines' ) ) . '</p>';
			Ui::card_end();
			return;
		}
		$names  = Catalog::levels();
		$kinds  = array(
			Catalog::BLOCKS   => 'bad',
			Catalog::CONFLICT => 'undo',
			Catalog::REVIEW   => 'info',
		);
		$filter = array(
			'level' => $level,
			'code'  => $code,
			'state' => 'ignored' === $state ? $state : '',
		);
		$places = array();
		$rows   = array();
		foreach ( $found['items'] as $item ) {
			$about = Catalog::about( $item['code'] );
			if ( ! isset( $places[ $about['where'] ] ) ) {
				$places[ $about['where'] ] = Catalog::place( $about['where'] );
			}
			$what = Ui::tag( isset( $names[ $item['level'] ] ) ? $names[ $item['level'] ] : $item['level'], isset( $kinds[ $item['level'] ] ) ? $kinds[ $item['level'] ] : 'plain' ) . ' <strong>' . esc_html( $about['label'] ) . '</strong>';
			if ( '' !== $about['help'] ) {
				$what .= '<p>' . esc_html( $about['help'] ) . '</p>';
			}
			if ( '' !== $about['source'] ) {
				$what .= '<p><a class="fr-small" href="' . esc_url( $about['source'] ) . '" rel="noopener">' . esc_html__( 'Source', 'facilitated-routines' ) . '<span class="screen-reader-text">: ' . esc_html( $about['label'] ) . '</span></a></p>';
			}
			$rows[] = array(
				array( 'html' => $this->page( $item ) ),
				array( 'html' => $what ),
				array( 'html' => '<code class="fr-proof">' . esc_html( $item['proof'] ) . '</code>' ),
				array( 'html' => esc_html( $places[ $about['where'] ] ) . self::shortcut( $about['where'] ) ),
				array( 'html' => $run ? $this->choice( $item, $about['label'], $filter + array( 'paged' => $page > 1 ? (string) $page : '' ) ) : '' ),
			);
		}
		Ui::table( $title, array( __( 'Page', 'facilitated-routines' ), __( 'What', 'facilitated-routines' ), __( 'Proof', 'facilitated-routines' ), __( 'Where to correct', 'facilitated-routines' ), __( 'Action', 'facilitated-routines' ) ), $rows, 'faciro-found' );
		Ui::pages( $found['total'], $page, self::PER_PAGE, self::url( $filter ) );
		Ui::card_end();
	}

	/**
	 * Pages that could not be read: they are not good nor bad.
	 *
	 * @param int $total Pages.
	 * @return void
	 */
	private function unread( $total ) {
		if ( ! $total ) {
			return;
		}
		$title = __( 'Pages not checked', 'facilitated-routines' );
		Ui::card( 'faciro-unread', $title, __( 'Nothing is known about these pages: they are not approved. A firewall, a password or a cache may refuse the reading made by the site itself.', 'facilitated-routines' ), 'alert', 'undo' );
		$rows = array();
		foreach ( Records::unread() as $row ) {
			$rows[] = array( 'robots' === $row['error'] ? 'robots.txt' : $row['url'], Catalog::unread( $row['error'], $row['status'] ) );
		}
		Ui::table( $title, array( __( 'Address', 'facilitated-routines' ), __( 'Reason', 'facilitated-routines' ) ), $rows, 'faciro-not-read' );
		if ( $total > count( $rows ) ) {
			/* translators: %s: number of pages. */
			echo '<p>' . esc_html( sprintf( _n( 'And %s more.', 'And %s more.', $total - count( $rows ), 'facilitated-routines' ), number_format_i18n( $total - count( $rows ) ) ) ) . '</p>';
		}
		Ui::card_end();
	}

	/**
	 * Address of a page, with the link to edit it.
	 *
	 * @param array<string, mixed> $item Finding.
	 * @return string HTML.
	 */
	private function page( array $item ) {
		if ( 'site' === $item['kind'] ) {
			return esc_html__( 'The whole site', 'facilitated-routines' );
		}
		$path = (string) preg_replace( '#^https?://[^/]+#i', '', rawurldecode( $item['url'] ) );
		$path = '' === $path || ! wp_check_invalid_utf8( $path ) ? $item['url'] : $path;
		$edit = Targets::edit_link( $item['kind'], $item['object_id'] );
		return '<a class="fr-long" href="' . esc_url( $item['url'] ) . '">' . esc_html( $path ) . '</a>' . ( '' === $edit ? '' : '<br><a class="fr-small" href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit', 'facilitated-routines' ) . '<span class="screen-reader-text">: ' . esc_html( $path ) . '</span></a>' );
	}

	/**
	 * Link to where something is corrected, when it is a screen this user may open.
	 *
	 * @param string $where Place.
	 * @return string HTML.
	 */
	private static function shortcut( $where ) {
		$url = '';
		if ( 'reading' === $where && current_user_can( 'manage_options' ) ) {
			$url = admin_url( 'options-reading.php' );
		} elseif ( 'robots' === $where && class_exists( FilesScreen::class ) && FilesScreen::allowed() ) {
			$url = admin_url( 'admin.php?page=facilitated-routines-files' );
		}
		return '' === $url ? '' : '<br><a class="fr-small" href="' . esc_url( $url ) . '">' . esc_html__( 'Open', 'facilitated-routines' ) . '<span class="screen-reader-text">: ' . esc_html( Catalog::place( $where ) ) . '</span></a>';
	}

	/**
	 * Button that ignores a finding or takes it back.
	 *
	 * @param array<string, mixed>  $item  Finding.
	 * @param string                $label Name of the finding.
	 * @param array<string, string> $back  Filters of the list.
	 * @return string HTML.
	 */
	private function choice( array $item, $label, array $back ) {
		$ignored = 'ignored' === $item['state'];
		$fields  = array(
			'do'      => $ignored ? 'reopen' : 'ignore',
			'finding' => $item['id'],
		) + array_filter( $back );
		ob_start();
		Ui::button( self::ACTION, $fields, $ignored ? __( 'Stop ignoring', 'facilitated-routines' ) : __( 'Ignore', 'facilitated-routines' ), $label . ', ' . $item['url'] );
		return (string) ob_get_clean() . ( $ignored ? '<p class="description">' . esc_html( trim( self::person( $item['ignored_by'] ) . ' ' . Ui::date( (string) $item['ignored_at'] ) ) ) . '</p>' : '' );
	}

	/**
	 * Name of a user.
	 *
	 * @param int $id User.
	 * @return string
	 */
	private static function person( $id ) {
		$user = $id ? get_userdata( $id ) : false;
		return $user ? $user->display_name : '';
	}

	/**
	 * Address of the screen.
	 *
	 * @param array<string, string> $args Filters.
	 * @return string
	 */
	private static function url( array $args ) {
		return add_query_arg( array( 'page' => self::SLUG ) + array_map( 'rawurlencode', array_filter( $args ) ), admin_url( 'admin.php' ) );
	}
}
