<?php

use Atheer_SMTP\Providers\Amazon_Ses;
use Atheer_SMTP\Providers\Brevo;
use Atheer_SMTP\Providers\Mailgun;
use Atheer_SMTP\Providers\Postmark;
use Atheer_SMTP\Providers\Sendgrid;
use Atheer_SMTP\Send_Exception;

require_once __DIR__ . '/MessageTestCase.php';

class ProvidersTest extends MessageTestCase {

	public function test_brevo_request() {
		$request = ( new Brevo() )->build_request( $this->message(), array( 'brevo_api_key' => 'xkeysib-1' ) );
		$body    = json_decode( $request['body'], true );

		$this->assertSame( 'https://api.brevo.com/v3/smtp/email', $request['url'] );
		$this->assertSame( 'xkeysib-1', $request['headers']['api-key'] );
		$this->assertSame( array( 'email' => 'site@example.com', 'name' => 'My "Site"' ), $body['sender'] );
		$this->assertSame( array( array( 'email' => 'one@example.com', 'name' => 'One' ), array( 'email' => 'two@example.com' ) ), $body['to'] );
		$this->assertSame( array( array( 'email' => 'hidden@example.com' ) ), $body['bcc'] );
		$this->assertSame( array( 'email' => 'reply@example.com', 'name' => 'Reply' ), $body['replyTo'] );
		$this->assertSame( '<p>Hi</p>', $body['htmlContent'] );
		$this->assertSame( 'Hi', $body['textContent'] );
		$this->assertSame( array( 'X-Custom' => 'yes' ), $body['headers'] );
		$this->assertSame( array( array( 'name' => 'report.txt', 'content' => base64_encode( 'file-bytes' ) ) ), $body['attachment'] );
	}

	public function test_sendgrid_request() {
		$request = ( new Sendgrid() )->build_request( $this->message(), array( 'sendgrid_api_key' => 'SG.x', 'sendgrid_region' => 'eu' ) );
		$body    = json_decode( $request['body'], true );

		$this->assertSame( 'https://api.eu.sendgrid.com/v3/mail/send', $request['url'] );
		$this->assertSame( 'Bearer SG.x', $request['headers']['Authorization'] );
		$this->assertSame( 'one@example.com', $body['personalizations'][0]['to'][0]['email'] );
		$this->assertSame( 'hidden@example.com', $body['personalizations'][0]['bcc'][0]['email'] );
		$this->assertSame( array( 'text/plain', 'text/html' ), array_column( $body['content'], 'type' ) );
		$this->assertSame( 'reply@example.com', $body['reply_to']['email'] );
		$this->assertSame( 'attachment', $body['attachments'][0]['disposition'] );
	}

	public function test_sendgrid_plain_text_only() {
		$request = ( new Sendgrid() )->build_request( $this->message( false ), array( 'sendgrid_api_key' => 'SG.x', 'sendgrid_region' => 'global' ) );
		$body    = json_decode( $request['body'], true );
		$this->assertSame( 'https://api.sendgrid.com/v3/mail/send', $request['url'] );
		$this->assertSame( array( array( 'type' => 'text/plain', 'value' => 'Plain hi' ) ), $body['content'] );
	}

	public function test_postmark_request() {
		$request = ( new Postmark() )->build_request( $this->message(), array( 'postmark_server_token' => 'pm', 'postmark_message_stream' => 'outbound' ) );
		$body    = json_decode( $request['body'], true );

		$this->assertSame( 'pm', $request['headers']['X-Postmark-Server-Token'] );
		$this->assertSame( '"My \"Site\"" <site@example.com>', $body['From'] );
		$this->assertSame( '"One" <one@example.com>, two@example.com', $body['To'] );
		$this->assertSame( 'hidden@example.com', $body['Bcc'] );
		$this->assertSame( array( array( 'Name' => 'X-Custom', 'Value' => 'yes' ) ), $body['Headers'] );
		$this->assertSame( 'outbound', $body['MessageStream'] );
	}

