<?php
/**
 * REST API for the Reports settings tab (React admin).
 *
 * @package Scvx\Modules\Reports
 */

namespace Scvx\Modules\Reports;

use Scvx\REST\Controllers\AbstractController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ReportsApi extends AbstractController {

	public function __construct( private WeeklyEmail $email ) {}

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/reports',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'show' ),
					'permission_callback' => $this->permission( 'manage_settings' ),
				),
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'save' ),
					'permission_callback' => $this->permission( 'manage_settings' ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/reports/test',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'send_test' ),
				'permission_callback' => $this->permission( 'manage_settings' ),
			)
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function payload(): array {
		return array(
			'values'     => ReportsOptions::get(),
			'max_emails' => ReportsOptions::MAX_EMAILS,
		);
	}

	public function show(): \WP_REST_Response {
		return $this->success( $this->payload() );
	}

	public function save( \WP_REST_Request $request ): \WP_REST_Response {
		$values = $request->get_param( 'values' );
		if ( ! is_array( $values ) ) {
			return $this->error( new \WP_Error( 'scvx_bad_values', __( 'No settings were sent.', 'scanvexa-seo' ) ), 400 );
		}

		$saved = ReportsOptions::save( $values );
		$this->email->sync_schedule();

		$payload           = $this->payload();
		$payload['notice'] = $saved['invalid'] > 0 ? __( 'Some email addresses were not valid and were left out.', 'scanvexa-seo' ) : '';

		return $this->success( $payload );
	}

	/** Sends the report now to the saved recipients (does not touch the comparison snapshot). */
	public function send_test(): \WP_REST_Response {
		if ( ! $this->email->send( ReportsOptions::get()['recipients'], false ) ) {
			return $this->error( new \WP_Error( 'scvx_mail_failed', __( 'The test email could not be sent. Check that WordPress can send email on this site.', 'scanvexa-seo' ) ), 500 );
		}

		return $this->success( array( 'sent' => true ) );
	}
}
