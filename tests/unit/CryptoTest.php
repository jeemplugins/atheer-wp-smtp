<?php

use Atheer_SMTP\Crypto;
use PHPUnit\Framework\TestCase;

class CryptoTest extends TestCase {

	public function test_round_trip() {
		$crypto    = new Crypto( 'key-one' );
		$encrypted = $crypto->encrypt( 'p@ss w0rd' );

		$this->assertStringStartsWith( Crypto::PREFIX, $encrypted );
		$this->assertStringNotContainsString( 'p@ss', $encrypted );
		$this->assertSame( 'p@ss w0rd', $crypto->decrypt( $encrypted ) );
	}

	public function test_each_encryption_is_different() {
		$crypto = new Crypto( 'key-one' );
		$this->assertNotSame( $crypto->encrypt( 'same' ), $crypto->encrypt( 'same' ) );
	}

	public function test_wrong_key_returns_empty_string() {
		$encrypted = ( new Crypto( 'key-one' ) )->encrypt( 'secret' );
		$this->assertSame( '', ( new Crypto( 'key-two' ) )->decrypt( $encrypted ) );
	}

	public function test_tampered_value_returns_empty_string() {
		$crypto    = new Crypto( 'key-one' );
		$encrypted = $crypto->encrypt( 'secret' );
		$tampered  = substr( $encrypted, 0, -4 ) . 'AAAA';
		$this->assertSame( '', $crypto->decrypt( $tampered ) );
		$this->assertSame( '', $crypto->decrypt( Crypto::PREFIX . 'not base64!' ) );
	}

	public function test_plain_values_pass_through() {
		$crypto = new Crypto( 'key-one' );
		$this->assertSame( 'legacy', $crypto->decrypt( 'legacy' ) );
		$this->assertSame( '', $crypto->encrypt( '' ) );
	}
}
