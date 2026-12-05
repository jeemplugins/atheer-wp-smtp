<?php
/**
 * PHPMailer that can hand messages to an API provider.
 *
 * @package Atheer_SMTP
 */

namespace Atheer_SMTP;

use Atheer_SMTP\Providers\Api_Provider;

defined( 'ABSPATH' ) || exit;

/**
 * Drop-in replacement for WordPress's PHPMailer instance.
 *
 * WordPress's wp_mail() keeps building the message exactly as usual. Only the very last
 * step changes: when an API provider is chosen, the finished message goes to
 * that provider's API instead of SMTP or PHP mail().
 */
class PHPMailer_Bridge extends PHPMailer_Base {

	/**
	 * Mailer name used while an API provider is active.
	 */
	const API_MAILER = 'atheerapi';

	/**
	 * API provider for the current message, or null to send normally.
	 *
	 * @var Api_Provider|null
	 */
	public $atheer_provider = null;

	/**
	 * Settings for the current message.
	 *
	 * @var array
	 */
	public $atheer_settings = array();

	/**
	 * Send a message that preSend() has prepared.
	 *
	 * @return bool
	 * @throws \PHPMailer\PHPMailer\Exception When sending failed and exceptions are on.
	 */
	public function postSend() {
		if ( ! $this->atheer_provider instanceof Api_Provider ) {
			return parent::postSend();
		}

		try {
			$this->atheer_provider->send( Message::from_phpmailer( $this ), $this->atheer_settings );
			return true;
		} catch ( Send_Exception $e ) {
			$this->setError( $e->getMessage() );
			if ( $this->exceptions ) {
				throw new \PHPMailer\PHPMailer\Exception( $e->getMessage() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught by wp_mail(), never printed raw.
			}
			return false;
		}
	}
}
