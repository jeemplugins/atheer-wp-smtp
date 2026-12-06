<?php
/**
 * PHPMailer that can hand messages to an API provider, with a backup.
 *
 * @package Atheer_SMTP
 */

namespace Atheer_SMTP;

use Atheer_SMTP\Providers\Api_Provider;
use Atheer_SMTP\Providers\Provider;
use Atheer_SMTP\Providers\Smtp;

defined( 'ABSPATH' ) || exit;

/**
 * Drop-in replacement for WordPress's PHPMailer instance.
 *
 * WordPress's wp_mail() keeps building the message exactly as usual. Only the
 * very last step changes: the finished message goes to the chosen mailer,
 * and if that fails, to the backup mailer.
 */
class PHPMailer_Bridge extends PHPMailer_Base {

	/**
	 * Mailer name used while an API provider is active.
	 */
	const API_MAILER = 'atheerapi';

	/**
	 * Mailers to try, in order: the main one, then the backup.
	 *
	 * @var Provider[]
	 */
	public $atheer_providers = array();

	/**
	 * Settings for the current message.
	 *
	 * @var array
	 */
	public $atheer_settings = array();

	/**
	 * Slug of the mailer that delivered the last message, or '' if none did.
	 *
	 * @var string
	 */
	public $atheer_used = '';

	/**
	 * Clear the per-message state. Called before each message is configured.
	 */
	public function atheer_reset() {
		$this->atheer_providers = array();
		$this->atheer_settings  = array();
		$this->atheer_used      = '';
	}

	/**
	 * Send a message that preSend() has prepared.
	 *
	 * @return bool
	 * @throws \PHPMailer\PHPMailer\Exception When every mailer failed and exceptions are on.
	 */
	public function postSend() {
		$this->atheer_used = '';

		if ( ! $this->atheer_providers ) {
			return parent::postSend();
		}

		$errors = array();
		foreach ( $this->atheer_providers as $index => $provider ) {
			try {
				if ( $this->atheer_send_with( $provider ) ) {
					$this->atheer_used = $provider->slug();
					return true;
				}
				$errors[] = $this->atheer_error_line( $provider, $this->ErrorInfo, $index ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
			} catch ( \Exception $e ) {
				$errors[] = $this->atheer_error_line( $provider, $e->getMessage(), $index );
			}
		}

		$message = implode( ' ', $errors );
		$this->setError( $message );
		if ( $this->exceptions ) {
			throw new \PHPMailer\PHPMailer\Exception( $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught by wp_mail(), never printed raw.
		}
		return false;
	}

	/**
	 * Send through one mailer.
	 *
	 * @param Provider $provider Mailer.
	 * @return bool
	 * @throws \Exception When sending failed.
	 */
	private function atheer_send_with( Provider $provider ) {
		if ( $provider instanceof Api_Provider ) {
			$provider->send( Message::from_phpmailer( $this ), $this->atheer_settings );
			return true;
		}

		if ( $provider instanceof Smtp ) {
			$provider->configure( $this, $this->atheer_settings );
		}

		return (bool) parent::postSend();
	}

	/**
	 * Describe one mailer's failure, naming it when there was a backup.
	 *
	 * @param Provider $provider Mailer.
	 * @param string   $error    Error message.
	 * @param int      $index    0 for the main mailer, 1 for the backup.
	 * @return string
	 */
	private function atheer_error_line( Provider $provider, $error, $index ) {
		if ( count( $this->atheer_providers ) < 2 ) {
			return (string) $error;
		}
		$role = 0 === $index ? __( 'Main mailer', 'atheer-smtp' ) : __( 'Backup mailer', 'atheer-smtp' );
		return sprintf( '%1$s (%2$s): %3$s', $role, $provider->label(), $error );
	}
}
