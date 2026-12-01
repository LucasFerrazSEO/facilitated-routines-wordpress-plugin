<?php
/**
 * Requests to addresses that came from the content or from a person.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One request, without following redirects, limited in time and size, with the certificate checked
 * and tied to the IP that was examined. Who calls decides about each redirect.
 */
class SafeHttp {

	/**
	 * Sends.
	 *
	 * @param string               $method    HEAD or GET.
	 * @param string               $url       Address already examined.
	 * @param string               $pin       Host, port and IP examined, in the format of cURL; empty to not tie.
	 * @param int                  $max_bytes Limit of the body.
	 * @param array<string, mixed> $arguments Arguments of the WordPress HTTP API.
	 * @return array{response: array<string, mixed>|\WP_Error, cut: int, location: string} "cut" is the status of a transfer ended at the limit.
	 */
	public static function send( $method, $url, $pin, $max_bytes, array $arguments ) {
		$cut      = 0;
		$location = '';
		$tied     = false;
		$prepare  = static function ( $handle ) use ( $pin, $method, $max_bytes, &$cut, &$location, &$tied ) {
			$tied = true;
			// phpcs:disable WordPress.WP.AlternativeFunctions.curl_curl_setopt,WordPress.WP.AlternativeFunctions.curl_curl_getinfo -- The handle of the WordPress HTTP API, which has no option for these two.
			if ( '' !== $pin ) {
				// Depending on its version, cURL looks a host up with or without the final dot.
				curl_setopt( $handle, CURLOPT_RESOLVE, array_values( array_unique( array( $pin, (string) preg_replace( '/^([^:]+)\.:/', '$1:', $pin ) ) ) ) );
			}
			if ( 'GET' === $method ) {
				// The body is not used: the transfer ends at the limit, and the status is kept.
				// Refusing the body in the write function would make WordPress ask again.
				curl_setopt( $handle, CURLOPT_NOPROGRESS, false );
				curl_setopt(
					$handle,
					CURLOPT_PROGRESSFUNCTION,
					static function ( $connection, $expected, $received ) use ( $max_bytes, &$cut, &$location ) {
						if ( $received <= $max_bytes ) {
							return 0;
						}
						$cut      = (int) curl_getinfo( $connection, CURLINFO_RESPONSE_CODE );
						$location = (string) curl_getinfo( $connection, CURLINFO_REDIRECT_URL );
						return 1;
					}
				);
			}
			// phpcs:enable
		};

		// What protects the site is not up to who calls.
		$arguments['redirection']         = 0;
		$arguments['sslverify']           = true;
		$arguments['limit_response_size'] = $max_bytes;
		$arguments['stream']              = false;
		$arguments['reject_unsafe_urls']  = true;
		unset( $arguments['filename'], $arguments['blocking'], $arguments['method'] );

		// WordPress refuses a host without IPv4, whatever it is. One that was examined, and only when the connection is sure
		// to go to the IP examined, does without that check.
		$function = 'HEAD' === $method ? 'wp_safe_remote_head' : 'wp_safe_remote_get';
		if ( self::is_only_v6( $pin ) && \WpOrg\Requests\Transport\Curl::test( array( \WpOrg\Requests\Capability::SSL => true ) ) && ! ( new \WP_HTTP_Proxy() )->is_enabled() ) {
			$arguments['reject_unsafe_urls'] = false;
			$function                        = 'HEAD' === $method ? 'wp_remote_head' : 'wp_remote_get';
		}
		add_action( 'http_api_curl', $prepare, PHP_INT_MAX );
		$response = call_user_func( $function, $url, $arguments );
		remove_action( 'http_api_curl', $prepare, PHP_INT_MAX );
		if ( ! $tied && ! $arguments['reject_unsafe_urls'] && ! is_wp_error( $response ) ) {
			$response = new \WP_Error( 'http_request_not_executed', __( 'A valid URL was not provided.' ) ); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- Text of WordPress itself.
		}

		return array(
			'response' => $response,
			'cut'      => $cut,
			'location' => $location,
		);
	}

	/**
	 * Whether every IP examined is IPv6.
	 *
	 * @param string $pin Host, port and IP.
	 * @return bool
	 */
	private static function is_only_v6( $pin ) {
		$parts = explode( ':', $pin, 3 );
		foreach ( isset( $parts[2] ) ? explode( ',', $parts[2] ) : array( '' ) as $address ) {
			if ( ! filter_var( $address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
				return false;
			}
		}
		return true;
	}
}
