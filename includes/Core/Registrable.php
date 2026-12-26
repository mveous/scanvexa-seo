<?php
/**
 * Interface for services that register WordPress hooks.
 *
 * @package Scvx\Core
 */

namespace Scvx\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface Registrable {

	/**
	 * Attach WordPress hooks (actions/filters/REST/cron). Called once
	 * during boot, after all services exist, so cross-service lookups
	 * via Plugin::get() are safe inside register().
	 */
	public function register(): void;
}
