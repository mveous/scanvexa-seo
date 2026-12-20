<?php
/**
 * Site tools: automatic image ALT text, header/footer code, an HTML sitemap
 * shortcode, a primary-category picker and per-role access. Each tool is
 * small, local (no external requests) and off or neutral until configured.
 *
 * Settings live in one option, `scvx_extras`, saved by ExtrasActions.
 *
 * @package Scvx\Extras
 */

namespace Scvx\Extras;

use Scvx\Admin\Settings;
use Scvx\Core\Registrable;
use Scvx\SEO\Templates\Variables;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ExtrasModule implements Registrable {

	public const OPTION = 'scvx_extras';

	/** Role slug => the capability that role needs. */
	public const ROLE_CAPS = array(
		'administrator' => 'manage_options',
		'editor'        => 'edit_others_posts',
		'author'        => 'publish_posts',
		'contributor'   => 'edit_posts',
	);

	/** Actions that change the site or settings: only administrators or editors may hold them. */
	public const SENSITIVE_ACTIONS = array( 'manage_settings', 'run_scan', 'manage_redirects', 'approve_actions' );

	/**
	 * @return array{image_seo:array{enabled:bool,template:string,saved_templates:string[]},code:array{head:string,body:string,footer:string,skip_admins:bool},roles:array<string,string>}
	 */
	public static function options(): array {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();

		$image = isset( $saved['image_seo'] ) && is_array( $saved['image_seo'] ) ? $saved['image_seo'] : array();
		$code  = isset( $saved['code'] ) && is_array( $saved['code'] ) ? $saved['code'] : array();
		$roles = isset( $saved['roles'] ) && is_array( $saved['roles'] ) ? $saved['roles'] : array();

		return array(
			'image_seo' => self::resolve_image_settings( $image ),
			'code'      => array(
				'head'        => (string) ( $code['head'] ?? '' ),
				'body'        => (string) ( $code['body'] ?? '' ),
				'footer'      => (string) ( $code['footer'] ?? '' ),
				'skip_admins' => ! array_key_exists( 'skip_admins', $code ) || ! empty( $code['skip_admins'] ),
			),
			'roles'     => array_map( 'strval', $roles ),
		);
	}

	/** Read older settings until the combined option is saved explicitly. */
	private static function resolve_image_settings( array $image ): array {
		$template = is_string( $image['template'] ?? null ) ? $image['template'] : '';
		$enabled  = ! empty( $image['enabled'] );
		$saved    = (array) ( $image['saved_templates'] ?? array() );
		if ( empty( $image['merged'] ) ) {
			$settings       = get_option( Settings::OPTION, array() );
			$output         = is_array( $settings['output'] ?? null ) ? $settings['output'] : array();
			$legacy_enabled = ! empty( $output['auto_alt'] );
			$legacy         = is_string( $output['alt_pattern'] ?? null ) ? $output['alt_pattern'] : '';
			if ( $legacy_enabled && '' === trim( $legacy ) ) {
				$legacy = '%filename%';
			}
			if ( $enabled && '' === trim( $template ) ) {
				$template = '%title%';
			}
			$saved = array_merge( $saved, array( $template, $legacy ) );
			// Prefer the Site tools template when both features were enabled.
			if ( ! $enabled && ( $legacy_enabled || ( '' === trim( $template ) && '%filename%' !== $legacy ) ) ) {
				$template = $legacy;
			}
			$enabled = $enabled || $legacy_enabled;
		}

		return array(
			'enabled'         => $enabled,
			'template'        => '' === trim( $template ) ? '%title%' : $template,
			'saved_templates' => array_values( array_unique( array_filter( $saved, static fn( $value ) => is_string( $value ) && '' !== trim( $value ) ) ) ),
		);
	}

	/** Save through either settings UI without discarding recovered templates. */
	public static function image_settings_for_save( bool $enabled, string $template, array $imported_templates = array() ): array {
		$current = self::options()['image_seo'];
		$saved   = array();
		foreach ( $imported_templates as $value ) {
			if ( is_string( $value ) ) {
				$saved[] = sanitize_text_field( $value );
			}
		}

		return self::resolve_image_settings(
			array(
				'enabled'         => $enabled,
				'template'        => sanitize_text_field( $template ),
				'saved_templates' => array_merge( $saved, $current['saved_templates'] ),
				'merged'          => true,
			)
		) + array( 'merged' => true );
	}

	public function register(): void {
		$options = self::options();

		// Image SEO.
		if ( $options['image_seo']['enabled'] ) {
			add_filter( 'wp_get_attachment_image_attributes', array( $this, 'image_attributes' ), 20, 2 );
			add_filter( 'wp_content_img_tag', array( $this, 'content_image_tag' ), 20, 3 );
		}

		// Header / footer code.
		add_action( 'wp_head', array( $this, 'print_head_code' ), 99 );
		add_action( 'wp_body_open', array( $this, 'print_body_code' ), 1 );
		add_action( 'wp_footer', array( $this, 'print_footer_code' ), 99 );

		// HTML sitemap.
		add_shortcode( 'scvx_sitemap', array( $this, 'sitemap_shortcode' ) );
		foreach ( array( 'save_post', 'deleted_post', 'trashed_post' ) as $hook ) {
			add_action( $hook, array( $this, 'flush_sitemap_cache' ) );
		}

		// Primary category.
		add_action( 'init', array( $this, 'register_primary_meta' ), 25 );
		add_filter( 'post_link_category', array( $this, 'primary_permalink_category' ), 10, 3 );
		add_filter( 'scvx/breadcrumbs_primary_term_id', array( $this, 'primary_breadcrumb_term' ), 5, 3 );

		// Per-role access.
		add_filter( 'scvx/capability', array( $this, 'role_capability' ), 10, 2 );
	}

	// -----------------------------------------------------------------
	// Image ALT text.
	// -----------------------------------------------------------------

	/**
	 * Build ALT text from the template. Tokens: %title% (media title), %filename%,
	 * %post_title% (the page the image is attached to) and %site_name%.
	 */
	public function build_alt( int $attachment_id ): string {
		$template = self::options()['image_seo']['template'];
		$file     = (string) get_post_meta( $attachment_id, '_wp_attached_file', true );
		$name     = pathinfo( $file, PATHINFO_FILENAME );
		$name     = preg_replace( '/-\d+x\d+$|-scaled$|-e\d{10,}$/', '', $name );
		$name     = trim( (string) preg_replace( '/[-_]+/', ' ', (string) $name ) );
		$parent   = (int) get_post_field( 'post_parent', $attachment_id );

		$site_name = wp_strip_all_tags( get_bloginfo( 'name' ) );
		return Variables::replace(
			$template,
			array(
				'title'      => wp_strip_all_tags( get_the_title( $attachment_id ) ),
				'filename'   => $name,
				'post_title' => $parent ? wp_strip_all_tags( get_the_title( $parent ) ) : '',
				'site_name'  => $site_name,
				'sitename'   => $site_name,
			)
		);
	}

	/**
	 * @param array<string,string> $attributes
	 * @param \WP_Post             $attachment
	 * @return array<string,string>
	 */
	public function image_attributes( $attributes, $attachment ) {
		if ( ! is_array( $attributes ) || ! $attachment instanceof \WP_Post ) {
			return $attributes;
		}
		if ( isset( $attributes['alt'] ) && '' !== trim( (string) $attributes['alt'] ) ) {
			return $attributes;
		}

		$alt = $this->build_alt( (int) $attachment->ID );
		if ( '' !== $alt ) {
			$attributes['alt'] = $alt;
		}

		return $attributes;
	}

	/**
	 * Images inside post content that have no ALT text at all.
	 *
	 * @param string $image         The <img> tag.
	 * @param string $context       Filter context.
	 * @param int    $attachment_id Attachment id, 0 when unknown.
	 */
	public function content_image_tag( $image, $context = '', $attachment_id = 0 ) {
		unset( $context );

		if ( ! is_string( $image ) || ! $attachment_id ) {
			return $image;
		}
		if ( preg_match( '/\salt=(["\'])(.*?)\1/i', $image, $match ) && '' !== trim( $match[2] ) ) {
			return $image;
		}
		// An explicit alt="" marks a decorative image; leave those alone when the media library says so.
		if ( preg_match( '/\salt=(["\'])\1/i', $image ) && '' === (string) get_post_meta( (int) $attachment_id, '_wp_attachment_image_alt', true ) && ! apply_filters( 'scvx/image_seo_fill_empty_alt', true, $attachment_id ) ) {
			return $image;
		}

		$alt = $this->build_alt( (int) $attachment_id );
		if ( '' === $alt ) {
			return $image;
		}

		$attribute = ' alt="' . esc_attr( $alt ) . '"';
		if ( preg_match( '/\salt=(["\'])\1/i', $image ) ) {
			return (string) preg_replace_callback( '/\salt=(["\'])\1/i', static fn() => $attribute, $image, 1 );
		}

		return (string) preg_replace_callback( '/<img\b/i', static fn() => '<img' . $attribute, $image, 1 );
	}

	// -----------------------------------------------------------------
	// Header / footer code.
	// -----------------------------------------------------------------

	private function should_print_code(): bool {
		if ( is_admin() || is_feed() || is_robots() || is_customize_preview() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return false;
		}
		if ( self::options()['code']['skip_admins'] && current_user_can( 'manage_options' ) ) {
			return false;
		}

		return true;
	}

	private function print_code( string $slot ): void {
		if ( ! $this->should_print_code() ) {
			return;
		}

		$code = trim( self::options()['code'][ $slot ] );
		if ( '' !== $code ) {
			// Printed as written on purpose: this is the administrator's own tracking or verification snippet. Saving it requires the unfiltered_html capability.
			echo "\n" . $code . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	public function print_head_code(): void {
		$this->print_code( 'head' );
	}

	public function print_body_code(): void {
		$this->print_code( 'body' );
	}

	public function print_footer_code(): void {
		$this->print_code( 'footer' );
	}

	// -----------------------------------------------------------------
	// HTML sitemap shortcode: [scvx_sitemap post_types="page,post" limit="500" dates="no"].
	// -----------------------------------------------------------------

	/**
	 * @param array<string,string>|string $atts
	 */
	public function sitemap_shortcode( $atts ): string {
		$atts = shortcode_atts(
			array(
				'post_types' => 'page,post',
				'limit'      => '500',
				'dates'      => 'no',
			),
			is_array( $atts ) ? $atts : array(),
			'scvx_sitemap'
		);

		$types = array_values(
			array_filter(
				array_map( 'sanitize_key', explode( ',', $atts['post_types'] ) ),
				static function ( $type ) {
					$object = get_post_type_object( $type );
					return $object && $object->public && 'attachment' !== $type;
				}
			)
		);
		if ( ! $types ) {
			return '';
		}

		$limit = max( 1, min( 2000, (int) $atts['limit'] ) );
		$dates = in_array( strtolower( $atts['dates'] ), array( 'yes', '1', 'true' ), true );
		$key   = 'scvx_html_sitemap_' . md5( wp_json_encode( array( $types, $limit, $dates ) ) );

		$html = get_transient( $key );
		if ( false !== $html ) {
			return (string) $html;
		}

		ob_start();
		echo '<div class="scvx-html-sitemap">';
		foreach ( $types as $type ) {
			$ids = get_posts(
				array(
					'post_type'              => $type,
					'post_status'            => 'publish',
					'posts_per_page'         => $limit,
					'orderby'                => 'title',
					'order'                  => 'ASC',
					'fields'                 => 'ids',
					'has_password'           => false,
					'no_found_rows'          => true,
					'update_post_term_cache' => false,
					'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one capped query, result cached for 12 hours.
						'relation' => 'OR',
						array(
							'key'     => '_scvx_robots_noindex',
							'compare' => 'NOT EXISTS',
						),
						array(
							'key'     => '_scvx_robots_noindex',
							'value'   => '1',
							'compare' => '!=',
						),
					),
				)
			);
			if ( ! $ids ) {
				continue;
			}

			$object = get_post_type_object( $type );
			printf( '<h2>%s</h2><ul>', esc_html( $object ? $object->labels->name : $type ) );
			foreach ( $ids as $id ) {
				printf(
					'<li><a href="%s">%s</a>%s</li>',
					esc_url( (string) get_permalink( $id ) ),
					esc_html( wp_strip_all_tags( get_the_title( $id ) ) ),
					$dates ? ' <span class="scvx-html-sitemap__date">' . esc_html( get_the_modified_date( '', $id ) ) . '</span>' : '' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped on the same line.
				);
			}
			echo '</ul>';
		}
		echo '</div>';
		$html = (string) ob_get_clean();

		set_transient( $key, $html, 12 * HOUR_IN_SECONDS );

		return $html;
	}

	public function flush_sitemap_cache(): void {
		global $wpdb;

		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- clears this module's own transients by prefix.
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_scvx_html_sitemap_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_scvx_html_sitemap_' ) . '%'
			)
		);
	}

	// -----------------------------------------------------------------
	// Primary category.
	// -----------------------------------------------------------------

	public function register_primary_meta(): void {
		register_post_meta(
			'post',
			'_scvx_primary_category',
			array(
				'single'            => true,
				'type'              => 'integer',
				'default'           => 0,
				'show_in_rest'      => true,
				'sanitize_callback' => 'absint',
				'auth_callback'     => static function ( $allowed, $meta_key, $post_id ) {
					unset( $allowed, $meta_key );
					return current_user_can( 'edit_post', (int) $post_id );
				},
			)
		);
	}

	/**
	 * Use the primary category in the %category% permalink structure.
	 *
	 * @param \WP_Term   $category   Chosen category.
	 * @param \WP_Term[] $categories All categories of the post.
	 * @param \WP_Post   $post       The post.
	 */
	public function primary_permalink_category( $category, $categories, $post ) {
		if ( ! $post instanceof \WP_Post || ! is_array( $categories ) ) {
			return $category;
		}

		$primary = (int) get_post_meta( $post->ID, '_scvx_primary_category', true );
		foreach ( $categories as $candidate ) {
			if ( $primary && (int) $candidate->term_id === $primary ) {
				return $candidate;
			}
		}

		return $category;
	}

	public function primary_breadcrumb_term( $term_id, $post_id, $taxonomy ) {
		if ( 'category' !== $taxonomy ) {
			return $term_id;
		}

		$primary = (int) get_post_meta( (int) $post_id, '_scvx_primary_category', true );

		return $primary ? $primary : $term_id;
	}

	// -----------------------------------------------------------------
	// Per-role access.
	// -----------------------------------------------------------------

	/**
	 * @param string $capability Default capability for the action.
	 * @param string $action     Plugin action id.
	 */
	public function role_capability( $capability, $action ) {
		$roles = self::options()['roles'];
		$role  = $roles[ (string) $action ] ?? '';

		if ( '' === $role || ! isset( self::ROLE_CAPS[ $role ] ) ) {
			return $capability;
		}
		if ( in_array( $action, self::SENSITIVE_ACTIONS, true ) && ! in_array( $role, array( 'administrator', 'editor' ), true ) ) {
			return $capability;
		}

		return self::ROLE_CAPS[ $role ];
	}
}
