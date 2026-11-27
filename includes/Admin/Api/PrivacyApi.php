<?php
/**
 * REST routes for the Data sharing (privacy) tab: what can leave the site,
 * and the log of outbound requests.
 *
 * @package Scvx\Admin\Api
 */

namespace Scvx\Admin\Api;

use Scvx\Core\Plugin;
use Scvx\DataSharing\Inventory;
use Scvx\DataSharing\Logger;
use Scvx\REST\Controllers\AbstractController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PrivacyApi extends AbstractController {

	public function __construct( private Plugin $plugin ) {}

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/privacy',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'overview' ),
				'permission_callback' => $this->permission( 'manage_settings' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/privacy/log',
			array(
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'clear_log' ),
				'permission_callback' => $this->permission( 'manage_settings' ),
			)
		);
	}

	public function overview(): \WP_REST_Response {
		$types        = Inventory::data_types();
		$destinations = Inventory::destinations();
		$purposes     = Inventory::purpose_labels();
		$time_format  = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );

		$type_list = array();
		foreach ( $types as $id => $type ) {
			$type_list[] = array(
				'id'          => $id,
				'label'       => (string) $type['label'],
				'description' => (string) $type['description'],
				'personal'    => (bool) $type['personal'],
			);
		}

		$dest_list = array();
		foreach ( $destinations as $destination ) {
			$labels = array();
			foreach ( (array) $destination['data_types'] as $type_id ) {
				$labels[] = $types[ $type_id ]['label'] ?? $type_id;
			}
			$dest_list[] = array(
				'label'       => (string) $destination['label'],
				'endpoint'    => (string) $destination['endpoint'],
				'trigger'     => (string) $destination['trigger'],
				'data'        => $labels,
				'credentials' => (string) $destination['credentials'],
			);
		}

		$all     = Logger::entries();
		$entries = array();
		foreach ( array_slice( array_reverse( $all ), 0, 50 ) as $entry ) {
			$sent = array();
			foreach ( (array) ( $entry['sent'] ?? array() ) as $type_id => $chars ) {
				$label  = Inventory::UNCLASSIFIED === $type_id ? __( 'Unclassified prompt', 'scanvexa-seo' ) : ( $types[ $type_id ]['label'] ?? $type_id );
				$sent[] = $label . ' (' . (int) $chars . ')';
			}
			$left_out = array();
			foreach ( (array) ( $entry['omitted'] ?? array() ) as $type_id ) {
				$left_out[] = $types[ $type_id ]['label'] ?? $type_id;
			}
			$destination = (string) ( $entry['destination'] ?? '' );
			$purpose     = (string) ( $entry['purpose'] ?? '' );
			$entries[]   = array(
				'time'       => wp_date( $time_format, (int) ( $entry['time'] ?? 0 ) ),
				'service'    => (string) ( $destinations[ $destination ]['label'] ?? $destination ),
				'endpoint'   => trim( ( $entry['method'] ?? '' ) . ' ' . ( $entry['endpoint'] ?? '' ) ),
				'purpose'    => (string) ( $purposes[ $purpose ] ?? $purpose ),
				'sent'       => $sent,
				'omitted'    => $left_out,
				'ok'         => 'ok' === ( $entry['outcome'] ?? '' ),
				'error_code' => (string) ( $entry['error_code'] ?? '' ),
			);
		}

		return $this->success(
			array(
				'data_types'   => $type_list,
				'destinations' => $dest_list,
				'entries'      => $entries,
				'total'        => count( $all ),
			)
		);
	}

	public function clear_log(): \WP_REST_Response {
		Logger::clear();

		return $this->success( array( 'cleared' => true ) );
	}
}
