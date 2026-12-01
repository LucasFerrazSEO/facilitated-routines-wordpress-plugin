<?php
/**
 * Requests an address and says in which state it is.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Links;

use FacilitatedRoutines\Security\SafeHttp;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * HEAD first, GET to confirm anything that is not a success. Redirects are followed here, so every
 * hop goes through the address policy. A host that limits or does not answer is left alone in the same run.
 */
class Checker {

	const OK            = 'ok';
	const NOT_FOUND     = 'not_found';
	const GONE          = 'gone';
	const DNS           = 'dns';
	const INVALID       = 'invalid';
	const DNS_TEMPORARY = 'dns_temporary';
	const CONNECTION    = 'connection';
	const TLS           = 'tls';
	const TIMEOUT       = 'timeout';
	const BLOCKED       = 'blocked';
	const RATE_LIMITED  = 'rate_limited';
	const CLIENT_ERROR  = 'client_error';
	const SERVER_ERROR  = 'server_error';
	const REDIRECTS     = 'redirects';
	const UNSAFE        = 'unsafe';
	const UNSUPPORTED   = 'unsupported';

	const MAX_REDIRECTS   = 5;
	const REQUEST_SECONDS = 6;
	const URL_SECONDS     = 12;
	const MAX_BYTES       = 16384;
	const HOST_PAUSE      = 0.2;
	const MAX_REMEMBERED  = 300;

	/**
	 * Address policy.
	 *
	 * @var AddressPolicy
	 */
	private $policy;

	/**
	 * State by address hash.
	 *
	 * @var array<string,string>
	 */
	private $known = array();

	/**
	 * Hosts to be left alone, with the state of their addresses.
	 *
	 * @var array<string,string>
	 */
	private $resting = array();

	/**
	 * Requests without an answer, by host.
	 *
	 * @var array<string,int>
	 */
	private $silent = array();

	/**
	 * Host of the last hop.
	 *
	 * @var string
	 */
	private $last_host = '';

	/**
	 * Time of the last request by host.
	 *
	 * @var array<string,float>
	 */
	private $last_request = array();

	/**
	 * Starts a run, or continues one.
	 *
	 * @param AddressPolicy|null  $policy Address policy.
	 * @param array<string,mixed> $memory Value returned by memory() in the previous batch.
	 */
	public function __construct( $policy = null, $memory = array() ) {
		$this->policy = $policy ? $policy : new AddressPolicy();
		foreach ( array( 'known', 'resting', 'silent' ) as $part ) {
			if ( isset( $memory[ $part ] ) && is_array( $memory[ $part ] ) ) {
				$this->$part = $memory[ $part ];
			}
		}
	}

	/**
	 * What the next batch needs, limited in size.
	 *
	 * @return array<string,array<string,int|string>>
	 */
	public function memory() {
		return array(
			'known'   => array_slice( $this->known, - self::MAX_REMEMBERED, null, true ),
			'resting' => array_slice( $this->resting, - self::MAX_REMEMBERED, null, true ),
			'silent'  => array_slice( $this->silent, - self::MAX_REMEMBERED, null, true ),
		);
	}

	/**
	 * States that mean a broken address.
	 *
	 * @param string $state State.
	 * @return bool
	 */
	public static function is_broken( $state ) {
		return in_array( $state, array( self::NOT_FOUND, self::GONE, self::DNS, self::INVALID ), true );
	}

	/**
	 * States answered by the server itself, the only ones that allow an automatic removal.
	 *
	 * @param string $state State.
	 * @return bool
	 */
	public static function is_confirmed_missing( $state ) {
		return self::NOT_FOUND === $state || self::GONE === $state;
	}

	/**
	 * State of an absolute address.
	 *
	 * @param string $url Absolute address.
	 * @return string
	 */
	public function check( $url ) {
		$key = substr( md5( $url ), 0, 12 );
		if ( ! isset( $this->known[ $key ] ) ) {
			$this->known[ $key ] = $this->request_state( $url );
		}
		return $this->known[ $key ];
	}

	/**
	 * HEAD, then GET when HEAD is not conclusive.
	 *
	 * @param string $url Absolute address.
	 * @return string
	 */
	private function request_state( $url ) {
		$host = Url::host( $url );
		if ( isset( $this->resting[ $host ] ) ) {
			return $this->resting[ $host ];
		}
		$deadline = microtime( true ) + self::URL_SECONDS;
		$state    = $this->follow( 'HEAD', $url, $deadline );
		$final    = array( self::OK, self::DNS, self::DNS_TEMPORARY, self::INVALID, self::UNSAFE, self::UNSUPPORTED, self::RATE_LIMITED, self::REDIRECTS );
		if ( ! in_array( $state, $final, true ) ) {
			$state = $this->follow( 'GET', $url, $deadline );
		}
		$this->rest( $state );
		return $state;
	}

