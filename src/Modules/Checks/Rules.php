<?php
/**
 * The checks themselves.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Checks;

use FacilitatedRoutines\Modules\Links\Url;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Receives what was read and says what was found, always with the proof. What was not read is never said to be good.
 */
class Rules {

	const SHORT_SNIPPET = 160;
	const LITTLE_TEXT   = 250;
	const IMAGE_WIDTH   = 1200;

	/**
	 * Questions about other addresses.
	 *
	 * @var Probe
	 */
	private $probe;

	/**
	 * The robots.txt, or null when it could not be read.
	 *
	 * @var RobotsTxt|null
	 */
	private $robots;

	/**
	 * Whether the site allows search engines.
	 *
	 * @var bool
	 */
	private $public;

	/**
	 * Codes that could not be decided in the last page: they are neither found nor resolved.
	 *
	 * @var string[]
	 */
	private $unknown = array();

	/**
	 * What is the same for all pages.
	 *
	 * @param Probe          $probe     Questions.
	 * @param RobotsTxt|null $robots    The robots.txt.
	 * @param bool           $is_public Whether the site allows search engines.
	 */
	public function __construct( Probe $probe, $robots, $is_public ) {
		$this->probe  = $probe;
		$this->robots = $robots;
		$this->public = $is_public;
	}

	/**
	 * Codes that could not be decided in the last page.
	 *
	 * @return string[]
	 */
	public function unknown() {
		return $this->unknown;
	}

	/**
	 * Everything found in a page.
	 *
	 * @param array<string, mixed> $page Page of PageReader, with kind, object_id and singular.
	 * @return array<string, string> Proof of each code.
	 */
	public function run( array $page ) {
		$this->unknown = null === $this->robots ? array( 'I03', 'I04' ) : array();
		if ( ! is_array( $page['facts'] ) ) {
			return array();
		}
		$noindex = Directives::saying( $page['facts']['robots'], 'noindex' );
		$out     = $this->index( $page, $noindex );
		if ( ! $noindex ) {
			// Who asked to stay out of the results has no title nor text to correct there.
			$out += $this->canonical( $page ) + $this->snippet( $page['facts'] ) + $this->image( $page['facts'] );
		}
		$out += $this->structure( $page );
		foreach ( Catalog::more() as $code => $check ) {
			try {
				$proof = call_user_func( $check['callback'], $page );
			} catch ( \Throwable $error ) {
				$this->unknown[] = $code;
				continue;
			}
			if ( is_string( $proof ) && '' !== $proof ) {
				$out[ $code ] = $proof;
			}
		}
		return $out;
	}

	/**
	 * What keeps the page out of the results.
	 *
	 * @param array<string, mixed> $page    Page.
	 * @param string[]             $noindex Who says noindex.
	 * @return array<string, string>
	 */
	private function index( array $page, array $noindex ) {
		$out     = array();
		$blocked = array();
		foreach ( null === $this->robots ? array() : Directives::AGENTS as $agent ) {
			$rule = $this->robots->blocks( $agent, $page['url'] );
			if ( '' !== $rule ) {
				$blocked[] = $agent . ': Disallow: ' . $rule;
			}
		}
		if ( $blocked && $noindex ) {
			$out['I04'] = implode( ' | ', array_merge( $blocked, $noindex ) );
		} elseif ( $blocked ) {
			$out['I03'] = implode( ' | ', $blocked );
		} elseif ( $noindex && $this->public && ! self::is_private( $page ) ) {
			$out[ empty( $page['archive'] ) ? 'I01' : 'I01.archive' ] = implode( ' | ', $noindex );
		}
		$conflict = Directives::conflict( $page['facts']['robots'] );
		if ( $conflict ) {
			$out['I06'] = implode( ' | ', $conflict );
		}
		return $out;
	}

