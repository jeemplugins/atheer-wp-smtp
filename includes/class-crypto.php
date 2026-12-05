<?php
/**
 * Encryption for stored secrets.
 *
 * @package Atheer_SMTP
 */

namespace Atheer_SMTP;

defined( 'ABSPATH' ) || exit;

/**
 * Encrypts secrets (passwords, API keys) before they are saved to the database.
 *
 * Uses libsodium secretbox. The key comes from the ATHEER_SMTP_ENCRYPTION_KEY
 * constant when it is defined, otherwise it is derived from the site's
 * wp-config.php salts, so a copy of the database alone cannot reveal secrets.
 */
class Crypto {

	/**
	 * Marker placed before every encrypted value.
	 */
	const PREFIX = 'atheer:v1:';

	/**
	 * Explicit key material, used by tests. Null means "work it out".
	 *
	 * @var string|null
	 */
	private $key_material;

	/**
	 * Constructor.
	 *
	 * @param string|null $key_material Optional key material. Defaults to the site key.
	 */
	public function __construct( $key_material = null ) {
		$this->key_material = $key_material;
	}

	/**
	 * Whether a stored value is already encrypted.
	 *
	 * @param mixed $value Stored value.
	 * @return bool
	 */
	public static function is_encrypted( $value ) {
		return is_string( $value ) && 0 === strpos( $value, self::PREFIX );
	}

	/**
	 * Encrypt a value.
	 *
	 * @param string $plaintext Value to encrypt.
	 * @return string Encrypted value, or an empty string for empty input.
	 */
	public function encrypt( $plaintext ) {
		$plaintext = (string) $plaintext;
		if ( '' === $plaintext ) {
			return '';
		}

		$nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$cipher = sodium_crypto_secretbox( $plaintext, $nonce, $this->key() );

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary ciphertext must be stored as text, this is not obfuscation.
		return self::PREFIX . base64_encode( $nonce . $cipher );
	}

	/**
	 * Decrypt a value.
	 *
	 * Values that were never encrypted are returned unchanged, so settings saved
	 * before encryption existed keep working.
	 *
	 * @param string $value Stored value.
	 * @return string Plain value, or an empty string if it cannot be decrypted.
	 */
	public function decrypt( $value ) {
		if ( ! self::is_encrypted( $value ) ) {
			return (string) $value;
		}

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Reverses the storage encoding above.
		$raw = base64_decode( substr( $value, strlen( self::PREFIX ) ), true );
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}

		$nonce  = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$cipher = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

		try {
			$plain = sodium_crypto_secretbox_open( $cipher, $nonce, $this->key() );
		} catch ( \SodiumException $e ) {
			return '';
		}

		return false === $plain ? '' : $plain;
	}

	/**
	 * Build the 32-byte encryption key.
	 *
	 * @return string
	 */
	private function key() {
		$material = $this->key_material;

		if ( null === $material ) {
			if ( defined( 'ATHEER_SMTP_ENCRYPTION_KEY' ) && '' !== (string) ATHEER_SMTP_ENCRYPTION_KEY ) {
				$material = (string) ATHEER_SMTP_ENCRYPTION_KEY;
			} else {
				$material = ( defined( 'LOGGED_IN_KEY' ) ? LOGGED_IN_KEY : '' ) . ( defined( 'LOGGED_IN_SALT' ) ? LOGGED_IN_SALT : '' );
			}
		}

		if ( '' === $material ) {
			// No salts at all (very unusual). Fall back to something site specific.
			$material = __FILE__ . ( function_exists( 'get_current_network_id' ) ? get_current_network_id() : '' );
		}

		return sodium_crypto_generichash( 'atheer-smtp|' . $material, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}
}