	/**
	 * Leaves alone the host of the last hop: at once when it asks for it or has no address, and
	 * after two silences otherwise.
	 *
	 * @param string $state State.
	 * @return void
	 */
	private function rest( $state ) {
		$host = $this->last_host;
		if ( in_array( $state, array( self::TIMEOUT, self::CONNECTION ), true ) ) {
			$this->silent[ $host ] = isset( $this->silent[ $host ] ) ? $this->silent[ $host ] + 1 : 1;
			if ( $this->silent[ $host ] < 2 ) {
				return;
			}
		} elseif ( ! in_array( $state, array( self::RATE_LIMITED, self::DNS, self::DNS_TEMPORARY ), true ) ) {
			return;
		}
		$this->resting[ $host ] = $state;
	}

	/**
	 * Follows the redirects of one method.
	 *
	 * @param string $method   HEAD or GET.
	 * @param string $url      Absolute address.
	 * @param float  $deadline Time limit of the address.
	 * @return string
	 */
	private function follow( $method, $url, $deadline ) {
		$cookies = array();
		for ( $hop = 0; $hop <= self::MAX_REDIRECTS; $hop++ ) {
			$this->last_host = Url::host( $url );

			$examined = $this->policy->examine( $url );
			if ( '' !== $examined['reason'] ) {
				return $examined['reason'];
			}
			$seconds = min( self::REQUEST_SECONDS, (int) floor( $deadline - microtime( true ) ) );
			if ( $seconds < 1 ) {
				return self::TIMEOUT;
			}
			$answer = $this->send( $method, $url, $seconds, $examined['pin'], $cookies );
			if ( '' !== $answer['error'] ) {
				return $answer['error'];
			}
			if ( $answer['code'] < 300 || $answer['code'] >= 400 || '' === $answer['location'] ) {
				return $this->state_of_code( $answer['code'], $answer['challenge'] );
			}
			$target = Url::clean( $answer['location'] );
			if ( '' === $target ) {
				return $this->state_of_code( $answer['code'], $answer['challenge'] );
			}
			if ( 'special' === Url::kind( $target ) && '#' !== $target[0] ) {
				return self::UNSUPPORTED;
			}
			$next    = Url::absolute( $target, $url );
			$cookies = Url::host( $next ) === Url::host( $url ) ? array_merge( $cookies, $answer['cookies'] ) : array();
			$url     = $next;
		}
		return self::REDIRECTS;
	}

	/**
	 * One request, without redirects, to the address already examined.
	 *
	 * @param string            $method  HEAD or GET.
	 * @param string            $url     Absolute address.
	 * @param int               $seconds Time limit.
	 * @param string            $pin     Host, port and addresses of the connection.
	 * @param \WP_Http_Cookie[] $cookies Cookies received in the previous hops.
	 * @return array{error:string,code:int,location:string,challenge:bool,cookies:\WP_Http_Cookie[]}
	 */
	private function send( $method, $url, $seconds, $pin, $cookies ) {
		$this->pause( Url::host( $url ) );
		$arguments = array(
			'timeout'    => $seconds,
			'user-agent' => 'FacilitatedRoutines/' . FACIRO_VERSION . '; ' . home_url(),
			'headers'    => array( 'Accept' => '*/*' ),
		);
		if ( 'GET' === $method ) {
			$arguments['headers']['Range'] = 'bytes=0-1023';
		}
		$sent                                    = SafeHttp::send( $method, $url, $pin, self::MAX_BYTES, $this->filtered( $arguments, $method, $url ) + array( 'cookies' => $cookies ) );
		$response                                = $sent['response'];
		$cut                                     = $sent['cut'];
		$location                                = $sent['location'];
		$this->last_request[ Url::host( $url ) ] = microtime( true );

		$answer = array(
			'error'     => '',
			'code'      => $cut,
			'location'  => $location,
			'challenge' => false,
			'cookies'   => array(),
		);
		if ( ! is_wp_error( $response ) ) {
			$location            = wp_remote_retrieve_header( $response, 'location' );
			$answer['code']      = (int) wp_remote_retrieve_response_code( $response );
			$answer['location']  = is_array( $location ) ? (string) end( $location ) : (string) $location;
			$answer['challenge'] = '' !== wp_remote_retrieve_header( $response, 'cf-mitigated' );
			$answer['cookies']   = wp_remote_retrieve_cookies( $response );
		} elseif ( ! $cut ) {
			$answer['error'] = $this->state_of_error( $response );
		}
		return $answer;
	}

