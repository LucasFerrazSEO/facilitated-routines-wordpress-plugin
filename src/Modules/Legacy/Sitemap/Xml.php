<?php
/**
 * XML of the sitemap.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Legacy\Sitemap;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every value is escaped once, here.
 */
class Xml {

	const HEAD = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";

	/**
	 * Index.
	 *
	 * @param array<int, array{loc:string, time:int}> $pages Pages.
	 * @return string
	 */
	public static function index( array $pages ) {
		$xml = self::HEAD . '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
		foreach ( $pages as $item ) {
			$xml .= "  <sitemap>\n" . self::tag( 'loc', self::address( $item['loc'] ), 4 ) . self::date( $item['time'] ) . "  </sitemap>\n";
		}
		return $xml . '</sitemapindex>';
	}

	/**
	 * Page.
	 *
	 * @param array<int, array<string, mixed>> $entries Entries.
	 * @param bool                             $news    Whether it is of news.
	 * @return string
	 */
	public static function page( array $entries, $news ) {
		$images = (bool) array_filter( array_column( $entries, 'image' ) );
		$xml    = self::HEAD . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"';
		$xml   .= $news ? ' xmlns:news="http://www.google.com/schemas/sitemap-news/0.9"' : '';
		$xml   .= $images ? ' xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"' : '';
		$xml   .= ">\n";
		foreach ( $entries as $entry ) {
			$xml .= "  <url>\n" . self::tag( 'loc', self::address( $entry['loc'] ), 4 ) . self::date( $entry['time'] );
			if ( ! empty( $entry['priority'] ) ) {
				$xml .= self::tag( 'priority', $entry['priority'], 4 );
			}
			if ( ! empty( $entry['news'] ) ) {
				$xml .= "    <news:news>\n      <news:publication>\n" . self::tag( 'news:name', self::publication(), 8 ) . self::tag( 'news:language', self::language(), 8 ) . "      </news:publication>\n";
				$xml .= self::tag( 'news:publication_date', $entry['news']['date'], 6 ) . self::tag( 'news:title', $entry['news']['title'], 6 ) . "    </news:news>\n";
			}
			if ( ! empty( $entry['image'] ) ) {
				$xml .= "    <image:image>\n" . self::tag( 'image:loc', self::address( $entry['image']['loc'] ), 6 );
				$xml .= '' === $entry['image']['caption'] ? '' : self::tag( 'image:caption', $entry['image']['caption'], 6 );
				$xml .= '' === $entry['image']['title'] ? '' : self::tag( 'image:title', $entry['image']['title'], 6 );
				$xml .= "    </image:image>\n";
			}
			$xml .= "  </url>\n";
		}
		return $xml . '</urlset>';
	}

	/**
	 * Tag with text.
	 *
	 * @param string $name Name.
	 * @param string $text Text.
	 * @param int    $pad  Indentation.
	 * @return string
	 */
	private static function tag( $name, $text, $pad ) {
		return str_repeat( ' ', $pad ) . '<' . $name . '>' . htmlspecialchars( $text, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8' ) . '</' . $name . ">\n";
	}

	/**
	 * Date of the last change, when known.
	 *
	 * @param int $time Time.
	 * @return string
	 */
	private static function date( $time ) {
		return $time ? self::tag( 'lastmod', gmdate( 'c', $time ), 4 ) : '';
	}

	/**
	 * Address without HTML entities.
	 *
	 * @param string $url Address.
	 * @return string
	 */
	private static function address( $url ) {
		return esc_url_raw( $url );
	}

	/**
	 * Name of the publication.
	 *
	 * @return string
	 */
	private static function publication() {
		return html_entity_decode( get_bloginfo( 'name', 'raw' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * Language, as Google News asks: ISO 639, except for Chinese.
	 *
	 * @return string
	 */
	private static function language() {
		$locale = strtolower( str_replace( '_', '-', get_locale() ) );
		if ( 0 === strncmp( $locale, 'zh', 2 ) ) {
			return preg_match( '/^zh-(tw|hk|mo|hant)/', $locale ) ? 'zh-tw' : 'zh-cn';
		}
		$parts = explode( '-', $locale );
		return preg_match( '/^[a-z]{2,3}$/', $parts[0] ) ? $parts[0] : 'en';
	}
}
