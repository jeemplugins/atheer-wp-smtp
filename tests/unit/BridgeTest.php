<?php

use Atheer_SMTP\Message;
use Atheer_SMTP\PHPMailer_Bridge;
use Atheer_SMTP\Providers\Api_Provider;
use Atheer_SMTP\Send_Exception;
use PHPUnit\Framework\TestCase;

class Fake_Provider extends Api_Provider {
	public $sent = array();
	public $fail = false;
	public function slug() {
		return 'fake';
	}
	public function label() {
		return 'Fake';
	}
	public function description() {
		return '';
	}
	public function fields() {
		return array();
	}
	public function build_request( Message $message, array $settings ) {
		return array();
	}
	public function send( Message $message, array $settings ) {
		if ( $this->fail ) {
			throw new Send_Exception( 'Fake said no' );
		}
		$this->sent[] = $message;
	}
}

class BridgeTest extends TestCase {

	private function mailer( Fake_Provider $provider, $exceptions = true ) {
		$mailer = new PHPMailer_Bridge( $exceptions );
		$mailer->setFrom( 'site@example.com' );
		$mailer->addAddress( 'one@example.com' );
		$mailer->Subject         = 'Hi';
		$mailer->Body            = 'Body';
		$mailer->Mailer          = PHPMailer_Bridge::API_MAILER;
		$mailer->atheer_providers = array( $provider );
		return $mailer;
	}

	public function test_api_provider_receives_the_message() {
		$provider = new Fake_Provider();
		$this->assertTrue( $this->mailer( $provider )->send() );
		$this->assertCount( 1, $provider->sent );
		$this->assertSame( 'Hi', $provider->sent[0]->subject );
		$this->assertSame( 'one@example.com', $provider->sent[0]->to[0]['email'] );
	}

	public function test_provider_errors_become_phpmailer_exceptions() {
		$provider       = new Fake_Provider();
		$provider->fail = true;

		$this->expectException( PHPMailer\PHPMailer\Exception::class );
		$this->expectExceptionMessage( 'Fake said no' );
		$this->mailer( $provider )->send();
	}

	public function test_errors_without_exceptions_return_false() {
		$provider       = new Fake_Provider();
		$provider->fail = true;
		$mailer         = $this->mailer( $provider, false );

		$this->assertFalse( $mailer->send() );
		$this->assertSame( 'Fake said no', $mailer->ErrorInfo );
	}
}
