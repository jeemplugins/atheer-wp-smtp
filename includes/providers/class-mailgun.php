<?php
/**
 * Mailgun.
 *
 * @package Atheer_SMTP
 */

namespace Atheer_SMTP\Providers;

use Atheer_SMTP\Message;

defined( 'ABSPATH' ) || exit;

/**
 * Sends the complete MIME message through Mailgun's messages.mime API, so
 * every header, attachment and inline image arrives exactly as WordPress built it.
 *
 * @link https://documentation.mailgun.com/docs/mailgun/api-reference/send/mailgun/messages/post-v3--domain-name--messages-mime
 */
class Mailgun extends Api_Provider {

	/**
	 * {@inheritDoc}
	 */
	public function slug() {
		return 'mailgun';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label() {
		return 'Mailgun';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description() {
		return __( 'Email API by Sinch Mailgun.', 'atheer-smtp' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function fields() {
		return array(
			'mailgun_api_key' => array(
				'type'    => 'secret',
				'default' => '',
				'label'   => __( 'API key', 'atheer-smtp' ),
				'help'    => __( 'A Mailgun API key or a sending key for your domain.', 'atheer-smtp' ),
			),
			'mailgun_domain'  => array(
				'type'        => 'host',
				'default'     => '',
				'label'       => __( 'Sending domain', 'atheer-smtp' ),
				'placeholder' => 'mg.example.com',
			),
			'mailgun_region'  => array(
				'type'    => 'select',
				'default' => 'us',
				'label'   => __( 'Region', 'atheer-smtp' ),
				'choices' => array(
					'us' => __( 'US', 'atheer-smtp' ),
					'eu' => __( 'EU', 'atheer-smtp' ),
				),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function required_fields() {
		return array( 'mailgun_api_key', 'mailgun_domain' );
	}

	/**
	 * Build the HTTP request for a message.
	 *
	 * @param Message $message  Message.
	 * @param array   $settings Effective settings.
	 * @return array{url: string, headers: array<string, string>, body: string}
	 */
	public function build_request( Message $message, array $settings ) {
		$host     = 'eu' === $settings['mailgun_region'] ? 'api.eu.mailgun.net' : 'api.mailgun.net';
		$boundary = 'atheer-' . bin2hex( random_bytes( 12 ) );

		$body  = $this->part( $boundary, 'to', implode( ',', $message->all_recipient_emails() ) );
		$body .= $this->part( $boundary, 'message', $message->raw, 'message.mime', 'message/rfc822' );
		$body .= '--' . $boundary . "--\r\n";

		return array(
			'url'     => 'https://' . $host . '/v3/' . rawurlencode( (string) $settings['mailgun_domain'] ) . '/messages.mime',
			'headers' => array(
				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic authentication.
				'Authorization' => 'Basic ' . base64_encode( 'api:' . $settings['mailgun_api_key'] ),
				'Content-Type'  => 'multipart/form-data; boundary=' . $boundary,
			),
			'body'    => $body,
		);
	}

	/**
	 * One multipart/form-data part.
	 *
	 * @param string      $boundary Boundary.
	 * @param string      $name     Field name.
	 * @param string      $value    Value.
	 * @param string|null $filename File name, for file parts.
	 * @param string|null $type     Content type, for file parts.
	 * @return string
	 */
	private function part( $boundary, $name, $value, $filename = null, $type = null ) {
		$part = '--' . $boundary . "\r\n" . 'Content-Disposition: form-data; name="' . $name . '"';
		if ( null !== $filename ) {
			$part .= '; filename="' . $filename . '"' . "\r\nContent-Type: " . $type;
		}
		return $part . "\r\n\r\n" . $value . "\r\n";
	}

	/**
	 * {@inheritDoc}
	 *
	 * Mailgun sends with its sending domain as the Return-Path, so SPF is checked there.
	 *
	 * @param array $settings Settings.
	 * @return array
	 */
	public function dns_hints( array $settings ) {
		return array(
			'spf'        => array( 'mailgun.org' ),
			'dkim'       => array( 'smtp', 'mx', 'k1', 'krs', 'pic', 'mailo' ),
			'spf_domain' => isset( $settings['mailgun_domain'] ) ? (string) $settings['mailgun_domain'] : '',
		);
	}
}
