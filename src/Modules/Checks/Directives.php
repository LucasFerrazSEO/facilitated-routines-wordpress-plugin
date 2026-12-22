<?php
/**
 * Directives of robots: the ones in the page and the ones in the header.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Checks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Each row is what one tag or one header says, to which crawler. A crawler adds up everything said to all
 * and to itself, and the most restrictive rule wins.
 */
class Directives {

	const AGENTS = array( 'googlebot', 'bingbot' );

	/**
	 * Rules that take a value after a colon: they are not the name of a crawler.
	 */
	const VALUED = array( 'unavailable_after', 'max-snippet', 'max-image-preview', 'max-video-preview' );

	/**
	 * Row of a meta tag, or null when it is not about robots.
	 *
	 * @param string $name    Attribute name.
	 * @param string $content Attribute content.
	 * @return array{source: string, agent: string, rules: string[], text: string}|null
	 */
	public static function meta( $name, $content ) {
		$name = strtolower( trim( $name ) );
		if ( 'robots' !== $name && ! in_array( $name, self::AGENTS, true ) ) {
			return null;
		}
		return array(
			'source' => 'meta',
			'agent'  => 'robots' === $name ? '' : $name,
			'rules'  => self::rules( $content ),
			'text'   => '<meta name="' . $name . '" content="' . self::short( $content ) . '">',
		);
	}

	/**
	 * Rows of a header X-Robots-Tag. What is said to other crawlers is left out.
	 *
	 * @param string $value Header.
	 * @return array<int, array{source: string, agent: string, rules: string[], text: string}>
	 */
	public static function header( $value ) {
		$agent = '';
		$parts = array();
		foreach ( explode( ',', $value ) as $part ) {
			if ( preg_match( '/^\s*([a-z0-9_-]+)\s*:\s*(.*)$/i', $part, $match ) && ! in_array( strtolower( $match[1] ), self::VALUED, true ) ) {
				$agent = strtolower( $match[1] );
				$part  = $match[2];
			}
			$parts[ $agent ][] = $part;
		}
		$rows = array();
		foreach ( $parts as $agent => $rules ) {
			$agent = (string) $agent;
			if ( '' === $agent || in_array( $agent, self::AGENTS, true ) ) {
				$rows[] = array(
					'source' => 'header',
					'agent'  => $agent,
					'rules'  => self::rules( implode( ',', $rules ) ),
					'text'   => 'X-Robots-Tag: ' . self::short( $value ),
				);
			}
		}
		return $rows;
	}

	/**
	 * Texts of the rows that say a rule to a crawler of AGENTS.
	 *
	 * @param array<int, array<string, mixed>> $rows Rows.
	 * @param string                           $rule Rule.
	 * @return string[]
	 */
	public static function saying( array $rows, $rule ) {
		$out = array();
		foreach ( $rows as $row ) {
			if ( in_array( $rule, $row['rules'], true ) ) {
				$out[] = (string) $row['text'];
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Characters that may be shown to who searches, and who says so. Null when there is no limit.
	 *
	 * @param array<int, array<string, mixed>> $rows Rows.
	 * @return array{limit: int, text: string}|null
	 */
	public static function snippet( array $rows ) {
		$found = null;
		foreach ( $rows as $row ) {
			foreach ( $row['rules'] as $rule ) {
				$limit = 'nosnippet' === $rule ? 0 : ( preg_match( '/^max-snippet:(\d+)$/', $rule, $match ) ? (int) $match[1] : -1 );
				if ( $limit >= 0 && ( null === $found || $limit < $found['limit'] ) ) {
					$found = array(
						'limit' => $limit,
						'text'  => (string) $row['text'],
					);
				}
			}
		}
		return $found;
	}

	/**
	 * Rows that say the opposite of each other to the same crawler: index and noindex, both written.
	 *
	 * @param array<int, array<string, mixed>> $rows Rows.
	 * @return string[]
	 */
	public static function conflict( array $rows ) {
		foreach ( self::AGENTS as $agent ) {
			$own = array_filter(
				$rows,
				static function ( $row ) use ( $agent ) {
					return '' === $row['agent'] || $agent === $row['agent'];
				}
			);
			$no  = self::saying( $own, 'noindex' );
			$yes = array_diff( self::saying( $own, 'index' ), $no );
			if ( $no && $yes ) {
				return array( reset( $yes ), $no[0] );
			}
		}
		return array();
	}

	/**
	 * Rules of a list, in one way of writing. "none" and "all" become what they mean.
	 *
	 * @param string $content List.
	 * @return string[]
	 */
	private static function rules( $content ) {
		$content = (string) preg_replace( '/\s*:\s*/', ':', strtolower( $content ) );
		$rules   = (array) preg_split( '/[,\s]+/', $content, -1, PREG_SPLIT_NO_EMPTY );
		if ( in_array( 'none', $rules, true ) ) {
			$rules[] = 'noindex';
			$rules[] = 'nofollow';
		}
		if ( in_array( 'all', $rules, true ) ) {
			$rules[] = 'index';
		}
		return array_values( array_unique( array_map( 'strval', $rules ) ) );
	}

	/**
	 * The beginning of a text.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function short( $text ) {
		return PageReader::text( trim( $text ), 160 );
	}
}
