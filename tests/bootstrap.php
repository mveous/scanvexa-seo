<?php
/**
 * Dependency-free test bootstrap: a minimal set of WordPress stubs so pure
 * plugin logic can be tested without a WordPress install or database.
 *
 * Run with: php tests/run.php
 *
 * This is deliberately not PHPUnit (not installed in the dev environment);
 * tests are plain functions registered via scvx_test() and use the assert_*
 * helpers below. Anything needing a real WordPress runtime (hooks firing,
 * $wpdb, rewrite rules, the block editor) is out of scope for this harness.
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'SCVX_DIR', dirname( __DIR__ ) . '/' );
define( 'SCVX_VERSION', 'test' );
define( 'SCVX_DB_VERSION', 'test' );
define( 'AUTH_KEY', 'test-auth-key-0123456789abcdef' );
define( 'SECURE_AUTH_KEY', 'test-secure-auth-key-0123456789' );
define( 'AUTH_SALT', 'test-auth-salt-0123456789abcdef' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WEEK_IN_SECONDS', 604800 );

require_once SCVX_DIR . 'includes/Core/Autoloader.php';
Scvx\Core\Autoloader::register( 'Scvx\\', SCVX_DIR . 'includes/' );

// -----------------------------------------------------------------------
// Stubs.
// -----------------------------------------------------------------------

function __( $text ) {
	return $text;
}
function _n( $single, $plural, $number ) {
	return 1 === (int) $number ? $single : $plural;
}
function number_format_i18n( $number, $decimals = 0 ) {
	return number_format( (float) $number, $decimals );
}
function esc_html__( $text ) {
	return $text;
}
function esc_html_e( $text ) {
	echo $text;
}
function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}
function esc_attr( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}
function esc_url( $url ) {
	return (string) $url;
}
function admin_url( $path = '' ) {
	return 'http://example.test/wp-admin/' . $path;
}
function wp_salt( $scheme = 'auth' ) {
	return 'stub-salt-' . $scheme;
}
/** Like WordPress, including the loss of "%" followed by two hex digits. */
function _sanitize_text_fields( $text, $keep_newlines = false ) {
	$text = strip_tags( (string) $text );
	$text = trim( $keep_newlines ? $text : preg_replace( '/[\r\n\t ]+/', ' ', $text ) );
	while ( preg_match( '/%[a-f0-9]{2}/i', $text, $match ) ) {
		$text = trim( preg_replace( '/ +/', ' ', str_replace( $match[0], '', $text ) ) );
	}
	return $text;
}
function sanitize_text_field( $text ) {
	return _sanitize_text_fields( $text );
}
function wp_slash( $value ) {
	return is_array( $value ) ? array_map( 'wp_slash', $value ) : ( is_string( $value ) ? addslashes( $value ) : $value );
}
function wp_unslash( $value ) {
	return is_array( $value ) ? array_map( 'wp_unslash', $value ) : ( is_string( $value ) ? stripslashes( $value ) : $value );
}
function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}
function do_action( $hook, ...$args ) {}

// Store callbacks by hook so unit tests can run the same filters as the plugin.
$GLOBALS['scvx_filters'] = array();
function add_filter( $hook, $cb, $priority = 10, $accepted = 1 ) {
	$GLOBALS['scvx_filters'][ $hook ][] = $cb;
	return true;
}

function add_action( $hook, $cb, $priority = 10, $accepted = 1 ) {
	return add_filter( $hook, $cb, $priority, $accepted );
}

function apply_filters( $hook, $value, ...$args ) {
	foreach ( $GLOBALS['scvx_filters'][ $hook ] ?? array() as $cb ) {
		$value = $cb( $value, ...$args );
	}
	return $value;
}

class WP_Error {
	public function __construct( public $code = '', public $message = '', public $data = '' ) {}
	public function get_error_data() {
		return $this->data;
	}
	public function get_error_code() {
		return $this->code;
	}
	public function get_error_message() {
		return $this->message;
	}
}

