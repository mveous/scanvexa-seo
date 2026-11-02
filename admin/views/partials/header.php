<?php
/**
 * Backward-compatibility include for add-ons (the Scanvexa SEO Pro plugin
 * `require`s this file from its own admin views).
 *
 * Free's own screens use Scvx\Admin\Views\HeaderPartial directly; this shim
 * keeps the old include path working. It expects `$active_tab` (string) in the
 * including scope and, like the original template, leaves the outer
 * `.scvx-wrap` div open for the including view to close.
 *
 * @package Scvx
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- $active_tab is the include contract with the including view's local scope.
$scvx_header_tab = isset( $active_tab ) && is_string( $active_tab ) ? $active_tab : 'dashboard';

( new \Scvx\Admin\Views\HeaderPartial( $scvx_header_tab, true ) )->render();
