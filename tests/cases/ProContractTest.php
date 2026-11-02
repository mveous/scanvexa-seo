<?php
/**
 * Free↔Pro contract: APIs the Pro add-on requires from Free.
 */

use Scvx\Admin\Views\HeaderPartial;
use Scvx\Security\Encryption;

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
		ob_start();
		( new HeaderPartial( 'dashboard' ) )->render();
		$html = (string) ob_get_clean();
		assert_same( substr_count( $html, '<div' ), substr_count( $html, '</div>' ) );
		assert_contains( 'is-active', $html );
	}
);

scvx_test(
	'HeaderPartial: keep_open leaves exactly one div open for the include shim consumer',
	function () {
		ob_start();
		( new HeaderPartial( 'upgrade', true ) )->render();
		$html = (string) ob_get_clean();
		assert_same( substr_count( $html, '<div' ) - 1, substr_count( $html, '</div>' ) );
	}
);

scvx_test(
	'header.php include shim: honours $active_tab and leaves the wrapper open',
	function () {
		$render = static function ( string $active_tab ): string {
			ob_start();
			require SCVX_DIR . 'admin/views/partials/header.php';
			return (string) ob_get_clean();
		};

		$html = $render( 'settings' );
		assert_same( substr_count( $html, '<div' ) - 1, substr_count( $html, '</div>' ) );
		assert_true( 1 === preg_match( '/scvx-topbar__link is-active[^>]*>\s*Settings/', $html ), 'settings tab active' );
	}
);

scvx_test(
	'Bootstrap does not load the dev-only root vendor autoloader (PHP 8.0 platform check)',
	function () {
		$main = (string) file_get_contents( SCVX_DIR . 'scanvexa-seo.php' );
		assert_true( false === strpos( $main, "require_once SCVX_DIR . 'vendor/autoload.php'" ) );
	}
);
