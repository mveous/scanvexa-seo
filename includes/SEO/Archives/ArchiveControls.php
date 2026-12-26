<?php
/**
 * Archive cleanup: optionally 301-redirect date archives, author archives
 * and attachment pages, which on many sites are thin duplicate pages.
 * Everything is off by default.
 *
 * @package Scvx\SEO\Archives
 */

namespace Scvx\SEO\Archives;

use Scvx\Core\Registrable;
use Scvx\SEO\Templates\SearchAppearance;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ArchiveControls implements Registrable {

	public function register(): void {
		add_action( 'template_redirect', array( $this, 'maybe_redirect' ), 1 );
	}

	/**
	 * Where the current request should be redirected to (301), or null.
	 */
	public function redirect_target(): ?string {
		$s = ( new SearchAppearance() )->settings();

		if ( ! empty( $s['disable_date_archives'] ) && is_date() ) {
			return home_url( '/' );
		}

		if ( ! empty( $s['disable_format_archives'] ) && is_tax( 'post_format' ) ) {
			return home_url( '/' );
		}

		if ( ! empty( $s['disable_author_archives'] ) && is_author() ) {
			return home_url( '/' );
		}

		if ( ! empty( $s['redirect_attachments'] ) && is_attachment() ) {
			$post = get_queried_object();
			if ( $post instanceof \WP_Post && $post->post_parent ) {
				$parent = get_permalink( $post->post_parent );

				return $parent ? (string) $parent : null;
			}
		}

		return null;
	}

	public function maybe_redirect(): void {
		$target = $this->redirect_target();

		if ( null !== $target ) {
			wp_safe_redirect( $target, 301, 'Scanvexa SEO' );
			exit;
		}
	}
}
