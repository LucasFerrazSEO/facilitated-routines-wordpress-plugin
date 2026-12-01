<?php
/**
 * Check of an address against published blocks.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Bots;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Works in memory only: no address is stored, sent or looked up.
 */
class Addresses {

	/**
	 * Whether the address belongs to one of the blocks.
	 *
	 * @param string   $ip     Address.
	 * @param string[] $blocks CIDR blocks or single addresses.
	 * @return bool
	 */
	public static function in_list( $ip, array $blocks ) {
		$address = self::pack( $ip );
		if ( '' === $address ) {
			return false;
		}
		foreach ( $blocks as $block ) {
			$parts = explode( '/', (string) $block, 2 );
			$net   = self::pack( $parts[0] );
			if ( '' === $net || strlen( $net ) !== strlen( $address ) ) {
				continue;
			}
			$size = strlen( $net ) * 8;
			if ( isset( $parts[1] ) ) {
				if ( ! preg_match( '/^\d{1,3}$/', $parts[1] ) || (int) $parts[1] > $size ) {
					continue;
				}
				$size = (int) $parts[1];
			}
			$bytes = intdiv( $size, 8 );
			$bits  = $size % 8;
			if ( 0 !== strncmp( $address, $net, $bytes ) ) {
				continue;
			}
			if ( 0 === $bits || ( ord( $address[ $bytes ] ) >> ( 8 - $bits ) ) === ( ord( $net[ $bytes ] ) >> ( 8 - $bits ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Same question to a packaged list, where every block is written in its shortest form: instead of
	 * reading each block, looks for the blocks that could have the address.
	 *
	 * @param string   $ip     Address.
	 * @param string[] $blocks CIDR blocks.
	 * @return bool
	 */
	public static function in_packaged( $ip, array $blocks ) {
		$address = self::pack( $ip );
		$known   = array_flip( $blocks );
		for ( $size = strlen( $address ) * 8; $size > 0; $size-- ) {
			if ( isset( $known[ inet_ntop( $address ) . '/' . $size ] ) ) {
				return true;
			}
			$byte             = intdiv( $size - 1, 8 );
			$address[ $byte ] = chr( ord( $address[ $byte ] ) & ~ ( 1 << ( 7 - ( $size - 1 ) % 8 ) ) );
		}
		return false;
	}

	/**
	 * Whether the address is one that exists on the internet.
	 *
	 * @param string $ip Address.
	 * @return bool
	 */
	public static function is_public( $ip ) {
		$address = self::pack( $ip );
		if ( '' === $address ) {
			return false;
		}
		if ( 4 === strlen( $address ) && 100 === ord( $address[0] ) && 64 === ( ord( $address[1] ) & 192 ) ) {
			return false; // Shared space, 100.64.0.0/10.
		}
		return false !== filter_var( inet_ntop( $address ), FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
	}

	/**
	 * Binary form. IPv4 written as IPv6 becomes IPv4.
	 *
	 * @param string $ip Address.
	 * @return string Empty when it is not an address.
	 */
	private static function pack( $ip ) {
		if ( false === filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return '';
		}
		$address = inet_pton( $ip );
		if ( false === $address ) {
			return '';
		}
		if ( 16 === strlen( $address ) && 0 === strncmp( $address, "\0\0\0\0\0\0\0\0\0\0\xff\xff", 12 ) ) {
			return substr( $address, 12 );
		}
		return $address;
	}
}
