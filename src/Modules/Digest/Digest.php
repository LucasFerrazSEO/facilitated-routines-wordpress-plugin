<?php
/**
 * Weekly summary by e-mail.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Digest;

use FacilitatedRoutines\Modules\Media\Stored;
use FacilitatedRoutines\Security\Capabilities;
use FacilitatedRoutines\Security\Privacy;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Nobody receives it until asking for it, and each person asks only for the address of the own account.
 * The message is plain text, without images nor tracking, and its link turns it off.
 */
class Digest {

	const OPTION = 'faciro_digest_'; // One option for each person: nobody writes over the choice of another.
	const JOB    = 'digest';
	const DAYS   = 7;

	/**
	 * Turns it on for a person.
	 *
	 * @param int $user_id User.
	 * @return true|\WP_Error
	 */
	public static function subscribe( $user_id ) {
		if ( ! self::may( $user_id ) ) {
			return new \WP_Error( 'faciro_forbidden', __( 'Unauthorized', 'facilitated-routines' ), array( 'status' => 403 ) );
		}
		if ( ! self::person( $user_id ) ) {
			update_option(
				self::OPTION . $user_id,
				array(
					'key'   => bin2hex( random_bytes( 20 ) ),
					'since' => time(),
					'last'  => 0,
				),
				false
			);
		}
		return true;
	}

	/**
	 * Turns it off for a person.
	 *
	 * @param int $user_id User.
	 * @return bool Whether it was on.
	 */
	public static function unsubscribe( $user_id ) {
		$was = null !== self::person( $user_id );
		delete_option( self::OPTION . (int) $user_id );
		return $was;
	}

	/**
	 * Whether it is on for a person.
	 *
	 * @param int $user_id User.
	 * @return bool
	 */
	public static function is_on( $user_id ) {
		return null !== self::person( $user_id );
	}

	/**
	 * Who may receive it: who manages the plugin and the site.
	 *
	 * @param int $user_id User.
	 * @return bool
	 */
	public static function may( $user_id ) {
		return Capabilities::allows( $user_id, Capabilities::MANAGE, array( 'manage_options' ) );
	}

	/**
	 * How often it runs.
	 *
	 * @return string
	 */
	public static function every() {
		return self::people() ? 'weekly' : 'off';
	}

	/**
	 * Address that turns it off.
	 *
	 * @param int $user_id User.
	 * @return string
	 */
	public static function link( $user_id ) {
		$person = self::person( $user_id );
		return $person ? add_query_arg( 'faciro_unsubscribe', $user_id . '-' . $person['key'], home_url( '/' ) ) : '';
	}

