<?php
/**
 * OAuth token storage.
 *
 * @package Atheer_SMTP
 */

namespace Atheer_SMTP;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps OAuth tokens (Google, Microsoft) encrypted, per scope.
 *
 * Each provider's tokens are one encrypted JSON blob: refresh_token, account,
 * access_token and expires (Unix time).
 */
class Token_Store {

	const OPTION         = 'atheer_smtp_oauth';
	const NETWORK_OPTION = 'atheer_smtp_network_oauth';

	/**
	 * Encryption helper.
	 *
	 * @var Crypto
	 */
	private $crypto;

	/**
	 * Constructor.
	 *
	 * @param Crypto $crypto Encryption helper.
	 */
	public function __construct( Crypto $crypto ) {
		$this->crypto = $crypto;
	}

	/**
	 * Tokens for a provider.
	 *
	 * @param string $slug  Provider slug.
	 * @param string $scope Options scope.
	 * @return array{refresh_token?: string, account?: string, access_token?: string, expires?: int}
	 */
	public function get( $slug, $scope ) {
		$all = $this->all( $scope );
		if ( empty( $all[ $slug ] ) ) {
			return array();
		}
		$data = json_decode( $this->crypto->decrypt( (string) $all[ $slug ] ), true );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Merge new values into a provider's tokens.
	 *
	 * @param string $slug  Provider slug.
	 * @param string $scope Options scope.
	 * @param array  $data  Values to change.
	 */
	public function save( $slug, $scope, array $data ) {
		$all          = $this->all( $scope );
		$all[ $slug ] = $this->crypto->encrypt( (string) wp_json_encode( array_merge( $this->get( $slug, $scope ), $data ) ) );
		$this->write( $scope, $all );
	}

	/**
	 * Forget a provider's tokens.
	 *
	 * @param string $slug  Provider slug.
	 * @param string $scope Options scope.
	 */
	public function delete( $slug, $scope ) {
		$all = $this->all( $scope );
		unset( $all[ $slug ] );
		$this->write( $scope, $all );
	}

	/**
	 * Stored blobs for a scope.
	 *
	 * @param string $scope Options scope.
	 * @return array
	 */
	private function all( $scope ) {
		$value = Options::SCOPE_NETWORK === $scope ? get_site_option( self::NETWORK_OPTION, array() ) : get_option( self::OPTION, array() );
		return is_array( $value ) ? $value : array();
	}

	/**
	 * Save blobs for a scope.
	 *
	 * @param string $scope Options scope.
	 * @param array  $all   Blobs.
	 */
	private function write( $scope, array $all ) {
		if ( Options::SCOPE_NETWORK === $scope ) {
			update_site_option( self::NETWORK_OPTION, $all );
		} else {
			update_option( self::OPTION, $all, false );
		}
	}
}