// Reset the in-memory WordPress stores and captured database operations between tests.
$GLOBALS['scvx_options'] = array();
function scvx_reset_options(): void {
	$GLOBALS['scvx_options']         = array();
	$GLOBALS['scvx_postmeta']         = array();
	$GLOBALS['scvx_transients']       = array();
	$GLOBALS['scvx_posts']            = array();
	$GLOBALS['scvx_post_type_of']     = array();
	$GLOBALS['scvx_wpdb_deletes']     = array();
	$GLOBALS['scvx_usage_count']      = 0;
	$GLOBALS['scvx_filters']          = array();
	$GLOBALS['scvx_wpdb_inserts']     = array();
	$GLOBALS['scvx_dismissed_types']  = array();
	$GLOBALS['scvx_shortcodes']       = array();
	$GLOBALS['scvx_templates']        = array();
	$GLOBALS['scvx_caps']             = null;
}

function get_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['scvx_options'] ) ? $GLOBALS['scvx_options'][ $name ] : $default;
}
function update_option( $name, $value, $autoload = null ) {
	$GLOBALS['scvx_options'][ $name ] = $value;
	return true;
}

function add_option( $name, $value ) {
	if ( array_key_exists( $name, $GLOBALS['scvx_options'] ) ) {
		return false;
	}
	$GLOBALS['scvx_options'][ $name ] = $value;
	return true;
}

function delete_option( $name ) {
	unset( $GLOBALS['scvx_options'][ $name ] );
	return true;
}

/**
 * Minimal $wpdb emulating only the lock statements SiteAuditor issues
 * (INSERT IGNORE / SELECT / compare-and-swap UPDATE on the options table)
 * against the in-memory options store. It models MySQL semantics but is NOT a
 * substitute for testing against a real database.
 */
class Scvx_Stub_Wpdb {
	public $options = 'wp_options';
	public $prefix  = 'wp_';
	public function prepare( $query, ...$args ) {
		$i = 0;
		return preg_replace_callback(
			'/%[sd]/',
			function ( $m ) use ( &$i, $args ) {
				$v = $args[ $i++ ];
				return '%d' === $m[0] ? (string) (int) $v : "'" . addslashes( (string) $v ) . "'";
			},
			$query
		);
	}
	public function query( $sql ) {
		if ( 0 === strpos( $sql, "INSERT INTO {$this->prefix}scvx_index (object_type, object_id, title, description_hash, updated_at)" ) ) {
			return 1; // On-page scan refreshes the duplicate index before storing findings.
		}
		if ( 0 === strpos( $sql, "DELETE FROM {$this->prefix}scvx_issues WHERE object_type =" ) && false !== strpos( $sql, 'issue_type NOT IN' ) ) {
			return 0; // No previous findings in the on-page description fixture.
		}
		if ( preg_match( "/^INSERT IGNORE INTO \S+ \( option_name, option_value, autoload \) VALUES \( '([^']*)', '([^']*)'/", $sql, $m ) ) {
			if ( array_key_exists( $m[1], $GLOBALS['scvx_options'] ) ) {
				return 0;
			}
			$GLOBALS['scvx_options'][ $m[1] ] = $m[2];
			return 1;
		}
		if ( preg_match( "/^UPDATE \S+ SET option_value = '([^']*)' WHERE option_name = '([^']*)' AND option_value = '([^']*)'/", $sql, $m ) ) {
			if ( ( (string) ( $GLOBALS['scvx_options'][ $m[2] ] ?? '' ) ) !== $m[3] ) {
				return 0;
			}
			$GLOBALS['scvx_options'][ $m[2] ] = $m[1];
			return 1;
		}
		throw new RuntimeException( 'Scvx_Stub_Wpdb: unsupported SQL: ' . $sql );
	}
	public $inserts = array();
	public function insert( $table, $data, $format = null ) { $GLOBALS['scvx_wpdb_inserts'][] = array( $table, $data ); return 1; }
	public function get_col( $sql ) {
		return $GLOBALS['scvx_dismissed_types'] ?? array();
	}
	public function esc_like( $text ) {
		return addcslashes( (string) $text, '_%\\' );
	}
	public function delete( $table, $where, $format = null ) { $GLOBALS['scvx_wpdb_deletes'][] = array( $table, $where ); return 1; }
	public function get_var( $sql ) {
		if ( 0 === strpos( $sql, 'SELECT COUNT(*) FROM' ) ) {
			return $GLOBALS['scvx_usage_count'] ?? 0;
		}
		if ( preg_match( "/^SELECT option_value FROM \S+ WHERE option_name = '([^']*)'/", $sql, $m ) ) {
			return $GLOBALS['scvx_options'][ $m[1] ] ?? null;
		}
		throw new RuntimeException( 'Scvx_Stub_Wpdb: unsupported SQL: ' . $sql );
	}
}
$GLOBALS['wpdb'] = new Scvx_Stub_Wpdb();

