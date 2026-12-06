<?php

use Atheer_SMTP\Alerts;
use Atheer_SMTP\Crypto;
use Atheer_SMTP\Logger;
use Atheer_SMTP\Options;
use Atheer_SMTP\PHPMailer_Bridge;
use Atheer_SMTP\Providers\Registry;
use Atheer_SMTP\Retrier;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/BridgeTest.php';

/**
 * Logger with an in-memory entry, so retry decisions can be tested without a database.
 */
class Memory_Logger extends Logger {
	public $entries = array();
	public $resent  = array();
	public function get( $id ) {
		return isset( $this->entries[ $id ] ) ? (object) $this->entries[ $id ] : null;
	}
	public function resend( $id ) {
		$this->resent[] = $id;
		return true;
	}
}

class FallbackAndAlertsTest extends TestCase {

	private $options;

	protected function setUp(): void {
		WP_Stub::reset();
		$this->options = new Options( new Crypto( 'k' ), new Registry() );
	}

	private function bridge( array $providers ) {
		$mailer = new PHPMailer_Bridge( true );
		$mailer->setFrom( 'site@example.com' );
		$mailer->addAddress( 'one@example.com' );
		$mailer->Subject          = 'Hi';
		$mailer->Body             = 'Body';
		$mailer->Mailer           = PHPMailer_Bridge::API_MAILER;
		$mailer->atheer_providers = $providers;
		return $mailer;
	}

	public function test_backup_is_used_when_main_mailer_fails() {
		$main       = new Fake_Provider();
		$main->fail = true;
		$backup     = new class() extends Fake_Provider {
			public function slug() {
				return 'backup';
			}
		};

		$mailer = $this->bridge( array( $main, $backup ) );

		$this->assertTrue( $mailer->send() );
		$this->assertCount( 1, $backup->sent );
		$this->assertSame( 'backup', $mailer->atheer_used );
	}

	public function test_both_errors_are_reported_when_both_fail() {
		$main         = new Fake_Provider();
		$main->fail   = true;
		$backup       = new Fake_Provider();
		$backup->fail = true;

		try {
			$this->bridge( array( $main, $backup ) )->send();
			$this->fail( 'Expected an exception' );
		} catch ( PHPMailer\PHPMailer\Exception $e ) {
			$this->assertSame( 'Main mailer (Fake): Fake said no Backup mailer (Fake): Fake said no', $e->getMessage() );
		}
	}

	public function test_failed_email_is_retried_with_growing_delays() {
		$logger  = new Memory_Logger( $this->options );
		$retrier = new Retrier( $this->options, $logger );
		$mail    = array( 'to' => 'a@example.com', 'headers' => array() );

		$logger->entries[5] = array(
			'attempts' => 1,
			'status'   => 'failed',
		);
		$retrier->maybe_schedule( 5, 'failed', 'err', $mail, false );
		$this->assertSame( 'atheer_smtp_retry', WP_Stub::$scheduled[0][1] );
		$this->assertSame( array( 5 ), WP_Stub::$scheduled[0][2] );
		$this->assertEqualsWithDelta( time() + 300, WP_Stub::$scheduled[0][0], 2 );

		// Default is 2 retries: after the 3rd attempt nothing more is scheduled.
		$logger->entries[5]['attempts'] = 3;
		$retrier->maybe_schedule( 5, 'failed', 'err', $mail, false );
		$this->assertCount( 1, WP_Stub::$scheduled );
	}

	public function test_no_retries_for_sent_emails_alerts_or_manual_resends() {
		$logger              = new Memory_Logger( $this->options );
		$retrier             = new Retrier( $this->options, $logger );
		$logger->entries[1]  = array(
			'attempts' => 1,
			'status'   => 'failed',
		);

		$retrier->maybe_schedule( 1, 'sent', '', array(), false );
		$retrier->maybe_schedule( 1, 'failed', 'err', array( 'headers' => array( 'X-Atheer-Alert: 1' ) ), false );
		$retrier->maybe_schedule( 1, 'failed', 'err', array( 'headers' => array() ), true );

		$this->assertSame( array(), WP_Stub::$scheduled );
	}

	public function test_retry_skips_entries_already_sent() {
		$logger             = new Memory_Logger( $this->options );
		$retrier            = new Retrier( $this->options, $logger );
		$logger->entries[2] = array(
			'attempts' => 2,
			'status'   => 'sent',
		);
		$logger->entries[3] = array(
			'attempts' => 1,
			'status'   => 'failed',
		);

		$retrier->retry( 2 );
		$retrier->retry( 3 );
		$retrier->retry( 99 );

		$this->assertSame( array( 3 ), $logger->resent );
	}

