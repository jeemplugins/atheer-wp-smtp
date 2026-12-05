<?php
/**
 * Removes credentials from SMTP debug output.
 *
 * @package Atheer_SMTP
 */

namespace Atheer_SMTP;

defined( 'ABSPATH' ) || exit;

/**
 * PHPMailer's SMTP debug output includes the base64-encoded username and
 * password sent during login. This hides them before anything is shown.
 */
class Debug_Redactor {

	const HIDDEN = '[hidden]';

	/**
	 * Redact a list of debug lines.
	 *
	 * @param string[] $lines Lines, in order.
	 * @return string[]
	 */
	public static function redact( array $lines ) {
		$out           = array();
		$after_334     = false;
		$client_prefix = 'CLIENT -> SERVER:';

		foreach ( $lines as $line ) {
			$client_pos = strpos( $line, $client_prefix );

			if ( false !== $client_pos ) {
				$command = trim( substr( $line, $client_pos + strlen( $client_prefix ) ) );
				$head    = substr( $line, 0, $client_pos + strlen( $client_prefix ) );

				if ( $after_334 ) {
					// Answer to a login challenge: username, password or token.
					$line = $head . ' ' . self::HIDDEN;
				} elseif ( preg_match( '/^AUTH\s+(\S+)\s+\S+/i', $command, $m ) ) {
					// AUTH PLAIN <credentials> or AUTH XOAUTH2 <token> on one line.
					$line = $head . ' AUTH ' . strtoupper( $m[1] ) . ' ' . self::HIDDEN;
				}
			} elseif ( preg_match( '/SERVER -> CLIENT:\s*(\d{3})/', $line, $m ) ) {
				$after_334 = ( '334' === $m[1] );
			}

			$out[] = $line;
		}

		return $out;
	}
}
