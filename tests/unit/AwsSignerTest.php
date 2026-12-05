<?php

use Atheer_SMTP\Aws_Signer;
use PHPUnit\Framework\TestCase;

/**
 * Checked against the official AWS Signature Version 4 test suite.
 */
class AwsSignerTest extends TestCase {

	private function signer() {
		return new Aws_Signer( 'AKIDEXAMPLE', 'wJalrXUtnFEMI/K7MDENG+bPxRfiCYEXAMPLEKEY', 'us-east-1', 'service' );
	}

	public function test_get_vanilla() {
		$headers = $this->signer()->sign( 'GET', 'https://example.amazonaws.com/', array(), '', gmmktime( 12, 36, 0, 8, 30, 2015 ) );

		$this->assertSame( '20150830T123600Z', $headers['X-Amz-Date'] );
		$this->assertSame(
			'AWS4-HMAC-SHA256 Credential=AKIDEXAMPLE/20150830/us-east-1/service/aws4_request, SignedHeaders=host;x-amz-date, Signature=5fa00fa31553b73ebf1942676e86291e8372ff2a2260956d9b8aae1d763fbf31',
			$headers['Authorization']
		);
	}

	public function test_get_vanilla_query() {
		$headers = $this->signer()->sign( 'GET', 'https://example.amazonaws.com/?Param2=value2&Param1=value1', array(), '', gmmktime( 12, 36, 0, 8, 30, 2015 ) );
		$this->assertStringEndsWith( 'Signature=b97d918cfa904a5beff61c982a1b6f458b799221646efd99d3219ec94cdf2500', $headers['Authorization'] );
	}

	public function test_post_vanilla() {
		$headers = $this->signer()->sign( 'POST', 'https://example.amazonaws.com/', array(), '', gmmktime( 12, 36, 0, 8, 30, 2015 ) );
		$this->assertStringEndsWith( 'Signature=5da7c1a2acd57cee7505fc6676e4e544621c30862966e37dddb68e92efbe5d6b', $headers['Authorization'] );
	}
}
