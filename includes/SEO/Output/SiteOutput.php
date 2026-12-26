<?php
/**
 * Site-wide output options found in other SEO plugins: webmaster
 * verification tags, <head> clean-up, RSS feed header/footer text, automatic
 * image ALT text, and nofollow / new-tab handling for external links.
 * Everything is off (or empty) by default.
 *
 * @package Scvx\SEO\Output
 */

namespace Scvx\SEO\Output;

use Scvx\Admin\Settings;
use Scvx\Content\Text;
use Scvx\Core\Registrable;
use Scvx\Extras\ExtrasModule;
use Scvx\SEO\Templates\Variables;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SiteOutput implements Registrable {

	/** Option key => meta tag name. */
	public const VERIFICATION = array(
		'verify_google'    => 'google-site-verification',
		'verify_bing'      => 'msvalidate.01',
		'verify_yandex'    => 'yandex-verification',
		'verify_pinterest' => 'p:domain_verify',
		'verify_baidu'     => 'baidu-site-verification',
		'verify_ahrefs'    => 'ahrefs-site-verification',
	);

	/** Option key => name of the service, for messages. */
	public const VERIFICATION_SERVICES = array(
		'verify_google'    => 'Google',
		'verify_bing'      => 'Bing',
		'verify_yandex'    => 'Yandex',
		'verify_pinterest' => 'Pinterest',
		'verify_baidu'     => 'Baidu',
		'verify_ahrefs'    => 'Ahrefs',
	);

	public function register(): void {
		add_action( 'wp_head', array( $this, 'output_verification' ), 1 );
		add_action( 'init', array( $this, 'apply_head_cleanup' ), 20 );
		add_filter( 'the_content_feed', array( $this, 'filter_feed_content' ), 20 );
		add_filter( 'the_excerpt_rss', array( $this, 'filter_feed_excerpt' ), 20 );
		add_filter( 'the_content', array( $this, 'filter_content' ), 30 );
	}

	/**
	 * @return array<string,mixed>
	 */
	public function settings(): array {
		$stored = get_option( Settings::OPTION, array() );
		$output = is_array( $stored ) && isset( $stored['output'] ) && is_array( $stored['output'] ) ? $stored['output'] : array();

		return array_replace( Settings::defaults()['output'], $output );
	}

	// -----------------------------------------------------------------
	// Webmaster verification.
	// -----------------------------------------------------------------

	/**
	 * Accepts a bare code or a whole pasted <meta> tag and returns just the
	 * verification code ('' if nothing usable).
	 */
	public static function clean_verification_code( string $value ): string {
		$value = trim( $value );

		if ( preg_match( '/content\s*=\s*["\']([^"\']+)["\']/i', $value, $m ) ) {
			$value = $m[1];
		}

		return preg_match( '#^[A-Za-z0-9_\-:.=+/]{1,120}$#', $value ) ? $value : '';
	}

	public function output_verification(): void {
		if ( ! is_front_page() && ! is_home() ) {
			return; // Verification tags only need to be on the home page.
		}

		$s = $this->settings();

		foreach ( self::VERIFICATION as $key => $name ) {
			$code = self::clean_verification_code( (string) $s[ $key ] );
			if ( '' !== $code ) {
				printf( "<meta name=\"%s\" content=\"%s\" />\n", esc_attr( $name ), esc_attr( $code ) );
			}
		}
	}

	// -----------------------------------------------------------------
	// <head> clean-up.
	// -----------------------------------------------------------------

	public function apply_head_cleanup(): void {
		$s = $this->settings();

		if ( ! empty( $s['clean_generator'] ) ) {
			remove_action( 'wp_head', 'wp_generator' );
			add_filter( 'the_generator', '__return_empty_string' );
		}
		if ( ! empty( $s['clean_wlw_rsd'] ) ) {
			remove_action( 'wp_head', 'wlwmanifest_link' );
			remove_action( 'wp_head', 'rsd_link' );
		}
		if ( ! empty( $s['clean_shortlink'] ) ) {
			remove_action( 'wp_head', 'wp_shortlink_wp_head' );
			remove_action( 'template_redirect', 'wp_shortlink_header', 11 );
		}
		if ( ! empty( $s['clean_feed_links'] ) ) {
			remove_action( 'wp_head', 'feed_links', 2 );
			remove_action( 'wp_head', 'feed_links_extra', 3 );
		}
		if ( ! empty( $s['clean_rest_link'] ) ) {
			remove_action( 'wp_head', 'rest_output_link_wp_head' );
			remove_action( 'template_redirect', 'rest_output_link_header', 11 );
		}
		if ( ! empty( $s['clean_oembed'] ) ) {
			remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
			remove_action( 'wp_head', 'wp_oembed_add_host_js' );
		}
		if ( ! empty( $s['clean_pingback'] ) ) {
			add_filter(
				'wp_headers',
				static function ( $headers ) {
					unset( $headers['X-Pingback'] );
					return $headers;
				}
			);
		}
		if ( ! empty( $s['clean_powered_by'] ) ) {
			add_action(
				'send_headers',
				static function () {
					if ( function_exists( 'header_remove' ) && ! headers_sent() ) {
						header_remove( 'X-Powered-By' );
					}
				},
				99
			);
		}
		$granular = array( 'disable_comment_feeds', 'disable_feed_global', 'disable_feed_author', 'disable_feed_post_types', 'disable_feed_categories', 'disable_feed_tags', 'disable_feed_custom_tax', 'disable_feed_search' );
		$any      = ! empty( $s['disable_feeds'] );
		foreach ( $granular as $flag ) {
			$any = $any || ! empty( $s[ $flag ] );
		}
		if ( $any ) {
			foreach ( array( 'do_feed', 'do_feed_rdf', 'do_feed_rss', 'do_feed_rss2', 'do_feed_atom' ) as $hook ) {
				add_action( $hook, array( $this, 'maybe_block_feed' ), 1, 1 );
			}
		}
	}

	/**
	 * Send visitors who request any feed to the matching HTML page (301 redirect
	 * instead of 410 so existing subscribers still land somewhere useful).
	 */
	public function redirect_feed(): void {
		wp_safe_redirect( home_url( '/' ), 301 );
		exit;
	}

	/**
	 * Redirect the feed being requested when its kind is switched off.
	 *
	 * @param bool $for_comments Whether the requested feed is a comments feed.
	 */
	public function maybe_block_feed( $for_comments = false ): void {
		$s = $this->settings();

		if ( ! empty( $s['disable_feeds'] ) ) {
			$this->redirect_feed();
		}

		if ( $for_comments || is_comment_feed() ) {
			$flag = 'disable_comment_feeds';
		} elseif ( is_author() ) {
			$flag = 'disable_feed_author';
		} elseif ( is_category() ) {
			$flag = 'disable_feed_categories';
		} elseif ( is_tag() ) {
			$flag = 'disable_feed_tags';
		} elseif ( is_tax() ) {
			$flag = 'disable_feed_custom_tax';
		} elseif ( is_search() ) {
			$flag = 'disable_feed_search';
		} elseif ( is_post_type_archive() ) {
			$flag = 'disable_feed_post_types';
		} else {
			$flag = 'disable_feed_global';
		}

		if ( ! empty( $s[ $flag ] ) ) {
			$this->redirect_feed();
		}
	}

	// -----------------------------------------------------------------
	// RSS.
	// -----------------------------------------------------------------

	/**
	 * Feeds set to "Excerpt" (Settings, Reading) have no full text to add to.
	 * Otherwise the excerpt stays as it is, or the text would appear twice.
	 *
	 * @param string $excerpt
	 */
	public function filter_feed_excerpt( $excerpt ) {
		return get_option( 'rss_use_excerpt' ) ? $this->filter_feed_content( $excerpt ) : $excerpt;
	}

	public function filter_feed_content( $content ) {
		$s = $this->settings();

		if ( '' === trim( (string) $s['rss_before'] ) && '' === trim( (string) $s['rss_after'] ) ) {
			return $content;
		}

		global $post;
		if ( ! $post instanceof \WP_Post ) {
			return $content;
		}

		$title = esc_html( Text::plain( get_the_title( $post ) ) );
		$site  = esc_html( Text::plain( get_bloginfo( 'name' ) ) );
		$vars  = array(
			'title'    => $title,
			'sitename' => $site,
			'author'   => esc_html( Text::plain( get_the_author_meta( 'display_name', $post->post_author ) ) ),
			'postlink' => sprintf( '<a href="%s">%s</a>', esc_url( (string) get_permalink( $post ) ), $title ),
			'bloglink' => sprintf( '<a href="%s">%s</a>', esc_url( home_url( '/' ) ), $site ),
		);

		$before = wp_kses_post( Variables::replace( (string) $s['rss_before'], $vars ) );
		$after  = wp_kses_post( Variables::replace( (string) $s['rss_after'], $vars ) );

		return ( '' !== $before ? '<p>' . $before . '</p>' : '' ) . $content . ( '' !== $after ? '<p>' . $after . '</p>' : '' );
	}

	// -----------------------------------------------------------------
	// Image ALT.
	// -----------------------------------------------------------------

	/**
	 * Expand an ALT pattern (%title%, %filename%, %sitename%).
	 */
	public static function alt_from_pattern( string $pattern, string $title, string $src_or_file ): string {
		$file = pathinfo( (string) wp_parse_url( $src_or_file, PHP_URL_PATH ), PATHINFO_FILENAME );
		$file = trim( (string) preg_replace( '/[-_]+|\s+/', ' ', (string) preg_replace( '/-\d+x\d+$/', '', $file ) ) );
		$site_name = Text::plain( get_bloginfo( 'name' ) );
		$title     = Text::plain( $title );

		return trim(
			Variables::replace(
				'' === trim( $pattern ) ? '%filename%' : $pattern,
				array(
					'title'      => $title,
					'filename'   => $file,
					'sitename'   => $site_name,
					'site_name'  => $site_name,
					'post_title' => $title,
				)
			)
		);
	}

	// -----------------------------------------------------------------
	// Content: image ALT in post content, external links.
	// -----------------------------------------------------------------

	public function filter_content( $content ) {
		$s = $this->settings();
		// Extras handles media-library images. This also covers raw image tags.
		$image            = ExtrasModule::options()['image_seo'];
		$s['auto_alt']    = $image['enabled'];
		$s['alt_pattern'] = $image['template'];

		if ( ! is_string( $content ) || '' === $content || ( empty( $s['auto_alt'] ) && empty( $s['external_nofollow'] ) && empty( $s['external_new_tab'] ) ) ) {
			return $content;
		}

		return self::process_content( $content, $s, (string) get_the_title(), strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
	}

	/**
	 * @param array<string,mixed> $s
	 */
	public static function process_content( string $content, array $s, string $post_title, string $home_host ): string {
		if ( ! empty( $s['auto_alt'] ) ) {
			$content = (string) preg_replace_callback(
				'/<img\b[^>]*>/i',
				static function ( array $m ) use ( $s, $post_title ) {
					// Only a missing alt attribute is filled: alt="" is how authors mark decorative images.
					if ( preg_match( '/\salt\s*=/i', $m[0] ) ) {
						return $m[0];
					}
					$src = preg_match( '/\ssrc\s*=\s*["\']([^"\']+)["\']/i', $m[0], $sm ) ? $sm[1] : '';
					$alt = self::alt_from_pattern( (string) $s['alt_pattern'], $post_title, $src );

					return '' === $alt ? $m[0] : preg_replace_callback( '/<img\b/i', static fn() => '<img alt="' . esc_attr( $alt ) . '"', $m[0], 1 );
				},
				$content
			);
		}

		if ( ! empty( $s['external_nofollow'] ) || ! empty( $s['external_new_tab'] ) ) {
			$content = (string) preg_replace_callback(
				'/<a\s[^>]*href\s*=\s*["\']([^"\']+)["\'][^>]*>/i',
				static function ( array $m ) use ( $s, $home_host ) {
					$parts = wp_parse_url( $m[1] );
					$host  = isset( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : '';

					if ( '' === $host || $host === $home_host || ! in_array( $parts['scheme'] ?? '', array( 'http', 'https' ), true ) ) {
						return $m[0]; // Relative / internal / mailto: etc.
					}

					$tag = $m[0];
					$rel = preg_match( '/\srel\s*=\s*["\']([^"\']*)["\']/i', $tag, $rm ) ? preg_split( '/\s+/', trim( $rm[1] ), -1, PREG_SPLIT_NO_EMPTY ) : array();

					if ( ! empty( $s['external_nofollow'] ) ) {
						$rel[] = 'nofollow';
					}
					if ( ! empty( $s['external_new_tab'] ) ) {
						$rel[] = 'noopener';
						if ( ! preg_match( '/\starget\s*=/i', $tag ) ) {
							$tag = preg_replace( '/<a\b/i', '<a target="_blank"', $tag, 1 );
						}
					}

					$rel_attr = ' rel="' . esc_attr( implode( ' ', array_values( array_unique( $rel ) ) ) ) . '"';
					$tag      = preg_match( '/\srel\s*=\s*["\'][^"\']*["\']/i', $tag )
						? (string) preg_replace( '/\srel\s*=\s*["\'][^"\']*["\']/i', $rel_attr, $tag, 1 )
						: (string) preg_replace( '/<a\b/i', '<a' . $rel_attr, $tag, 1 );

					return $tag;
				},
				$content
			);
		}

		return $content;
	}
}
