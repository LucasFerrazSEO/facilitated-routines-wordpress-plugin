<?php
/**
 * What is checked in a page, with the level, the official source and where it is corrected.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Checks;

use FacilitatedRoutines\Health\Conflicts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sources read on 2026-12-22. There is no score: it would add up things of unknown weight.
 */
class Catalog {

	const BLOCKS   = 'blocks';
	const CONFLICT = 'conflict';
	const REVIEW   = 'review';
	const LEVELS   = array( self::BLOCKS, self::CONFLICT, self::REVIEW );

	const GOOGLE = 'https://developers.google.com/search/docs/';

	/**
	 * Codes: level, page of the source and where it is corrected.
	 */
	const CODES = array(
		'I01'         => array( self::BLOCKS, self::GOOGLE . 'crawling-indexing/block-indexing', 'seo' ),
		'I01.archive' => array( self::REVIEW, self::GOOGLE . 'crawling-indexing/block-indexing', 'seo' ),
		'I02'         => array( self::BLOCKS, 'https://developer.wordpress.org/reference/functions/wp_robots_noindex/', 'reading' ),
		'I03'         => array( self::BLOCKS, 'https://developers.google.com/crawling/docs/robots-txt/robots-txt-spec', 'robots' ),
		'I04'         => array( self::CONFLICT, self::GOOGLE . 'crawling-indexing/block-indexing', 'robots' ),
		'I05.missing' => array( self::REVIEW, self::GOOGLE . 'crawling-indexing/consolidate-duplicate-urls', 'seo' ),
		'I05.many'    => array( self::CONFLICT, self::GOOGLE . 'crawling-indexing/consolidate-duplicate-urls', 'seo' ),
		'I05.foreign' => array( self::CONFLICT, self::GOOGLE . 'crawling-indexing/consolidate-duplicate-urls', 'seo' ),
		'I05.broken'  => array( self::CONFLICT, self::GOOGLE . 'crawling-indexing/consolidate-duplicate-urls', 'seo' ),
		'I05.other'   => array( self::REVIEW, self::GOOGLE . 'crawling-indexing/consolidate-duplicate-urls', 'seo' ),
		'I06'         => array( self::CONFLICT, self::GOOGLE . 'crawling-indexing/robots-meta-tag', 'seo' ),
		'S01'         => array( self::BLOCKS, self::GOOGLE . 'crawling-indexing/robots-meta-tag', 'seo' ),
		'S02.short'   => array( self::REVIEW, self::GOOGLE . 'crawling-indexing/robots-meta-tag', 'seo' ),
		'S02.marked'  => array( self::REVIEW, self::GOOGLE . 'crawling-indexing/robots-meta-tag', 'content' ),
		'S03.missing' => array( self::REVIEW, self::GOOGLE . 'appearance/title-link', 'seo' ),
		'S03.same'    => array( self::REVIEW, self::GOOGLE . 'appearance/title-link', 'seo' ),
		'S03.wide'    => array( self::REVIEW, self::GOOGLE . 'appearance/title-link', 'seo' ),
		'S04.missing' => array( self::REVIEW, self::GOOGLE . 'appearance/snippet', 'seo' ),
		'S04.same'    => array( self::REVIEW, self::GOOGLE . 'appearance/snippet', 'seo' ),
		'S04.wide'    => array( self::REVIEW, self::GOOGLE . 'appearance/snippet', 'seo' ),
		'S05.missing' => array( self::REVIEW, self::GOOGLE . 'appearance/google-discover', 'seo' ),
		'S05.broken'  => array( self::REVIEW, self::GOOGLE . 'appearance/google-discover', 'seo' ),
		'S05.small'   => array( self::REVIEW, self::GOOGLE . 'appearance/google-discover', 'seo' ),
		'E01.missing' => array( self::REVIEW, 'https://www.w3.org/WAI/tutorials/page-structure/headings/', 'content' ),
		'E01.many'    => array( self::REVIEW, 'https://www.w3.org/WAI/tutorials/page-structure/headings/', 'content' ),
		'E01.jump'    => array( self::REVIEW, 'https://www.w3.org/WAI/tutorials/page-structure/headings/', 'content' ),
		'E01.empty'   => array( self::REVIEW, 'https://www.w3.org/WAI/tutorials/page-structure/headings/', 'content' ),
		'E02'         => array( self::REVIEW, self::GOOGLE . 'crawling-indexing/javascript/javascript-seo-basics', 'theme' ),
		'E03.size'    => array( self::REVIEW, 'https://web.dev/articles/optimize-cls', 'content' ),
		'E03.lang'    => array( self::REVIEW, 'https://www.w3.org/WAI/WCAG22/Understanding/language-of-page.html', 'theme' ),
	);

	/**
	 * Codes that depend on the other pages, and are only known at the end of a run.
	 */
	const COMPARED = array(
		'S03.same' => 'title_hash',
		'S04.same' => 'about_hash',
	);

