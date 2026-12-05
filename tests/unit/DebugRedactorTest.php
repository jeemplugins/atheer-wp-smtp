<?php

use Atheer_SMTP\Debug_Redactor;
use PHPUnit\Framework\TestCase;

class DebugRedactorTest extends TestCase {

	public function test_auth_login_answers_are_hidden() {
		$lines = array(
			'SERVER -> CLIENT: 250 AUTH LOGIN PLAIN',
			'CLIENT -> SERVER: AUTH LOGIN',
			'SERVER -> CLIENT: 334 VXNlcm5hbWU6',
			'CLIENT -> SERVER: dXNlckBleGFtcGxlLmNvbQ==',
			'SERVER -> CLIENT: 334 UGFzc3dvcmQ6',
			'CLIENT -> SERVER: c2VjcmV0',
			'SERVER -> CLIENT: 235 2.7.0 Authentication successful',
			'CLIENT -> SERVER: MAIL FROM:<a@example.com>',
		);

		$out = implode( "\n", Debug_Redactor::redact( $lines ) );

		$this->assertStringNotContainsString( 'dXNlckBleGFtcGxlLmNvbQ==', $out );
		$this->assertStringNotContainsString( 'c2VjcmV0', $out );
		$this->assertStringContainsString( 'CLIENT -> SERVER: AUTH LOGIN', $out );
		$this->assertStringContainsString( 'MAIL FROM:<a@example.com>', $out );
		$this->assertSame( 2, substr_count( $out, Debug_Redactor::HIDDEN ) );
	}

	public function test_auth_plain_on_one_line_is_hidden() {
		$out = Debug_Redactor::redact( array( '2026-01-01 CLIENT -> SERVER: AUTH PLAIN AHVzZXIAc2VjcmV0' ) );
		$this->assertSame( array( '2026-01-01 CLIENT -> SERVER: AUTH PLAIN [hidden]' ), $out );
	}
}
