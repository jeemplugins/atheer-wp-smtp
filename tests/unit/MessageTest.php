<?php

require_once __DIR__ . '/MessageTestCase.php';

class MessageTest extends MessageTestCase {

	public function test_reads_everything_from_phpmailer() {
		$m = $this->message();

		$this->assertSame( 'site@example.com', $m->from_email );
		$this->assertSame( 'My "Site"', $m->from_name );
		$this->assertSame( 'Hello ✓', $m->subject );
		$this->assertSame(
			array(
				array( 'email' => 'one@example.com', 'name' => 'One' ),
				array( 'email' => 'two@example.com', 'name' => '' ),
			),
			$m->to
		);
		$this->assertSame( 'cc@example.com', $m->cc[0]['email'] );
		$this->assertSame( 'hidden@example.com', $m->bcc[0]['email'] );
		$this->assertSame( array( array( 'email' => 'reply@example.com', 'name' => 'Reply' ) ), $m->reply_to );
		$this->assertSame( '<p>Hi</p>', $m->html );
		$this->assertSame( 'Hi', $m->text );
		$this->assertSame( array( array( 'name' => 'X-Custom', 'value' => 'yes' ) ), $m->headers );
		$this->assertSame( 'report.txt', $m->attachments[0]['filename'] );
		$this->assertSame( 'file-bytes', $m->attachments[0]['content'] );
		$this->assertSame( 'text/plain', $m->attachments[0]['type'] );
	}

	public function test_plain_text_message() {
		$m = $this->message( false );
		$this->assertSame( '', $m->html );
		$this->assertSame( 'Plain hi', $m->text );
	}

	public function test_raw_mime_has_to_and_subject_but_never_bcc() {
		$raw = $this->message()->raw;
		$this->assertMatchesRegularExpression( '/^To: /m', $raw );
		$this->assertMatchesRegularExpression( '/^Subject: /m', $raw );
		$this->assertStringNotContainsString( 'hidden@example.com', $raw );
	}

	public function test_all_recipients_include_bcc() {
		$this->assertSame(
			array( 'one@example.com', 'two@example.com', 'cc@example.com', 'hidden@example.com' ),
			$this->message()->all_recipient_emails()
		);
	}

	public function test_format_address_escapes_quotes() {
		$this->assertSame( '"My \"Site\"" <a@example.com>', Atheer_SMTP\Message::format_address( array( 'email' => 'a@example.com', 'name' => 'My "Site"' ) ) );
		$this->assertSame( 'a@example.com', Atheer_SMTP\Message::format_address( array( 'email' => 'a@example.com', 'name' => '' ) ) );
	}
}
