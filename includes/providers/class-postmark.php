<?php
/**
 * Postmark.
 *
 * @package Atheer_SMTP
 */

namespace Atheer_SMTP\Providers;

use Atheer_SMTP\Message;

defined( 'ABSPATH' ) || exit;

/**
 * Sends through the Postmark email API.
 *
 * @link https://postmarkapp.com/developer/api/email-api
 */
class Postmark extends Api_Provider {

	const ENDPOINT = 'https://api.postmarkapp.com/email';

	/**
	 * {@inheritDoc}
	 */
	public function slug() {
		return 'postmark';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label() {
		return 'Postmark';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description() {
		return __( 'Fast transactional email delivery.', 'atheer-smtp' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function fields() {
		return array(
			'postmark_server_token'   => array(
				'type'    => 'secret',
				'default' => '',
				'label'   => __( 'Server API token', 'atheer-smtp' ),
				'help'    => __( 'Found in your Postmark server, under API Tokens.', 'atheer-smtp' ),
			),
			'postmark_message_stream' => array(
				'type'    => 'text',
				'default' => 'outbound',
				'label'   => __( 'Message stream', 'atheer-smtp' ),
				'help'    => __( 'Leave as "outbound" unless you created your own transactional stream.', 'atheer-smtp' ),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function required_fields() {
		return array( 'postmark_server_token' );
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
			'From'    => Message::format_address(
				array(
					'email' => $message->from_email,
					'name'  => $message->from_name,
				)
			),
			'To'      => $this->address_list( $message->to ),
			'Subject' => $message->subject,
		);

		if ( $message->cc ) {
			$body['Cc'] = $this->address_list( $message->cc );
		}
		if ( $message->bcc ) {
			$body['Bcc'] = $this->address_list( $message->bcc );
		}
		if ( $message->reply_to ) {
			$body['ReplyTo'] = $this->address_list( $message->reply_to );
		}
		if ( '' !== $message->html ) {
			$body['HtmlBody'] = $message->html;
		}
		if ( '' !== $message->text || '' === $message->html ) {
			$body['TextBody'] = $message->text;
		}

		foreach ( $this->passthrough_headers( $message->headers ) as $header ) {
			$body['Headers'][] = array(
				'Name'  => $header['name'],
				'Value' => $header['value'],
			);
		}

		foreach ( $message->attachments as $attachment ) {
			$item = array(
				'Name'        => $attachment['filename'],
				'Content'     => $this->base64( $attachment['content'] ),
				'ContentType' => $attachment['type'],
			);
			if ( $attachment['inline'] && '' !== $attachment['cid'] ) {
				$item['ContentID'] = 'cid:' . $attachment['cid'];
			}
			$body['Attachments'][] = $item;
		}

		$stream = isset( $settings['postmark_message_stream'] ) ? trim( (string) $settings['postmark_message_stream'] ) : '';
		if ( '' !== $stream ) {
			$body['MessageStream'] = $stream;
		}

		return array(
			'url'     => self::ENDPOINT,
			'headers' => array(
				'X-Postmark-Server-Token' => (string) $settings['postmark_server_token'],
				'Accept'                  => 'application/json',
				'Content-Type'            => 'application/json',
			),
			'body'    => $this->json( $body ),
		);
	}

	/**
	 * Comma-separated address list.
	 *
	 * @param array $addresses Addresses.
	 * @return string
	 */
	private function address_list( array $addresses ) {
		return implode( ', ', array_map( array( Message::class, 'format_address' ), $addresses ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $settings Settings.
	 * @return array
	 */
	public function dns_hints( array $settings ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Same advice whatever the settings.
		return array(
			// Postmark handles SPF through its own Return-Path domain, and its DKIM selectors are unique per account.
			'spf'  => array(),
			'dkim' => array(),
		);
	}
}
