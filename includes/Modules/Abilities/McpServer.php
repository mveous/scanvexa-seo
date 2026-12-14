<?php
/**
 * Built-in MCP (Model Context Protocol) server, so an MCP client such as
 * Claude Code can connect to this site and work on its SEO issues.
 *
 * It does not add new powers: every tool is one of the Scanvexa abilities
 * (AbilityDefinitions), run through that ability's own permission check as the
 * authenticated WordPress user. Authentication is WordPress core's Application
 * Passwords. The endpoint is off until switched on in Settings and never
 * available to logged-out visitors.
 *
 * Transport: MCP "Streamable HTTP", POST only, plain JSON responses (no SSE).
 *
 * @package Scvx\Modules\Abilities
 */

namespace Scvx\Modules\Abilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class McpServer {

	public const ROUTE = '/mcp';

	private const PROTOCOLS = array( '2025-06-18', '2025-03-26', '2024-11-05' );

	public static function url(): string {
		return rest_url( 'scvx/v1' . self::ROUTE );
	}

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes(): void {
		register_rest_route(
			'scvx/v1',
			self::ROUTE,
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'handle' ),
					'permission_callback' => array( $this, 'authorize' ),
				),
				array(
					// This server never streams: tell clients to use POST.
					'methods'             => array( \WP_REST_Server::READABLE, \WP_REST_Server::DELETABLE ),
					'callback'            => static function () {
						$response = new \WP_REST_Response( null, 405 );
						$response->header( 'Allow', 'POST' );

						return $response;
					},
					'permission_callback' => '__return_true',
				),
			)
		);
	}

	/**
	 * @return true|\WP_Error
	 */
	public function authorize( \WP_REST_Request $request ) {
		if ( ! AbilitiesModule::options()['mcp_enabled'] ) {
			return new \WP_Error( 'scvx_mcp_off', __( 'The MCP endpoint is switched off in Scanvexa SEO settings.', 'scanvexa-seo' ), array( 'status' => 404 ) );
		}

		// Browsers send Origin: refuse other sites (DNS-rebinding / cross-site calls).
		$origin = (string) $request->get_header( 'origin' );
		if ( '' !== $origin ) {
			$allowed = wp_parse_url( home_url(), PHP_URL_HOST );
			if ( ! $allowed || ! hash_equals( (string) $allowed, (string) wp_parse_url( $origin, PHP_URL_HOST ) ) ) {
				return new \WP_Error( 'scvx_mcp_origin', __( 'Cross-site requests are not allowed.', 'scanvexa-seo' ), array( 'status' => 403 ) );
			}
		}

		if ( ! is_user_logged_in() ) {
			return new \WP_Error( 'scvx_mcp_auth', __( 'Sign in with a WordPress application password.', 'scanvexa-seo' ), array( 'status' => 401 ) );
		}

		return true;
	}

	/**
	 * @return \WP_REST_Response
	 */
	public function handle( \WP_REST_Request $request ) {
		$body = json_decode( (string) $request->get_body(), true );
		if ( ! is_array( $body ) ) {
			return $this->reply( $this->error( null, -32700, 'Parse error' ) );
		}

		// A batch is a list; a single message is an object.
		$is_batch = array_keys( $body ) === range( 0, count( $body ) - 1 ) && array() !== $body;
		$messages = $is_batch ? $body : array( $body );
		$out      = array();

		foreach ( $messages as $message ) {
			$result = is_array( $message ) ? $this->dispatch( $message ) : $this->error( null, -32600, 'Invalid Request' );
			if ( null !== $result ) {
				$out[] = $result;
			}
		}

		if ( empty( $out ) ) {
			return new \WP_REST_Response( null, 202 ); // Only notifications were sent.
		}

		return $this->reply( $is_batch ? $out : $out[0] );
	}

	/**
	 * @param array<string,mixed> $payload
	 */
	private function reply( array $payload ): \WP_REST_Response {
		return new \WP_REST_Response( $payload, 200 );
	}

	/**
	 * @param array<string,mixed> $message
	 * @return array<string,mixed>|null Null for notifications (no reply).
	 */
	private function dispatch( array $message ): ?array {
		$method = (string) ( $message['method'] ?? '' );
		$id     = $message['id'] ?? null;
		$params = is_array( $message['params'] ?? null ) ? $message['params'] : array();

		if ( ! isset( $message['id'] ) ) {
			return null; // Notification (for example notifications/initialized).
		}
		if ( '2.0' !== ( $message['jsonrpc'] ?? '' ) || '' === $method ) {
			return $this->error( $id, -32600, 'Invalid Request' );
		}

		switch ( $method ) {
			case 'initialize':
				$wanted = (string) ( $params['protocolVersion'] ?? '' );

				return $this->result(
					$id,
					array(
						'protocolVersion' => in_array( $wanted, self::PROTOCOLS, true ) ? $wanted : self::PROTOCOLS[0],
						'capabilities'    => array( 'tools' => array( 'listChanged' => false ) ),
						'serverInfo'      => array(
							'name'    => 'scanvexa-seo',
							'version' => defined( 'SCVX_VERSION' ) ? SCVX_VERSION : '1.0.0',
						),
						'instructions'    => $this->instructions(),
					)
				);
			case 'ping':
				return $this->result( $id, (object) array() );
			case 'tools/list':
				return $this->result( $id, array( 'tools' => $this->tools() ) );
			case 'tools/call':
				return $this->result( $id, $this->call( (string) ( $params['name'] ?? '' ), $params['arguments'] ?? array() ) );
			default:
				return $this->error( $id, -32601, 'Method not found' );
		}
	}

	private function instructions(): string {
		$writes = AbilitiesModule::options()['allow_writes'];
		$text   = "You are connected to the Scanvexa SEO plugin of a WordPress site. Work like this:\n"
			. "1. scanvexa_get_seo_overview, then scanvexa_list_issues (status open) to see what is wrong.\n"
			. "2. For an issue with a post_id, call scanvexa_get_post_content and read the page before writing anything.\n"
			. "3. Write SEO text that describes that page accurately: titles about 50-60 characters, descriptions about 120-160 characters, no keyword stuffing, no invented facts.\n";
		if ( $writes ) {
			$text .= "4. Apply it with scanvexa_update_post_seo (only the fields you change). " . ( \Scvx\Core\Plugin::premium() ? 'Use scanvexa_create_redirect for 404s that have a clear new address. ' : '' ) . "Dismiss an issue only when it is intentional.\n"
				. "5. Tell the user what you changed. Closed issues clear on the next scan.";
		} else {
			$text .= "4. Writing is switched off on this site: show the user the text you suggest and where to paste it.";
		}

		return $text;
	}

	/**
	 * Abilities as MCP tools: name => definition.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private function definitions(): array {
		$out = array();
		foreach ( AbilityDefinitions::all( AbilitiesModule::options()['allow_writes'] ) as $name => $def ) {
			$out[ str_replace( array( '/', '-' ), '_', $name ) ] = $def;
		}

		return $out;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private function tools(): array {
		$tools = array();
		foreach ( $this->definitions() as $tool => $def ) {
			// Only list tools the signed-in user may actually use.
			if ( ! $this->permitted( $def, array() ) && ! $this->needs_input_for_permission( $def ) ) {
				continue;
			}
			$schema = (array) $def['input_schema'];
			unset( $schema['default'] );
			if ( empty( $schema['properties'] ) ) {
				$schema['properties'] = (object) array();
			}
			$readonly = ! empty( $def['meta']['annotations']['readonly'] );

			$tools[] = array(
				'name'        => $tool,
				'title'       => (string) $def['label'],
				'description' => (string) $def['description'],
				'inputSchema' => $schema,
				'annotations' => array(
					'readOnlyHint'    => $readonly,
					'destructiveHint' => false,
					'idempotentHint'  => true,
					'openWorldHint'   => false,
				),
			);
		}

		return $tools;
	}

	/**
	 * Post tools decide permission per post, so they are always listed.
	 *
	 * @param array<string,mixed> $def Definition.
	 */
	private function needs_input_for_permission( array $def ): bool {
		return is_array( $def['permission_callback'] ) && 'can_edit_post_seo' === ( $def['permission_callback'][1] ?? '' )
			|| is_array( $def['permission_callback'] ) && 'can_write_post_seo' === ( $def['permission_callback'][1] ?? '' );
	}

	/**
	 * @param array<string,mixed> $def   Definition.
	 * @param array<string,mixed> $input Arguments.
	 */
	private function permitted( array $def, array $input ): bool {
		$result = call_user_func( $def['permission_callback'], $input );

		return true === $result || ( ! is_wp_error( $result ) && (bool) $result );
	}

	/**
	 * @param mixed $arguments Tool arguments from the client.
	 * @return array<string,mixed> MCP tool result.
	 */
	private function call( string $tool, $arguments ): array {
		$defs = $this->definitions();
		if ( ! isset( $defs[ $tool ] ) ) {
			return $this->tool_error( sprintf( /* translators: %s: tool name */ __( 'Unknown tool: %s', 'scanvexa-seo' ), $tool ) );
		}

		$def   = $defs[ $tool ];
		$input = is_array( $arguments ) ? $arguments : array();

		if ( ! $this->permitted( $def, $input ) ) {
			return $this->tool_error( __( 'You are not allowed to use this tool, or it is switched off in Scanvexa SEO settings.', 'scanvexa-seo' ) );
		}

		try {
			$result = call_user_func( $def['execute_callback'], $input );
		} catch ( \Throwable $e ) {
			return $this->tool_error( __( 'The tool failed unexpectedly.', 'scanvexa-seo' ) );
		}

		if ( is_wp_error( $result ) ) {
			return $this->tool_error( $result->get_error_message() );
		}

		return array(
			'content' => array(
				array(
					'type' => 'text',
					'text' => (string) wp_json_encode( $result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
				),
			),
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function tool_error( string $message ): array {
		return array(
			'isError' => true,
			'content' => array( array( 'type' => 'text', 'text' => $message ) ),
		);
	}

	/**
	 * @param mixed $id Request id.
	 * @param mixed $result Result.
	 * @return array<string,mixed>
	 */
	private function result( $id, $result ): array {
		return array( 'jsonrpc' => '2.0', 'id' => $id, 'result' => $result );
	}

	/**
	 * @param mixed $id Request id (null when unknown).
	 * @return array<string,mixed>
	 */
	private function error( $id, int $code, string $message ): array {
		return array( 'jsonrpc' => '2.0', 'id' => $id, 'error' => array( 'code' => $code, 'message' => $message ) );
	}
}
