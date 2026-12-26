<?php
/**
 * Interface that every admin page view implements.
 *
 * @package Scvx\Admin\Views
 */

namespace Scvx\Admin\Views;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface View {

	/**
	 * Prints this view's HTML directly (does not return it), as WordPress
	 * admin page callbacks expect.
	 */
	public function render(): void;
}
