<?php
/**
 * Pieces shared by the screens.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Admin;

use FacilitatedRoutines\Rest\Api;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tables, pages, messages and forms. Everything works without JavaScript.
 */
class Ui {

	/**
	 * A table. The first cell of each row is its name.
	 *
	 * @param string                   $caption Name of the table, for screen readers.
	 * @param string[]                 $heads   Titles.
	 * @param array<int, array<mixed>> $rows    Cells: an array( 'html' => ... ) is already escaped, the rest is text.
	 * @param string                   $id      Id.
	 * @return void
	 */
	public static function table( $caption, array $heads, array $rows, $id = '' ) {
		self::table_open( $caption, $heads, $id );
		foreach ( $rows as $cells ) {
			echo '<tr>';
			foreach ( array_values( $cells ) as $index => $cell ) {
				$tag = $index ? 'td' : 'th';
				echo '<' . esc_html( $tag ) . ( $index ? '' : ' scope="row"' ) . ( is_string( $cell ) && self::is_long( $cell ) ? ' class="fr-long"' : '' ) . ' data-colname="' . esc_attr( isset( $heads[ $index ] ) ? $heads[ $index ] : '' ) . '">';
				echo is_array( $cell ) ? $cell['html'] : esc_html( (string) $cell ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The HTML of a cell is escaped where it is made.
				echo '</' . esc_html( $tag ) . '>';
			}
			echo '</tr>';
		}
		if ( ! $rows ) {
			echo '<tr><td colspan="' . count( $heads ) . '">' . esc_html__( 'Nothing here.', 'facilitated-routines' ) . '</td></tr>';
		}
		self::table_close();
	}

	/**
	 * Whether a text has no space where a line can break.
	 *
	 * @param string $text Text.
	 * @return bool
	 */
	public static function is_long( $text ) {
		return 1 === preg_match( '/\S{20}/', $text );
	}

	/**
	 * Opens a table. On a narrow screen each row becomes a block.
	 *
	 * @param string   $caption Name.
	 * @param string[] $heads   Titles.
	 * @param string   $id      Id.
	 * @return void
	 */
	public static function table_open( $caption, array $heads, $id = '' ) {
		echo '<table class="widefat striped fr-table"' . ( '' === $id ? '' : ' id="' . esc_attr( $id ) . '"' ) . '><caption class="screen-reader-text">' . esc_html( $caption ) . '</caption><thead><tr>';
		foreach ( $heads as $head ) {
			echo '<th scope="col">' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
	}

	/**
	 * Closes a table.
	 *
	 * @return void
	 */
	public static function table_close() {
		echo '</tbody></table>';
	}

	/**
	 * Links to the other pages of a list.
	 *
	 * @param int    $total    Items.
	 * @param int    $page     Page.
	 * @param int    $per_page Items of a page.
	 * @param string $base     Address.
	 * @param string $name     Parameter.
	 * @return void
	 */
	public static function pages( $total, $page, $per_page, $base, $name = 'paged' ) {
		/* translators: %s: number. */
		echo '<div class="fr-pages"><p>' . esc_html( sprintf( __( 'Items: %s', 'facilitated-routines' ), number_format_i18n( $total ) ) ) . '</p>';
		$links = paginate_links(
			array(
				'base'      => add_query_arg( $name, '%#%', $base ),
				'format'    => '',
				'current'   => $page,
				'total'     => (int) ceil( $total / $per_page ),
				'prev_text' => __( 'Previous', 'facilitated-routines' ),
				'next_text' => __( 'Next', 'facilitated-routines' ),
				'type'      => 'list',
			)
		);
		if ( $links ) {
			echo '<nav aria-label="' . esc_attr__( 'Pages of the list', 'facilitated-routines' ) . '">' . wp_kses_post( $links ) . '</nav>';
		}
		echo '</div>';
	}

	/**
	 * A list of links that filters what is below.
	 *
	 * @param string                                                 $label Name of the list.
	 * @param array<int, array{url: string, text: string, on: bool}> $links Links.
	 * @return void
	 */
	public static function filters( $label, array $links ) {
		echo '<nav class="fr-filters" aria-label="' . esc_attr( $label ) . '"><ul>';
		foreach ( $links as $link ) {
			echo '<li><a href="' . esc_url( $link['url'] ) . '"' . ( $link['on'] ? ' aria-current="page"' : '' ) . '>' . esc_html( $link['text'] ) . '</a></li>';
		}
		echo '</ul></nav>';
	}

	/**
	 * A message inside the page.
	 *
	 * @param string $kind Kind: error, warning, success or info.
	 * @param string $text Text.
	 * @param string $id   Id.
	 * @return void
	 */
	public static function notice( $kind, $text, $id = '' ) {
		echo '<div class="notice notice-' . esc_attr( $kind ) . ' inline"' . ( '' === $id ? '' : ' id="' . esc_attr( $id ) . '"' ) . '><p>' . esc_html( $text ) . '</p></div>';
	}

	/**
	 * Keeps a message for the next screen of this user.
	 *
	 * @param string $text Text.
	 * @param bool   $bad  Whether it is an error.
	 * @return void
	 */
	public static function say( $text, $bad = false ) {
		set_transient(
			'faciro_said_' . get_current_user_id(),
			array(
				'text' => $text,
				'bad'  => $bad,
			),
			MINUTE_IN_SECONDS
		);
	}

	/**
	 * Keeps the message of an error, or another one.
	 *
	 * @param mixed  $result Error, or anything else.
	 * @param string $text   Text when it is not an error.
	 * @return void
	 */
	public static function outcome( $result, $text ) {
		if ( is_wp_error( $result ) ) {
			self::say( $result->get_error_message(), true );
		} elseif ( '' !== $text ) {
			self::say( $text );
		}
	}

	/**
	 * Shows the message kept.
	 *
	 * @return void
	 */
	public static function said() {
		$name = 'faciro_said_' . get_current_user_id();
		$said = get_transient( $name );
		if ( is_array( $said ) && isset( $said['text'], $said['bad'] ) ) {
			delete_transient( $name );
			echo '<div class="notice notice-' . ( $said['bad'] ? 'error' : 'success' ) . '" role="' . ( $said['bad'] ? 'alert' : 'status' ) . '"><p>' . esc_html( (string) $said['text'] ) . '</p></div>';
		}
	}

	/**
	 * Opens a form that goes to admin-post.php.
	 *
	 * @param string                    $action Action.
	 * @param array<string, string|int> $fields Hidden fields.
	 * @param string                    $nonce  Action of the nonce, when it is another one.
	 * @param string                    $ask    Question asked before sending, by the script.
	 * @return void
	 */
	public static function form( $action, array $fields = array(), $nonce = '', $ask = '' ) {
		echo '<form method="post" class="fr-form" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( '' === $ask ? '' : ' data-fr-ask="' . esc_attr( $ask ) . '"' ) . '><input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
		foreach ( $fields as $name => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '">';
		}
		self::nonce( '' === $nonce ? $action : $nonce );
		if ( '' !== $ask ) {
			echo '<noscript><p><label><input type="checkbox" required> ' . esc_html( $ask ) . '</label></p></noscript>';
		}
	}

	/**
	 * Nonce without an id: a screen has many forms.
	 *
	 * @param string $action Action.
	 * @return void
	 */
	public static function nonce( $action ) {
		echo '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( $action ) ) . '">';
	}

	/**
	 * A form with one button.
	 *
	 * @param string                    $action Action.
	 * @param array<string, string|int> $fields Hidden fields.
	 * @param string                    $text   Text of the button.
	 * @param string                    $about  Complete name of the button, for screen readers.
	 * @param string                    $ask    Question asked before.
	 * @return void
	 */
	public static function button( $action, array $fields, $text, $about = '', $ask = '' ) {
		self::form( $action, $fields, '', $ask );
		echo '<button type="submit" class="button">' . esc_html( $text ) . ( '' === $about ? '' : '<span class="screen-reader-text">: ' . esc_html( $about ) . '</span>' ) . '</button></form>';
	}

	/**
	 * A switch of the settings.
	 *
	 * @param string $name  Option.
	 * @param bool   $on    Whether it is on.
	 * @param string $title Title.
	 * @param string $note  Note.
	 * @return void
	 */
	public static function toggle( $name, $on, $title, $note = '' ) {
		echo '<div class="fr-option"><input type="hidden" name="' . esc_attr( $name ) . '" value="0"><input type="checkbox" id="' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="1" ' . checked( $on, true, false ) . ( '' === $note ? '' : ' aria-describedby="' . esc_attr( $name ) . '-note"' ) . '><div><label for="' . esc_attr( $name ) . '">' . esc_html( $title ) . '</label>';
		echo ( '' === $note ? '' : '<p class="description" id="' . esc_attr( $name ) . '-note">' . esc_html( $note ) . '</p>' ) . '</div></div>';
	}

	/**
	 * How far a task is, with the route that advances it. The script goes on alone; without it, the button does.
	 *
	 * @param string $route Route of the REST API that advances it.
	 * @param int    $done  Done.
	 * @param int    $total Total.
	 * @return void
	 */
	public static function progress( $route, $done, $total ) {
		/* translators: 1: done, 2: total. */
		$text = $total ? sprintf( __( '%1$s of %2$s done', 'facilitated-routines' ), number_format_i18n( $done ), number_format_i18n( $total ) ) : __( 'Looking for items', 'facilitated-routines' );
		echo '<div class="fr-progress" data-fr-run="' . esc_attr( $route ) . '"><progress aria-label="' . esc_attr__( 'Progress', 'facilitated-routines' ) . '"' . ( $total ? ' max="' . (int) $total . '" value="' . (int) min( $done, $total ) . '"' : '' ) . '></progress> <span class="fr-progress-text" role="status">' . esc_html( $text ) . '</span></div>';
	}

	/**
	 * Date and hour in the format of the site.
	 *
	 * @param string|int $date Date in UTC, or seconds.
	 * @return string
	 */
	public static function date( $date ) {
		$time = is_int( $date ) ? $date : (int) strtotime( false === strpos( $date, 'T' ) ? $date . ' UTC' : $date );
		return $time ? (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time ) : '';
	}

	/**
	 * A day in the format of the site.
	 *
	 * @param string $day Day.
	 * @return string
	 */
	public static function day( $day ) {
		return '' === $day ? '' : (string) mysql2date( get_option( 'date_format' ), $day . ' 00:00:00' );
	}

	/**
	 * Calls a route of the REST API in this same request, with its permissions.
	 *
	 * @param string               $method Method.
	 * @param string               $path   Path after the namespace.
	 * @param array<string, mixed> $args   Parameters.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function call( $method, $path, array $args = array() ) {
		$request = new \WP_REST_Request( $method, '/' . Api::NAME . $path );
		if ( 'GET' === $method ) {
			$request->set_query_params( $args );
		} else {
			$request->set_body_params( $args );
		}
		$response = rest_do_request( $request );
		$error    = $response->as_error();
		return $error instanceof \WP_Error ? $error : (array) $response->get_data();
	}

	/**
	 * A parameter of the address that only chooses what is shown.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	public static function query( $name ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses what is shown.
		return isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ? sanitize_text_field( wp_unslash( $_GET[ $name ] ) ) : '';
	}

	/**
	 * Page asked for.
	 *
	 * @param string $name Name.
	 * @return int
	 */
	public static function page( $name = 'paged' ) {
		return max( 1, min( 100000, absint( self::query( $name ) ) ) );
	}

	/**
	 * A text sent by a form whose nonce was already checked.
	 *
	 * @param string $name Field.
	 * @return string
	 */
	public static function sent( $name ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked by who calls.
		return isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) : '';
	}

	/**
	 * Prints a part of a screen. A missing file of the plugin does not break the screen.
	 *
	 * @param string $class_name Class.
	 * @param string $method     Method.
	 * @return void
	 * @throws \Error When it is not a missing file.
	 */
	public static function part( $class_name, $method = 'render' ) {
		try {
			if ( class_exists( $class_name ) ) {
				call_user_func( array( new $class_name(), $method ) );
				return;
			}
		} catch ( \Error $error ) {
			if ( ! preg_match( '/^(Class|Interface) ["\']?FacilitatedRoutines.+ not found$/', $error->getMessage() ) ) {
				throw $error;
			}
		}
		faciro_register_error( $class_name );
	}
}
