<?php
/**
 * Which addresses the checker may request.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Links;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Only public addresses, in IPv4 and IPv6, on the ports WordPress allows. The answer carries
 * the resolved addresses, so the connection goes to the same ones that were examined.
 */
class AddressPolicy {

	/**
	 * Names in the query of what does something when it is opened, in WordPress and in shops.
	 */
	const ACTIONS = array( 'action', 'action2', '_wpnonce', 'doing_wp_cron', 'add-to-cart', 'remove_item', 'undo_item', 'empty-cart', 'empty_cart', 'order_again', 'cancel_order', 'pay_for_order', 'apply_coupon', 'remove_coupon', 'wc-ajax', 'wc-api', 'add_to_wishlist', 'remove_from_wishlist', 'edd_action', 'faciro_unsubscribe' );

	/**
	 * Addresses by host, kept during the run.
	 *
	 * @var array<string,string[]|null>
	 */
	private $resolved = array();

	/**
	 * Examines an absolute address.
	 *
	 * @param string $url Absolute address.
	 * @return array{reason:string,pin:string} An empty reason means it may be requested.
	 */
	public function examine( $url ) {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['scheme'] ) ) {
			return $this->answer( 'invalid' );
		}
		if ( strlen( $parts['host'] ) > 253 ) {
			return $this->answer( 'invalid' );
		}
		$scheme = strtolower( $parts['scheme'] );
		$host   = strtolower( $parts['host'] );
		$port   = isset( $parts['port'] ) ? (int) $parts['port'] : 0;
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return $this->answer( 'unsupported' );
		}

		$home      = wp_parse_url( home_url() );
		$same_host = isset( $home['host'] ) && strtolower( $home['host'] ) === $host;
		if ( $port && ! ( $same_host && isset( $home['port'] ) && (int) $home['port'] === $port ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress hook.
			$ports = apply_filters( 'http_allowed_safe_ports', array( 80, 443, 8080 ), $host, $url );
			if ( ! is_array( $ports ) || ! in_array( $port, $ports, true ) ) {
				return $this->answer( 'unsupported' );
			}
		}
		if ( Url::is_internal( $url ) && self::acts( $parts ) ) {
			return $this->answer( 'unsupported' );
		}
		if ( $same_host ) {
			return $this->answer( '' );
		}
		if ( '[' === $host[0] ) {
			return $this->answer( self::is_public( trim( $host, '[]' ) ) ? 'unsupported' : 'unsafe' );
		}
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress hook, for sites that allow an internal host.
		if ( apply_filters( 'http_request_host_is_external', false, $host, $url ) ) {
			return $this->answer( '' );
		}

		$addresses = $this->addresses( $host );
		if ( null === $addresses ) {
			return $this->answer( 'dns_temporary' );
		}
		if ( ! $addresses ) {
			return $this->answer( 'dns' );
		}
		foreach ( $addresses as $address ) {
			if ( ! self::is_public( $address ) ) {
				return $this->answer( 'unsafe' );
			}
		}
		if ( ! $port ) {
			$port = 'https' === $scheme ? 443 : 80;
		}
		return $this->answer( '', $host . ':' . $port . ':' . implode( ',', $addresses ) );
	}

	/**
	 * Whether opening an address of this site would do something: a check only looks.
	 *
	 * @param array<string, int|string> $parts Address.
	 * @return bool
	 */
	private static function acts( array $parts ) {
		if ( isset( $parts['path'] ) && preg_match( '#/(?:wp-admin(?:/|$)|wp-cron\.php)#i', rawurldecode( (string) $parts['path'] ) ) ) {
			return true;
		}
		foreach ( explode( '&', isset( $parts['query'] ) ? (string) $parts['query'] : '' ) as $pair ) {
			if ( in_array( explode( '[', trim( urldecode( explode( '=', $pair )[0] ) ) )[0], self::ACTIONS, true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Tells whether an IP address is reachable from the public internet.
	 *
	 * @param string $address IPv4 or IPv6 address.
	 * @return bool
	 */
	public static function is_public( $address ) {
		if ( ! filter_var( $address, FILTER_VALIDATE_IP ) ) {
			return false;
		}
		$bytes = (string) inet_pton( $address );
		if ( 4 === strlen( $bytes ) ) {
			return self::is_public_v4( $bytes );
		}
		// IPv4 inside IPv6: mapped (::ffff:0:0/96) and translated by the network (64:ff9b::/96).
		$prefix = substr( $bytes, 0, 12 );
		if ( str_repeat( "\0", 10 ) . "\xff\xff" === $prefix || "\x00\x64\xff\x9b" . str_repeat( "\0", 8 ) === $prefix ) {
			return self::is_public_v4( substr( $bytes, 12 ) );
		}
		// Global unicast is 2000::/3; these are the special ranges inside it.
		if ( 0x20 !== ( ord( $bytes[0] ) & 0xe0 ) ) {
			return false;
		}
		foreach ( array( '2001::/23', '2001:db8::/32', '2002::/16', '3fff::/20' ) as $range ) {
			if ( self::in_range( $bytes, $range ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Same check for an IPv4 address in binary.
	 *
	 * @param string $bytes Four bytes.
	 * @return bool
	 */
	private static function is_public_v4( $bytes ) {
		$ranges = array(
			'0.0.0.0/8',
			'10.0.0.0/8',
			'100.64.0.0/10',
			'127.0.0.0/8',
			'169.254.0.0/16',
			'172.16.0.0/12',
			'192.0.0.0/24',
			'192.0.2.0/24',
			'192.88.99.0/24',
			'192.168.0.0/16',
			'198.18.0.0/15',
			'198.51.100.0/24',
			'203.0.113.0/24',
			'224.0.0.0/3',
		);
		foreach ( $ranges as $range ) {
			if ( self::in_range( $bytes, $range ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Compares the leading bits.
	 *
	 * @param string $bytes Address in binary.
	 * @param string $range Range as network/bits.
	 * @return bool
	 */
	private static function in_range( $bytes, $range ) {
		list( $network, $bits ) = explode( '/', $range );
		$network                = (string) inet_pton( $network );
		$whole                  = intdiv( (int) $bits, 8 );
		$rest                   = (int) $bits % 8;
		if ( strlen( $network ) !== strlen( $bytes ) || substr( $network, 0, $whole ) !== substr( $bytes, 0, $whole ) ) {
			return false;
		}
		$mask = 0xff & ( 0xff << ( 8 - $rest ) );
		return 0 === $rest || ( ord( $network[ $whole ] ) & $mask ) === ( ord( $bytes[ $whole ] ) & $mask );
	}

	/**
	 * Every address of a host.
	 *
	 * @param string $host Host.
	 * @return string[]|null Empty when the name does not exist; null when the resolver did not answer.
	 */
	protected function addresses( $host ) {
		if ( ! array_key_exists( $host, $this->resolved ) ) {
			$found = $this->lookup( $host );
			// A second question before saying that the name does not exist.
			$this->resolved[ $host ] = array() === $found ? $this->lookup( $host ) : $found;
		}
		return $this->resolved[ $host ];
	}

	/**
	 * Asks the resolver.
	 *
	 * @param string $host Host.
	 * @return string[]|null
	 */
	protected function lookup( $host ) {
		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return array( $host );
		}
		$found   = array();
		$failed  = ! function_exists( 'dns_get_record' );
		$records = array();
		if ( ! $failed ) {
			// The warning of a resolver that does not answer is expected here.
			set_error_handler( '__return_true', E_WARNING ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Restored two lines below.
			$records = dns_get_record( rtrim( $host, '.' ) . '.', DNS_A | DNS_AAAA );
			restore_error_handler();
			$failed = ! is_array( $records );
		}
		foreach ( is_array( $records ) ? $records : array() as $record ) {
			$found[] = isset( $record['ipv6'] ) ? $record['ipv6'] : ( isset( $record['ip'] ) ? $record['ip'] : '' );
		}
		// The hosts file and numeric forms such as 2130706433 only appear here.
		$local = gethostbynamel( $host );
		$found = array_values( array_unique( array_filter( array_merge( is_array( $local ) ? $local : array(), $found ) ) ) );
		return ! $found && $failed ? null : $found;
	}

	/**
	 * Builds the answer.
	 *
	 * @param string $reason Reason, or an empty string.
	 * @param string $pin    Value for the connection, as host:port:addresses.
	 * @return array{reason:string,pin:string}
	 */
	private function answer( $reason, $pin = '' ) {
		return array(
			'reason' => $reason,
			'pin'    => $pin,
		);
	}
}
