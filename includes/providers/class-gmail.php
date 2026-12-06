<?php
/**
 * Google: Gmail and Google Workspace.
 *
 * @package Atheer_SMTP
 */

namespace Atheer_SMTP\Providers;

use Atheer_SMTP\Message;

defined( 'ABSPATH' ) || exit;

/**
 * Sends through the Gmail API after signing in with Google.
 *
 * Only asks for permission to send email (gmail.send), never to read it.
 *
 * @link https://developers.google.com/workspace/gmail/api/reference/rest/v1/users.messages/send
 */
class Gmail extends Oauth_Provider {

	/**
	 * {@inheritDoc}
	 */
	public function slug() {
		return 'gmail';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label() {
		return __( 'Google / Gmail', 'atheer-smtp' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description() {
		return __( 'Sign in with Google. Works with Gmail and Google Workspace.', 'atheer-smtp' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function console_name() {
		return 'Google Cloud Console';
	}

	/**
	 * {@inheritDoc}
	 */
	public function fields() {
		return array(
			'gmail_client_id'     => array(
				'type'    => 'text',
				'default' => '',
				'label'   => __( 'Client ID', 'atheer-smtp' ),
				'help'    => __( 'In Google Cloud Console: enable the Gmail API, then create an OAuth client ID of type "Web application" and add the redirect URI shown below.', 'atheer-smtp' ),
			),
			'gmail_client_secret' => array(
				'type'    => 'secret',
				'default' => '',
				'label'   => __( 'Client secret', 'atheer-smtp' ),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $settings Settings.
	 * @return string
	 */
	protected function authorize_endpoint( array $settings ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Same for every account.
		return 'https://accounts.google.com/o/oauth2/v2/auth';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $settings Settings.
	 * @return string
	 */
	protected function token_endpoint( array $settings ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Same for every account.
		return 'https://oauth2.googleapis.com/token';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function scopes() {
		return array( 'openid', 'email', 'https://www.googleapis.com/auth/gmail.send' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function extra_authorize_params() {
		// Offline access plus a fresh consent screen always returns a refresh token.
		return array(
			'access_type' => 'offline',
			'prompt'      => 'consent',
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $settings Settings.
	 * @return array
	 */
	public function dns_hints( array $settings ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Same advice whatever the settings.
		return array(
			'spf'  => array( '_spf.google.com' ),
			'dkim' => array( 'google' ),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Message $message      Message.
	 * @param string  $access_token Access token.
	 * @param array   $settings     Settings.
	 * @return array
	 */
	protected function build_send_request( Message $message, $access_token, array $settings ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Interface signature.
		return array(
			'url'     => 'https://gmail.googleapis.com/gmail/v1/users/me/messages/send',
			'headers' => array(
				'Authorization' => 'Bearer ' . $access_token,
				'Content-Type'  => 'application/json',
			),
			'body'    => $this->json( array( 'raw' => self::base64url( $message->raw_with_bcc() ) ) ),
		);
	}
}
