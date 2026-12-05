<?php

use Atheer_SMTP\Message;
use PHPMailer\PHPMailer\PHPMailer;
use PHPUnit\Framework\TestCase;

/**
 * Shared helper: a message prepared by PHPMailer the way wp_mail() would.
 */
abstract class MessageTestCase extends TestCase {

	protected function setUp(): void {
		WP_Stub::reset();
	}

	protected function prepared_mailer( $html = true ) {
		$mailer          = new PHPMailer( true );
		$mailer->Mailer  = 'atheerapi';
		$mailer->CharSet = 'UTF-8';
		$mailer->setFrom( 'site@example.com', 'My "Site"' );
		$mailer->addAddress( 'one@example.com', 'One' );
		$mailer->addAddress( 'two@example.com' );
		$mailer->addCC( 'cc@example.com' );
		$mailer->addBCC( 'hidden@example.com' );
		$mailer->addReplyTo( 'reply@example.com', 'Reply' );
		$mailer->Subject = 'Hello ✓';
		if ( $html ) {
			$mailer->isHTML( true );
			$mailer->Body    = '<p>Hi</p>';
			$mailer->AltBody = 'Hi';
		} else {
			$mailer->Body = 'Plain hi';
		}
		$mailer->addCustomHeader( 'X-Custom', 'yes' );
		$mailer->addStringAttachment( 'file-bytes', 'report.txt', PHPMailer::ENCODING_BASE64, 'text/plain' );
		$mailer->preSend();
		return $mailer;
	}

	protected function message( $html = true ) {
		return Message::from_phpmailer( $this->prepared_mailer( $html ) );
	}
}
