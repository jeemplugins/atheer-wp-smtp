<?php
/**
 * Base for providers that send through an HTTP API.
 *
 * @package Atheer_SMTP
 */

namespace Atheer_SMTP\Providers;

use Atheer_SMTP\Message;
use Atheer_SMTP\Send_Exception;

defined( 'ABSPATH' ) || exit;

/**
 * Sends a Message with one HTTPS request.
 *
 * Subclasses only describe the request and read the reply, which keeps them
 * easy to test without sending anything.
 */
abstract class Api_Provider extends Provider {

	/**
	 * Build the HTTP request for a message.
	 *
	 * @param Message $message  Message.
	 * @param array   $settings Effective settings.
	 * @return array{url: string, headers: array<string, string>, body: string}
	 */
	abstract public function build_request( Message $message, array $settings );

	/**
	 * Check the API reply and throw if the email was not accepted.
	 *
	 * @param int    $code HTTP status code.
	 * @param string $body Response body.
	 * @throws Send_Exception When the provider rejected the email.
	 */
	public function check_response( $code, $body ) {
		if ( $code >= 200 && $code < 300 ) {
			return;
		}

		$error = sprintf(
			/* translators: 1: provider name, 2: HTTP status code, 3: error message from the provider. */
			__( '%1$s rejected the email (HTTP %2$d): %3$s', 'atheer-smtp' ),
			$this->label(),
			$code,
			$this->error_message( $body )
		);
		throw new Send_Exception( $error ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text; escaped wherever it is displayed.
	}

	/**
	 * Send a message.
	 *
	 * @param Message $message  Message.
	 * @param array   $settings Effective settings.
	 * @throws Send_Exception When sending failed.
	 */
	public function send( Message $message, array $settings ) {
		$missing = $this->missing_fields( $settings );
		if ( $missing ) {
			$error = sprintf(
				/* translators: 1: provider name, 2: comma-separated list of settings. */
				__( '%1$s is not fully set up. Missing: %2$s.', 'atheer-smtp' ),
				$this->label(),
				implode( ', ', $missing )
			);
			throw new Send_Exception( $error ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text; escaped wherever it is displayed.
		}

		$request = $this->build_request( $message, $settings );

		/**
		 * Filters the HTTP request sent to an email provider's API.
		 *
		 * @param array   $request  Request: url, headers, body.
		 * @param string  $provider Provider slug.
		 * @param Message $message  Message being sent.
		 */
		$request = apply_filters( 'atheer_smtp_api_request', $request, $this->slug(), $message );

		$response = wp_safe_remote_post(
			$request['url'],
			array(
				'headers'     => $request['headers'],
				'body'        => $request['body'],
				'timeout'     => 20,
				'redirection' => 0,
				'user-agent'  => 'AtheerSMTP/' . ( defined( 'ATHEER_SMTP_VERSION' ) ? ATHEER_SMTP_VERSION : 'dev' ) . '; WordPress',
			)
		);

		if ( is_wp_error( $response ) ) {
			$error = sprintf(
				/* translators: 1: provider name, 2: error message. */
				__( 'Could not connect to %1$s: %2$s', 'atheer-smtp' ),
				$this->label(),
				$response->get_error_message()
			);
			throw new Send_Exception( $error ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text; escaped wherever it is displayed.
		}

		$this->check_response( (int) wp_remote_retrieve_response_code( $response ), (string) wp_remote_retrieve_body( $response ) );
	}

	/**
	 * Pull a readable error out of a JSON (or plain) error body.
	 *
	 * @param string $body Response body.
	 * @return string
	 */
	protected function error_message( $body ) {
		$data = json_decode( $body, true );

		if ( is_array( $data ) ) {
			// SendGrid returns a list of errors, each with a message.
			if ( isset( $data['errors'][0]['message'] ) ) {
				return implode( ' ', array_filter( wp_list_pluck( $data['errors'], 'message' ) ) );
			}
			// Brevo, Postmark, Mailgun and SES return a single message field.
			foreach ( array( 'message', 'Message', 'error', 'detail' ) as $key ) {
				if ( isset( $data[ $key ] ) && is_string( $data[ $key ] ) ) {
					return $data[ $key ];
				}
			}
		}

		$body = trim( wp_strip_all_tags( $body ) );
		if ( '' === $body ) {
			return __( 'No details were given.', 'atheer-smtp' );
		}
		return function_exists( 'mb_substr' ) ? mb_substr( $body, 0, 300 ) : substr( $body, 0, 300 );
	}

	/**
	 * Encode data as JSON for a request body.
	 *
	 * @param array $data Data.
	 * @return string
	 */
	protected function json( array $data ) {
		return (string) wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}

	/**
	 * Base64-encode attachment content for JSON APIs.
	 *
	 * @param string $content Raw bytes.
	 * @return string
	 */
	protected function base64( $content ) {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Email APIs require base64 attachment content.
		return base64_encode( $content );
	}

	/**
	 * Headers that APIs set themselves and must not be passed through.
	 *
	 * @param array $headers Message headers.
	 * @return array Remaining headers.
	 */
	protected function passthrough_headers( array $headers ) {
		$reserved = array( 'from', 'to', 'cc', 'bcc', 'reply-to', 'subject', 'content-type', 'mime-version', 'content-transfer-encoding', 'date', 'message-id', 'sender', 'return-path' );
		return array_values(
			array_filter(
				$headers,
				static function ( $header ) use ( $reserved ) {
					return ! in_array( strtolower( $header['name'] ), $reserved, true );
				}
			)
		);
	}
}
