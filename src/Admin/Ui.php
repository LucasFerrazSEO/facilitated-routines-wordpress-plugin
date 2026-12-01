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
	 * Icons: the main line, and the line of the way back, in amber.
	 */
	const ICONS = array(
		'image'  => array( 'M3 5h18v14H3z M3 16l5-5 4 4 3-3 6 5', 'M16.5 9.5h.01' ),
		'tag'    => array( 'M4 4h8l8 8-8 8-8-8z', 'M8.5 8.5h.01' ),
		'pin'    => array( 'M12 21s7-6 7-11a7 7 0 0 0-14 0c0 5 7 11 7 11z', 'M12 8a2 2 0 1 0 .01 0' ),
		'file'   => array( 'M4 7V4h6l2 3h8v13H4z', 'M8 13h8' ),
		'doc'    => array( 'M6 3h9l4 4v14H6z', 'M9 12h7M9 16h4' ),
		'link'   => array( 'M10 14a4 4 0 0 0 6 0l3-3a4 4 0 0 0-6-6l-1 1', 'M14 10a4 4 0 0 0-6 0l-3 3a4 4 0 0 0 6 6l1-1' ),
		'db'     => array( 'M5 6c0-4 14-4 14 0v12c0 4-14 4-14 0z', 'M5 12c0 4 14 4 14 0' ),
		'cog'    => array( 'M4 7h9M19 7h1M4 17h1M11 17h9', 'M16 4.5v5M8 14.5v5' ),
		'box'    => array( 'M4 8l8-4 8 4v9l-8 4-8-4z M4 8l8 4 8-4', 'M12 12v9' ),
		'queue'  => array( 'M9 6h11M9 12h11M9 18h11', 'M4 6h1M4 12h1M4 18h1' ),
		'clock'  => array( 'M5 5v5h5 M5.5 10a8 8 0 1 1-.5 4', 'M12 8v4l3 2' ),
		'alert'  => array( 'M12 4l9 16H3z', 'M12 10v4M12 17h.01' ),
		'check'  => array( 'M4 12l5 5L20 6', '' ),
		'undo'   => array( 'M9 14L4 9l5-5 M4 9h10a6 6 0 0 1 0 12h-3', '' ),
		'eye'    => array( 'M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z', 'M12 10a2 2 0 1 0 .01 0' ),
		'shield' => array( 'M12 3l8 3v6c0 5-4 8-8 9-4-1-8-4-8-9V6z', 'M8.5 12l2.5 2.5 4.5-5' ),
		'trash'  => array( 'M5 7h14M9 7V4h6v3M7 7l1 13h8l1-13', 'M10 11v5M14 11v5' ),
		'bot'    => array( 'M5 8h14v11H5z M12 8V4', 'M9 13h.01M15 13h.01M9 16h6' ),
		'pulse'  => array( 'M3 12h4l3-8 4 16 2.5-8', 'M16.5 12H21' ),
		'wrench' => array( 'M14 6a5 5 0 0 1 6 6l-3-1-2 2 1 3a5 5 0 0 1-6-6L4 4', 'M4 20l6-6' ),
		'swap'   => array( 'M4 8h14l-4-4', 'M20 16H6l4 4' ),
		'mail'   => array( 'M3 6h18v12H3z', 'M3 7l9 6 9-6' ),
		'net'    => array( 'M12 4v5M5 20v-4h14v4M12 9v7', 'M10 4h4M3 20h4M17 20h4' ),
		'up'     => array( 'M12 20V5M6 11l6-6 6 6', '' ),
		'down'   => array( 'M12 4v15M6 13l6 6 6-6', '' ),
	);

	/**
	 * Lines of the symbol, in a square of 256: an F whose middle bar is the arrow of the way back.
	 */
	const MARK = array( 'M66 46H222L208 96H118V210H66Z', 'M124 143L168 106V125H208L199 161H168V180Z' );

	/**
	 * An icon. It never says anything alone: the text is next to it.
	 *
	 * @param string $name Name.
	 * @return string HTML.
	 */
	public static function icon( $name ) {
		if ( ! isset( self::ICONS[ $name ] ) ) {
			return '';
		}
		list( $line, $back ) = self::ICONS[ $name ];
		return '<svg class="fr-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24" width="20" height="20"><path d="' . esc_attr( $line ) . '"></path>' . ( '' === $back ? '' : '<path class="fr-icon-back" d="' . esc_attr( $back ) . '"></path>' ) . '</svg>';
	}

	/**
	 * The symbol of the plugin.
	 *
	 * @return string HTML.
	 */
	public static function mark() {
		return '<svg class="fr-mark" aria-hidden="true" focusable="false" viewBox="0 0 256 256" width="28" height="28"><g transform="translate(16 0) skewX(-7)"><path d="' . esc_attr( self::MARK[0] ) . '"></path><path class="fr-mark-back" d="' . esc_attr( self::MARK[1] ) . '"></path></g></svg>';
	}

	/**
	 * Symbol for the menu, in one color: WordPress paints it with the color scheme of the user.
	 *
	 * @return string Address.
	 */
	public static function menu_icon() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="28 28 200 200"><g transform="translate(16 0) skewX(-7)"><path fill="black" d="' . self::MARK[0] . '"/><path fill="black" d="' . self::MARK[1] . '"/></g></svg>';
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- The way WordPress takes an SVG in the menu.
		return 'data:image/svg+xml;base64,' . base64_encode( $svg );
	}

	/**
	 * An icon in a square.
	 *
	 * @param string $icon Icon.
	 * @param string $kind Kind: info, ok, undo, bad or plain.
	 * @return string HTML.
	 */
	public static function tile( $icon, $kind = 'info' ) {
		return '<span class="fr-tile fr-is-' . esc_attr( $kind ) . '">' . self::icon( $icon ) . '</span>';
	}

	/**
	 * A label.
	 *
	 * @param string $text Text.
	 * @param string $kind Kind: info, ok, undo, bad or plain.
	 * @param string $icon Icon.
	 * @return string HTML.
	 */
	public static function tag( $text, $kind = 'plain', $icon = '' ) {
		return '<span class="fr-tag fr-is-' . esc_attr( $kind ) . '">' . self::icon( $icon ) . '<span>' . esc_html( $text ) . '</span></span>';
	}

	/**
	 * Ring with the days left to undo.
	 *
	 * @param int $days  Days left.
	 * @param int $total Days there were.
	 * @return string HTML.
	 */
	public static function ring( $days, $total ) {
		$turn = 163.4;
		$part = $turn * min( 1, max( 0, $days ) / max( 1, $total ) );
		/* translators: %d: number of days. */
		$label = sprintf( _n( '%d day to undo', '%d days to undo', $days, 'facilitated-routines' ), $days );
		return '<svg class="fr-ring" role="img" aria-label="' . esc_attr( $label ) . '" focusable="false" viewBox="0 0 64 64" width="64" height="64"><circle class="fr-ring-track" cx="32" cy="32" r="26"></circle><circle class="fr-ring-left" cx="32" cy="32" r="26" stroke-dasharray="' . esc_attr( number_format( $part, 1, '.', '' ) . ' ' . $turn ) . '" transform="rotate(-90 32 32)"></circle><text x="32" y="38" text-anchor="middle">' . (int) $days . '</text></svg>';
	}

	/**
	 * Title with its highlight. A translation with a loose "%", or without one of the marks, must not break the screen.
	 *
	 * @param string $text Translated text, with %1$s and %2$s around the highlight.
	 * @return string HTML.
	 */
	public static function highlight( $text ) {
		$html  = esc_html( $text );
		$right = 1 === preg_match( '/^(?:(?!%[12]\$s).)*%1\$s(?:(?!%[12]\$s).)+%2\$s(?:(?!%[12]\$s).)*$/s', $html );
		return str_replace( array( '%1$s', '%2$s', '%%' ), $right ? array( '<em>', '</em>', '%' ) : array( '', '', '%' ), $html );
	}

	/**
	 * Seal of the way back, in the header. Only where there is one.
	 *
	 * @param string $picture HTML of the ring or of the icon.
	 * @param string $title   Title.
	 * @param string $note    Note.
	 * @return string HTML.
	 */
	public static function seal( $picture, $title, $note ) {
		return '<div class="fr-seal">' . $picture . '<p><span>' . esc_html__( 'Way back', 'facilitated-routines' ) . '</span> <strong>' . esc_html( $title ) . '</strong> <span>' . esc_html( $note ) . '</span></p></div>';
	}

	/**
	 * Header of a screen.
	 *
	 * @param string                                                 $title HTML of the title, already escaped.
	 * @param string                                                 $about What the screen does.
	 * @param string                                                 $seal  HTML of the seal.
	 * @param array<int, array{url: string, text: string, on: bool}> $tabs  Pages of the section.
	 * @param string                                                 $links HTML of the links, already escaped.
	 * @return void
	 */
	public static function header( $title, $about = '', $seal = '', array $tabs = array(), $links = '' ) {
		echo '<div class="fr-hero' . ( $tabs ? ' fr-has-nav' : '' ) . '"><div class="fr-hero-row"><div class="fr-hero-text"><p class="fr-brand">' . self::mark() . '<span>Facilitated Routines</span></p><h1>' . $title . '</h1>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The title is escaped by who calls; the symbol has only fixed lines.
		if ( '' !== $about ) {
			echo '<p class="fr-hero-about">' . esc_html( $about ) . '</p>';
		}
		echo $links . '</div>' . $seal . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in seal() and by who calls.
		if ( $tabs ) {
			echo '<nav class="fr-nav" aria-label="' . esc_attr__( 'Pages of this section', 'facilitated-routines' ) . '">';
			foreach ( $tabs as $tab ) {
				echo '<a href="' . esc_url( $tab['url'] ) . '" class="fr-nav-tab"' . ( $tab['on'] ? ' aria-current="page"' : '' ) . '>' . esc_html( $tab['text'] ) . '</a>';
			}
			echo '</nav>';
		}
		echo '</div>';
	}

	/**
	 * The steps, and where the person is.
	 *
	 * @param int  $current Step, from 1; 5 when all are done.
	 * @param bool $back    Whether there is a way back.
	 * @return void
	 */
	public static function steps( $current, $back = true ) {
		$steps = array(
			array( __( 'Simulate', 'facilitated-routines' ), 'eye' ),
			array( __( 'Check', 'facilitated-routines' ), 'queue' ),
			array( __( 'Confirm', 'facilitated-routines' ), 'check' ),
		);
		if ( $back ) {
			$steps[] = array( __( 'Undo', 'facilitated-routines' ), 'undo' );
		}
		echo '<ol class="fr-steps">';
		foreach ( $steps as $index => $step ) {
			$number = $index + 1;
			$class  = $number === $current ? 'fr-step-now' : 'fr-step-next';
			if ( $number < $current ) {
				$class = 'fr-step-done';
			} elseif ( 4 === $number ) {
				$class .= ' fr-step-back';
			}
			echo '<li class="' . esc_attr( $class ) . '"' . ( $number === $current ? ' aria-current="step"' : '' ) . '>' . self::icon( $number < $current ? 'check' : $step[1] ) . '<span>' . esc_html( $step[0] ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed lines.
			echo ( $number < $current ? '<span class="screen-reader-text">: ' . esc_html__( 'Done', 'facilitated-routines' ) . '</span>' : '' ) . '</li>';
		}
		echo '</ol>';
	}

	/**
	 * Opens a card, with its title.
	 *
	 * @param string $id    Id of the card; the title has the same, with "-title".
	 * @param string $title Title.
	 * @param string $about What it is.
	 * @param string $icon  Icon.
	 * @param string $kind  Kind of the icon.
	 * @return void
	 */
	public static function card( $id, $title, $about = '', $icon = '', $kind = 'info' ) {
		echo '<section id="' . esc_attr( $id ) . '" class="fr-section" aria-labelledby="' . esc_attr( $id ) . '-title"><div class="fr-routine-head">' . ( '' === $icon ? '' : self::tile( $icon, $kind ) ) . '<div><h2 id="' . esc_attr( $id ) . '-title">' . esc_html( $title ) . '</h2>' . ( '' === $about ? '' : '<p>' . esc_html( $about ) . '</p>' ) . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed lines.
	}

	/**
	 * Closes a card.
	 *
	 * @return void
	 */
	public static function card_end() {
		echo '</section>';
	}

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
	 * @param string                    $look   Class of the button.
	 * @return void
	 */
	public static function button( $action, array $fields, $text, $about = '', $ask = '', $look = '' ) {
		self::form( $action, $fields, '', $ask );
		echo '<button type="submit" class="' . esc_attr( trim( 'button ' . $look ) ) . '">' . esc_html( $text ) . ( '' === $about ? '' : '<span class="screen-reader-text">: ' . esc_html( $about ) . '</span>' ) . '</button></form>';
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
		echo '<div class="fr-progress" data-fr-run="' . esc_attr( $route ) . '" data-fr-wait="' . esc_attr__( 'The routines run in parts, in WP-Cron, when someone opens the site.', 'facilitated-routines' ) . '"><progress aria-label="' . esc_attr__( 'Progress', 'facilitated-routines' ) . '"' . ( $total ? ' max="' . (int) $total . '" value="' . (int) min( $done, $total ) . '"' : '' ) . '></progress> <span class="fr-progress-text" role="status">' . esc_html( $text ) . '</span></div>';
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
