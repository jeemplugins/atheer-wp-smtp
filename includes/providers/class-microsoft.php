<?php
/**
 * Microsoft 365 and Outlook.com.
 *
 * @package Atheer_SMTP
 */

namespace Atheer_SMTP\Providers;

use Atheer_SMTP\Message;

defined( 'ABSPATH' ) || exit;

/**
 * Sends through Microsoft Graph after signing in with a Microsoft account.
 *
 * Only asks for permission to send email (Mail.Send), never to read it.
 *
 * @link https://learn.microsoft.com/en-us/graph/api/user-sendmail
 */
class Microsoft extends Oauth_Provider {

	/**
	 * {@inheritDoc}
	 */
	public function slug() {
		return 'microsoft';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label() {
		return __( 'Microsoft 365 / Outlook', 'atheer-smtp' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description() {
		return __( 'Sign in with Microsoft. Works with Microsoft 365, Exchange Online and Outlook.com.', 'atheer-smtp' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function console_name() {
		return 'Microsoft Entra admin center';
	}

	/**
	 * {@inheritDoc}
	 */
	public function fields() {
		return array(
			'microsoft_client_id'     => array(
				'type'    => 'text',
				'default' => '',
				'label'   => __( 'Application (client) ID', 'atheer-smtp' ),
				'help'    => __( 'In the Microsoft Entra admin center: App registrations, New registration, platform "Web", with the redirect URI shown below. Then add the Microsoft Graph delegated permission Mail.Send.', 'atheer-smtp' ),
			),
			'microsoft_client_secret' => array(
				'type'    => 'secret',
				'default' => '',
				'label'   => __( 'Client secret value', 'atheer-smtp' ),
				'help'    => __( 'Under Certificates & secrets. Copy the secret\'s Value, not its ID. Secrets expire, so note the date.', 'atheer-smtp' ),
			),
			'microsoft_tenant'        => array(
				'type'    => 'host',
				'default' => 'common',
				'label'   => __( 'Tenant', 'atheer-smtp' ),
				'help'    => __( 'Leave as "common" unless your app only allows accounts in your organization; then enter your Directory (tenant) ID.', 'atheer-smtp' ),
			),
		);
	}

	/**
	 * Tenant segment for the endpoints.
	 *
	 * @param array $settings Settings.
	 * @return string
	 */
	private function tenant( array $settings ) {
		$tenant = isset( $settings['microsoft_tenant'] ) ? strtolower( (string) $settings['microsoft_tenant'] ) : '';
		return preg_match( '/^[a-z0-9.-]+$/', $tenant ) ? $tenant : 'common';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $settings Settings.
	 * @return string
	 */
	protected function authorize_endpoint( array $settings ) {
		return 'https://login.microsoftonline.com/' . $this->tenant( $settings ) . '/oauth2/v2.0/authorize';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $settings Settings.
	 * @return string
	 */
	protected function token_endpoint( array $settings ) {
		return 'https://login.microsoftonline.com/' . $this->tenant( $settings ) . '/oauth2/v2.0/token';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function scopes() {
		return array( 'openid', 'email', 'offline_access', 'https://graph.microsoft.com/Mail.Send' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function extra_authorize_params() {
		return array( 'prompt' => 'select_account' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $settings Settings.
	 * @return array
	 */
	public function dns_hints( array $settings ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Same advice whatever the settings.
		return array(
			'spf'  => array( 'spf.protection.outlook.com' ),
			'dkim' => array( 'selector1', 'selector2' ),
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
			'url'     => 'https://graph.microsoft.com/v1.0/me/sendMail',
			'headers' => array(
				'Authorization' => 'Bearer ' . $access_token,
				// A text/plain body holding base64 MIME tells Graph to send the message as is.
				'Content-Type'  => 'text/plain',
			),
			'body'    => $this->base64( $message->raw_with_bcc() ),
		);
	}
}
