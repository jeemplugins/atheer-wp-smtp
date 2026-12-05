<?php
/**
 * Unit test bootstrap: a few WordPress functions, stubbed in memory.
 *
 * These tests cover the plugin's own logic (building API requests, encryption,
 * settings priority, redaction) without a WordPress install or a database.
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'ATHEER_SMTP_BASENAME', 'atheer-smtp/atheer-smtp.php' );
define( 'ATHEER_SMTP_VERSION', 'test' );
define( 'MINUTE_IN_SECONDS', 60 );

require dirname( __DIR__ ) . '/vendor/autoload.php';
require dirname( __DIR__ ) . '/includes/autoload.php';

/**
 * In-memory WordPress state shared by the stubs.
 */
class WP_Stub {
	public static $options      = array();
	public static $site_options = array();
	public static $multisite    = false;
	public static $network_active = false;
	public static $filters      = array();
	public static $http         = array();
	public static $http_response = null;
	public static $actions      = array();
	public static $scheduled    = array();
	public static $transients   = array();

	public static function reset() {
		self::$options        = array();
		self::$site_options   = array();
		self::$multisite      = false;
		self::$network_active = false;
		self::$filters        = array();
		self::$http           = array();
		self::$http_response  = null;
		self::$actions        = array();
		self::$scheduled      = array();
		self::$transients     = array();
	}
}

class WP_Error {
	private $message;
	public function __construct( $code = '', $message = '' ) {
		$this->message = $message;
	}
	public function get_error_message() {
		return $this->message;
	}
}

function __( $text, $domain = 'default' ) {
	return $text;
}
function esc_html__( $text, $domain = 'default' ) {
	return htmlspecialchars( $text, ENT_QUOTES );
}
function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}
function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}
function wp_json_encode( $data, $options = 0 ) {
	return json_encode( $data, $options );
}
function wp_strip_all_tags( $text ) {
	return trim( strip_tags( $text ) );
}
function wp_parse_url( $url, $component = -1 ) {
	return parse_url( $url, $component );
}
function wp_list_pluck( $list, $field ) {
	$out = array();
	foreach ( $list as $key => $value ) {
		if ( isset( $value[ $field ] ) ) {
			$out[ $key ] = $value[ $field ];
		}
	}
	return $out;
}
function apply_filters( $hook, $value, ...$args ) {
	if ( isset( WP_Stub::$filters[ $hook ] ) ) {
		return call_user_func( WP_Stub::$filters[ $hook ], $value, ...$args );
	}
	return $value;
}
function get_option( $name, $default = false ) {
	return array_key_exists( $name, WP_Stub::$options ) ? WP_Stub::$options[ $name ] : $default;
}
function update_option( $name, $value, $autoload = null ) {
	WP_Stub::$options[ $name ] = $value;
	return true;
}
function get_site_option( $name, $default = false ) {
	return array_key_exists( $name, WP_Stub::$site_options ) ? WP_Stub::$site_options[ $name ] : $default;
}
function update_site_option( $name, $value ) {
	WP_Stub::$site_options[ $name ] = $value;
	return true;
}
function is_multisite() {
	return WP_Stub::$multisite;
}
function is_plugin_active_for_network( $plugin ) {
	return WP_Stub::$network_active;
}
function sanitize_email( $email ) {
	$email = trim( (string) $email );
	return filter_var( $email, FILTER_VALIDATE_EMAIL ) ? $email : '';
}
function sanitize_text_field( $text ) {
	return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $text ) ) );
}
function absint( $value ) {
	return abs( (int) $value );
}
function wp_safe_remote_post( $url, $args ) {
	WP_Stub::$http[] = array( 'url' => $url, 'args' => $args );
	return WP_Stub::$http_response ? WP_Stub::$http_response : array( 'response' => array( 'code' => 200 ), 'body' => '{}' );
}
function wp_remote_retrieve_response_code( $response ) {
	return $response['response']['code'];
}
function wp_remote_retrieve_body( $response ) {
	return $response['body'];
}
function wp_parse_args( $args, $defaults ) { return array_merge( $defaults, (array) $args ); }
function current_time( $type, $gmt = 0 ) {
	return gmdate( 'Y-m-d H:i:s' );
}
function do_action( $hook, ...$args ) {
	WP_Stub::$actions[] = array( $hook, $args );
}
function wp_schedule_single_event( $timestamp, $hook, $args = array() ) {
	WP_Stub::$scheduled[] = array( $timestamp, $hook, $args );
	return true;
}
function get_transient( $key ) {
	return isset( WP_Stub::$transients[ $key ] ) ? WP_Stub::$transients[ $key ] : false;
}
function set_transient( $key, $value, $ttl = 0 ) {
	WP_Stub::$transients[ $key ] = $value;
	return true;
}
function delete_option( $name ) {
	unset( WP_Stub::$options[ $name ] );
	return true;
}
function get_bloginfo( $show = '' ) {
	return 'My Shop';
}
function wp_specialchars_decode( $text, $quote = ENT_NOQUOTES ) {
	return htmlspecialchars_decode( $text, $quote );
}
function home_url( $path = '' ) {
	return 'https://shop.example.com' . $path;
}
function admin_url( $path = '' ) {
	return 'https://shop.example.com/wp-admin/' . $path;
}
function add_query_arg( $args, $url ) {
	return $url . '?' . http_build_query( $args );
}
function _n( $single, $plural, $number, $domain = 'default' ) {
	return 1 === (int) $number ? $single : $plural;
}
function wp_http_validate_url( $url ) {
	return filter_var( $url, FILTER_VALIDATE_URL ) ? $url : false;
}