// Transient / post / misc stubs.
$GLOBALS['scvx_transients'] = array();
function set_transient( $k, $v, $ttl = 0 ) { $GLOBALS['scvx_transients'][ $k ] = $v; return true; }
function get_transient( $k ) {
	return $GLOBALS['scvx_transients'][ $k ] ?? false;
}
function delete_transient( $k ) { $had = isset( $GLOBALS['scvx_transients'][ $k ] ); unset( $GLOBALS['scvx_transients'][ $k ] ); return $had; }
function wp_is_post_revision( $id ) {
	return in_array( $id, $GLOBALS['scvx_revision_ids'] ?? array(), true );
}
function wp_is_post_autosave( $id ) {
	return false;
}
function get_post_types( $args = array(), $output = 'names' ) {
	return $GLOBALS['scvx_post_types'] ?? array( 'post' => 'post', 'page' => 'page', 'attachment' => 'attachment' );
}
function get_post_type( $id ) {
	return $GLOBALS['scvx_post_type_of'][ $id ] ?? false;
}
function get_post( $id ) {
	return $GLOBALS['scvx_posts'][ $id ] ?? null;
}
function get_permalink( $post ) {
	return 'http://example.test/?p=' . ( is_object( $post ) ? $post->ID : (int) $post );
}
function wp_get_canonical_url( $post = null ) {
	return get_permalink( $post );
}
function home_url( $path = '' ) {
	return 'http://example.test' . $path;
}
function get_the_title( $post ) {
	return $post->post_title;
}
function get_bloginfo( $what = '' ) {
	return 'language' === $what ? 'en-US' : 'Example Site';
}
function post_type_supports( $t, $f ) {
	return true;
}
function get_post_time( $f, $gmt, $post ) {
	return '2026-01-01T00:00:00+00:00';
}
function get_post_modified_time( $f, $gmt, $post ) {
	return '2026-01-02T00:00:00+00:00';
}
function get_the_author_meta( $f, $id ) {
	return 'Author';
}
function get_post_thumbnail_id( $post ) {
	return 0;
}
function wp_strip_all_tags( $t ) {
	return trim( strip_tags( (string) $t ) );
}
/** Only registered shortcodes, together with the text they enclose, as in WordPress. */
function strip_shortcodes( $content ) {
	$tags = implode( '|', array_map( 'preg_quote', array_keys( $GLOBALS['scvx_shortcodes'] ?? array() ) ) );
	return '' === $tags ? $content : preg_replace( '#\[(' . $tags . ')(?![\w-])[^\]]*\](?:(?:(?!\[\1).)*?\[/\1\])?#s', '', $content );
}
function shortcode_exists( $tag ) {
	return isset( $GLOBALS['scvx_shortcodes'][ $tag ] );
}
function setup_postdata( $post ) {
	$GLOBALS['post'] = $post;
	return true;
}
function get_page_template_slug( $post = null ) {
	return $GLOBALS['scvx_templates'][ is_object( $post ) ? $post->ID : (int) $post ] ?? '';
}
/** Everything is allowed unless a test lists the capabilities in scvx_caps. */
function current_user_can( $capability, ...$args ) {
	return null === ( $GLOBALS['scvx_caps'] ?? null ) || in_array( $capability, $GLOBALS['scvx_caps'], true );
}
function wp_trim_words( $t, $n = 55, $more = '' ) { $w = preg_split( '/\s+/', trim( (string) $t ) ); return count( $w ) > $n ? implode( ' ', array_slice( $w, 0, $n ) ) . $more : implode( ' ', $w ); }
function scvx_make_post( int $id, string $type = 'post', string $status = 'publish' ): WP_Post { $p = new WP_Post(); $p->ID = $id; $p->post_type = $type; $p->post_status = $status; $p->post_title = "Post {$id}"; $p->post_content = 'Some content.'; $GLOBALS['scvx_posts'][ $id ] = $p; $GLOBALS['scvx_post_type_of'][ $id ] = $type; return $p; }