	/**
	 * Checks of other plugins, by code.
	 *
	 * @return array<string, array{label: string, help: string, level: string, source: string, callback: callable}>
	 */
	public static function more() {
		/**
		 * More checks: code => label, level (blocks, conflict or review), callback and, if wanted, help and
		 * source (address). The callback receives the page (url, kind, object_id, status and facts) and returns
		 * the text of the proof, or an empty string when there is nothing to say.
		 *
		 * @since 2.9.0
		 *
		 * @param array<string, array<string, mixed>> $checks Checks.
		 */
		$more = apply_filters( 'faciro_checks', array() );
		$out  = array();
		foreach ( is_array( $more ) ? $more : array() as $code => $check ) {
			if ( ! is_string( $code ) || ! preg_match( '/^[a-z][a-z0-9_.-]{2,39}$/', $code ) || ! is_array( $check ) || ! isset( $check['label'], $check['level'], $check['callback'] ) ) {
				continue;
			}
			if ( ! is_string( $check['label'] ) || ! in_array( $check['level'], self::LEVELS, true ) || ! is_callable( $check['callback'] ) ) {
				continue;
			}
			$out[ $code ] = array(
				'label'    => $check['label'],
				'help'     => isset( $check['help'] ) && is_string( $check['help'] ) ? $check['help'] : '',
				'level'    => $check['level'],
				'source'   => isset( $check['source'] ) && is_string( $check['source'] ) ? $check['source'] : '',
				'callback' => $check['callback'],
			);
		}
		return $out;
	}

	/**
	 * What a code means, to show.
	 *
	 * @param string $code Code.
	 * @return array{label: string, help: string, source: string, where: string}
	 */
	public static function about( $code ) {
		if ( ! isset( self::CODES[ $code ] ) ) {
			$more = self::more();
			return array(
				'label'  => isset( $more[ $code ] ) ? $more[ $code ]['label'] : $code,
				'help'   => isset( $more[ $code ] ) ? $more[ $code ]['help'] : '',
				'source' => isset( $more[ $code ] ) ? $more[ $code ]['source'] : '',
				'where'  => '',
			);
		}
		$labels = self::labels();
		$helps  = self::helps();
		$check  = explode( '.', $code )[0];
		return array(
			'label'  => $labels[ $code ],
			'help'   => isset( $helps[ $code ] ) ? $helps[ $code ] : $helps[ $check ],
			'source' => self::CODES[ $code ][1],
			'where'  => self::CODES[ $code ][2],
		);
	}

	/**
	 * Names of the levels.
	 *
	 * @return array<string, string>
	 */
	public static function levels() {
		return array(
			self::BLOCKS   => __( 'Blocks', 'facilitated-routines' ),
			self::CONFLICT => __( 'Contradiction', 'facilitated-routines' ),
			self::REVIEW   => __( 'To review', 'facilitated-routines' ),
		);
	}

	/**
	 * Name of what was found.
	 *
	 * @return array<string, string>
	 */
	public static function labels() {
		return array(
			'I01'         => __( 'The page asks not to be indexed', 'facilitated-routines' ),
			'I01.archive' => __( 'The archive asks not to be indexed', 'facilitated-routines' ),
			'I02'         => __( 'The whole site asks not to be indexed', 'facilitated-routines' ),
			'I03'         => __( 'robots.txt keeps search engines out of the page', 'facilitated-routines' ),
			'I04'         => __( 'noindex that search engines cannot read', 'facilitated-routines' ),
			'I05.missing' => __( 'Page without canonical', 'facilitated-routines' ),
			'I05.many'    => __( 'More than one canonical', 'facilitated-routines' ),
			'I05.foreign' => __( 'Canonical to another site', 'facilitated-routines' ),
			'I05.broken'  => __( 'Canonical to an address that does not open directly', 'facilitated-routines' ),
			'I05.other'   => __( 'Canonical to another page', 'facilitated-routines' ),
			'I06'         => __( 'Directives that contradict each other', 'facilitated-routines' ),
			'S01'         => __( 'No text of the page may be shown', 'facilitated-routines' ),
			'S02.short'   => __( 'Very short limit of text', 'facilitated-routines' ),
			'S02.marked'  => __( 'Text marked not to be shown', 'facilitated-routines' ),
			'S03.missing' => __( 'Page without title', 'facilitated-routines' ),
			'S03.same'    => __( 'Same title in more than one page', 'facilitated-routines' ),
			'S03.wide'    => __( 'Title that may be cut', 'facilitated-routines' ),
			'S04.missing' => __( 'Page without description', 'facilitated-routines' ),
			'S04.same'    => __( 'Same description in more than one page', 'facilitated-routines' ),
			'S04.wide'    => __( 'Description that may be cut', 'facilitated-routines' ),
			'S05.missing' => __( 'No image for sharing', 'facilitated-routines' ),
			'S05.broken'  => __( 'Image for sharing that does not exist', 'facilitated-routines' ),
			'S05.small'   => __( 'Small image for sharing', 'facilitated-routines' ),
			'E01.missing' => __( 'Page without H1', 'facilitated-routines' ),
			'E01.many'    => __( 'More than one H1', 'facilitated-routines' ),
			'E01.jump'    => __( 'Heading that skips a level', 'facilitated-routines' ),
			'E01.empty'   => __( 'Empty heading', 'facilitated-routines' ),
			'E02'         => __( 'Little text in the HTML served', 'facilitated-routines' ),
			'E03.size'    => __( 'Images without width and height', 'facilitated-routines' ),
			'E03.lang'    => __( 'Page without language', 'facilitated-routines' ),
		);
	}

