<?php

use Atheer_SMTP\Crypto;
use Atheer_SMTP\Logger;
use Atheer_SMTP\Options;
use Atheer_SMTP\Providers\Registry;
use PHPUnit\Framework\TestCase;

class LoggerTest extends TestCase {

	private function logger() {
		return new Logger( new Options( new Crypto( 'k' ), new Registry() ) );
	}

	public function test_password_reset_keys_are_masked() {
		$text = "Reset: https://example.com/wp-login.php?action=rp&key=Ab12Cd34&login=jassim\n"
			. '<a href="https://example.com/wp-login.php?action=rp&amp;key=Zz99&amp;login=x">reset</a>'
			. ' https://example.com/wp-activate.php?key=abc123 confirm_key=no-question-mark';

		$masked = Logger::mask( $text );

		$this->assertStringNotContainsString( 'Ab12Cd34', $masked );
		$this->assertStringNotContainsString( 'Zz99', $masked );
		$this->assertStringNotContainsString( 'abc123', $masked );
		$this->assertStringContainsString( 'action=rp&key=[hidden]&login=jassim', $masked );
		$this->assertStringContainsString( '&amp;key=[hidden]&amp;login=x', $masked );
		$this->assertStringContainsString( 'confirm_key=no-question-mark', $masked, 'Only query string parameters are masked.' );
	}

	public function test_prepare_entry_reads_recipients_from_headers() {
		$entry = $this->logger()->prepare_entry(
			array(
				'to'          => 'a@example.com, b@example.com',
				'subject'     => 'Hi',
				'message'     => 'Body',
				'headers'     => "From: Shop <shop@example.com>\r\nCc: c@example.com\r\nBCC: Boss <boss@example.com>, d@example.com\r\n",
				'attachments' => array( '/tmp/file.pdf' ),
			)
		);

		$this->assertSame( array( 'a@example.com', 'b@example.com' ), $entry['recipients']['to'] );
		$this->assertSame( array( 'c@example.com' ), $entry['recipients']['cc'] );
		$this->assertSame( array( 'Boss <boss@example.com>', 'd@example.com' ), $entry['recipients']['bcc'] );
		$this->assertSame( array( 'From: Shop <shop@example.com>', 'Cc: c@example.com', 'BCC: Boss <boss@example.com>, d@example.com' ), $entry['headers'] );
		$this->assertSame( array( '/tmp/file.pdf' ), $entry['attachments'] );
	}

	public function test_prepare_entry_accepts_arrays() {
		$entry = $this->logger()->prepare_entry(
			array(
				'to'      => array( 'a@example.com' ),
				'subject' => 'Hi',
				'message' => 'Body',
				'headers' => array( 'Content-Type: text/html', '' ),
			)
		);
		$this->assertSame( array( 'a@example.com' ), $entry['recipients']['to'] );
		$this->assertSame( array( 'Content-Type: text/html' ), $entry['headers'] );
		$this->assertSame( array(), $entry['attachments'] );
	}

	public function test_remembered_wp_mail_arguments_win_over_hook_data() {
		WP_Stub::reset();
		global $wpdb;
		$wpdb = new class() {
			public $prefix = 'wp_';
			public $insert_id = 7;
			public $rows = array();
			public function insert( $table, $data ) {
				$this->rows[] = $data;
			}
		};
		WP_Stub::$options['atheer_smtp_db_version'] = Logger::DB_VERSION;

		$logger = $this->logger();
		$logger->remember( array( 'to' => 'a@example.com', 'subject' => 'S', 'message' => 'M', 'headers' => array( 'Bcc: boss@example.com' ), 'attachments' => array() ) );
		// WordPress has removed Bcc from the data it passes to the hook.
		$logger->on_success( array( 'to' => array( 'a@example.com' ), 'subject' => 'S', 'message' => 'M', 'headers' => array(), 'attachments' => array() ) );

		$recipients = json_decode( $wpdb->rows[0]['recipients'], true );
		$this->assertSame( array( 'boss@example.com' ), $recipients['bcc'] );
		$this->assertSame( 'sent', $wpdb->rows[0]['status'] );
		$this->assertSame( 'M', $wpdb->rows[0]['body'] );
	}

	public function test_header_pairs_are_kept_with_their_names() {
		$entry = $this->logger()->prepare_entry( array( 'headers' => array( 'X-Order' => '42' ) ) );
		$this->assertSame( array( 'X-Order: 42' ), $entry['headers'] );
	}
}