function current_time( $type, $gmt = 0 ) {
	return '2026-01-01 00:00:00';
}
function wp_parse_url( $url, $component = -1 ) {
	return parse_url( $url, $component );
}
function wp_list_pluck( $list, $field ) {
	return array_column( $list, $field );
}
$GLOBALS['scvx_wpdb_inserts'] = array();

// Post + postmeta stubs (in-memory); reset with scvx_reset_options().
class WP_Post {
	public $ID = 0;
	public $post_type = 'post';
	public $post_status = 'publish';
	public $post_title = '';
	public $post_content = '';
	public $post_excerpt = '';
	public $post_password = '';
	public $post_author = 1;
}
function wp_nonce_field( $action = -1, $name = '_wpnonce' ) {
	echo '<input type="hidden" name="' . $name . '" value="nonce" />';
}
function esc_textarea( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}
function checked( $checked, $current = true, $display = true ) { $r = ( $checked === $current ) ? " checked='checked'" : ''; if ( $display ) { echo $r; } return $r; }
function get_post_meta( $id, $key, $single = false ) {
	return $GLOBALS['scvx_postmeta'][ $id ][ $key ] ?? '';
}
/** Removes one level of slashes, as in WordPress. */
function update_post_meta( $id, $key, $value ) { $GLOBALS['scvx_postmeta'][ $id ][ $key ] = wp_unslash( $value ); return true; }
function delete_post_meta( $id, $key ) { unset( $GLOBALS['scvx_postmeta'][ $id ][ $key ] ); return true; }
function esc_url_raw( $url ) {
	return (string) $url;
}
function sanitize_textarea_field( $text ) {
	return _sanitize_text_fields( $text, true );
}
function sanitize_key( $key ) {
	return strtolower( preg_replace( '/[^a-zA-Z0-9_\-]/', '', (string) $key ) );
}
function sanitize_email( $email ) { $email = trim( (string) $email ); return false !== strpos( $email, "@" ) ? $email : ""; }
function wp_json_encode( $data, $flags = 0 ) {
	return json_encode( $data, $flags );
}
$GLOBALS['scvx_postmeta'] = array();

// -----------------------------------------------------------------------
// Micro test framework.
// -----------------------------------------------------------------------

$GLOBALS['scvx_tests'] = array();

function scvx_test( string $name, callable $fn ): void {
	$GLOBALS['scvx_tests'][ $name ] = $fn;
}

function assert_same( $expected, $actual, string $message = '' ): void {
	if ( $expected !== $actual ) {
		throw new RuntimeException(
			( '' !== $message ? $message . ': ' : '' ) . 'expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true )
		);
	}
}

function assert_true( $condition, string $message = '' ): void {
	assert_same( true, (bool) $condition, $message );
}

function assert_contains( string $needle, string $haystack, string $message = '' ): void {
	if ( false === strpos( $haystack, $needle ) ) {
		throw new RuntimeException( ( '' !== $message ? $message . ': ' : '' ) . "'{$needle}' not found in '{$haystack}'" );
	}
}

// Paid classes now live in the sibling Pro plugin.
spl_autoload_register(
	static function ( $class ) {
		if ( 0 === strpos( $class, 'Scvx\\' ) ) {
			$file = __DIR__ . '/../../scanvexa-seo-pro/includes/Moved/' . str_replace( '\\', '/', substr( $class, 5 ) ) . '.php';
			if ( is_readable( $file ) ) {
				require $file;
			}
		}
	}
);
