<?php
/**
 * Sitemap tab.
 *
 * @package FacilitatedRoutines
 */

namespace FacilitatedRoutines\Modules\Legacy\Sitemap;

use FacilitatedRoutines\Admin\SettingsScreen;
use FacilitatedRoutines\Admin\Ui;
use FacilitatedRoutines\Modules\Legacy\Sitemap;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shows the options only on sites that used the sitemap.
 */
class Screen {

	/**
	 * Prints the tab.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! Sitemap::is_offered() ) {
			echo '<p>' . esc_html__( 'Use the sitemap of WordPress or of your SEO plugin. The sitemap of this plugin is kept only on sites that already used it.', 'facilitated-routines' ) . '</p>';
			echo '<p><code>' . esc_html( home_url( '/wp-sitemap.xml' ) ) . '</code></p>';
			return;
		}
		echo '<div class="notice notice-warning inline" id="faciro-sitemap-leaving"><p>' . esc_html__( 'This sitemap is kept for sites that already use it, with the same addresses, and will be removed in version 4.0. Before that, send the sitemap of WordPress (wp-sitemap.xml) or of your SEO plugin to Search Console.', 'facilitated-routines' ) . '</p></div>';
		self::notices();
		$index = get_option( 'permalink_structure' ) ? home_url( '/sitemap-index.xml' ) : add_query_arg( 'faciro_sitemap', 'index', home_url( '/' ) );
		echo '<p><a href="' . esc_url( $index ) . '">' . esc_html( $index ) . '</a></p>';
		echo '<p>' . esc_html__( 'Content with a password and content marked as noindex in Yoast SEO or Rank Math are left out. Of All in One SEO only the mark of each post is read; of SEOPress and The SEO Framework, the mark of each post and term.', 'facilitated-routines' ) . '</p>';
		SettingsScreen::open( 'faciro_settings_sitemap', 'sitemap' );
		echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Sitemap', 'facilitated-routines' ) . '</legend>';
		Ui::toggle( Sitemap::ENABLED, Sitemap::is_on(), __( 'Enable sitemaps', 'facilitated-routines' ), __( 'Enables the generation of XML sitemaps.', 'facilitated-routines' ) );
		foreach ( Sources::all() as $slug => $source ) {
			list( $title, $note ) = self::texts( (string) $slug, $source['label'] );
			Ui::toggle( $source['option'], Sources::is_on( $source ), $title, $note );
		}
		echo '</fieldset><p class="fr-save"><span>' . esc_html__( 'Nothing changes before you save.', 'facilitated-routines' ) . '</span> <button type="submit" class="button button-primary">' . esc_html__( 'Save', 'facilitated-routines' ) . '</button></p></form>';
	}

	/**
	 * Other sitemaps and settings that change what is served.
	 *
	 * @return void
	 */
	private static function notices() {
		if ( ! Sitemap::is_on() ) {
			return;
		}
		$plugins = Noindex::plugins();
		if ( $plugins ) {
			echo '<div class="notice notice-info inline" id="faciro-sitemap-seo"><p>' . esc_html(
				sprintf(
					/* translators: %s: SEO plugins. */
					__( '%s is active and may have its own sitemap. Keep only one of them in Search Console.', 'facilitated-routines' ),
					implode( ', ', $plugins )
				)
			) . '</p></div>';
		} elseif ( apply_filters( 'wp_sitemaps_enabled', true ) ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Filter of WordPress.
			echo '<div class="notice notice-info inline" id="faciro-sitemap-core"><p>' . esc_html__( 'The sitemap of WordPress (wp-sitemap.xml) is also on the air. Keep only one of them in Search Console.', 'facilitated-routines' ) . '</p></div>';
		}
		if ( ! get_option( 'blog_public' ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'This site asks search engines not to index it, so the sitemap answers 404.', 'facilitated-routines' ) . '</p></div>';
		}
	}

	/**
	 * Title and note of a source.
	 *
	 * @param string $slug  Source.
	 * @param string $label Label of the type.
	 * @return string[]
	 */
	private static function texts( $slug, $label ) {
		switch ( $slug ) {
			case 'post':
				return array( __( 'Include posts', 'facilitated-routines' ), __( 'Generate sitemap for blog posts.', 'facilitated-routines' ) );
			case 'page':
				return array( __( 'Include pages', 'facilitated-routines' ), __( 'Generate sitemap for static pages.', 'facilitated-routines' ) );
			case 'author':
				return array( __( 'Include authors', 'facilitated-routines' ), __( 'Generate sitemap for author pages.', 'facilitated-routines' ) );
			case 'news':
				return array( __( 'Include news sitemap', 'facilitated-routines' ), __( 'Google News format, with posts of the last 2 days.', 'facilitated-routines' ) );
		}
		/* translators: %s: Custom post type or taxonomy name */
		return array( sprintf( __( 'Include %s', 'facilitated-routines' ), $label ), sprintf( __( 'Generate sitemap for %s.', 'facilitated-routines' ), $slug ) ); // phpcs:ignore WordPress.WP.I18n.MissingTranslatorsComment
	}
}
