<?php
/**
 * An "SEO" column in the posts/pages list tables: the stored SEO score (from
 * the last scan), and flags for noindex, a missing title or description.
 * Reads only data that already exists: one query per list page, no analysis.
 *
 * @package Scvx\Admin
 */

namespace Scvx\Admin;

use Scvx\Core\Registrable;
use Scvx\Database\Migrator;
use Scvx\SEO\Metadata\MetaRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ListColumns implements Registrable {

	public const COLUMN = 'scvx_seo';

	/** @var array<int,int>|null post ID => score for the posts on the current list page. */
	private ?array $scores = null;

	public function __construct( private MetaRepository $repository ) {}

	public function register(): void {
		// Custom post types are registered on init, so hook the columns after that.
		add_action( 'admin_init', array( $this, 'hook_columns' ) );
	}

	public function hook_columns(): void {
		foreach ( $this->post_types() as $type ) {
			add_filter( "manage_{$type}_posts_columns", array( $this, 'add_column' ) );
			add_action( "manage_{$type}_posts_custom_column", array( $this, 'render_column' ), 10, 2 );
		}
	}

	/**
	 * @return string[]
	 */
	private function post_types(): array {
		$types = (array) get_post_types( array( 'public' => true ), 'names' );
		unset( $types['attachment'] );

		return array_values( $types );
	}

	/**
	 * @param array<string,string> $columns
	 *
	 * @return array<string,string>
	 */
	public function add_column( $columns ) {
		if ( ! is_array( $columns ) ) {
			return $columns;
		}

		$columns[ self::COLUMN ] = __( 'SEO', 'scanvexa-seo' );

		return $columns;
	}

	public function render_column( $column, $post_id ): void {
		if ( self::COLUMN !== $column ) {
			return;
		}

		$post_id = (int) $post_id;
		$score   = $this->scores_for_page()[ $post_id ] ?? null;

		echo wp_kses_post(
			self::cell_html(
				$score,
				(bool) $this->repository->get( $post_id, 'robots_noindex' ),
				'' === trim( (string) $this->repository->get( $post_id, 'title' ) ),
				'' === trim( (string) $this->repository->get( $post_id, 'description' ) )
			)
		);
	}

	/**
	 * @param int|null $score        Stored SEO score or null if the post has not been scanned.
	 */
	public static function cell_html( ?int $score, bool $noindex, bool $no_title, bool $no_description ): string {
		$parts = array();

		if ( null === $score ) {
			$parts[] = '<span title="' . esc_attr__( 'Not scanned yet', 'scanvexa-seo' ) . '">—</span>';
		} else {
			$class   = $score >= 80 ? 'good' : ( $score >= 50 ? 'ok' : 'poor' );
			$parts[] = '<strong class="scvx-score scvx-score--' . $class . '">' . (int) $score . '</strong>';
		}

		if ( $noindex ) {
			$parts[] = '<span class="scvx-flag">noindex</span>';
		}
		if ( $no_title ) {
			$parts[] = '<span class="scvx-flag">' . esc_html__( 'no SEO title', 'scanvexa-seo' ) . '</span>';
		}
		if ( $no_description ) {
			$parts[] = '<span class="scvx-flag">' . esc_html__( 'no description', 'scanvexa-seo' ) . '</span>';
		}

		return implode( '<br />', $parts );
	}

	/**
	 * Scores for every post on the list page, in a single query.
	 *
	 * @return array<int,int>
	 */
	private function scores_for_page(): array {
		if ( null !== $this->scores ) {
			return $this->scores;
		}

		global $wp_query, $wpdb;

		$ids = array();
		foreach ( isset( $wp_query->posts ) && is_array( $wp_query->posts ) ? $wp_query->posts : array() as $post ) {
			$ids[] = (int) $post->ID;
		}

		$this->scores = array();
		if ( empty( $ids ) ) {
			return $this->scores;
		}

		$table        = Migrator::table( 'index' );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- plugin table from Migrator::table(); $placeholders is a runtime-built '%d,%d' list.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT object_id, seo_score FROM {$table} WHERE object_id IN ({$placeholders})", ...$ids ), ARRAY_A );
		// phpcs:enable

		foreach ( (array) $rows as $row ) {
			$this->scores[ (int) $row['object_id'] ] = (int) $row['seo_score'];
		}

		return $this->scores;
	}
}