	/**
	 * Arguments after the public filter. Only the time (never longer), the agent and the headers can change.
	 *
	 * @param array{timeout:int, user-agent:string, headers:array<string, string>} $arguments Arguments.
	 * @param string                                                               $method    HEAD or GET.
	 * @param string                                                               $url       Address.
	 * @return array<string, mixed>
	 */
	private function filtered( array $arguments, $method, $url ) {
		/**
		 * Request that checks a link or an image.
		 *
		 * @since 2.7.0
		 *
		 * @param array  $arguments timeout, user-agent and headers. Anything else is ignored.
		 * @param string $method    HEAD or GET.
		 * @param string $url       Address.
		 */
		$changed = apply_filters( 'faciro_link_check_args', $arguments, $method, $url );
		if ( ! is_array( $changed ) ) {
			return $arguments;
		}
		if ( isset( $changed['timeout'] ) && is_numeric( $changed['timeout'] ) ) {
			$arguments['timeout'] = max( 1, min( $arguments['timeout'], (int) $changed['timeout'] ) );
		}
		if ( isset( $changed['user-agent'] ) && is_string( $changed['user-agent'] ) && ! preg_match( '/[\r\n]/', $changed['user-agent'] ) ) {
			$arguments['user-agent'] = $changed['user-agent'];
		}
		if ( isset( $changed['headers'] ) && is_array( $changed['headers'] ) ) {
			$arguments['headers'] = array();
			foreach ( $changed['headers'] as $name => $value ) {
				if ( is_string( $name ) && is_scalar( $value ) && preg_match( '/^[A-Za-z0-9-]+$/', $name ) && ! preg_match( '/[\r\n]/', (string) $value ) && 'host' !== strtolower( $name ) ) {
					$arguments['headers'][ $name ] = (string) $value;
				}
			}
		}
		return $arguments;
	}

	/**
	 * Waits between two requests to the same host.
	 *
	 * @param string $host Host.
	 * @return void
	 */
	private function pause( $host ) {
		if ( isset( $this->last_request[ $host ] ) ) {
			$wait = self::HOST_PAUSE - ( microtime( true ) - $this->last_request[ $host ] );
			if ( $wait > 0 ) {
				usleep( (int) ( $wait * 1000000 ) );
			}
		}
	}

	/**
	 * State of an HTTP status.
	 *
	 * @param int  $code      Status.
	 * @param bool $challenge Whether the answer is a bot challenge.
	 * @return string
	 */
	private function state_of_code( $code, $challenge ) {
		if ( $challenge ) {
			return self::BLOCKED;
		}
		$exact = array(
			401 => self::BLOCKED,
			403 => self::BLOCKED,
			404 => self::NOT_FOUND,
			407 => self::BLOCKED,
			408 => self::TIMEOUT,
			410 => self::GONE,
			416 => self::OK,
			429 => self::RATE_LIMITED,
			451 => self::BLOCKED,
			999 => self::BLOCKED,
		);
		if ( isset( $exact[ $code ] ) ) {
			return $exact[ $code ];
		}
		if ( $code >= 200 && $code < 400 ) {
			return self::OK;
		}
		return $code >= 500 && $code < 600 ? self::SERVER_ERROR : self::CLIENT_ERROR;
	}

	/**
	 * State of a request without an answer.
	 *
	 * @param \WP_Error $error Error of the HTTP API.
	 * @return string
	 */
	private function state_of_error( $error ) {
		$message = $error->get_error_message();
		if ( 'http_request_not_executed' === $error->get_error_code() || 'http_failure' === $error->get_error_code() ) {
			return self::UNSUPPORTED;
		}
		if ( preg_match( '/cURL error (\d+)/', $message, $match ) ) {
			$curl = (int) $match[1];
			if ( 28 === $curl ) {
				return self::TIMEOUT;
			}
			if ( 6 === $curl ) {
				return self::DNS_TEMPORARY;
			}
			return in_array( $curl, array( 35, 51, 53, 54, 58, 59, 60, 64, 66, 77, 80, 82, 83, 90, 91 ), true ) ? self::TLS : self::CONNECTION;
		}
		// WordPress refuses the address before connecting: the text is translated, the code is not its own.
		if ( __( 'A valid URL was not provided.' ) === $message || __( 'User has blocked requests through HTTP.' ) === $message ) { // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- Text of WordPress itself.
			return self::UNSUPPORTED;
		}
		return false !== stripos( $message, 'timed out' ) ? self::TIMEOUT : self::CONNECTION;
	}
}
