<?php
/**
 * Free and Pro compatibility: APIs the Pro add-on expects from Free.
 */

use Scvx\Admin\Menu;
use Scvx\Admin\Views\HeaderPartial;
use Scvx\Security\Encryption;

// --- Stubs for the header (an administrator; the open screen comes from $_GET). ---
if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( $capability, ...$args ) {
		return true;
	}
}
if ( ! function_exists( 'wp_unslash' ) ) {
	function wp_unslash( $value ) {
		return is_array( $value ) ? array_map( 'wp_unslash', $value ) : stripslashes( (string) $value );
	}
}
if ( ! function_exists( 'esc_attr_e' ) ) {
	function esc_attr_e( $text, $domain = '' ) {
		echo esc_attr( $text );
	}
}
if ( ! function_exists( 'add_query_arg' ) ) {
	function add_query_arg( $args, $url ) {
		return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args );
	}
}

/** Render with the given admin screen open, as the header reads it from the URL. */
function scvx_header_html( string $page, callable $render ): string {
	$before = $_GET;
	$_GET   = array( 'page' => $page );
	ob_start();
	try {
		$render();
	} finally {
		$html = (string) ob_get_clean();
		$_GET = $before;
	}
	return $html;
}

scvx_test(
	'Encryption: encrypt/decrypt round trip',
	function () {
		$stored = Encryption::encrypt( 'sk-test-1234567890' );
		assert_true( Encryption::is_encrypted( $stored ), 'has versioned prefix' );
		assert_same( 'sk-test-1234567890', Encryption::decrypt( $stored ) );
	}
);

scvx_test(
	'Encryption: ciphertext differs per call (random IV) and never contains plaintext',
	function () {
		$a = Encryption::encrypt( 'secret-value' );
		$b = Encryption::encrypt( 'secret-value' );
		assert_true( $a !== $b );
		assert_true( false === strpos( $a, 'secret-value' ) );
	}
);

scvx_test(
	'Encryption: empty, malformed and tampered input fail safe',
	function () {
		assert_same( '', Encryption::encrypt( '' ) );
		assert_same( null, Encryption::decrypt( '' ) );
		assert_same( null, Encryption::decrypt( 'plain-text-key' ) );
		assert_same( null, Encryption::decrypt( 'aiseo:v1:!!!not-base64!!!' ) );
		assert_same( null, Encryption::decrypt( 'aiseo:v1:' . base64_encode( 'short' ) ) );

		$stored   = Encryption::encrypt( 'secret-value' );
		$raw      = base64_decode( substr( $stored, strlen( 'aiseo:v1:' ) ), true );
		$tampered = 'aiseo:v1:' . base64_encode( substr( $raw, 0, -1 ) . chr( ord( substr( $raw, -1 ) ) ^ 1 ) );
		assert_same( null, Encryption::decrypt( $tampered ), 'GCM auth tag rejects modification' );
	}
);

scvx_test(
	'Encryption: mask never reveals the middle of a key',
	function () {
		assert_same( 'sk-••••••7890', Encryption::mask( 'sk-test-1234567890' ) );
		assert_same( '••••', Encryption::mask( 'abc' ) );
	}
);

scvx_test(
	'Encryption: reads values in the legacy stored format',
	function () {
		// Value produced by the pre-1.0.3 implementation (same cipher, prefix and key derivation).
		$key = hash( 'sha256', AUTH_KEY . SECURE_AUTH_KEY . AUTH_SALT, true );
		$iv  = str_repeat( "\x01", 12 );
		$tag = '';
		$ct  = openssl_encrypt( 'legacy-secret', 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );
		assert_same( 'legacy-secret', Encryption::decrypt( 'aiseo:v1:' . base64_encode( $iv . $tag . $ct ) ) );
	}
);

scvx_test(
	'HeaderPartial: default render is balanced (closes its wrapper)',
	function () {
		$html = scvx_header_html( Menu::DASHBOARD_SLUG, static fn() => ( new HeaderPartial( 'dashboard' ) )->render() );
		assert_same( substr_count( $html, '<div' ), substr_count( $html, '</div>' ) );
		assert_true( 1 === preg_match( '/scvx-topbar__link is-active[^>]*>.*?Dashboard/s', $html ), 'dashboard tab active' );
	}
);

scvx_test(
	'HeaderPartial: keep_open leaves exactly one div open for the include shim consumer',
	function () {
		$html = scvx_header_html( 'scanvexa-seo-upgrade', static fn() => ( new HeaderPartial( 'upgrade', true ) )->render() );
		assert_same( substr_count( $html, '<div' ) - 1, substr_count( $html, '</div>' ) );
	}
);

scvx_test(
	'header.php include shim: accepts $active_tab, marks the open screen active and leaves the wrapper open',
	function () {
		$html = scvx_header_html(
			Menu::SETTINGS_SLUG,
			static function () {
				$active_tab = 'settings'; // header.php reads this from the calling scope.
				require SCVX_DIR . 'admin/views/partials/header.php';
			}
		);
		assert_same( substr_count( $html, '<div' ) - 1, substr_count( $html, '</div>' ) );
		assert_same( 1, substr_count( $html, 'is-active' ), 'only one tab is active' );
		assert_true( 1 === preg_match( '#is-active[^>]*><svg[^>]*><path[^>]*/></svg>Settings</a>#', $html ), 'settings tab active' );
	}
);

scvx_test(
	'Bootstrap does not load the dev-only root vendor autoloader (PHP 8.0 platform check)',
	function () {
		$main = (string) file_get_contents( SCVX_DIR . 'scanvexa-seo.php' );
		assert_true( false === strpos( $main, "require_once SCVX_DIR . 'vendor/autoload.php'" ) );
	}
);
