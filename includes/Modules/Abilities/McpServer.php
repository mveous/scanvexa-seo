<?php
/**
 * Built-in MCP (Model Context Protocol) server, so an MCP client such as
 * Claude Code can connect to this site and work on its SEO issues.
 *
 * It does not add new powers: every tool is one of the Scanvexa abilities
 * (AbilityDefinitions), run through that ability's own permission check as the
 * owner of a dedicated, revocable MCP token. The endpoint is off until
 * switched on in Settings.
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
		$url = rest_url( 'scvx/v1' . self::ROUTE );

		return is_ssl() ? set_url_scheme( $url, 'https' ) : $url;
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

		if ( ! McpCredential::secure_transport() ) {
			return new \WP_Error( 'scvx_mcp_https', __( 'Connect to this website over HTTPS.', 'scanvexa-seo' ), array( 'status' => 403 ) );
		}

		// Compare the whole origin, including the scheme and effective port.
		$origin = (string) $request->get_header( 'origin' );
		if ( '' !== $origin && self::origin_parts( $origin ) !== self::origin_parts( self::url() ) ) {
			return new \WP_Error( 'scvx_mcp_origin', __( 'Cross-site requests are not allowed.', 'scanvexa-seo' ), array( 'status' => 403 ) );
		}

		if ( strlen( $request->get_body() ) > 64 * KB_IN_BYTES ) {
			return new \WP_Error( 'scvx_mcp_body', __( 'The MCP request is too large.', 'scanvexa-seo' ), array( 'status' => 413 ) );
		}

		return true;
	}

	private static function origin_parts( string $url ): array {
		$parts  = wp_parse_url( $url );
		$scheme = strtolower( $parts['scheme'] ?? '' );
		if ( empty( $parts['host'] ) || ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return array();
		}

		return array( $scheme, strtolower( $parts['host'] ), $parts['port'] ?? ( 'https' === $scheme ? 443 : 80 ) );
	}

	/**
	 * @return \WP_REST_Response
	 */
	public function handle( \WP_REST_Request $request ): \WP_REST_Response {
		$credential = McpCredential::verify( (string) $request->get_header( 'authorization' ) );
		if ( ! $credential ) {
			$response = new \WP_REST_Response(
				array( 'code' => 'scvx_mcp_auth', 'message' => __( 'Connect with a valid Scanvexa MCP token.', 'scanvexa-seo' ) ),
				401
			);
			$response->header( 'WWW-Authenticate', 'Bearer realm="Scanvexa SEO"' );
		} else {
			// Limit the token's WordPress identity to this tool dispatch.
			$previous_user = get_current_user_id();
			wp_set_current_user( (int) $credential['user_id'] );
			try {
				$response = $this->dispatch_request( $request, ! empty( $credential['allow_write'] ) );
			} finally {
				wp_set_current_user( $previous_user );
			}
		}
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	private function dispatch_request( \WP_REST_Request $request, bool $allow_write ): \WP_REST_Response {
		$body = json_decode( (string) $request->get_body(), true );
		if ( ! is_array( $body ) ) {
			return $this->reply( $this->error( null, -32700, 'Parse error' ) );
		}

		// A batch is a list; a single message is an object.
		$is_batch = array_keys( $body ) === range( 0, count( $body ) - 1 ) && array() !== $body;
		$messages = $is_batch ? $body : array( $body );
		if ( count( $messages ) > 10 ) {
			return $this->reply( $this->error( null, -32600, 'Too many messages in one request' ) );
		}
		$out      = array();

		foreach ( $messages as $message ) {
			$result = is_array( $message ) ? $this->dispatch( $message, $allow_write ) : $this->error( null, -32600, 'Invalid Request' );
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
	private function dispatch( array $message, bool $allow_write ): ?array {
		$method = $message['method'] ?? '';
		$id     = $message['id'] ?? null;
		$params = is_array( $message['params'] ?? null ) ? $message['params'] : array();

		if ( ! isset( $message['id'] ) ) {
			return null; // Notification (for example notifications/initialized).
		}
		if ( '2.0' !== ( $message['jsonrpc'] ?? '' ) || ! is_string( $method ) || '' === $method ) {
			return $this->error( $id, -32600, 'Invalid Request' );
		}

		switch ( $method ) {
			case 'initialize':
				$wanted = $params['protocolVersion'] ?? '';

				return $this->result(
					$id,
					array(
						'protocolVersion' => in_array( $wanted, self::PROTOCOLS, true ) ? $wanted : self::PROTOCOLS[0],
						'capabilities'    => array( 'tools' => array( 'listChanged' => false ) ),
						'serverInfo'      => array(
							'name'    => 'scanvexa-seo',
							'version' => defined( 'SCVX_VERSION' ) ? SCVX_VERSION : '1.0.0',
						),
						'instructions'    => $this->instructions( $allow_write ),
					)
				);
			case 'ping':
				return $this->result( $id, (object) array() );
			case 'tools/list':
				return $this->result( $id, array( 'tools' => $this->tools( $allow_write ) ) );
			case 'tools/call':
				$tool = $params['name'] ?? '';
				if ( ! is_string( $tool ) || '' === $tool ) {
					return $this->error( $id, -32602, 'Invalid tool name' );
				}
				return $this->result( $id, $this->call( $tool, $params['arguments'] ?? array(), $allow_write ) );
			default:
				return $this->error( $id, -32601, 'Method not found' );
		}
	}

	private function instructions( bool $allow_write ): string {
		$writes = $allow_write && AbilitiesModule::options()['allow_writes'];
		$text   = "You are connected to the Scanvexa SEO plugin of a WordPress site. Work like this:\n"
			. "1. scanvexa_get_seo_overview, then scanvexa_list_issues (status open) to see what is wrong.\n"
			. "2. For an issue with a post_id, call scanvexa_get_post_content and read the page before writing anything.\n"
			. "3. Write SEO text that describes that page accurately: titles about 50-60 characters, descriptions about 120-160 characters, no keyword stuffing, no invented facts.\n";
		if ( $writes ) {
			$text .= "4. Apply it with scanvexa_update_post_seo (only the fields you change). Dismiss an issue only when it is intentional.\n"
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
	private function definitions( bool $allow_write ): array {
		$out = array();
		foreach ( AbilityDefinitions::all( $allow_write && AbilitiesModule::options()['allow_writes'] ) as $name => $def ) {
			$out[ str_replace( array( '/', '-' ), '_', $name ) ] = $def;
		}

		return $out;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private function tools( bool $allow_write ): array {
		$tools = array();
		foreach ( $this->definitions( $allow_write ) as $tool => $def ) {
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
	private function call( string $tool, $arguments, bool $allow_write ): array {
		$defs = $this->definitions( $allow_write );
		if ( ! isset( $defs[ $tool ] ) ) {
			return $this->tool_error( sprintf( /* translators: %s: tool name */ __( 'Unknown tool: %s', 'scanvexa-seo' ), $tool ) );
		}

		$def = $defs[ $tool ];
		$valid = rest_validate_value_from_schema( $arguments, $def['input_schema'], 'arguments' );
		if ( is_wp_error( $valid ) ) {
			return $this->tool_error( $valid->get_error_message() );
		}
		$input = rest_sanitize_value_from_schema( $arguments, $def['input_schema'], 'arguments' );
		if ( ! is_array( $input ) ) {
			return $this->tool_error( __( 'Invalid tool arguments.', 'scanvexa-seo' ) );
		}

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
