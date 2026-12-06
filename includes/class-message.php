<?php
/**
 * Provider-neutral email message.
 *
 * @package Atheer_SMTP
 */

namespace Atheer_SMTP;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Reads PHPMailer's public properties.

defined( 'ABSPATH' ) || exit;

/**
 * A plain snapshot of an email, built from PHPMailer after wp_mail() has
 * prepared it. API providers turn this into their own request format.
 */
class Message {

	/**
	 * From address.
	 *
	 * @var string
	 */
	public $from_email = '';

	/**
	 * From name.
	 *
	 * @var string
	 */
	public $from_name = '';

	/**
	 * Recipients, each array( 'email' => ..., 'name' => ... ).
	 *
	 * @var array<int, array{email: string, name: string}>
	 */
	public $to = array();

	/**
	 * CC recipients.
	 *
	 * @var array<int, array{email: string, name: string}>
	 */
	public $cc = array();

	/**
	 * BCC recipients.
	 *
	 * @var array<int, array{email: string, name: string}>
	 */
	public $bcc = array();

	/**
	 * Reply-To addresses.
	 *
	 * @var array<int, array{email: string, name: string}>
	 */
	public $reply_to = array();

	/**
	 * Subject.
	 *
	 * @var string
	 */
	public $subject = '';

	/**
	 * HTML body, or an empty string for plain text email.
	 *
	 * @var string
	 */
	public $html = '';

	/**
	 * Plain text body.
	 *
	 * @var string
	 */
	public $text = '';

	/**
	 * Extra headers, each array( 'name' => ..., 'value' => ... ).
	 *
	 * @var array<int, array{name: string, value: string}>
	 */
	public $headers = array();

	/**
	 * Attachments, each array( 'filename', 'content' (raw bytes), 'type', 'inline' (bool), 'cid' ).
	 *
	 * @var array<int, array>
	 */
	public $attachments = array();

	/**
	 * The complete MIME message as PHPMailer built it, for providers that accept raw email.
	 *
	 * @var string
	 */
	public $raw = '';

	/**
	 * Build a message from a PHPMailer instance on which preSend() has run.
	 *
	 * @param \PHPMailer\PHPMailer\PHPMailer $mailer Prepared mailer.
	 * @return Message
	 */
	public static function from_phpmailer( $mailer ) {
		$message             = new self();
		$message->from_email = (string) $mailer->From;
		$message->from_name  = (string) $mailer->FromName;
		$message->subject    = (string) $mailer->Subject;
		$message->to         = self::addresses( $mailer->getToAddresses() );
		$message->cc         = self::addresses( $mailer->getCcAddresses() );
		$message->bcc        = self::addresses( $mailer->getBccAddresses() );
		$message->reply_to   = self::addresses( array_values( $mailer->getReplyToAddresses() ) );

		// preSend() switches text/html to multipart/alternative when a plain text version (AltBody) exists.
		if ( in_array( strtolower( (string) $mailer->ContentType ), array( 'text/html', 'multipart/alternative' ), true ) ) {
			$message->html = (string) $mailer->Body;
			$message->text = (string) $mailer->AltBody;
		} else {
			$message->text = (string) $mailer->Body;
		}

		foreach ( $mailer->getCustomHeaders() as $header ) {
			$message->headers[] = array(
				'name'  => (string) $header[0],
				'value' => (string) $header[1],
			);
		}

		foreach ( $mailer->getAttachments() as $attachment ) {
			// PHPMailer attachment layout: 0 path or string, 1 filename, 2 name, 3 encoding, 4 type, 5 is string, 6 disposition, 7 cid.
			if ( ! empty( $attachment[5] ) ) {
				$content = (string) $attachment[0];
			} else {
				if ( ! is_readable( $attachment[0] ) ) {
					continue;
				}
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local attachment file that PHPMailer already validated.
				$content = (string) file_get_contents( $attachment[0] );
			}

			$message->attachments[] = array(
				'filename' => '' !== (string) $attachment[2] ? (string) $attachment[2] : (string) $attachment[1],
				'content'  => $content,
				'type'     => '' !== (string) $attachment[4] ? (string) $attachment[4] : 'application/octet-stream',
				'inline'   => 'inline' === $attachment[6],
				'cid'      => (string) $attachment[7],
			);
		}

		$message->raw = (string) $mailer->getSentMIMEMessage();

		return $message;
	}

	/**
	 * Every recipient address (to, cc and bcc).
	 *
	 * @return string[]
	 */
	public function all_recipient_emails() {
		return array_values(
			array_unique(
				array_map(
					static function ( $address ) {
						return $address['email'];
					},
					array_merge( $this->to, $this->cc, $this->bcc )
				)
			)
		);
	}

	/**
	 * The raw MIME message with a Bcc header added, for APIs (Gmail,
	 * Microsoft Graph) that read every recipient from the headers and then
	 * remove the Bcc line before delivery.
	 *
	 * @return string
	 */
	public function raw_with_bcc() {
		if ( ! $this->bcc ) {
			return $this->raw;
		}
		$bcc = implode( ', ', array_map( array( self::class, 'format_address' ), $this->bcc ) );
		return 'Bcc: ' . $bcc . "\r\n" . $this->raw;
	}

	/**
	 * Format an address as "Name <email>" or just "email".
	 *
	 * @param array{email: string, name: string} $address Address.
	 * @return string
	 */
	public static function format_address( array $address ) {
		if ( '' === $address['name'] ) {
			return $address['email'];
		}
		$name = str_replace( array( '\\', '"' ), array( '\\\\', '\\"' ), $address['name'] );
		return sprintf( '"%s" <%s>', $name, $address['email'] );
	}

	/**
	 * Normalize PHPMailer's address arrays.
	 *
	 * @param array $items PHPMailer address list: array of array( email, name ).
	 * @return array<int, array{email: string, name: string}>
	 */
	private static function addresses( array $items ) {
		$out = array();
		foreach ( $items as $item ) {
			$out[] = array(
				'email' => (string) $item[0],
				'name'  => isset( $item[1] ) ? (string) $item[1] : '',
			);
		}
		return $out;
	}
}
