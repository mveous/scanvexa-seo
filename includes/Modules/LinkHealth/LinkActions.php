<?php
/**
 * Link Health actions.
 *
 * The public static methods hold the logic shared by the classic admin-post
 * handler below and the REST controller (LinkHealthApi), so both behave the
 * same. The admin-post endpoint checks the nonce and the redirects capability;
 * content edits also check edit_post for the specific post.
 *
 * @package Scvx\Modules\LinkHealth
 */

namespace Scvx\Modules\LinkHealth;

use Scvx\Redirects\RedirectManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class LinkActions {

	public const ACTION = 'scvx_links_do';
	public const NONCE  = 'scvx_links';

	public static function flash_key(): string {
		return 'scvx_links_flash_' . get_current_user_id();
	}

	/**
	 * @return array{0:string,1:string}|null
	 */
	public static function take_flash(): ?array {
		$flash = get_transient( self::flash_key() );
		if ( ! is_array( $flash ) || 2 !== count( $flash ) ) {
			return null;
		}
		delete_transient( self::flash_key() );

		return array( 'error' === $flash[0] ? 'error' : 'success', (string) $flash[1] );
	}

	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
	}

	public function handle(): void {
		check_admin_referer( self::NONCE );

		if ( ! LinkHealthModule::user_can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'scanvexa-seo' ), '', array( 'response' => 403 ) );
		}

		$op   = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$ids  = isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cast to int.
		$one  = isset( $_POST['link_id'] ) ? absint( $_POST['link_id'] ) : 0;
		$link = $one ? LinkStore::get( $one ) : null;

		switch ( $op ) {
			case 'save_options':
				$input = array(
					'enabled'        => ! empty( $_POST['enabled'] ),
					'check_external' => ! empty( $_POST['check_external'] ),
					'excluded'       => isset( $_POST['excluded'] ) ? (string) wp_unslash( $_POST['excluded'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised per line in save_options().
					'max_per_run'    => isset( $_POST['max_per_run'] ) ? absint( $_POST['max_per_run'] ) : 20,
					'recheck_days'   => isset( $_POST['recheck_days'] ) ? absint( $_POST['recheck_days'] ) : 7,
				);
				self::save_options( $input );
				$this->back( 'success', __( 'Link Health settings saved.', 'scanvexa-seo' ) );
				break;

			case 'rescan':
				LinkHealthModule::restart_crawl();
				$this->back( 'success', __( 'Scan started. Links are collected in batches and checked in the background.', 'scanvexa-seo' ) );
				break;

			case 'bulk':
				$bulk = isset( $_POST['bulk'] ) ? sanitize_key( wp_unslash( $_POST['bulk'] ) ) : '';
				if ( ! $ids || ! in_array( $bulk, array( 'recheck', 'ignore', 'delete' ), true ) ) {
					$this->back( 'error', __( 'Choose some links and an action first.', 'scanvexa-seo' ) );
				}
				$n = self::bulk( $bulk, $ids );
				/* translators: %s: number of links */
				$this->back( 'success', sprintf( _n( '%s link updated.', '%s links updated.', $n, 'scanvexa-seo' ), number_format_i18n( $n ) ) );
				break;

			case 'recheck':
			case 'ignore':
			case 'unignore':
				if ( ! $link ) {
					$this->back( 'error', __( 'That link no longer exists.', 'scanvexa-seo' ) );
				}
				self::bulk( 'ignore' === $op ? 'ignore' : 'recheck', array( $one ) );
				$this->back( 'success', 'ignore' === $op ? __( 'Link ignored.', 'scanvexa-seo' ) : __( 'The link will be checked again shortly.', 'scanvexa-seo' ) );
				break;

			case 'fix':
			case 'unlink':
				$raw    = isset( $_POST['new_url'] ) ? sanitize_text_field( wp_unslash( $_POST['new_url'] ) ) : '';
				$result = self::edit_post_link( $link, $op, $raw );
				$this->back( is_wp_error( $result ) ? 'error' : 'success', is_wp_error( $result ) ? $result->get_error_message() : $result );
				break;

			case 'create_redirect':
				$target = isset( $_POST['target'] ) ? sanitize_text_field( wp_unslash( $_POST['target'] ) ) : '';
				$result = self::create_redirect( $link, $target );
				$this->back( is_wp_error( $result ) ? 'error' : 'success', is_wp_error( $result ) ? $result->get_error_message() : $result );
				break;
		}

		$this->back( 'error', __( 'Unknown action.', 'scanvexa-seo' ) );
	}

	/**
	 * Validate and store the module options, with the side effects the screen needs.
	 *
	 * @param array<string,mixed> $input enabled, check_external, excluded (text), max_per_run, recheck_days.
	 * @return array{enabled:bool,check_external:bool,excluded:string,max_per_run:int,recheck_days:int}
	 */
	public static function save_options( array $input ): array {
		$old = LinkHealthModule::options();
		$new = array(
			'enabled'        => ! empty( $input['enabled'] ),
			'check_external' => ! empty( $input['check_external'] ),
			'excluded'       => '',
			'max_per_run'    => max( 1, min( 100, (int) ( $input['max_per_run'] ?? 20 ) ) ),
			'recheck_days'   => max( 1, min( 90, (int) ( $input['recheck_days'] ?? 7 ) ) ),
		);

		$domains = array();
		foreach ( preg_split( '/\R/', (string) ( $input['excluded'] ?? '' ) ) ?: array() as $line ) {
			$line = strtolower( trim( sanitize_text_field( $line ) ) );
			$line = preg_replace( '#^https?://#', '', $line ) ?? '';
			$line = trim( (string) strtok( $line, '/' ) );
			if ( '' !== $line && preg_match( '/^[a-z0-9.\-]+$/', $line ) ) {
				$domains[] = $line;
			}
		}
		$new['excluded'] = implode( "\n", array_unique( $domains ) );

		update_option( LinkHealthModule::OPTION, $new, false );

		if ( $new['enabled'] && ! $old['enabled'] ) {
			LinkHealthModule::restart_crawl();
		}
		if ( ! $new['enabled'] ) {
			wp_clear_scheduled_hook( LinkHealthModule::CRON_HOOK );
		} else {
			delete_transient( 'scvx_lh_idle' );
		}
		LinkHealthModule::forget_counts();

		return LinkHealthModule::options();
	}

	/**
	 * Recheck, ignore or delete links.
	 *
	 * @param string $bulk recheck|ignore|delete.
	 * @param int[]  $ids  Link ids.
	 */
	public static function bulk( string $bulk, array $ids ): int {
		$n = match ( $bulk ) {
			'recheck' => LinkStore::reset( $ids ),
			'ignore'  => LinkStore::set_status( $ids, 'ignored' ),
			default   => LinkStore::delete( $ids ),
		};
		LinkHealthModule::forget_counts();
		self::kick();

		return $n;
	}

	/**
	 * Replace or remove one link inside its source post.
	 *
	 * @param array<string,mixed>|null $link
	 * @param string                   $op      fix|unlink.
	 * @param string                   $new_url New URL for "fix".
	 * @return string|\WP_Error Success message or error.
	 */
	public static function edit_post_link( ?array $link, string $op, string $new_url = '' ) {
		if ( ! $link ) {
			return new \WP_Error( 'scvx_link_gone', __( 'That link no longer exists.', 'scanvexa-seo' ) );
		}

		$post_id = (int) $link['source_post_id'];
		$post    = get_post( $post_id );
		if ( ! $post || ! current_user_can( 'edit_post', $post_id ) ) {
			return new \WP_Error( 'scvx_link_forbidden', __( 'You cannot edit the page that contains this link.', 'scanvexa-seo' ) );
		}

		$home = home_url();
		$old  = (string) $link['url'];

		if ( 'fix' === $op ) {
			$raw = trim( $new_url );
			$new = '' !== $raw && ( '/' === $raw[0] || preg_match( '#^https?://#i', $raw ) ) ? esc_url_raw( $raw ) : '';
			if ( '' === $new ) {
				return new \WP_Error( 'scvx_link_url', __( 'Enter a new URL that starts with https://, http:// or /.', 'scanvexa-seo' ) );
			}
			list( $content, $changed ) = LinkExtractor::replace_href( $post->post_content, $old, $new, $home );
		} else {
			list( $content, $changed ) = LinkExtractor::unlink( $post->post_content, $old, $home );
		}

		if ( ! $changed ) {
			return new \WP_Error( 'scvx_link_missing', __( 'That link was not found in the page content. It may sit in a widget, page builder or custom field, which cannot be edited from here.', 'scanvexa-seo' ) );
		}

		$result = wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => wp_slash( $content ), // WordPress revisions the post on update.
			),
			true
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		LinkHealthModule::forget_counts();

		return 'fix' === $op ? __( 'The link was replaced in the page.', 'scanvexa-seo' ) : __( 'The link was removed and its text kept.', 'scanvexa-seo' );
	}

	/**
	 * Create a 301 from a broken internal link's path.
	 *
	 * @param array<string,mixed>|null $link
	 * @return string|\WP_Error Success message or error.
	 */
	public static function create_redirect( ?array $link, string $target ) {
		$manager = RedirectManager::instance();
		if ( ! $link || ! $manager ) {
			return new \WP_Error( 'scvx_redirect_unavailable', __( 'The redirect module is not available.', 'scanvexa-seo' ) );
		}
		if ( empty( $link['is_internal'] ) ) {
			return new \WP_Error( 'scvx_redirect_external', __( 'Redirects can only be created for links on this site.', 'scanvexa-seo' ) );
		}

		$parts  = wp_parse_url( (string) $link['url'] );
		$source = (string) ( $parts['path'] ?? '/' ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );

		$result = $manager->save_rule(
			array(
				'source_path'   => $source,
				'target_path'   => trim( $target ),
				'redirect_type' => 301,
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return __( 'Redirect created. Recheck the link after the next scan.', 'scanvexa-seo' );
	}

	/**
	 * Make sure the background run is scheduled when work was just queued.
	 */
	public static function kick(): void {
		delete_transient( 'scvx_lh_idle' );
		if ( LinkHealthModule::options()['enabled'] && ! wp_next_scheduled( LinkHealthModule::CRON_HOOK ) ) {
			wp_schedule_event( time() + 30, 'scvx_fifteen_minutes', LinkHealthModule::CRON_HOOK );
		}
	}

	/**
	 * @return never
	 */
	private function back( string $status, string $message ): void {
		set_transient( self::flash_key(), array( $status, $message ), 60 );

		$args = array( 'page' => LinkHealthModule::PAGE_SLUG );
		if ( isset( $_POST['return'] ) && is_array( $_POST['return'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in handle().
			foreach ( array( 'status', 'type', 's', 'paged' ) as $key ) {
				if ( isset( $_POST['return'][ $key ] ) && '' !== $_POST['return'][ $key ] ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
					$args[ $key ] = sanitize_text_field( wp_unslash( $_POST['return'][ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				}
			}
		}

		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}
}
