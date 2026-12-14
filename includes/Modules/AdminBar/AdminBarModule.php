<?php
/**
 * Admin bar module: the SEO score menu in the top toolbar.
 *
 * @package Scvx\Modules\AdminBar
 */

namespace Scvx\Modules\AdminBar;

use Scvx\Core\Registrable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AdminBarModule implements Registrable {

	public function register(): void {
		( new AdminBarMenu() )->register();
	}
}
