<?php
/**
 * Class autoloader.
 *
 * Maps Atheer_SMTP\Sub_Space\Class_Name to includes/sub-space/class-class-name.php.
 *
 * @package Atheer_SMTP
 */

defined( 'ABSPATH' ) || exit;

spl_autoload_register(
	static function ( $class_name ) {
		$prefix = 'Atheer_SMTP\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}

		$parts = explode( '\\', substr( $class_name, strlen( $prefix ) ) );
		$parts = array_map(
			static function ( $part ) {
				return strtolower( str_replace( '_', '-', $part ) );
			},
			$parts
		);

		$file = 'class-' . array_pop( $parts ) . '.php';
		$path = __DIR__ . '/' . ( $parts ? implode( '/', $parts ) . '/' : '' ) . $file;

		if ( is_readable( $path ) ) {
			require_once $path;
		}
	}
);