	/**
	 * Whether the page is one that shops keep out of the results on purpose.
	 *
	 * @param array<string, mixed> $page Page.
	 * @return bool
	 */
	private static function is_private( array $page ) {
		if ( 'post' !== $page['kind'] || ! $page['object_id'] ) {
			return false;
		}
		foreach ( array( 'woocommerce_cart_page_id', 'woocommerce_checkout_page_id', 'woocommerce_myaccount_page_id' ) as $option ) {
			if ( (int) get_option( $option, 0 ) === (int) $page['object_id'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The canonical.
	 *
	 * @param array<string, mixed> $page Page.
	 * @return array<string, string>
	 */
	private function canonical( array $page ) {
		$found = $page['facts']['canonicals'];
		if ( ! $found ) {
			// WordPress only writes it in posts and pages: in the other ones its absence is the normal.
			return empty( $page['singular'] ) ? array() : array( 'I05.missing' => $page['url'] );
		}
		if ( count( $found ) > 1 ) {
			return array( 'I05.many' => implode( ' | ', array_slice( $found, 0, 4 ) ) );
		}
		$target = $found[0];
		if ( rawurldecode( $target ) === rawurldecode( $page['url'] ) ) {
			return array();
		}
		if ( ! Url::is_internal( $target ) ) {
			return array( 'I05.foreign' => $target );
		}
		list( $status, $location ) = $this->probe->status( $target );
		if ( Probe::is_unknown( $status ) ) {
			array_push( $this->unknown, 'I05.broken', 'I05.other' );
			return array();
		}
		if ( $status >= 300 ) {
			return array( 'I05.broken' => $target . ' (' . $status . ( '' === $location ? '' : ' ' . $location ) . ')' );
		}
		return 200 === $status && PageReader::bare( $target ) !== PageReader::bare( $page['url'] ) ? array( 'I05.other' => $target ) : array();
	}

	/**
	 * What may be shown in the results.
	 *
	 * @param array<string, mixed> $facts Facts.
	 * @return array<string, string>
	 */
	private function snippet( array $facts ) {
		$out   = array();
		$limit = Directives::snippet( $facts['robots'] );
		if ( null !== $limit && 0 === $limit['limit'] ) {
			$out['S01'] = $limit['text'];
		} elseif ( null !== $limit && $limit['limit'] < self::SHORT_SNIPPET ) {
			$out['S02.short'] = $limit['text'];
		}
		if ( $facts['hidden'] ) {
			$out['S02.marked'] = implode( ' | ', array_slice( $facts['hidden'], 0, 3 ) );
		}
		foreach ( array(
			'S03' => array( $facts['title'], PixelWidth::TITLE_SIZE, PixelWidth::TITLE_LIMIT ),
			'S04' => array( $facts['description'], PixelWidth::DESCRIPTION_SIZE, PixelWidth::DESCRIPTION_LIMIT ),
		) as $code => $text ) {
			if ( null === $text[0] || '' === $text[0] ) {
				$out[ $code . '.missing' ] = 'S03' === $code ? '<title>' : '<meta name="description">';
				continue;
			}
			$width = PixelWidth::of( $text[0], $text[1] );
			if ( null !== $width && $width > $text[2] ) {
				$out[ $code . '.wide' ] = (int) round( $width ) . ' px > ' . $text[2] . ' px: ' . $text[0];
			}
		}
		return $out;
	}

	/**
	 * The image of sharing.
	 *
	 * @param array<string, mixed> $facts Facts.
	 * @return array<string, string>
	 */
	private function image( array $facts ) {
		if ( '' === $facts['image'] ) {
			return array( 'S05.missing' => '<meta property="og:image">' );
		}
		$width = $this->probe->width( $facts['image'], $facts['image_width'] );
		if ( false === $width ) {
			array_push( $this->unknown, 'S05.broken', 'S05.small' );
			return array();
		}
		if ( 0 === $width ) {
			return array( 'S05.broken' => $facts['image'] );
		}
		return null !== $width && $width < self::IMAGE_WIDTH ? array( 'S05.small' => $width . ' px < ' . self::IMAGE_WIDTH . ' px: ' . $facts['image'] ) : array();
	}

	/**
	 * How the page is made.
	 *
	 * @param array<string, mixed> $page Page.
	 * @return array<string, string>
	 */
	private function structure( array $page ) {
		$facts = $page['facts'];
		$out   = self::headings( $facts['headings'] );
		if ( empty( $page['archive'] ) && $facts['text'] < self::LITTLE_TEXT && $facts['scripts'] ) {
			$out['E02'] = $facts['text'] . ' < ' . self::LITTLE_TEXT . ', script[src]: ' . $facts['scripts'];
		}
		if ( $facts['unsized'] ) {
			$out['E03.size'] = $facts['unsized'] . ' <img>: ' . $facts['unsized_first'];
		}
		if ( '' === $facts['lang'] ) {
			$out['E03.lang'] = '<html>';
		}
		return $out;
	}

	/**
	 * Order of the headings.
	 *
	 * @param array<int, array{0: int, 1: string}> $headings Level and text.
	 * @return array<string, string>
	 */
	public static function headings( array $headings ) {
		$out    = array();
		$first  = array();
		$jumps  = array();
		$empty  = array();
		$before = 0;
		foreach ( $headings as $heading ) {
			list( $level, $text ) = $heading;
			if ( 1 === $level ) {
				$first[] = $text;
			}
			if ( '' === $text ) {
				$empty[] = 'H' . $level;
			}
			if ( $before && $level - $before > 1 ) {
				$jumps[] = 'H' . $before . ' > H' . $level . ': ' . $text;
			}
			$before = $level;
		}
		if ( ! $first ) {
			$out['E01.missing'] = $headings ? 'H' . $headings[0][0] . ': ' . $headings[0][1] : '<h1>';
		} elseif ( count( $first ) > 1 ) {
			$out['E01.many'] = count( $first ) . ' <h1>: ' . implode( ' | ', array_slice( $first, 0, 3 ) );
		}
		if ( $jumps ) {
			$out['E01.jump'] = implode( ' | ', array_slice( $jumps, 0, 3 ) );
		}
		if ( $empty ) {
			$out['E01.empty'] = implode( ', ', array_slice( $empty, 0, 10 ) );
		}
		return $out;
	}
}
