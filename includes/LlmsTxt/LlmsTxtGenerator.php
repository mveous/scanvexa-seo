<?php
/**
 * llms.txt / llms-full.txt generator (llmstxt.org structure).
 *
 * Served dynamically through a rewrite rule and cached in a transient that is
 * invalidated whenever content that could appear in the file changes. The
 * output is validated against the spec before it is cached or served, and the
 * generator stands down (registers no rewrite rule, serves nothing) when a
 * physical file or another plugin already owns the URL. It never writes a file.
 *
 * @package Scvx\LlmsTxt
 */

namespace Scvx\LlmsTxt;

use Scvx\Admin\Settings;
use Scvx\Content\Text;
use Scvx\Core\Plugin;
use Scvx\Core\Registrable;
use Scvx\SEO\Metadata\MetaRepository;
use Scvx\SEO\Templates\SearchAppearance;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class LlmsTxtGenerator implements Registrable {

	public const QUERY_VAR   = 'scvx_llms';
	public const VERSION_OPT = 'scvx_llms_version';
	public const ERRORS_KEY  = 'scvx_llms_errors';
	private const CACHE_TTL  = 6 * HOUR_IN_SECONDS;

	/** Third-party SEO plugins' noindex meta, honoured so their noindex pages are never listed. */
	private const YOAST_NOINDEX_KEY    = '_yoast_wpseo_meta-robots-noindex';
	private const RANK_MATH_ROBOTS_KEY = 'rank_math_robots';

	/** @var string[] Problems from the most recent build (empty when it was valid or merely empty). */
	private array $errors = array();

	public function register(): void {
		add_action( 'init', array( $this, 'add_rewrite_rules' ) );
		add_filter( 'query_vars', array( $this, 'add_query_vars' ) );
		// Late priority so a plugin that serves /llms.txt at the default priority wins.
		add_action( 'template_redirect', array( $this, 'maybe_serve' ), 20 );
		add_filter( 'redirect_canonical', array( $this, 'skip_canonical_redirect' ) );

		add_action( 'save_post', array( $this, 'purge_for_post' ) );
		add_action( 'deleted_post', array( $this, 'purge_for_post' ) );
		add_action( 'transition_post_status', array( $this, 'purge_on_transition' ), 10, 3 );
		add_action( 'added_post_meta', array( $this, 'purge_on_meta' ), 10, 3 );
		add_action( 'updated_post_meta', array( $this, 'purge_on_meta' ), 10, 3 );
		add_action( 'deleted_post_meta', array( $this, 'purge_on_meta' ), 10, 3 );

		foreach ( array( 'blogname', 'blogdescription', 'blog_public', 'home', 'siteurl', 'permalink_structure' ) as $option ) {
			add_action( 'update_option_' . $option, array( $this, 'purge' ) );
		}
		add_action( 'update_option_' . Settings::OPTION, array( $this, 'on_settings_updated' ), 10, 2 );
	}

	// -----------------------------------------------------------------
	// Settings.
	// -----------------------------------------------------------------

	/**
	 * @return array{enabled:bool,post_types:string[],include_full:bool,summary:string,max_links:int}
	 */
	public function settings(): array {
		$defaults = Settings::defaults()['llms'];
		$stored   = get_option( Settings::OPTION, array() );
		$stored   = is_array( $stored ) && isset( $stored['llms'] ) && is_array( $stored['llms'] ) ? $stored['llms'] : array();
		$merged   = array_replace( $defaults, $stored );

		return array(
			'enabled'      => ! empty( $merged['enabled'] ),
			'post_types'   => array_values( array_map( 'strval', (array) $merged['post_types'] ) ),
			'include_full' => ! empty( $merged['include_full'] ),
			'summary'      => (string) $merged['summary'],
			'max_links'    => max( 1, min( 1000, (int) $merged['max_links'] ) ),
		);
	}

	/**
	 * Selected post types that are still public (attachments never listed).
	 *
	 * @return string[]
	 */
	public function selected_post_types(): array {
		$public = (array) get_post_types( array( 'public' => true ), 'names' );
		unset( $public['attachment'] );

		$selected = array_values( array_intersect( $this->settings()['post_types'], array_values( $public ) ) );

		/**
		 * Filters the post types listed in llms.txt.
		 *
		 * @param string[] $selected
		 */
		return array_values( array_map( 'strval', (array) apply_filters( 'scvx/llms_txt_post_types', $selected ) ) );
	}

	// -----------------------------------------------------------------
	// Conflict detection.
	// -----------------------------------------------------------------

	/**
	 * Is something else already providing llms.txt (or llms-full.txt)?
	 *
	 * @return array{type:string,message:string}|null Null when this plugin may serve the URLs.
	 */
	public function detect_conflict(): ?array {
		$roots = array( ABSPATH );
		if ( function_exists( 'get_home_path' ) ) {
			$roots[] = get_home_path();
		}

		foreach ( array_unique( $roots ) as $root ) {
			foreach ( array( 'llms.txt', 'llms-full.txt' ) as $file ) {
				if ( file_exists( rtrim( (string) $root, '/\\' ) . '/' . $file ) ) {
					return array(
						'type'    => 'file',
						/* translators: %s: file name */
						'message' => sprintf( __( 'A physical %s file exists in the site root. The web server serves it before WordPress runs, so Scanvexa SEO will not generate or overwrite it. Delete or rename the file to let Scanvexa SEO serve llms.txt.', 'scanvexa-seo' ), $file ),
					);
				}
			}
		}

		// Check if another active SEO plugin is already generating llms.txt.
		if ( class_exists( '\WPSEO_Options' ) && \WPSEO_Options::get( 'enable_llms_txt', false ) ) {
			return array(
				'type'    => 'plugin',
				'message' => __( 'Yoast SEO is already generating llms.txt. Turn that feature off in Yoast SEO before enabling it here.', 'scanvexa-seo' ),
			);
		}

		/**
		 * Lets other plugins (or a site owner) declare they already own llms.txt.
		 * Return a human-readable plugin name to report a conflict.
		 *
		 * @param string $owner Empty string when nobody else claims the URL.
		 */
		$owner = (string) apply_filters( 'scvx/llms_txt_external_provider', '' );
		if ( '' !== $owner ) {
			return array(
				'type'    => 'plugin',
				/* translators: %s: plugin name */
				'message' => sprintf( __( '%s already provides llms.txt. Scanvexa SEO will not serve it.', 'scanvexa-seo' ), $owner ),
			);
		}

		return null;
	}

	public function is_active(): bool {
		return $this->settings()['enabled'] && null === $this->detect_conflict();
	}

	// -----------------------------------------------------------------
	// Routing + serving.
	// -----------------------------------------------------------------

	public function add_rewrite_rules(): void {
		if ( ! $this->is_active() ) {
			return;
		}

		add_rewrite_rule( '^llms\.txt$', 'index.php?' . self::QUERY_VAR . '=index', 'top' );
		if ( $this->settings()['include_full'] ) {
			add_rewrite_rule( '^llms-full\.txt$', 'index.php?' . self::QUERY_VAR . '=full', 'top' );
		}
	}

	/**
	 * @param string[] $vars
	 *
	 * @return string[]
	 */
	public function add_query_vars( array $vars ): array {
		$vars[] = self::QUERY_VAR;

		return $vars;
	}

	/**
	 * @param string|false $redirect
	 *
	 * @return string|false
	 */
	public function skip_canonical_redirect( $redirect ) {
		$target = get_query_var( self::QUERY_VAR );

		return ( '' !== $target && false !== $target ) ? false : $redirect;
	}

	public function maybe_serve(): void {
		$target = get_query_var( self::QUERY_VAR );

		if ( 'index' !== $target && 'full' !== $target ) {
			return;
		}

		$full = 'full' === $target;

		if ( ! $this->is_active() || ! get_option( 'blog_public' ) || ( $full && ! $this->settings()['include_full'] ) ) {
			$this->not_found();
			return;
		}

		$body = $this->get_output( $full );

		if ( null === $body ) {
			if ( empty( $this->errors ) ) {
				$this->not_found(); // Nothing publishable yet.
				return;
			}

			status_header( 503 );
			header( 'Retry-After: 300' );
			header( 'Content-Type: text/plain; charset=UTF-8' );
			echo 'llms.txt is temporarily unavailable.';
			exit;
		}

		$etag = '"' . md5( $body ) . '"';
		header( 'Content-Type: text/plain; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex' );
		header( 'X-Scvx-Llms: 1' );
		header( 'Cache-Control: public, max-age=3600' );
		header( 'ETag: ' . $etag );

		if ( isset( $_SERVER['HTTP_IF_NONE_MATCH'] ) && trim( wp_unslash( $_SERVER['HTTP_IF_NONE_MATCH'] ) ) === $etag ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared, never output.
			status_header( 304 );
			exit;
		}

		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain-text Markdown, validated by LlmsTxtValidator.
		exit;
	}

	private function not_found(): void {
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
	}

	// -----------------------------------------------------------------
	// Output: cache -> build -> validate.
	// -----------------------------------------------------------------

	/**
	 * Validated file body, from cache when fresh. Null when there is nothing
	 * to publish (no errors) or the output failed validation (errors set).
	 */
	public function get_output( bool $full = false ): ?string {
		$this->errors = array();
		$key          = $full ? 'scvx_llms_full' : 'scvx_llms_index';
		$version      = (string) get_option( self::VERSION_OPT, '0' );
		$cached       = get_transient( $key );

		if ( is_array( $cached ) && isset( $cached['v'], $cached['body'] ) && $cached['v'] === $version ) {
			return (string) $cached['body'];
		}

		$body = $this->build( $full );

		if ( null === $body ) {
			return null;
		}

		/**
		 * Filters the generated llms.txt body. The result is validated again,
		 * so a filter cannot publish a malformed file.
		 *
		 * @param string $body
		 * @param bool   $full
		 */
		$body = (string) apply_filters( 'scvx/llms_txt_content', $body, $full );

		$this->errors = LlmsTxtValidator::validate( $body, $full );
		set_transient( self::ERRORS_KEY . ( $full ? '_full' : '' ), $this->errors, DAY_IN_SECONDS );

		if ( ! empty( $this->errors ) ) {
			return null; // Never cache or serve invalid output.
		}

		// $version was read before the build: a purge that raced with it leaves a stale stamp, so the entry is rebuilt next time.
		set_transient(
			$key,
			array(
				'v'    => $version,
				'body' => $body,
			),
			self::CACHE_TTL
		);

		return $body;
	}

	/**
	 * @return string[]
	 */
	public function last_errors(): array {
		return $this->errors;
	}

	/**
	 * Build the Markdown. Null when no eligible content exists.
	 */
	public function build( bool $full = false ): ?string {
		$settings = $this->settings();
		$sections = array();

		foreach ( $this->selected_post_types() as $type ) {
			$posts = $this->eligible_posts( $type, $full ? min( $settings['max_links'], 200 ) : $settings['max_links'] );
			if ( empty( $posts ) ) {
				continue;
			}

			$object = get_post_type_object( $type );
			$label  = $object && isset( $object->labels->name ) ? (string) $object->labels->name : $type;

			$sections[] = array( $this->one_line( $label, 80 ), $posts );
		}

		if ( empty( $sections ) ) {
			return null;
		}

		$name    = $this->one_line( (string) get_bloginfo( 'name' ), 120 );
		$name    = '' !== $name ? $name : (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$summary = $this->one_line( '' !== trim( $settings['summary'] ) ? $settings['summary'] : (string) get_bloginfo( 'description' ), 400 );
		if ( '' === $summary ) {
			/* translators: %s: site name */
			$summary = $this->one_line( sprintf( __( 'Pages and posts published on %s.', 'scanvexa-seo' ), $name ), 400 );
		}

		$out = '# ' . $name . "\n\n> " . $summary . "\n";

		foreach ( $sections as list( $label, $posts ) ) {
			$out .= "\n## " . ( '' !== $label ? $label : 'Pages' ) . "\n\n";

			foreach ( $posts as $post ) {
				$out .= $full ? $this->full_entry( $post ) : $this->link_entry( $post );
			}
		}

		return rtrim( $out ) . "\n";
	}

	private function link_entry( \WP_Post $post ): string {
		$line  = '- [' . $this->link_text( $post ) . '](' . $this->link_url( $post ) . ')';
		$notes = $this->notes( $post );

		return $line . ( '' !== $notes ? ': ' . $notes : '' ) . "\n";
	}

	private function full_entry( \WP_Post $post ): string {
		$limit = max( 500, (int) apply_filters( 'scvx/llms_txt_full_chars', 8000 ) );
		$body  = $this->plain_body( (string) $post->post_content, $limit );
		$entry = '### ' . $this->link_text( $post ) . "\n\nURL: " . $this->link_url( $post ) . "\n";
		$notes = $this->notes( $post );

		if ( '' !== $notes ) {
			$entry .= "\n> " . $notes . "\n";
		}

		return $entry . ( '' !== $body ? "\n" . $body . "\n" : '' ) . "\n";
	}

	// -----------------------------------------------------------------
	// Eligibility: only published, unprotected, indexable content.
	// -----------------------------------------------------------------

	/**
	 * @return \WP_Post[]
	 */
	private function eligible_posts( string $type, int $limit ): array {
		$query = new \WP_Query(
			array(
				'post_type'           => $type,
				'post_status'         => 'publish',
				'has_password'        => false,
				'posts_per_page'      => $limit,
				'orderby'             => 'modified',
				'order'               => 'DESC',
				'no_found_rows'       => true,
				'ignore_sticky_posts' => true,
			)
		);

		$selected = $this->selected_post_types();
		$posts    = array();

		// Re-check every row in PHP: the query args are not a security boundary.
		foreach ( $query->posts as $post ) {
			if ( $post instanceof \WP_Post && $this->is_eligible( $post, $selected ) ) {
				$posts[] = $post;
			}
		}

		return $posts;
	}

	/**
	 * @param string[]|null $selected Selected types (computed when null).
	 */
	public function is_eligible( \WP_Post $post, ?array $selected = null ): bool {
		$selected = $selected ?? $this->selected_post_types();

		if ( 'publish' !== $post->post_status
			|| '' !== (string) $post->post_password
			|| ! in_array( $post->post_type, $selected, true )
			|| $this->is_noindex( (int) $post->ID )
		) {
			return false;
		}

		/**
		 * Last-chance exclusion. Only consulted for posts that already passed
		 * every check, so it can remove a post but never add one.
		 *
		 * @param bool     $include
		 * @param \WP_Post $post
		 */
		return (bool) apply_filters( 'scvx/llms_txt_include_post', true, $post );
	}

	private function is_noindex( int $post_id ): bool {
		$repository = Plugin::instance()->get( 'seo.meta_repository' );
		if ( ! $repository instanceof MetaRepository ) {
			$repository = new MetaRepository();
		}

		if ( $repository->get( $post_id, 'robots_noindex' ) ) {
			return true;
		}

		if ( '1' === (string) get_post_meta( $post_id, self::YOAST_NOINDEX_KEY, true ) ) {
			return true;
		}

		$rank_math = get_post_meta( $post_id, self::RANK_MATH_ROBOTS_KEY, true );

		return is_array( $rank_math ) && in_array( 'noindex', $rank_math, true );
	}

	// -----------------------------------------------------------------
	// Text helpers.
	// -----------------------------------------------------------------

	private function link_text( \WP_Post $post ): string {
		$text = str_replace( array( '[', ']', '\\' ), '', $this->one_line( (string) get_the_title( $post ), 200 ) );
		$text = trim( $text );

		return '' !== $text ? $text : __( 'Untitled', 'scanvexa-seo' );
	}

	private function link_url( \WP_Post $post ): string {
		$url = (string) get_permalink( $post );

		return str_replace( array( ' ', '(', ')', '<', '>' ), array( '%20', '%28', '%29', '%3C', '%3E' ), $url );
	}

	private function notes( \WP_Post $post ): string {
		$repository = Plugin::instance()->get( 'seo.meta_repository' );
		if ( ! $repository instanceof MetaRepository ) {
			$repository = new MetaRepository();
		}

		$note = (string) $repository->get( (int) $post->ID, 'description' );
		if ( false !== strpos( $note, '%' ) ) {
			$note = ( new SearchAppearance() )->resolve_for_post( $post, $note );
		}
		if ( '' === trim( $note ) ) {
			$note = (string) $post->post_excerpt;
		}

		return $this->one_line( $note, 160 );
	}

	/**
	 * Strip tags/entities, collapse whitespace to one line, cap the length.
	 */
	private function one_line( string $text, int $max ): string {
		$text = Text::plain( $text );

		if ( mb_strlen( $text ) > $max ) {
			$text = rtrim( mb_substr( $text, 0, $max - 1 ) ) . '…';
		}

		return $text;
	}

	/**
	 * Plain-text page body for llms-full.txt. Shortcodes are stripped rather
	 * than executed, and lines that would read as Markdown headings are escaped
	 * so page content can never alter the file's structure.
	 */
	private function plain_body( string $content, int $limit ): string {
		$text = wp_strip_all_tags( Text::without_shortcodes( $content ) );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = (string) preg_replace( "/\r\n|\r/", "\n", $text );
		$text = trim( (string) preg_replace( "/\n{3,}/", "\n\n", $text ) );

		if ( mb_strlen( $text ) > $limit ) {
			$text = rtrim( mb_substr( $text, 0, $limit ) ) . '…';
		}

		return (string) preg_replace( '/^(\s*)(#)/m', '$1\\\\$2', $text );
	}

	// -----------------------------------------------------------------
	// Cache invalidation.
	// -----------------------------------------------------------------

	/**
	 * Invalidate both files. A new version stamp (rather than only deleting
	 * transients) also defeats a build that was already in flight.
	 */
	public function purge(): void {
		update_option( self::VERSION_OPT, (string) microtime( true ), false );
		delete_transient( 'scvx_llms_index' );
		delete_transient( 'scvx_llms_full' );
	}

	public function purge_for_post( int $post_id = 0 ): void {
		if ( $post_id && ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) ) {
			return;
		}

		$type = $post_id ? get_post_type( $post_id ) : false;

		// Unknown type (already deleted) -> purge; known but unlisted type -> nothing to do.
		if ( false !== $type && ! in_array( $type, $this->selected_post_types(), true ) ) {
			return;
		}

		$this->purge();
	}

	/**
	 * @param string   $new_status
	 * @param string   $old_status
	 * @param \WP_Post $post
	 */
	public function purge_on_transition( $new_status, $old_status, $post ): void {
		if ( $new_status !== $old_status && ( 'publish' === $new_status || 'publish' === $old_status ) && $post instanceof \WP_Post ) {
			$this->purge_for_post( (int) $post->ID );
		}
	}

	/**
	 * @param int    $meta_id
	 * @param int    $post_id
	 * @param string $meta_key
	 */
	public function purge_on_meta( $meta_id, $post_id, $meta_key ): void {
		$repository = new MetaRepository();
		$watched    = array(
			$repository->meta_key( 'robots_noindex' ),
			$repository->meta_key( 'description' ),
			self::YOAST_NOINDEX_KEY,
			self::RANK_MATH_ROBOTS_KEY,
		);

		if ( in_array( $meta_key, $watched, true ) ) {
			$this->purge_for_post( (int) $post_id );
		}
	}

	/**
	 * @param mixed $old
	 * @param mixed $new
	 */
	public function on_settings_updated( $old, $new ): void {
		$before = is_array( $old ) && isset( $old['llms'] ) ? $old['llms'] : array();
		$after  = is_array( $new ) && isset( $new['llms'] ) ? $new['llms'] : array();

		if ( $before === $after ) {
			return;
		}

		// Rewrite rules depend on enabled/include_full; reuse the plugin's existing flush flag.
		if ( ( $before['enabled'] ?? false ) !== ( $after['enabled'] ?? false ) || ( $before['include_full'] ?? false ) !== ( $after['include_full'] ?? false ) ) {
			update_option( 'scvx_flush_rewrite', 1 );
		}

		$this->purge();
	}

	/**
	 * Snapshot for the settings screen.
	 *
	 * @return array{enabled:bool,url:string,full_url:string,conflict:?array,errors:string[],empty:bool}
	 */
	public function status(): array {
		$settings = $this->settings();
		$conflict = $this->detect_conflict();
		$errors   = array();
		$empty    = false;

		if ( $settings['enabled'] && null === $conflict ) {
			if ( null === $this->get_output( false ) ) {
				$errors = $this->errors;
				$empty  = empty( $errors );
			}
			if ( $settings['include_full'] && empty( $errors ) && ! $empty ) {
				$this->get_output( true );
				$errors = $this->errors;
			}
		}

		return array(
			'enabled'  => $settings['enabled'],
			'url'      => home_url( '/llms.txt' ),
			'full_url' => home_url( '/llms-full.txt' ),
			'conflict' => $conflict,
			'errors'   => $errors,
			'empty'    => $empty,
		);
	}
}
