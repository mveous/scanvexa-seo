<?php
/**
 * Records AI usage (requests, tokens, estimated cost) and enforces the
 * optional monthly request limit configured in settings.
 *
 * Because users bring their own API key, the plugin never assumes usage
 * is covered by a license — this is purely visibility + an optional
 * self-imposed guardrail.
 *
 * @package Scvx\AI
 */

namespace Scvx\AI;

use Scvx\Core\Registrable;
use Scvx\Database\Migrator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class UsageTracker implements Registrable {

	/**
	 * US dollars per 1 million tokens (input, output), from the providers' price
	 * lists of December 2026, for prompts of normal length. Only for an estimate.
	 * A model that is missing here is shown as "price unknown", never as free.
	 *
	 * @var array<string,array<string,array{0:float,1:float}>>
	 */
	private const PRICING = array(
		'openai'    => array(
			'gpt-6.3-astra' => array( 8, 40 ),
			'gpt-6.2-astra' => array( 8, 40 ),
			'gpt-6-astra'   => array( 10, 50 ),
			'gpt-6.2-sol'   => array( 2, 10 ),
			'gpt-6.1-sol'   => array( 2, 10 ),
			'gpt-6-sol'     => array( 2, 10 ),
			'gpt-6.1-terra' => array( 1, 5 ),
			'gpt-6-luna'    => array( 0.1, 0.5 ),
			'gpt-5.6-sol'   => array( 5, 30 ),
			'gpt-5.6-terra' => array( 2, 12 ),
			'gpt-5.6-luna'  => array( 0.2, 1.2 ),
			'gpt-5.5'       => array( 5, 30 ),
			'gpt-5.5-pro'   => array( 30, 180 ),
			'gpt-5.4'       => array( 2.5, 15 ),
			'gpt-5.4-pro'   => array( 30, 180 ),
			'gpt-5.4-mini'  => array( 0.75, 4.5 ),
			'gpt-5.4-nano'  => array( 0.2, 1.25 ),
			'gpt-5.2'       => array( 1.75, 14 ),
			'gpt-5.2-pro'   => array( 21, 168 ),
			'gpt-5.1'       => array( 1.25, 10 ),
			'gpt-4.1'       => array( 2, 8 ),
			'gpt-4.1-mini'  => array( 0.4, 1.6 ),
			'gpt-4o'        => array( 2.5, 10 ),
			'gpt-4o-mini'   => array( 0.15, 0.6 ),
		),
		'gemini'    => array(
			'gemini-4-carbon'        => array( 4, 20 ),
			'gemini-4-neon'          => array( 3, 15 ),
			'gemini-4-hydrogen'      => array( 1.5, 7.5 ),
			'gemini-helium'          => array( 1.5, 7.5 ),
			// The price from 1 January 2027; half of it until then.
			'gemini-3.8-flash'       => array( 1.5, 7.5 ),
			'gemini-3.6-flash'       => array( 1.5, 7.5 ),
			'gemini-3.5-flash-lite'  => array( 0.3, 2.5 ),
			'gemini-3.1-pro-preview' => array( 2, 12 ),
			'gemini-3.1-flash-lite'  => array( 0.25, 1.5 ),
			'gemini-3-flash-preview' => array( 0.5, 3 ),
			'gemini-2.5-pro'         => array( 1.25, 10 ),
			'gemini-2.5-flash'       => array( 0.3, 2.5 ),
			'gemini-2.5-flash-lite'  => array( 0.1, 0.4 ),
		),
		'anthropic' => array(
			'claude-fable-5-2'  => array( 8, 40 ),
			'claude-fable-5-1'  => array( 10, 50 ),
			'claude-fable-5'    => array( 10, 50 ),
			'claude-opus-5-6'   => array( 4, 20 ),
			'claude-opus-5-5'   => array( 4, 20 ),
			'claude-opus-5'     => array( 5, 25 ),
			'claude-opus-4-8'   => array( 5, 25 ),
			'claude-opus-4-7'   => array( 5, 25 ),
			'claude-opus-4-6'   => array( 5, 25 ),
			'claude-sonnet-5-6' => array( 2, 10 ),
			'claude-sonnet-5-5' => array( 2, 10 ),
			'claude-sonnet-5'   => array( 2, 10 ),
			'claude-sonnet-4-6' => array( 3, 15 ),
			'claude-haiku-5-5'  => array( 0.1, 0.5 ),
			'claude-haiku-4-5'  => array( 1, 5 ),
		),
	);

	/** AI requests per hour for people who cannot edit other authors' posts. */
	private const HOURLY_LIMIT = 60;

	public function register(): void {
		add_action( 'scvx/ai_request_completed', array( $this, 'record' ), 10, 3 );
	}

	/**
	 * @param AIResponse|\WP_Error $response
	 */
	public function record( $response, string $feature, string $provider_id ): void {
		global $wpdb;

		$table = Migrator::table( 'ai_usage' );

		if ( is_wp_error( $response ) ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- $table is from Migrator::table(), custom plugin table, no core API exists.
				$table,
				array(
					'provider'   => $provider_id,
					'model'      => '',
					'feature'    => $feature,
					'status'     => 'error',
					'user_id'    => get_current_user_id() ?: null,
					'created_at' => current_time( 'mysql', true ),
				),
				array( '%s', '%s', '%s', '%s', '%d', '%s' )
			);

			return;
		}

		$cost = $this->estimate_cost( $response->provider, $response->model, $response->prompt_tokens, $response->completion_tokens );

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- $table is from Migrator::table(), custom plugin table, no core API exists.
			$table,
			array(
				'provider'           => $response->provider,
				'model'              => $response->model,
				'feature'            => $feature,
				'prompt_tokens'      => $response->prompt_tokens,
				'completion_tokens'  => $response->completion_tokens,
				'total_tokens'       => $response->total_tokens(),
				'estimated_cost'     => (float) $cost,
				'status'             => 'success',
				'user_id'            => get_current_user_id() ?: null,
				'created_at'         => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%s', '%d', '%d', '%d', '%f', '%s', '%d', '%s' )
		);
	}

	/**
	 * @return float|null Null when the price of the model is not known. A known
	 *                    price never gives 0: that is how unknown ones are stored.
	 */
	private function estimate_cost( string $provider, string $model, int $prompt_tokens, int $completion_tokens ): ?float {
		$rates = self::model_rates( $provider, $model );

		if ( null === $rates ) {
			return null;
		}

		return max( 0.00001, round( ( $prompt_tokens * $rates[0] + $completion_tokens * $rates[1] ) / 1000000, 5 ) );
	}

	/** @return array{0:float,1:float}|null Estimated input and output rates per million tokens. */
	public static function model_rates( string $provider, string $model ): ?array {
		// The dated or numbered variant has the same rates as the base model.
		$name = (string) preg_replace( '/-(\d{4}-\d{2}-\d{2}|\d{8}|\d{3})$/', '', $model );
		return self::PRICING[ $provider ][ $name ] ?? null;
	}

	/**
	 * Number of successful AI requests since the start of the current
	 * calendar month (UTC), used against the optional monthly limit.
	 */
	public function requests_this_month(): int {
		global $wpdb;

		$table = Migrator::table( 'ai_usage' );
		$since = gmdate( 'Y-m-01 00:00:00' );

		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is from Migrator::table(), custom plugin table, no core API exists; caching is a possible future optimization.
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE status = 'success' AND created_at >= %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is from Migrator::table(), not user input.
				$since
			)
		);
	}

	/**
	 * @return true|\WP_Error
	 */
	public function can_make_request() {
		if ( $this->reached_hourly_limit() ) {
			return new \WP_Error(
				'scvx_hourly_limit_reached',
				__( 'You have made many AI requests in the past hour. Wait a while, then try again.', 'scanvexa-seo' )
			);
		}

		$settings = get_option( 'scvx_settings', array() );
		$limit    = (int) ( $settings['ai']['monthly_request_limit'] ?? 0 );

		if ( $limit <= 0 ) {
			return true;
		}

		if ( $this->requests_this_month() >= $limit ) {
			return new \WP_Error(
				'scvx_usage_limit_reached',
				__( 'You have reached your configured monthly AI request limit. Raise or remove the limit in Scanvexa SEO → Settings → AI Providers.', 'scanvexa-seo' )
			);
		}

		return true;
	}

	/**
	 * Every request is paid from the site owner's account, so one author (or a
	 * stolen author login) cannot use it without end. Editors are not limited.
	 */
	private function reached_hourly_limit(): bool {
		global $wpdb;

		$user_id = get_current_user_id();
		if ( ! $user_id || current_user_can( 'edit_others_posts' ) ) {
			return false;
		}

		/**
		 * AI requests a person without the edit_others_posts capability may make per hour (0 = no limit).
		 *
		 * @param int $limit
		 * @param int $user_id
		 */
		$limit = (int) apply_filters( 'scvx/ai_hourly_limit', self::HOURLY_LIMIT, $user_id );
		if ( $limit <= 0 ) {
			return false;
		}

		$table = Migrator::table( 'ai_usage' );
		$count = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin table; the count must be current.
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE user_id = %d AND created_at >= %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is from Migrator::table(), not user input.
				$user_id,
				gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS )
			)
		);

		return $count >= $limit;
	}

	/**
	 * @return array{requests:int,tokens:int,cost:float,unpriced:int,by_provider:array<string,int>}
	 *         unpriced: requests to models whose price is not known, left out of the cost.
	 */
	public function get_summary( int $days = 30 ): array {
		global $wpdb;

		$table = Migrator::table( 'ai_usage' );
		$since = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );

		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is from Migrator::table(), custom plugin table, no core API exists; caching is a possible future optimization.
			$wpdb->prepare(
				"SELECT COUNT(*) AS requests, COALESCE(SUM(total_tokens),0) AS tokens, COALESCE(SUM(estimated_cost),0) AS cost,
				 COALESCE(SUM(estimated_cost = 0 AND total_tokens > 0),0) AS unpriced
				 FROM {$table} WHERE status = 'success' AND created_at >= %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is from Migrator::table(), not user input.
				$since
			),
			ARRAY_A
		);

		$by_provider = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is from Migrator::table(), custom plugin table, no core API exists; caching is a possible future optimization.
			$wpdb->prepare(
				"SELECT provider, COUNT(*) AS requests
				 FROM {$table} WHERE status = 'success' AND created_at >= %s GROUP BY provider", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is from Migrator::table(), not user input.
				$since
			),
			ARRAY_A
		);

		$provider_counts = array();
		foreach ( (array) $by_provider as $entry ) {
			$provider_counts[ $entry['provider'] ] = (int) $entry['requests'];
		}

		return array(
			'requests'    => (int) ( $row['requests'] ?? 0 ),
			'tokens'      => (int) ( $row['tokens'] ?? 0 ),
			'cost'        => (float) ( $row['cost'] ?? 0 ),
			'unpriced'    => (int) ( $row['unpriced'] ?? 0 ),
			'by_provider' => $provider_counts,
		);
	}
}
