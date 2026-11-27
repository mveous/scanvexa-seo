<?php
/**
 * Reports module: admin bar menu, WordPress Dashboard widget and weekly email.
 *
 * @package Scvx\Modules\Reports
 */

namespace Scvx\Modules\Reports;

use Scvx\Core\Registrable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ReportsModule implements Registrable {

	public function register(): void {
		$email = new WeeklyEmail();
		$email->register();
		( new ReportsSettings( $email ) )->register();
		add_filter(
			'scvx/rest_controllers',
			static function ( $controllers ) use ( $email ) {
				$controllers   = (array) $controllers;
				$controllers[] = new ReportsApi( $email );
				return $controllers;
			}
		);
		( new AdminBarMenu() )->register();
		( new DashboardWidget() )->register();
	}
}
