<?php
/**
 * Brevo (formerly Sendinblue).
 *
 * @package Atheer_SMTP
 */

namespace Atheer_SMTP\Providers;

use Atheer_SMTP\Message;

defined( 'ABSPATH' ) || exit;

/**
 * Sends through the Brevo transactional email API.
 *
 * @link https://developers.brevo.com/reference/sendtransacemail
 */
class Brevo extends Api_Provider {

	const ENDPOINT = 'https://api.brevo.com/v3/smtp/email';

	/**
	 * {@inheritDoc}
	 */
	public function slug() {
		return 'brevo';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label() {
		return 'Brevo';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description() {
		return __( 'Formerly Sendinblue. Free plan available.', 'atheer-smtp' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function fields() {
		return array(
			'brevo_api_key' => array(
				'type'    => 'secret',
				'default' => '',
				'label'   => __( 'API key', 'atheer-smtp' ),
				'help'    => __( 'In Brevo, open SMTP & API, then API keys. Use an API key (v3), not an SMTP key.', 'atheer-smtp' ),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function required_fields() {
		return array( 'brevo_api_key' );
	}

	/**
	 * Build the HTTP request for a message.
	 *
	 * @param Message $message  Message.
	 * @param array   $settings Effective settings.
	 * @return array{url: string, headers: array<string, string>, body: string}
	 */
	public function build_request( Message $message, array $settings ) {
		$body = array(
			'sender'  => $this->address(
				array(
					'email' => $message->from_email,
					'name'  => $message->from_name,
				)
			),
			'to'      => array_map( array( $this, 'address' ), $message->to ),
			'subject' => $message->subject,
		);

		if ( $message->cc ) {
			$body['cc'] = array_map( array( $this, 'address' ), $message->cc );
		}
		if ( $message->bcc ) {
			$body['bcc'] = array_map( array( $this, 'address' ), $message->bcc );
		}
		if ( $message->reply_to ) {
			// Brevo accepts a single reply-to address.
			$body['replyTo'] = $this->address( $message->reply_to[0] );
		}
		if ( '' !== $message->html ) {
			$body['htmlContent'] = $message->html;
		}
		if ( '' !== $message->text ) {
			$body['textContent'] = $message->text;
		}

		$headers = $this->passthrough_headers( $message->headers );
		if ( $headers ) {
			$body['headers'] = array_column( $headers, 'value', 'name' );
		}

		foreach ( $message->attachments as $attachment ) {
			$body['attachment'][] = array(
				'name'    => $attachment['filename'],
				'content' => $this->base64( $attachment['content'] ),
			);
		}

		return array(
			'url'     => self::ENDPOINT,
			'headers' => array(
				'api-key'      => (string) $settings['brevo_api_key'],
				'Accept'       => 'application/json',
				'Content-Type' => 'application/json',
			),
			'body'    => $this->json( $body ),
		);
	}

	/**
	 * Brevo address object.
	 *
	 * @param array $address Address.
	 * @return array
	 */
	private function address( array $address ) {
		$out = array( 'email' => $address['email'] );
		if ( '' !== $address['name'] ) {
			$out['name'] = $address['name'];
		}
		return $out;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $settings Settings.
	 * @return array
	 */
	public function dns_hints( array $settings ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Same advice whatever the settings.
		return array(
			'spf'  => array( 'spf.brevo.com', 'spf.sendinblue.com' ),
			'dkim' => array( 'brevo1', 'brevo2', 'mail' ),
		);
	}
}
