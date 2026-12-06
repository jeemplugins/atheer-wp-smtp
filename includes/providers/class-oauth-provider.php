<?php
/**
 * Base for providers that sign in with OAuth.
 *
 * @package Atheer_SMTP
 */

namespace Atheer_SMTP\Providers;

use Atheer_SMTP\Message;
use Atheer_SMTP\Options;
use Atheer_SMTP\Send_Exception;
use Atheer_SMTP\Token_Store;

defined( 'ABSPATH' ) || exit;

/**
 * OAuth 2.0 authorization code flow with PKCE, using the site owner's own
 * app registration (client ID and secret), so no third-party relay is involved.
 */
abstract class Oauth_Provider extends Api_Provider {

	/**
	 * Token storage.
	 *
	 * @var Token_Store|null
	 */
	protected $tokens = null;

	/**
	 * Set the token storage.
	 *
	 * @param Token_Store $tokens Token storage.
	 */
	public function set_token_store( Token_Store $tokens ) {
		$this->tokens = $tokens;
	}

	/**
	 * Authorization endpoint.
	 *
	 * @param array $settings Settings.
	 * @return string
	 */
	abstract protected function authorize_endpoint( array $settings );

	/**
	 * Token endpoint.
	 *
	 * @param array $settings Settings.
	 * @return string
	 */
	abstract protected function token_endpoint( array $settings );

	/**
	 * Scopes to request.
	 *
	 * @return string[]
	 */
	abstract protected function scopes();

	/**
	 * Extra authorization URL parameters.
	 *
	 * @return array
	 */
	protected function extra_authorize_params() {
		return array();
	}

	/**
	 * Setting key holding the client ID.
	 *
	 * @return string
	 */
	public function client_id_key() {
		return $this->slug() . '_client_id';
	}

	/**
	 * Setting key holding the client secret.
	 *
	 * @return string
	 */
	public function client_secret_key() {
		return $this->slug() . '_client_secret';
	}

	/**
	 * Name of the place where the app is registered, for help text.
	 *
	 * @return string
	 */
	abstract public function console_name();

	/**
	 * Build the request that sends a message with an access token.
	 *
	 * @param Message $message      Message.
	 * @param string  $access_token Access token.
	 * @param array   $settings     Settings.
	 * @return array{url: string, headers: array<string, string>, body: string}
	 */
	abstract protected function build_send_request( Message $message, $access_token, array $settings );