	/**
	 * What it causes and what to do, by check.
	 *
	 * @return array<string, string>
	 */
	private static function helps() {
		return array(
			'I01'      => __( 'With noindex the page leaves the results of search engines. If that is what you want, ignore this finding.', 'facilitated-routines' ),
			'I02'      => __( 'The option that discourages search engines is on in Settings > Reading. Turn it off when the site is ready.', 'facilitated-routines' ),
			'I03'      => __( 'Google or Bing cannot read the page. Take out the rule shown, or make it more specific.', 'facilitated-routines' ),
			'I04'      => __( 'robots.txt keeps the crawler out, so it never sees the noindex, and the address may still appear in the results. To take the page out of the results, allow it in robots.txt and keep the noindex.', 'facilitated-routines' ),
			'I05'      => __( 'The canonical says which address should appear in the results. It should be only one, complete, and open without redirecting.', 'facilitated-routines' ),
			'I06'      => __( 'One part of the page allows indexing and another forbids it, and the most restrictive one wins. Usually two plugins write the same tag: keep only one.', 'facilitated-routines' ),
			'S01'      => __( 'nosnippet and max-snippet:0 take the text of the page out of the results, and also out of AI Overviews and AI Mode of Google.', 'facilitated-routines' ),
			'S02'      => __( 'What goes over the limit, or is marked with data-nosnippet, is not shown in the results nor used in the AI answers of Google. Check whether it is on purpose.', 'facilitated-routines' ),
			'S03'      => __( 'The title usually becomes the link in the results. Google cuts it by the width of the screen: the width here is an estimate, not an official limit.', 'facilitated-routines' ),
			'S04'      => __( 'The description may be shown below the title. Without one, the search engine chooses a part of the page. The width here is an estimate, not an official limit.', 'facilitated-routines' ),
			'S05'      => __( 'The og:image is shown when the page is shared, and is one of the sources Google uses to choose an image. For Discover, Google recommends at least 1200 pixels of width.', 'facilitated-routines' ),
			'E01'      => __( 'The headings are the outline of the page for who uses a screen reader. Google does not require an order: it is a matter of organization.', 'facilitated-routines' ),
			'E02'      => __( 'The content may depend on JavaScript. Google runs it, but not every crawler does.', 'facilitated-routines' ),
			'E03.size' => __( 'Without the two attributes the page may jump while it loads.', 'facilitated-routines' ),
			'E03.lang' => __( 'The lang attribute tells browsers and screen readers the language of the page.', 'facilitated-routines' ),
		);
	}

	/**
	 * Where something is corrected.
	 *
	 * @param string $where One of the third values of CODES.
	 * @return string
	 */
	public static function place( $where ) {
		if ( 'seo' === $where ) {
			$names = Conflicts::found()['seo'];
			/* translators: %s: names of SEO plugins. */
			return $names ? sprintf( __( 'In the settings of %s, or when editing the page', 'facilitated-routines' ), implode( ', ', $names ) ) : __( 'In the theme, or in an SEO plugin', 'facilitated-routines' );
		}
		$places = array(
			'reading' => __( 'In Settings > Reading', 'facilitated-routines' ),
			'robots'  => __( 'In the robots.txt', 'facilitated-routines' ),
			'content' => __( 'In the text of the page, or in the theme', 'facilitated-routines' ),
			'theme'   => __( 'In the theme', 'facilitated-routines' ),
		);
		return isset( $places[ $where ] ) ? $places[ $where ] : '';
	}

	/**
	 * Why a page was not read.
	 *
	 * @param string $error  Reason.
	 * @param int    $status Status.
	 * @return string
	 */
	public static function unread( $error, $status ) {
		$texts = array(
			'timeout'    => __( 'It took too long to answer', 'facilitated-routines' ),
			'connection' => __( 'The site could not open it', 'facilitated-routines' ),
			'large'      => __( 'The page is too large', 'facilitated-routines' ),
			'type'       => __( 'It is not an HTML page', 'facilitated-routines' ),
			'redirect'   => __( 'It redirects to another address', 'facilitated-routines' ),
			'refused'    => __( 'Refused or with an error of the server', 'facilitated-routines' ),
			'status'     => __( 'It did not answer as a page that exists', 'facilitated-routines' ),
			'foreign'    => __( 'Its address is not of this site', 'facilitated-routines' ),
			'failed'     => __( 'The check of this page failed', 'facilitated-routines' ),
			'robots'     => __( 'The robots.txt could not be read: its rules were not checked', 'facilitated-routines' ),
		);
		return ( isset( $texts[ $error ] ) ? $texts[ $error ] : $error ) . ( $status ? ' (' . $status . ')' : '' );
	}
}