	public function test_alerts_are_scheduled_and_throttled() {
		$this->options->save( array( 'alert_email' => 'me@example.com' ), Options::SCOPE_SITE );
		$alerts = new Alerts( $this->options, new Memory_Logger( $this->options ) );
		$mail   = array(
			'to'      => 'customer@example.com',
			'subject' => 'Reset ?key=abc',
			'headers' => array(),
		);

		$alerts->maybe_alert( 7, 'failed', 'SMTP down', $mail, false );
		$alerts->maybe_alert( 8, 'failed', 'SMTP down', $mail, false );
		$alerts->maybe_alert( 9, 'failed', 'SMTP down', $mail, false );

		$this->assertCount( 1, WP_Stub::$scheduled );
		$alert = WP_Stub::$scheduled[0][2][0];
		$this->assertSame( 'email_failed', $alert['event'] );
		$this->assertSame( array( 'customer@example.com' ), $alert['recipients'] );
		$this->assertSame( 'Reset ?key=[hidden]', $alert['subject'] );
		$this->assertSame( 2, WP_Stub::$options[ Alerts::SUPPRESSED_OPTION ] );
	}

	public function test_no_alert_without_channels_or_for_alert_emails() {
		$alerts = new Alerts( $this->options, new Memory_Logger( $this->options ) );
		$alerts->maybe_alert( 1, 'failed', 'x', array( 'headers' => array() ), false );

		$this->options->save( array( 'alert_email' => 'me@example.com' ), Options::SCOPE_SITE );
		$alerts->maybe_alert( 2, 'failed', 'x', array( 'headers' => "X-Atheer-Alert: 1\r\n" ), false );
		$alerts->maybe_alert( 3, 'sent', '', array( 'headers' => array() ), false );

		$this->assertSame( array(), WP_Stub::$scheduled );
	}

	public function test_alert_text_and_webhook_bodies() {
		$alerts = new Alerts( $this->options, new Memory_Logger( $this->options ) );
		$alert  = array(
			'event'      => 'email_failed',
			'subject'    => 'Order #5',
			'recipients' => array( 'a@example.com' ),
			'error'      => 'SMTP Error: Could not authenticate.',
			'log_id'     => 12,
			'suppressed' => 3,
		);
		$text = $alerts->text( $alert );

		$this->assertStringContainsString( 'An email from My Shop could not be sent.', $text );
		$this->assertStringContainsString( 'Error: SMTP Error: Could not authenticate.', $text );
		$this->assertStringContainsString( '3 more emails failed since the last alert.', $text );
		$this->assertStringContainsString( 'entry=12', $text );

		$this->assertSame( array( 'text' => $text ), $alerts->webhook_body( 'slack', $alert, $text ) );
		$teams = $alerts->webhook_body( 'teams', $alert, $text );
		$this->assertSame( 'application/vnd.microsoft.card.adaptive', $teams['attachments'][0]['contentType'] );
		$this->assertSame( $text, $teams['attachments'][0]['content']['body'][0]['text'] );
		$generic = $alerts->webhook_body( 'webhook', $alert, $text );
		$this->assertSame( 'email_failed', $generic['event'] );
		$this->assertSame( 'https://shop.example.com/', $generic['site']['url'] );
	}

	public function test_webhooks_must_be_https() {
		$results = ( new Alerts( $this->options, new Memory_Logger( $this->options ) ) )->send_test(
			array_merge( $this->options->get_all(), array( 'alert_webhook' => 'http://insecure.example.com/hook' ) )
		);
		$this->assertSame( array( 'Webhook' => 'The webhook URL must start with https://.' ), $results );
		$this->assertSame( array(), WP_Stub::$http );
	}

	public function test_webhook_test_posts_json() {
		$results = ( new Alerts( $this->options, new Memory_Logger( $this->options ) ) )->send_test(
			array_merge( $this->options->get_all(), array( 'alert_slack_webhook' => 'https://hooks.slack.com/services/T/B/x' ) )
		);
		$this->assertSame( array( 'Slack' => true ), $results );
		$this->assertSame( 'https://hooks.slack.com/services/T/B/x', WP_Stub::$http[0]['url'] );
		$this->assertTrue( WP_Stub::$http[0]['args']['blocking'] );
		$this->assertStringContainsString( 'Alerts are working', json_decode( WP_Stub::$http[0]['args']['body'], true )['text'] );
	}

	public function test_alert_addresses_are_sanitized() {
		$this->options->save( array( 'alert_email' => 'a@example.com, nope, b@example.com,a@example.com' ), Options::SCOPE_SITE );
		$this->assertSame( 'a@example.com, b@example.com', $this->options->get( 'alert_email' ) );
	}

	public function test_has_header() {
		$this->assertTrue( Logger::has_header( array( 'headers' => array( 'x-atheer-alert: 1' ) ), 'X-Atheer-Alert' ) );
		$this->assertTrue( Logger::has_header( array( 'headers' => array( 'X-Atheer-Alert' => '1' ) ), 'X-Atheer-Alert' ) );
		$this->assertFalse( Logger::has_header( array( 'headers' => 'Cc: a@example.com' ), 'X-Atheer-Alert' ) );
	}
}
