<?php
/**
 * IndexNow: tells participating search engines (Bing, Yandex, Naver, Seznam…)
 * when a public page is published, updated or removed so they can re-crawl it.
 *
 * Off by default. When enabled it sends only page URLs plus your IndexNow key
 * (which is public by design: it is also served at /{key}.txt so search engines
 * can verify ownership). Every request is recorded in the data-sharing log.
 * Noindex, password-protected and non-public content is never submitted.
 *
 * @package Scvx\Indexing
 */

namespace Scvx\Indexing;

use Scvx\Admin\Settings;
use Scvx\Core\Plugin;
use Scvx\Core\Registrable;
use Scvx\DataSharing\Logger;
use Scvx\SEO\Metadata\MetaRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class IndexNow implements Registrable {

	public const ENDPOINT  = 'https://api.indexnow.org/indexnow';
	private const MAX_URLS = 100;

	/** @var array<string,true> URLs queued during this request. */
	private array $queue = array();

	public function register(): void {
		add_action( 'init', array( $this, 'maybe_serve_key' ), 1 );
		add_action( 'wp_after_insert_post', array( $this, 'on_post_saved' ), 20, 4 );
		add_action( 'transition_post_status', array( $this, 'on_status_change' ), 20, 3 );
		add_action( 'shutdown', array( $this, 'flush' ) );
	}

	/**
	 * @return array{enabled:bool,key:string}
	 */
	public function settings(): array {
		$stored = get_option( Settings::OPTION, array() );
		$tools  = is_array( $stored ) && is_array( $stored['tools'] ?? null ) ? $stored['tools'] : array();
		$key    = (string) ( $tools['indexnow_key'] ?? '' );

		return array(
			'enabled' => ! empty( $tools['indexnow_enabled'] ) && 1 === preg_match( '/^[a-f0-9]{32}$/', $key ),
			'key'     => $key,
		);
	}

	public function key_location(): string {
		return home_url( '/' . $this->settings()['key'] . '.txt' );
	}

	/**
	 * Answer https://example.com/{key}.txt with the key (ownership proof).
	 */
	public function maybe_serve_key(): void {
		$s = $this->settings();
		if ( ! $s['enabled'] || empty( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}

		$path = (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only compared to the stored key.
		// Compare against the key file's path under this site's home URL (works in a subdirectory install).
		if ( (string) wp_parse_url( $this->key_location(), PHP_URL_PATH ) === $path ) {
			header( 'Content-Type: text/plain; charset=utf-8' );
			echo $s['key']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 32 hex characters.
			exit;
		}
	}

	/**
	 * May this post's URL be sent? Published, public, unprotected and not noindex.
	 */
	public function is_submittable( \WP_Post $post ): bool {
		if ( 'publish' !== $post->post_status || '' !== (string) $post->post_password ) {
			return false;
		}

		$public = (array) get_post_types( array( 'public' => true ), 'names' );
		if ( ! in_array( $post->post_type, $public, true ) || 'attachment' === $post->post_type ) {
			return false;
		}

		$stored  = get_option( Settings::OPTION, array() );
		$noindex = (array) ( $stored['titles']['noindex_post_types'] ?? array() );
		if ( in_array( $post->post_type, $noindex, true ) ) {
			return false;
		}

		$repository = Plugin::instance()->get( 'seo.meta_repository' );
		if ( ! $repository instanceof MetaRepository ) {
			$repository = new MetaRepository();
		}

		return ! $repository->get( (int) $post->ID, 'robots_noindex' )
			&& '1' !== (string) get_post_meta( $post->ID, '_yoast_wpseo_meta-robots-noindex', true );
	}

	/**
	 * @param int      $post_id
	 * @param \WP_Post $post
	 * @param bool     $update
	 * @param mixed    $post_before
	 */
	public function on_post_saved( $post_id, $post, $update = false, $post_before = null ): void {
		if ( ! $this->settings()['enabled'] || ! $post instanceof \WP_Post || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		if ( $this->is_submittable( $post ) ) {
			$this->enqueue( (string) get_permalink( $post ) );
		}
	}

	/**
	 * A page that stops being public is submitted too, so engines notice it is gone.
	 *
	 * @param string   $new_status
	 * @param string   $old_status
	 * @param \WP_Post $post
	 */
	public function on_status_change( $new_status, $old_status, $post ): void {
		if ( ! $this->settings()['enabled'] || ! $post instanceof \WP_Post || 'publish' !== $old_status || 'publish' === $new_status ) {
			return;
		}

		$probe              = clone $post;
		$probe->post_status = 'publish';
		if ( $this->is_submittable( $probe ) ) {
			$this->enqueue( (string) get_permalink( $post ) );
		}
	}

	public function enqueue( string $url ): void {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );

		// Only this site's own http(s) URLs may ever be submitted.
		if ( '' !== $url && 1 === preg_match( '#^https?://#i', $url ) && wp_parse_url( $url, PHP_URL_HOST ) === $host ) {
			$this->queue[ $url ] = true;
		}
	}

	/**
	 * @return string[]
	 */
	public function queued(): array {
		return array_keys( $this->queue );
	}

	/**
	 * Send the queued URLs in one request (called on shutdown). Returns the
	 * HTTP status, or null when nothing was sent.
	 */
	public function flush(): ?int {
		$s = $this->settings();
		if ( ! $s['enabled'] || empty( $this->queue ) ) {
			return null;
		}

		$urls        = array_slice( $this->queued(), 0, self::MAX_URLS );
		$this->queue = array();

		$body = array(
			'host'        => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
			'key'         => $s['key'],
			'keyLocation' => $this->key_location(),
			'urlList'     => $urls,
		);

		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request(); // Visitors never wait on the ping.
		}

		$response = wp_remote_post(
			self::ENDPOINT,
			array(
				'timeout' => 5,
				'headers' => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'    => wp_json_encode( $body ),
			)
		);

		$status = is_wp_error( $response ) ? null : (int) wp_remote_retrieve_response_code( $response );
		$ok     = null !== $status && $status >= 200 && $status < 300;

		// Only the destination, the size of the URL list and the outcome are logged — never the URLs or the key.
		Logger::record(
			array(
				'destination' => 'indexnow',
				'endpoint'    => self::ENDPOINT,
				'method'      => 'POST',
				'purpose'     => 'indexnow_ping',
				'trigger'     => function_exists( 'wp_doing_cron' ) && wp_doing_cron() ? 'scheduled' : 'admin_request',
				'outcome'     => $ok ? 'ok' : 'error',
				'status'      => $status,
				'error_code'  => is_wp_error( $response ) ? (string) $response->get_error_code() : ( $ok ? '' : 'http_' . (int) $status ),
				'sent'        => array( 'page_url' => strlen( implode( '', $urls ) ) ),
			)
		);

		return $status;
	}
}
