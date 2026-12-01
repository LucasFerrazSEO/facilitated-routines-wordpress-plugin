<?php
/**
 * Tells AI agents from people sent by AI sites.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Bots;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Agents are matched by the exact token of the user agent and people by the
 * exact host of the referrer, never by a piece of text.
 */
class Detector {

	/** Address in the list published by the operator. */
	const VERIFIED = 'verified';
	/** Address out of the list packaged with the plugin. */
	const UNLISTED = 'unlisted';
	/** The operator publishes no list. */
	const NO_LIST = 'nolist';
	/** The site does not see the address of the visitor (proxy, CDN or internal network). */
	const HIDDEN = 'hidden';

	/**
	 * Classifies a request.
	 *
	 * @param array<string, mixed> $request Keys ua, referer, utm, ip (memory only) and proxied.
	 * @return array{type:string, platform:string, agent:string, verified:string, host:string}|null
	 */
	public static function detect( array $request ) {
		$ua  = self::text( $request, 'ua' );
		$bot = self::bot( $ua );
		if ( $bot ) {
			return array(
				'type'     => 'bot',
				'platform' => $bot['platform'],
				'agent'    => $bot['token'],
				'verified' => self::verify( self::text( $request, 'ip' ), $bot['ranges'], ! empty( $request['proxied'] ) ),
				'host'     => '',
			);
		}
		if ( ! self::is_browser( $ua ) ) {
			return null;
		}
		$referer = self::text( $request, 'referer' );
		$person  = self::person( $referer );
		if ( ! $person && '' === $referer ) {
			$person = self::person( 'https://' . self::text( $request, 'utm' ) . '/' );
		}
		return $person ? array(
			'type'     => 'human',
			'platform' => $person[0],
			'agent'    => '',
			'verified' => '',
			'host'     => $person[1],
		) : null;
	}

	/**
	 * Agent named by the user agent, the first one in the text.
	 *
	 * @param string $ua User agent.
	 * @return array{token:string, platform:string, ranges:string|string[]}|null
	 */
	private static function bot( $ua ) {
		if ( '' === $ua ) {
			return null;
		}
		$ua    = (string) preg_replace( '~https?://[^\s;,)]*~i', ' ', $ua ); // The address of a page is not a name.
		$found = null;
		$first = PHP_INT_MAX;
		foreach ( Signatures::bots() as $token => $bot ) {
			if ( false === stripos( $ua, $token ) || ! preg_match( '/(?<![A-Za-z0-9_.@-])' . preg_quote( $token, '/' ) . '(?![A-Za-z0-9_@-]|\.[A-Za-z])/i', $ua, $match, PREG_OFFSET_CAPTURE ) ) {
				continue;
			}
			if ( $match[0][1] < $first ) {
				$first = $match[0][1];
				$found = array(
					'token'    => $token,
					'platform' => $bot['platform'],
					'ranges'   => $bot['ranges'],
				);
			}
		}
		return $found;
	}

	/**
	 * Whether the user agent is of a browser used by people.
	 *
	 * @param string $ua User agent.
	 * @return bool
	 */
	private static function is_browser( $ua ) {
		return 0 === strncmp( $ua, 'Mozilla/5.0 (', 13 ) && ! preg_match( '/(?<!cu)bot\b|bots?\/|crawl|spider|scrap|headless|lighthouse|preview|compatible;|python|curl|wget|httpclient|java\/|phantomjs|puppeteer|playwright/i', $ua );
	}

	/**
	 * Platform and host of a referrer.
	 *
	 * @param string $referer Referrer.
	 * @return string[]|null
	 */
	private static function person( $referer ) {
		$parts = wp_parse_url( $referer );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['scheme'] ) || isset( $parts['user'] ) ) {
			return null;
		}
		$host   = strtolower( $parts['host'] );
		$scheme = strtolower( $parts['scheme'] );
		if ( 'android-app' === $scheme ) {
			$apps = Signatures::apps();
			return isset( $apps[ $host ] ) ? array( $apps[ $host ], $host ) : null;
		}
		if ( 'http' !== $scheme && 'https' !== $scheme ) {
			return null;
		}
		$name  = 0 === strncmp( $host, 'www.', 4 ) ? substr( $host, 4 ) : $host;
		$hosts = Signatures::hosts();
		if ( isset( $hosts[ $name ] ) ) {
			return array( $hosts[ $name ], $host );
		}
		if ( 'bing.com' === $name && preg_match( '~^/chat(/|$)~', isset( $parts['path'] ) ? $parts['path'] : '' ) ) {
			return array( 'copilot', $host );
		}
		return null;
	}

	/**
	 * Compares the address with the list of the operator.
	 *
	 * @param string          $ip      Address.
	 * @param string|string[] $ranges  File or blocks.
	 * @param bool            $proxied Whether the request came through a proxy.
	 * @return string
	 */
	private static function verify( $ip, $ranges, $proxied ) {
		$list = is_array( $ranges ) ? $ranges : self::packaged( $ranges )['prefixes'];
		if ( ! $list ) {
			return self::NO_LIST;
		}
		if ( is_array( $ranges ) ? Addresses::in_list( $ip, $list ) : Addresses::in_packaged( $ip, $list ) ) {
			return self::VERIFIED;
		}
		return $proxied || ! Addresses::is_public( $ip ) ? self::HIDDEN : self::UNLISTED;
	}

	/**
	 * Packaged list.
	 *
	 * @param string $name File in ranges/.
	 * @return array{source:string, published:string, checked:string, prefixes:string[]}
	 */
	public static function packaged( $name ) {
		$file = __DIR__ . '/ranges/' . $name . '.php';
		$data = '' !== $name && is_readable( $file ) ? include $file : array();
		return array_merge(
			array(
				'source'    => '',
				'published' => '',
				'checked'   => '',
				'prefixes'  => array(),
			),
			is_array( $data ) ? $data : array()
		);
	}

	/**
	 * Text of the request.
	 *
	 * @param array<string, mixed> $request Request.
	 * @param string               $key     Key.
	 * @return string
	 */
	private static function text( array $request, $key ) {
		return isset( $request[ $key ] ) && is_string( $request[ $key ] ) ? substr( $request[ $key ], 0, 2000 ) : '';
	}
}
