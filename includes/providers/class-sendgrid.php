<?php
/**
 * SendGrid.
 *
 * @package Atheer_SMTP
 */

namespace Atheer_SMTP\Providers;

use Atheer_SMTP\Message;

defined( 'ABSPATH' ) || exit;

/**
 * Sends through the SendGrid v3 Mail Send API.
 *
 * @link https://www.twilio.com/docs/sendgrid/api-reference/mail-send/mail-send
 */
class Sendgrid extends Api_Provider {

	/**
	 * {@inheritDoc}
	 */
	public function slug() {
		return 'sendgrid';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label() {
		return 'SendGrid';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description() {
		return __( 'Twilio SendGrid email API.', 'atheer-smtp' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function fields() {
		return array(
			'sendgrid_api_key' => array(
				'type'    => 'secret',
				'default' => '',
				'label'   => __( 'API key', 'atheer-smtp' ),
				'help'    => __( 'Create one under Settings, API Keys, with at least the Mail Send permission.', 'atheer-smtp' ),
			),
			'sendgrid_region'  => array(
				'type'    => 'select',
				'default' => 'global',
				'label'   => __( 'Region', 'atheer-smtp' ),
				'choices' => array(
					'global' => __( 'Global', 'atheer-smtp' ),
					'eu'     => __( 'EU (data residency accounts only)', 'atheer-smtp' ),
				),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function required_fields() {
		return array( 'sendgrid_api_key' );
	}

	/**
	 * Build the HTTP request for a message.
	 *
	 * @param Message $message  Message.
	 * @param array   $settings Effective settings.
	 * @return array{url: string, headers: array<string, string>, body: string}
	 */
	public function build_request( Message $message, array $settings ) {
		$personalization = array( 'to' => array_map( array( $this, 'address' ), $message->to ) );
		if ( $message->cc ) {
			$personalization['cc'] = array_map( array( $this, 'address' ), $message->cc );
		}
		if ( $message->bcc ) {
			$personalization['bcc'] = array_map( array( $this, 'address' ), $message->bcc );
		}

		$body = array(
			'personalizations' => array( $personalization ),
			'from'             => $this->address(
				array(
					'email' => $message->from_email,
					'name'  => $message->from_name,
				)
			),
			'subject'          => $message->subject,
			'content'          => array(),
		);

		// SendGrid requires text/plain to come before text/html.
		if ( '' !== $message->text ) {
			$body['content'][] = array(
				'type'  => 'text/plain',
				'value' => $message->text,
			);
		}
		if ( '' !== $message->html ) {
			$body['content'][] = array(
				'type'  => 'text/html',
				'value' => $message->html,
			);
		}
		if ( ! $body['content'] ) {
			// Empty body: SendGrid rejects empty content, so send a single space.
			$body['content'][] = array(
				'type'  => 'text/plain',
				'value' => ' ',
			);
		}

		if ( 1 === count( $message->reply_to ) ) {
			$body['reply_to'] = $this->address( $message->reply_to[0] );
		} elseif ( count( $message->reply_to ) > 1 ) {
			$body['reply_to_list'] = array_map( array( $this, 'address' ), $message->reply_to );
		}

		$headers = $this->passthrough_headers( $message->headers );
		if ( $headers ) {
			$body['headers'] = array_column( $headers, 'value', 'name' );
		}

		foreach ( $message->attachments as $attachment ) {
			$item = array(
				'content'     => $this->base64( $attachment['content'] ),
				'filename'    => $attachment['filename'],
				'type'        => $attachment['type'],
				'disposition' => $attachment['inline'] ? 'inline' : 'attachment',
			);
			if ( $attachment['inline'] && '' !== $attachment['cid'] ) {
				$item['content_id'] = $attachment['cid'];
			}
			$body['attachments'][] = $item;
		}

		$host = 'eu' === ( isset( $settings['sendgrid_region'] ) ? $settings['sendgrid_region'] : '' ) ? 'api.eu.sendgrid.com' : 'api.sendgrid.com';

		return array(
			'url'     => 'https://' . $host . '/v3/mail/send',
			'headers' => array(
				'Authorization' => 'Bearer ' . $settings['sendgrid_api_key'],
				'Content-Type'  => 'application/json',
			),
			'body'    => $this->json( $body ),
		);
	}

	/**
	 * SendGrid address object.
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
			'spf'  => array( 'sendgrid.net' ),
			'dkim' => array( 's1', 's2' ),
		);
	}
}