	public function test_mailgun_sends_raw_mime_to_every_recipient() {
		$message = $this->message();
		$request = ( new Mailgun() )->build_request( $message, array( 'mailgun_api_key' => 'key-1', 'mailgun_domain' => 'mg.example.com', 'mailgun_region' => 'eu' ) );

		$this->assertSame( 'https://api.eu.mailgun.net/v3/mg.example.com/messages.mime', $request['url'] );
		$this->assertSame( 'Basic ' . base64_encode( 'api:key-1' ), $request['headers']['Authorization'] );
		$this->assertStringContainsString( "one@example.com,two@example.com,cc@example.com,hidden@example.com\r\n", $request['body'] );
		$this->assertStringContainsString( $message->raw, $request['body'] );
		preg_match( '/boundary=(.+)$/', $request['headers']['Content-Type'], $m );
		$this->assertStringEndsWith( '--' . $m[1] . "--\r\n", $request['body'] );
	}

	public function test_ses_request_is_signed() {
		$ses            = new Amazon_Ses();
		$ses->sign_time = gmmktime( 0, 0, 0, 1, 1, 2026 );
		$request        = $ses->build_request( $this->message(), array( 'ses_access_key_id' => 'AKIA1', 'ses_secret_access_key' => 's', 'ses_region' => 'eu-west-1' ) );
		$body           = json_decode( $request['body'], true );

		$this->assertSame( 'https://email.eu-west-1.amazonaws.com/v2/email/outbound-emails', $request['url'] );
		$this->assertStringStartsWith( 'AWS4-HMAC-SHA256 Credential=AKIA1/20260101/eu-west-1/ses/aws4_request', $request['headers']['Authorization'] );
		$this->assertSame( array( 'hidden@example.com' ), $body['Destination']['BccAddresses'] );
		$this->assertStringContainsString( 'Subject:', base64_decode( $body['Content']['Raw']['Data'] ) );
	}

	public function test_ses_rejects_unknown_region() {
		$request = ( new Amazon_Ses() )->build_request( $this->message(), array( 'ses_access_key_id' => 'A', 'ses_secret_access_key' => 's', 'ses_region' => 'evil.example.com/x' ) );
		$this->assertSame( 'https://email.us-east-1.amazonaws.com/v2/email/outbound-emails', $request['url'] );
	}

	/**
	 * @dataProvider error_bodies
	 */
	public function test_error_messages_are_readable( $body, $expected ) {
		try {
			( new Postmark() )->check_response( 401, $body );
			$this->fail( 'Expected an exception' );
		} catch ( Send_Exception $e ) {
			$this->assertStringContainsString( 'HTTP 401', $e->getMessage() );
			$this->assertStringContainsString( $expected, $e->getMessage() );
		}
	}

	public function error_bodies() {
		return array(
			'sendgrid' => array( '{"errors":[{"message":"The provided authorization grant is invalid"}]}', 'authorization grant is invalid' ),
			'postmark' => array( '{"ErrorCode":10,"Message":"Bad or missing API token"}', 'Bad or missing API token' ),
			'brevo'    => array( '{"code":"unauthorized","message":"Key not found"}', 'Key not found' ),
			'html'     => array( '<html><body>Forbidden</body></html>', 'Forbidden' ),
			'empty'    => array( '', 'No details were given.' ),
		);
	}

	public function test_success_codes_do_not_throw() {
		( new Brevo() )->check_response( 201, '{"messageId":"x"}' );
		( new Sendgrid() )->check_response( 202, '' );
		$this->addToAssertionCount( 1 );
	}

	public function test_send_refuses_when_settings_missing() {
		$this->expectException( Send_Exception::class );
		$this->expectExceptionMessage( 'Missing: API key' );
		( new Brevo() )->send( $this->message(), array( 'brevo_api_key' => '' ) );
	}

	public function test_send_reports_http_errors() {
		WP_Stub::$http_response = array( 'response' => array( 'code' => 401 ), 'body' => '{"message":"Key not found"}' );
		try {
			( new Brevo() )->send( $this->message(), array( 'brevo_api_key' => 'bad' ) );
			$this->fail( 'Expected an exception' );
		} catch ( Send_Exception $e ) {
			$this->assertSame( 'Brevo rejected the email (HTTP 401): Key not found', $e->getMessage() );
		}
		$this->assertSame( 0, WP_Stub::$http[0]['args']['redirection'] );
	}
}