	/**
	 * Answers the link with a button, and the button and the one-click of the e-mail program (RFC 8058) by turning it off.
	 * No login: the key is the permission. What opens the links of a message to examine them turns nothing off.
	 *
	 * @return void
	 */
	public static function answer() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- The key of the link is what is checked.
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
		$sent   = isset( $_GET['faciro_unsubscribe'] ) && is_string( $_GET['faciro_unsubscribe'] ) ? sanitize_text_field( wp_unslash( $_GET['faciro_unsubscribe'] ) ) : '';
		// phpcs:enable
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Name that the cache plugins read.
		}
		$person = preg_match( '/^(\d{1,19})-([a-f0-9]{40})$/', $sent, $match ) ? self::person( (int) $match[1] ) : null;
		$fine   = $person && hash_equals( $person['key'], $match[2] );
		nocache_headers();
		header( 'Referrer-Policy: no-referrer' );
		if ( $fine && 'POST' !== $method ) {
			wp_die(
				'<form method="post" action="' . esc_url( self::link( (int) $match[1] ) ) . '"><p>' . esc_html__( 'Stop receiving the weekly summary of Facilitated Routines from this site?', 'facilitated-routines' ) . '</p><p><button class="button">' . esc_html__( 'Stop receiving', 'facilitated-routines' ) . '</button></p></form>',
				esc_html__( 'Summary by e-mail', 'facilitated-routines' ),
				array( 'response' => 200 )
			);
		}
		if ( $fine ) {
			self::unsubscribe( (int) $match[1] );
		}
		wp_die(
			esc_html( $fine ? __( 'Done. You will no longer receive the summary of Facilitated Routines from this site.', 'facilitated-routines' ) : __( 'This link is no longer valid. The summary may already be off; if you still receive it, turn it off in the Maintenance screen of the plugin.', 'facilitated-routines' ) ),
			esc_html__( 'Summary by e-mail', 'facilitated-routines' ),
			array( 'response' => $fine ? 200 : 400 )
		);
	}

	/**
	 * Sends to one person at a time.
	 *
	 * @param array<string, mixed> $job      Job.
	 * @param float                $deadline End of the time.
	 * @return array<string, mixed>
	 */
	public static function step( array $job, $deadline ) {
		$after  = isset( $job['state']['after'] ) ? (int) $job['state']['after'] : 0;
		$errors = $job['errors'];
		$done   = $job['done'];
		foreach ( self::people() as $user_id ) {
			if ( $user_id <= $after ) {
				continue;
			}
			if ( microtime( true ) >= $deadline ) {
				return array(
					'state'  => array( 'after' => $after ),
					'done'   => $done,
					'errors' => $errors,
				);
			}
			$after = $user_id;
			$sent  = self::send( $user_id );
			if ( null !== $sent ) {
				++$done;
				$errors += $sent ? 0 : 1;
			}
		}
		return array(
			'status' => 'done',
			'done'   => $done,
			'errors' => $errors,
		);
	}

	/**
	 * Sends to one person.
	 *
	 * @param int $user_id User.
	 * @return bool|null Null when there was nothing to send.
	 */
	public static function send( $user_id ) {
		$user = get_userdata( $user_id );
		if ( ! $user || ! self::may( $user_id ) || ! is_email( $user->user_email ) ) {
			// Who left or lost the permission stops receiving.
			self::unsubscribe( $user_id );
			return null;
		}
		// A queue that runs twice does not send twice.
		$person = self::person( $user_id );
		if ( ! $person || time() - $person['last'] < ( self::DAYS - 1 ) * DAY_IN_SECONDS ) {
			return null;
		}
		$locale = switch_to_user_locale( $user_id );
		try {
			$lines = Summary::lines( self::DAYS );
			if ( ! $lines ) {
				return null;
			}
			$link = self::link( $user_id );
			// Marked before: a message lost is better than a message repeated.
			if ( '' === $link || ! self::mark( $user_id, $person ) ) {
				return null;
			}
			$site = wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );
			/* translators: %s: name of the site. */
			$subject = sprintf( __( '[%s] Weekly summary of Facilitated Routines', 'facilitated-routines' ), $site );
			/* translators: 1: number of days, 2: address of the site. */
			$text  = sprintf( __( 'Last %1$d days of %2$s:', 'facilitated-routines' ), self::DAYS, home_url( '/' ) ) . "\n\n- " . implode( "\n- ", $lines ) . "\n\n" . admin_url( 'admin.php?page=facilitated-routines-maintenance' ) . "\n\n";
			$text .= __( 'You receive this because you turned it on. To stop, open this link:', 'facilitated-routines' ) . "\n" . $link . "\n";
			return (bool) wp_mail( $user->user_email, $subject, $text, array( 'Content-Type: text/plain; charset=UTF-8', 'List-Unsubscribe: <' . $link . '>', 'List-Unsubscribe-Post: List-Unsubscribe=One-Click' ) );
		} finally {
			if ( $locale ) {
				restore_previous_locale();
			}
		}
	}

	/**
	 * Filter of the exporters of personal data.
	 *
	 * @param mixed $known Exporters.
	 * @return array<string, mixed>
	 */
	public static function exporters( $known ) {
		$known                                = is_array( $known ) ? $known : array();
		$known['facilitated-routines-digest'] = array(
			'exporter_friendly_name' => __( 'Facilitated Routines: summary by e-mail', 'facilitated-routines' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $known;
	}

	/**
	 * Filter of the erasers of personal data.
	 *
	 * @param mixed $known Erasers.
	 * @return array<string, mixed>
	 */
	public static function erasers( $known ) {
		$known                                = is_array( $known ) ? $known : array();
		$known['facilitated-routines-digest'] = array(
			'eraser_friendly_name' => __( 'Facilitated Routines: summary by e-mail', 'facilitated-routines' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $known;
	}

	/**
	 * Exports.
	 *
	 * @param string $email E-mail.
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public static function export( $email ) {
		$user   = get_user_by( 'email', $email );
		$person = $user ? self::person( $user->ID ) : null;
		$data   = array();
		if ( $user && $person ) {
			$data[] = array(
				'group_id'    => 'facilitated-routines-digest',
				'group_label' => __( 'Summary by e-mail of Facilitated Routines', 'facilitated-routines' ),
				'item_id'     => 'faciro-digest-' . $user->ID,
				'data'        => array(
					array(
						'name'  => __( 'Turned on at (UTC)', 'facilitated-routines' ),
						'value' => gmdate( 'Y-m-d H:i:s', $person['since'] ),
					),
					array(
						'name'  => __( 'Last one sent at (UTC)', 'facilitated-routines' ),
						'value' => $person['last'] ? gmdate( 'Y-m-d H:i:s', $person['last'] ) : '',
					),
				),
			);
		}
		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * Erases, in every site of the network.
	 *
	 * @param string $email E-mail.
	 * @param int    $page  Page.
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
	 */
	public static function erase( $email, $page = 1 ) {
		$user  = get_user_by( 'email', $email );
		$count = 0;
		$done  = ! $user || Privacy::in_each_site(
			$page,
			static function () use ( $user, &$count ) {
				$count += self::unsubscribe( $user->ID ) ? 1 : 0;
			}
		);
		return array(
			'items_removed'  => $count > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => $done,
		);
	}

	/**
	 * Text suggested for the privacy policy.
	 *
	 * @return void
	 */
	public static function policy() {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content(
				__( 'Facilitated Routines: maintenance', 'facilitated-routines' ),
				'<p>' . esc_html__( 'When an administrator turns on the summary by e-mail, the site keeps that choice, its date and the date of the last message until it is turned off. When the database cleanup deletes posts of the trash or old revisions, their text and custom fields stay in the history for the days set in the plugin, so that the deletion can be undone. Comments are not copied.', 'facilitated-routines' ) . '</p>'
			);
		}
	}

	/**
	 * Who turned it on.
	 *
	 * @return int[]
	 */
	private static function people() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Names of the options of the plugin, by index.
		$names = (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( self::OPTION ) . '%' ) );
		$out   = array();
		foreach ( $names as $name ) {
			$user_id = (int) substr( (string) $name, strlen( self::OPTION ) );
			if ( $user_id > 0 && self::person( $user_id ) ) {
				$out[] = $user_id;
			}
		}
		sort( $out );
		return $out;
	}

	/**
	 * The choice of a person, or null.
	 *
	 * @param int $user_id User.
	 * @return array{key: string, since: int, last: int}|null
	 */
	private static function person( $user_id ) {
		$row = $user_id > 0 ? get_option( self::OPTION . (int) $user_id, null ) : null;
		if ( ! is_array( $row ) || ! isset( $row['key'], $row['since'], $row['last'] ) || ! is_string( $row['key'] ) || ! preg_match( '/^[a-f0-9]{40}$/', $row['key'] ) ) {
			return null;
		}
		return array(
			'key'   => $row['key'],
			'since' => (int) $row['since'],
			'last'  => (int) $row['last'],
		);
	}

	/**
	 * Marks the sending, only if the choice is still the one that was read: who turned it off meanwhile does not return.
	 *
	 * @param int                                       $user_id User.
	 * @param array{key: string, since: int, last: int} $person  Choice read.
	 * @return bool
	 */
	private static function mark( $user_id, array $person ) {
		global $wpdb;
		$name = self::OPTION . $user_id;
		$now  = array( 'last' => time() ) + $person;
		ksort( $now );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The condition and the change must be one statement.
		$stored = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
		$row    = is_string( $stored ) ? Stored::read( $stored ) : null;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The same.
		$done = is_array( $row ) && isset( $row['key'] ) && $person['key'] === $row['key'] && 1 === (int) $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", maybe_serialize( $now ), $name, $stored ) );
		wp_cache_delete( $name, 'options' );
		return $done;
	}
}
