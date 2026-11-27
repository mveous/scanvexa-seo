<?php
/**
 * Multilingual module: hreflang, sitemap alternates, language-aware AI and a
 * settings tab. Inert unless Polylang or WPML is active.
 *
 * @package Scvx\Modules\Multilingual
 */

namespace Scvx\Modules\Multilingual;

use Scvx\Admin\Menu;
use Scvx\Core\Plugin;
use Scvx\Core\Registrable;
use Scvx\Features\CapabilityManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class MultilingualModule implements Registrable {

	private const TAB = 'multilingual';

	public function register(): void {
		add_filter( 'scvx/settings_tabs', array( $this, 'add_tab' ) );
		add_action( 'admin_post_scvx_save_multilingual', array( $this, 'handle_save' ) );
		add_filter(
			'scvx/rest_controllers',
			static function ( $controllers ) {
				$controllers   = (array) $controllers;
				$controllers[] = new MultilingualApi();
				return $controllers;
			}
		);
		// Other plugins load in any order; wait until all of them are loaded.
		if ( did_action( 'plugins_loaded' ) ) {
			$this->boot();
		} else {
			add_action( 'plugins_loaded', array( $this, 'boot' ), 20 );
		}
	}

	public function boot(): void {
		$adapter = Multilingual::adapter();
		if ( ! $adapter ) {
			return;
		}

		if ( Multilingual::hreflang_enabled() ) {
			// Avoid duplicates: silence the other plugin's own tags.
			if ( $adapter->outputs_hreflang() ) {
				$adapter->disable_native_hreflang();
			}
			add_action( 'wp_head', array( $this, 'print_hreflang' ), 3 );
		}

		if ( Multilingual::options()['sitemap'] ) {
			add_filter(
				'scvx/sitemap_urlset_namespaces',
				static function ( $namespaces ) {
					return (string) $namespaces . ' xmlns:xhtml="http://www.w3.org/1999/xhtml"';
				}
			);
			add_filter(
				'scvx/sitemap_url_extra',
				static function ( $extra, $post ) {
					return (string) $extra . ( $post instanceof \WP_Post ? Multilingual::sitemap_alternates( (int) $post->ID ) : '' );
				},
				10,
				2
			);
		}

		if ( Multilingual::options()['ai'] ) {
			add_filter( 'scvx/base_system_prompt', array( $this, 'filter_prompt' ) );
		}
	}

	public function print_hreflang(): void {
		$links = array();
		if ( is_singular() ) {
			$links = Multilingual::post_links( (int) get_queried_object_id() );
		} elseif ( is_front_page() || is_home() ) {
			$links = Multilingual::home_links();
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term instanceof \WP_Term ) {
				$links = Multilingual::term_links( (int) $term->term_id, $term->taxonomy );
			}
		}

		// Escaped inside HreflangBuilder::render().
		echo HreflangBuilder::render( $links ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Adds a language instruction while the AI works on a post written in a
	 * language other than the site language.
	 *
	 * @param mixed $prompt Base system prompt.
	 */
	public function filter_prompt( $prompt ): string {
		$prompt  = (string) $prompt;
		$post_id = $this->ai_post_id();
		$adapter = Multilingual::adapter();
		if ( $post_id <= 0 || ! $adapter ) {
			return $prompt;
		}
		$code = $adapter->language_of( $post_id );
		if ( ! $code || $code === $adapter->default_language() ) {
			return $prompt;
		}
		foreach ( $adapter->languages() as $lang ) {
			if ( $lang['code'] === $code ) {
				$name = preg_replace( '/[^\p{L}\p{N} \-()]/u', '', $lang['name'] );

				/* translators: %s: language name */
				return $prompt . ' ' . sprintf( 'Respond in %s, the language of this content.', $name );
			}
		}

		return $prompt;
	}

	private function ai_post_id(): int {
		$id = (int) apply_filters( 'scvx/multilingual_ai_post_id', 0 );
		if ( $id <= 0 && is_admin() ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing -- read-only lookup, capability checked below.
			$raw = $_REQUEST['post_id'] ?? ( $_REQUEST['post'] ?? 0 );
			$id  = is_scalar( $raw ) ? absint( $raw ) : 0;
		}

		return $id > 0 && current_user_can( 'edit_post', $id ) ? $id : 0;
	}

	/**
	 * @param mixed $tabs Tabs so far.
	 * @return array<string,mixed>
	 */
	public function add_tab( $tabs ): array {
		$tabs              = is_array( $tabs ) ? $tabs : array();
		$tabs[ self::TAB ] = array(
			'label'  => __( 'Multilingual', 'scanvexa-seo' ),
			'icon'   => 'translation',
			'desc'   => __( 'hreflang tags, sitemap alternates and language-aware AI for sites using Polylang or WPML.', 'scanvexa-seo' ),
			'render' => array( $this, 'render' ),
		);

		return $tabs;
	}

	public function render(): void {
		$adapter = Multilingual::adapter();
		$o       = Multilingual::options();
		?>
		<div class="scvx-extras">
			<section class="scvx-card">
				<div class="scvx-card__header"><h3 class="scvx-card__title"><?php esc_html_e( 'Status', 'scanvexa-seo' ); ?></h3></div>
				<?php if ( ! $adapter ) : ?>
					<div class="notice notice-info inline"><p><?php esc_html_e( 'No multilingual plugin detected. Install and activate Polylang or WPML and these options will apply automatically. Until then this module does nothing.', 'scanvexa-seo' ); ?></p></div>
				<?php else : ?>
					<?php $this->render_status( $adapter ); ?>
				<?php endif; ?>
			</section>

			<section class="scvx-card">
				<div class="scvx-card__header"><h3 class="scvx-card__title"><?php esc_html_e( 'Settings', 'scanvexa-seo' ); ?></h3></div>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="scvx-form">
					<input type="hidden" name="action" value="scvx_save_multilingual" />
					<?php wp_nonce_field( 'scvx_settings' ); ?>

					<div class="scvx-field">
						<label for="scvx-ml-hreflang"><?php esc_html_e( 'Output hreflang tags', 'scanvexa-seo' ); ?></label>
						<select id="scvx-ml-hreflang" name="multilingual[output_hreflang]">
							<option value="auto" <?php selected( null === $o['output_hreflang'] ); ?>><?php esc_html_e( 'Automatic (only if the multilingual plugin does not print them)', 'scanvexa-seo' ); ?></option>
							<option value="1" <?php selected( true === $o['output_hreflang'] ); ?>><?php esc_html_e( 'On (replace the multilingual plugin\'s own tags)', 'scanvexa-seo' ); ?></option>
							<option value="0" <?php selected( false === $o['output_hreflang'] ); ?>><?php esc_html_e( 'Off', 'scanvexa-seo' ); ?></option>
						</select>
						<p class="scvx-field__help"><?php esc_html_e( 'Only published, indexable translations are listed. When on, the other plugin\'s tags are switched off so they are never duplicated.', 'scanvexa-seo' ); ?></p>
					</div>

					<div class="scvx-field">
						<label for="scvx-ml-default"><?php esc_html_e( 'x-default language', 'scanvexa-seo' ); ?></label>
						<select id="scvx-ml-default" name="multilingual[x_default]">
							<option value=""><?php esc_html_e( 'Use the default language of the multilingual plugin', 'scanvexa-seo' ); ?></option>
							<?php foreach ( $adapter ? $adapter->languages() : array() as $lang ) : ?>
								<option value="<?php echo esc_attr( $lang['code'] ); ?>" <?php selected( $o['x_default'], $lang['code'] ); ?>><?php echo esc_html( $lang['name'] ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>

					<div class="scvx-field scvx-field--checkbox">
						<label><input type="checkbox" name="multilingual[sitemap]" value="1" <?php checked( $o['sitemap'] ); ?> /> <?php esc_html_e( 'Add language alternates to the XML sitemap', 'scanvexa-seo' ); ?></label>
					</div>
					<div class="scvx-field scvx-field--checkbox">
						<label><input type="checkbox" name="multilingual[ai]" value="1" <?php checked( $o['ai'] ); ?> /> <?php esc_html_e( 'Language-aware AI (answer in the language of the post being worked on)', 'scanvexa-seo' ); ?></label>
					</div>

					<button type="submit" class="scvx-button scvx-button--primary"><?php esc_html_e( 'Save Changes', 'scanvexa-seo' ); ?></button>
				</form>
			</section>
		</div>
		<?php
	}

	private function render_status( LanguageAdapter $adapter ): void {
		$languages  = $adapter->languages();
		$ids        = get_posts(
			array(
				'post_type'      => 'any',
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'lang'           => '', // Polylang: all languages.
			)
		);
		$translated = 0;
		foreach ( $ids as $id ) {
			if ( count( $adapter->translations_of( (int) $id ) ) > 1 ) {
				++$translated;
			}
		}
		$names = array_map( static fn( $l ) => $l['name'] . ' (' . HreflangBuilder::bcp47( $l['locale'], $l['code'] ) . ')', $languages );
		?>
		<div class="scvx-table-wrap">
			<table class="widefat striped scvx-table">
				<tbody>
					<tr><th><?php esc_html_e( 'Detected plugin', 'scanvexa-seo' ); ?></th><td><?php echo esc_html( $adapter->name() ); ?></td></tr>
					<tr><th><?php esc_html_e( 'Languages', 'scanvexa-seo' ); ?></th><td><?php echo esc_html( $names ? implode( ', ', $names ) : '-' ); ?></td></tr>
					<tr><th><?php esc_html_e( 'Default language', 'scanvexa-seo' ); ?></th><td><?php echo esc_html( (string) Multilingual::default_language() ); ?></td></tr>
					<tr><th><?php esc_html_e( 'hreflang output', 'scanvexa-seo' ); ?></th><td><?php echo Multilingual::hreflang_enabled() ? esc_html__( 'Scanvexa SEO prints the tags', 'scanvexa-seo' ) : esc_html__( 'Left to the multilingual plugin or off', 'scanvexa-seo' ); ?></td></tr>
					<tr><th><?php esc_html_e( 'Posts with translations', 'scanvexa-seo' ); ?></th>
						<td><?php
						/* translators: 1: translated count, 2: checked count */
						echo esc_html( sprintf( __( '%1$d of the %2$d most recent published items', 'scanvexa-seo' ), $translated, count( $ids ) ) );
						?></td></tr>
				</tbody>
			</table>
		</div>
		<?php
	}

	public function handle_save(): void {
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'scvx_settings' ) ) {
			wp_die( esc_html__( 'Security check failed. Please reload the page and try again.', 'scanvexa-seo' ), '', array( 'response' => 403 ) );
		}
		$caps = Plugin::instance()->get( 'capabilities' );
		if ( ! $caps instanceof CapabilityManager || ! $caps->current_user_can( 'manage_settings' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'scanvexa-seo' ), '', array( 'response' => 403 ) );
		}

		$raw = isset( $_POST['multilingual'] ) && is_array( $_POST['multilingual'] ) ? wp_unslash( $_POST['multilingual'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- whitelisted below.
		Multilingual::save( $raw );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'   => Menu::SETTINGS_SLUG,
					'tab'    => self::TAB,
					'status' => 'saved',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