	/**
	 * {@inheritDoc}
	 */
	public function required_fields() {
		return array( $this->client_id_key(), $this->client_secret_key() );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $settings Effective settings.
	 * @return string[]
	 */
	public function missing_fields( array $settings ) {
		$missing = parent::missing_fields( $settings );
		if ( ! $missing && ! $this->is_connected( $this->scope_of( $settings ) ) ) {
			$missing[] = __( 'a connected account (use the Connect button)', 'atheer-smtp' );
		}
		return $missing;
	}

	/**
	 * Scope the settings came from.
	 *
	 * @param array $settings Settings.
	 * @return string
	 */
	protected function scope_of( array $settings ) {
		return isset( $settings['_scope'] ) && Options::SCOPE_NETWORK === $settings['_scope'] ? Options::SCOPE_NETWORK : Options::SCOPE_SITE;
	}

	/**
	 * Whether an account is connected.
	 *
	 * @param string $scope Scope.
	 * @return bool
	 */
	public function is_connected( $scope ) {
		$tokens = $this->tokens ? $this->tokens->get( $this->slug(), $scope ) : array();
		return ! empty( $tokens['refresh_token'] );
	}

	/**
	 * The connected account's email address.
	 *
	 * @param string $scope Scope.
	 * @return string
	 */
	public function account( $scope ) {
		$tokens = $this->tokens ? $this->tokens->get( $this->slug(), $scope ) : array();
		return isset( $tokens['account'] ) ? (string) $tokens['account'] : '';
	}

	/**
	 * Forget the connected account.
	 *
	 * @param string $scope Scope.
	 */
	public function disconnect( $scope ) {
		if ( $this->tokens ) {
			$this->tokens->delete( $this->slug(), $scope );
		}
	}

	/**
	 * URL to send the user to for sign-in.
	 *
	 * @param array  $settings     Settings.
	 * @param string $state        Random state.
	 * @param string $verifier     PKCE code verifier.
	 * @param string $redirect_uri Redirect URI.
	 * @return string
	 */
	public function authorization_url( array $settings, $state, $verifier, $redirect_uri ) {
		$params = array_merge(
			array(
				'client_id'             => (string) $settings[ $this->client_id_key() ],
				'response_type'         => 'code',
				'redirect_uri'          => $redirect_uri,
				'scope'                 => implode( ' ', $this->scopes() ),
				'state'                 => $state,
				'code_challenge'        => self::code_challenge( $verifier ),
				'code_challenge_method' => 'S256',
			),
			$this->extra_authorize_params()
		);

		return $this->authorize_endpoint( $settings ) . '?' . http_build_query( $params, '', '&', PHP_QUERY_RFC3986 );
	}

	/**
	 * PKCE S256 code challenge.
	 *
	 * @param string $verifier Code verifier.
	 * @return string
	 */
	public static function code_challenge( $verifier ) {
		return self::base64url( hash( 'sha256', $verifier, true ) );
	}

	/**
	 * Base64url without padding.
	 *
	 * @param string $data Data.
	 * @return string
	 */
	public static function base64url( $data ) {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Required by OAuth and the mail APIs.
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' );
	}

	/**
	 * Swap the authorization code for tokens and save them.
	 *
	 * @param array  $settings     Settings.
	 * @param string $code         Authorization code.
	 * @param string $verifier     PKCE code verifier.
	 * @param string $redirect_uri Redirect URI used to sign in.
	 * @param string $scope        Scope to save the tokens in.
	 * @return true|\WP_Error
	 */
	public function exchange_code( array $settings, $code, $verifier, $redirect_uri, $scope ) {
		$response = $this->token_request(
			$settings,
			array(
				'grant_type'    => 'authorization_code',
				'code'          => $code,
				'redirect_uri'  => $redirect_uri,
				'code_verifier' => $verifier,
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		if ( empty( $response['refresh_token'] ) ) {
			return new \WP_Error( 'atheer_smtp_no_refresh_token', __( 'Sign-in worked, but no long-term access was granted. Remove the app\'s access in your account settings and connect again.', 'atheer-smtp' ) );
		}

		$this->tokens->save(
			$this->slug(),
			$scope,
			array(
				'refresh_token' => (string) $response['refresh_token'],
				'access_token'  => isset( $response['access_token'] ) ? (string) $response['access_token'] : '',
				'expires'       => time() + ( isset( $response['expires_in'] ) ? (int) $response['expires_in'] : 0 ),
				'account'       => $this->account_from_id_token( isset( $response['id_token'] ) ? (string) $response['id_token'] : '' ),
			)
		);
		return true;
	}

	/**
	 * A valid access token, refreshed when needed.
	 *
	 * @param array $settings Settings.
	 * @return string
	 * @throws Send_Exception When there is no connected account or refreshing fails.
	 */
	public function access_token( array $settings ) {
		$scope  = $this->scope_of( $settings );
		$tokens = $this->tokens ? $this->tokens->get( $this->slug(), $scope ) : array();

		if ( empty( $tokens['refresh_token'] ) ) {
			$error = sprintf(
				/* translators: %s: provider name. */
				__( 'No %s account is connected. Open the settings and use the Connect button.', 'atheer-smtp' ),
				$this->label()
			);
			throw new Send_Exception( $error ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text; escaped wherever it is displayed.
		}

		if ( ! empty( $tokens['access_token'] ) && (int) $tokens['expires'] > time() + 60 ) {
			return (string) $tokens['access_token'];
		}

		$response = $this->token_request(
			$settings,
			array(
				'grant_type'    => 'refresh_token',
				'refresh_token' => (string) $tokens['refresh_token'],
			)
		);
		if ( is_wp_error( $response ) ) {
			$error = sprintf(
				/* translators: 1: provider name, 2: error message. */
				__( 'Could not renew access to your %1$s account: %2$s', 'atheer-smtp' ),
				$this->label(),
				$response->get_error_message()
			);
			throw new Send_Exception( $error ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text; escaped wherever it is displayed.
		}

		$update = array(
			'access_token' => (string) $response['access_token'],
			'expires'      => time() + ( isset( $response['expires_in'] ) ? (int) $response['expires_in'] : 3600 ),
		);
		if ( ! empty( $response['refresh_token'] ) ) {
			// Microsoft rotates refresh tokens: always keep the newest one.
			$update['refresh_token'] = (string) $response['refresh_token'];
		}
		$this->tokens->save( $this->slug(), $scope, $update );

		return $update['access_token'];
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Message $message  Message.
	 * @param array   $settings Effective settings.
	 * @return array
	 */
	public function build_request( Message $message, array $settings ) {
		return $this->build_send_request( $message, $this->access_token( $settings ), $settings );
	}

	/**
	 * POST to the token endpoint.
	 *
	 * @param array $settings Settings.
	 * @param array $params   Grant parameters.
	 * @return array|\WP_Error Decoded response, with access_token.
	 */
	protected function token_request( array $settings, array $params ) {
		$response = wp_safe_remote_post(
			$this->token_endpoint( $settings ),
			array(
				'body'        => array_merge(
					array(
						'client_id'     => (string) $settings[ $this->client_id_key() ],
						'client_secret' => (string) $settings[ $this->client_secret_key() ],
					),
					$params
				),
				'timeout'     => 20,
				'redirection' => 0,
				'headers'     => array( 'Accept' => 'application/json' ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) || empty( $data['access_token'] ) ) {
			$message = is_array( $data ) && isset( $data['error_description'] ) ? (string) $data['error_description'] : '';
			if ( '' === $message && is_array( $data ) && isset( $data['error'] ) && is_string( $data['error'] ) ) {
				$message = $data['error'];
			}
			if ( is_array( $data ) && isset( $data['error'] ) && 'invalid_grant' === $data['error'] ) {
				$message = __( 'access was revoked or has expired. Connect the account again.', 'atheer-smtp' ) . ( '' !== $message && 'invalid_grant' !== $message ? ' (' . $message . ')' : '' );
			}
			return new \WP_Error( 'atheer_smtp_token', '' !== $message ? $message : __( 'unexpected answer from the sign-in server.', 'atheer-smtp' ) );
		}

		return $data;
	}

	/**
	 * Read the email address from an ID token received straight from the
	 * token endpoint over TLS (so its signature does not need checking here).
	 *
	 * @param string $id_token JWT.
	 * @return string
	 */
	protected function account_from_id_token( $id_token ) {
		$parts = explode( '.', $id_token );
		if ( count( $parts ) < 2 ) {
			return '';
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding the JWT payload.
		$claims = json_decode( (string) base64_decode( strtr( $parts[1], '-_', '+/' ) ), true );
		if ( ! is_array( $claims ) ) {
			return '';
		}
		foreach ( array( 'email', 'preferred_username', 'upn' ) as $claim ) {
			if ( ! empty( $claims[ $claim ] ) && is_string( $claims[ $claim ] ) ) {
				return sanitize_email( $claims[ $claim ] );
			}
		}
		return '';
	}
}
