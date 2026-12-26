<?php
/**
 * Search appearance: title and meta-description templates for every kind of
 * page (post types, taxonomies, home, author, date, search, 404, post-type
 * archives). A template that is left empty changes nothing, so a site that
 * has not configured this keeps WordPress's / the plugin's previous output.
 *
 * @package Scvx\SEO\Templates
 */

namespace Scvx\SEO\Templates;

use Scvx\Admin\Settings;
use Scvx\Content\Text;
use Scvx\SEO\Breadcrumbs\BreadcrumbsGenerator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SearchAppearance {

	/** Default singular title, matching the plugin's behavior before templates existed. */
	public const DEFAULT_SINGULAR_TITLE = '%title% %sep% %sitename%';

	/**
	 * @return array<string,mixed>
	 */
	public function settings(): array {
		$stored = get_option( Settings::OPTION, array() );
		$titles = is_array( $stored ) && isset( $stored['titles'] ) && is_array( $stored['titles'] ) ? $stored['titles'] : array();

		return array_replace( Settings::defaults()['titles'], $titles );
	}

	/**
	 * What kind of page is being rendered, and which settings key it maps to.
	 * "post" is set when one post stands behind the page: a single post or page,
	 * a static homepage, or the page that lists the posts.
	 *
	 * @return array{kind:string,key:string,post?:\WP_Post}|null
	 */
	public function context(): ?array {
		if ( is_front_page() || is_home() ) {
			$page = get_queried_object();
			if ( ! $page instanceof \WP_Post ) {
				return array(
					'kind' => 'home',
					'key'  => '',
				);
			}

			return $this->post_context( $page, is_front_page() );
		}
		if ( is_singular() ) {
			$post = get_queried_object();

			return $post instanceof \WP_Post ? $this->post_context( $post, false ) : null;
		}
		if ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();

			return $term instanceof \WP_Term ? array(
				'kind' => 'term',
				'key'  => (string) ( $term->taxonomy ?? '' ),
			) : null;
		}
		if ( is_author() ) {
			return array(
				'kind' => 'author',
				'key'  => '',
			);
		}
		if ( is_date() ) {
			return array(
				'kind' => 'date',
				'key'  => '',
			);
		}
		if ( is_search() ) {
			return array(
				'kind' => 'search',
				'key'  => '',
			);
		}
		if ( is_404() ) {
			return array(
				'kind' => 'not_found',
				'key'  => '',
			);
		}
		if ( is_post_type_archive() ) {
			return array(
				'kind' => 'pt_archive',
				'key'  => '',
			);
		}

		return null;
	}

	/**
	 * Context of one post, for the front end and for screens without a current page.
	 *
	 * @param bool|null $is_front Whether it is the static homepage; looked up when null.
	 *
	 * @return array{kind:string,key:string,post:\WP_Post}
	 */
	private function post_context( \WP_Post $post, ?bool $is_front = null ): array {
		$is_front = $is_front ?? ( 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === $post->ID );

		return array(
			'kind' => $is_front ? 'home' : 'post',
			'key'  => $post->post_type,
			'post' => $post,
		);
	}

	/**
	 * Raw template for a context ('' when none is configured).
	 *
	 * @param array{kind:string,key:string,post?:\WP_Post} $ctx
	 */
	public function template( array $ctx, string $field ): string {
		$s = $this->settings();

		switch ( $ctx['kind'] ) {
			case 'post':
				return (string) ( $s['post_types'][ $ctx['key'] ][ $field ] ?? '' );
			case 'term':
				return (string) ( $s['taxonomies'][ $ctx['key'] ][ $field ] ?? '' );
			case 'home':
				$template = (string) $s[ 'home_' . $field ];

				// Without a homepage template, a static homepage is treated like any other page.
				return '' === $template && isset( $ctx['post'] ) ? (string) ( $s['post_types'][ $ctx['post']->post_type ][ $field ] ?? '' ) : $template;
			case 'author':
				return (string) $s[ 'author_' . $field ];
			case 'date':
				return (string) $s[ 'date_' . $field ];
			case 'search':
				return (string) $s[ 'search_' . $field ];
			case 'not_found':
				return (string) $s[ 'not_found_' . $field ];
			case 'pt_archive':
				return (string) $s[ 'pt_archive_' . $field ];
		}

		return '';
	}

	/**
	 * Resolved title for the current request, or '' to leave it alone.
	 */
	public function title_for_current(): string {
		$ctx = $this->context();
		if ( null === $ctx ) {
			return '';
		}

		$template = $this->template( $ctx, 'title' );
		if ( '' === $template && is_singular() ) {
			$template = self::DEFAULT_SINGULAR_TITLE; // Legacy behavior for singular content.
		}

		return $this->fill( $template, $ctx );
	}

	/**
	 * Resolved meta description template for the current request ('' = none configured).
	 */
	public function description_for_current(): string {
		$ctx = $this->context();
		if ( null === $ctx ) {
			return '';
		}

		return $this->fill( $this->template( $ctx, 'description' ), $ctx );
	}

	/**
	 * Description of a list of posts when no template is configured: the text
	 * WordPress already has for it. Only for the first page of the list.
	 */
	public function automatic_description_for_current(): string {
		$ctx = $this->context();
		if ( null === $ctx || is_singular() || is_search() || is_404() || is_paged() ) {
			return '';
		}

		$object = get_queried_object();
		$text   = '';
		if ( 'home' === $ctx['kind'] ) {
			$text = get_bloginfo( 'description' );
		} elseif ( 'term' === $ctx['kind'] && $object instanceof \WP_Term ) {
			$text = term_description( $object->term_id );
		} elseif ( 'author' === $ctx['kind'] && isset( $object->ID ) ) {
			$text = get_the_author_meta( 'description', $object->ID );
		} elseif ( 'pt_archive' === $ctx['kind'] && $object instanceof \WP_Post_Type ) {
			$text = $object->description;
		}

		return wp_trim_words( Text::plain( Text::without_shortcodes( (string) $text ) ), 30, '…' );
	}

	/**
	 * Clean address of the current page: without tracking or filter arguments,
	 * with the page number of a paged list. '' when it has none of its own.
	 */
	public function url_for_current(): string {
		global $wp_rewrite;

		$ctx = $this->context();
		if ( null === $ctx || is_search() || is_404() ) {
			return '';
		}

		$object = get_queried_object();
		$url    = '';
		if ( 'home' === $ctx['kind'] ) {
			$url = home_url( '/' );
		} elseif ( isset( $ctx['post'] ) ) {
			$url = (string) get_permalink( $ctx['post'] );
		} elseif ( 'term' === $ctx['kind'] ) {
			$link = get_term_link( $object );
			$url  = is_wp_error( $link ) ? '' : (string) $link;
		} elseif ( 'author' === $ctx['kind'] && isset( $object->ID ) ) {
			$url = (string) get_author_posts_url( $object->ID );
		} elseif ( 'pt_archive' === $ctx['kind'] && $object instanceof \WP_Post_Type ) {
			$url = (string) get_post_type_archive_link( $object->name );
		} elseif ( 'date' === $ctx['kind'] ) {
			$url = $this->date_url();
		}

		$paged = (int) get_query_var( 'paged' );
		if ( '' === $url || $paged < 2 || is_singular() ) {
			return $url;
		}
		if ( ! $wp_rewrite->using_permalinks() || false !== strpos( $url, '?' ) ) {
			return add_query_arg( 'paged', $paged, $url );
		}
		if ( 'home' === $ctx['kind'] && $wp_rewrite->using_index_permalinks() ) {
			$url .= $wp_rewrite->index;
		}

		return trailingslashit( $url ) . user_trailingslashit( $wp_rewrite->pagination_base . '/' . $paged, 'paged' );
	}

	/** Address of the current day, month or year archive. */
	private function date_url(): string {
		$combined = (string) get_query_var( 'm' ); // Plain permalinks: ?m=20260131.
		$year     = (int) get_query_var( 'year' ) ?: (int) substr( $combined, 0, 4 );
		$month    = (int) get_query_var( 'monthnum' ) ?: (int) substr( $combined, 4, 2 );
		$day      = (int) get_query_var( 'day' ) ?: (int) substr( $combined, 6, 2 );

		if ( is_day() && $year && $month && $day ) {
			return get_day_link( $year, $month, $day );
		}
		if ( is_month() && $year && $month ) {
			return get_month_link( $year, $month );
		}

		return is_year() && $year ? get_year_link( $year ) : '';
	}

	/**
	 * Resolve any user-entered text (e.g. a per-post custom title) against the current context.
	 */
	public function resolve( string $text ): string {
		$ctx = $this->context();

		return null === $ctx ? Text::plain( $text ) : $this->fill( $text, $ctx );
	}

	/**
	 * Resolve user-entered text for one post, wherever it is needed (scan, lists, REST).
	 */
	public function resolve_for_post( \WP_Post $post, string $text ): string {
		return $this->fill( $text, $this->post_context( $post ) );
	}

	/**
	 * Fill in the variables. Values and result are plain text: escape on output.
	 *
	 * @param array{kind:string,key:string,post?:\WP_Post} $ctx
	 */
	private function fill( string $template, array $ctx ): string {
		$template = Text::plain( $template );

		return '' === $template ? '' : Variables::replace( $template, $this->variables( $ctx ) );
	}

	/**
	 * @param array{kind:string,key:string,post?:\WP_Post} $ctx (post: resolve for that post instead of the queried one)
	 *
	 * @return array<string,string>
	 */
	public function variables( array $ctx ): array {
		$stored    = get_option( Settings::OPTION, array() );
		$separator = (string) ( $stored['seo']['title_separator'] ?? '-' );

		$vars = array(
			'sitename'    => Text::plain( get_bloginfo( 'name' ) ),
			'tagline'     => Text::plain( get_bloginfo( 'description' ) ),
			'sep'         => $separator,
			'currentyear' => gmdate( 'Y' ),
			'page'        => $this->page_label(),
			'title'       => '',
		);

		switch ( $ctx['kind'] ) {
			case 'post':
				$post = $ctx['post'] ?? get_queried_object();
				if ( $post instanceof \WP_Post ) {
					$vars = array_merge( $vars, $this->post_variables( $post ) );
				}
				break;
			case 'term':
				$term = get_queried_object();
				if ( $term instanceof \WP_Term ) {
					$vars['title']            = Text::plain( $term->name );
					$vars['term']             = $vars['title'];
					$vars['term_description'] = wp_trim_words( Text::plain( term_description( $term->term_id ) ), 30, '…' );
				}
				break;
			case 'author':
				$author         = get_queried_object();
				$vars['author'] = $author && isset( $author->display_name ) ? Text::plain( $author->display_name ) : '';
				$vars['title']  = $vars['author'];
				break;
			case 'search':
				$vars['search'] = Text::plain( get_search_query() );
				$vars['title']  = $vars['search'];
				break;
			case 'home':
				$post = $ctx['post'] ?? null;
				$vars = $post instanceof \WP_Post ? array_merge( $vars, $this->post_variables( $post ) ) : array_merge( $vars, array( 'title' => $vars['sitename'] ) );
				break;
			case 'pt_archive':
				$vars['title'] = Text::plain( post_type_archive_title( '', false ) );
				break;
			case 'date':
				$vars['title'] = Text::plain( get_the_archive_title() );
				break;
			case 'not_found':
				$vars['title'] = __( 'Page not found', 'scanvexa-seo' );
				break;
		}

		return array_map( 'strval', $vars );
	}

	/**
	 * Variables for one post (shared by the front end and admin previews).
	 *
	 * @return array<string,string>
	 */
	private function post_variables( \WP_Post $post ): array {
		$obj      = get_post_type_object( $post->post_type );
		$category = 'post' === $post->post_type ? BreadcrumbsGenerator::primary_term( $post, 'category' ) : null;

		return array(
			'title'     => Text::plain( get_the_title( $post ) ),
			'excerpt'   => Text::summary( $post ),
			'date'      => (string) get_the_date( '', $post ),
			'modified'  => (string) get_the_modified_date( '', $post ),
			'author'    => Text::plain( get_the_author_meta( 'display_name', $post->post_author ) ),
			'category'  => $category ? Text::plain( $category->name ) : '',
			'post_type' => Text::plain( $obj && isset( $obj->labels->singular_name ) ? $obj->labels->singular_name : $post->post_type ),
		);
	}

	/**
	 * The title or meta description a post gets when its own field is empty:
	 * the same template and fallbacks MetaOutput uses on the front end.
	 *
	 * @param string $field "title" or "description".
	 */
	public function automatic_for_post( \WP_Post $post, string $field ): string {
		$ctx      = $this->post_context( $post );
		$template = $this->template( $ctx, $field );
		if ( '' === $template && 'title' === $field ) {
			$template = self::DEFAULT_SINGULAR_TITLE;
		}
		if ( '' !== $template ) {
			return $this->fill( $template, $ctx );
		}

		// The page that lists the posts never shows its own text.
		return 'description' === $field && (int) get_option( 'page_for_posts' ) !== $post->ID ? Text::summary( $post ) : '';
	}

	/** Description published for a post, including its template or automatic excerpt. */
	public function post_description( \WP_Post $post, string $override ): string {
		$description = '' !== $override ? $this->resolve_for_post( $post, $override ) : '';
		return '' !== $description ? $description : $this->automatic_for_post( $post, 'description' );
	}

	/**
	 * What the editor needs to preview a post while it is being written: the
	 * templates that apply to it and the values they can use.
	 *
	 * @return array{title:string,description:string,vars:array<string,string>}
	 */
	public function preview_data( \WP_Post $post ): array {
		$ctx   = $this->post_context( $post );
		$title = Text::plain( $this->template( $ctx, 'title' ) );

		return array(
			'title'       => '' !== $title ? $title : self::DEFAULT_SINGULAR_TITLE,
			'description' => Text::plain( $this->template( $ctx, 'description' ) ),
			'vars'        => $this->variables( $ctx ),
		);
	}

	private function page_label(): string {
		global $wp_query;

		$paged = (int) get_query_var( 'paged' );
		$total = isset( $wp_query->max_num_pages ) ? (int) $wp_query->max_num_pages : 0;

		if ( $paged < 2 ) {
			return '';
		}

		/* translators: 1: current page number, 2: total pages */
		return $total > 1 ? sprintf( __( 'Page %1$d of %2$d', 'scanvexa-seo' ), $paged, $total ) : sprintf( __( 'Page %d', 'scanvexa-seo' ), $paged );
	}
}
