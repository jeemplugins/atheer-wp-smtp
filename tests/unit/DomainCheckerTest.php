<?php

use Atheer_SMTP\Domain_Checker;
use Atheer_SMTP\Providers\Brevo;
use Atheer_SMTP\Providers\Mailgun;
use PHPUnit\Framework\TestCase;

class DomainCheckerTest extends TestCase {

	private function checker( array $dns ) {
		return new Domain_Checker(
			static function ( $name, $type ) use ( $dns ) {
				return isset( $dns[ $type . ' ' . $name ] ) ? $dns[ $type . ' ' . $name ] : array();
			}
		);
	}

	private function by_id( array $results ) {
		return array_column( $results, null, 'id' );
	}

	public function test_everything_set_up_for_brevo() {
		$results = $this->by_id(
			$this->checker(
				array(
					'TXT shop.com'                   => array( 'google-site-verification=x', 'v=spf1 include:spf.brevo.com ~all' ),
					'TXT brevo1._domainkey.shop.com' => array( 'k=rsa; p=MIGfMA0GCSq' ),
					'TXT _dmarc.shop.com'            => array( 'v=DMARC1; p=quarantine; rua=mailto:d@shop.com' ),
					'MX shop.com'                    => array( 'mx1.shop.com' ),
				)
			)->check( 'Shop.com', new Brevo(), array() )
		);

		$this->assertSame( 'pass', $results['spf']['status'] );
		$this->assertSame( 'pass', $results['dkim']['status'] );
		$this->assertStringContainsString( 'brevo1', $results['dkim']['message'] );
		$this->assertSame( 'pass', $results['dmarc']['status'] );
		$this->assertSame( 'pass', $results['mx']['status'] );
	}

	public function test_missing_records_explain_the_fix() {
		$results = $this->by_id( $this->checker( array() )->check( 'shop.com', new Brevo(), array() ) );

		$this->assertSame( 'fail', $results['spf']['status'] );
		$this->assertStringContainsString( 'v=spf1 include:spf.brevo.com ~all', $results['spf']['fix'] );
		$this->assertSame( 'warn', $results['dkim']['status'] );
		$this->assertSame( 'warn', $results['dmarc']['status'] );
		$this->assertStringContainsString( 'v=DMARC1; p=none; rua=mailto:dmarc@shop.com', $results['dmarc']['fix'] );
		$this->assertSame( 'warn', $results['mx']['status'] );
	}

	public function test_spf_without_the_provider_include_suggests_the_merged_record() {
		$result = $this->checker( array( 'TXT shop.com' => array( 'v=spf1 include:_spf.google.com -all' ) ) )->check_spf( 'shop.com', array( 'spf.brevo.com' ), new Brevo() );

		$this->assertSame( 'warn', $result['status'] );
		$this->assertStringContainsString( 'v=spf1 include:_spf.google.com include:spf.brevo.com -all', $result['fix'] );
	}

	public function test_spf_problems() {
		$two = $this->checker( array( 'TXT a.com' => array( 'v=spf1 ~all', 'v=spf1 -all' ) ) )->check_spf( 'a.com', array(), null );
		$this->assertSame( 'fail', $two['status'] );

		$open = $this->checker( array( 'TXT a.com' => array( 'v=spf1 +all' ) ) )->check_spf( 'a.com', array(), null );
		$this->assertSame( 'fail', $open['status'] );

		$many = $this->checker( array( 'TXT a.com' => array( 'v=spf1 ' . str_repeat( 'include:x.com ', 11 ) . '~all' ) ) )->check_spf( 'a.com', array(), null );
		$this->assertSame( 'warn', $many['status'] );
		$this->assertStringContainsString( '11', $many['message'] );
	}

	public function test_mailgun_spf_is_checked_on_the_sending_domain() {
		$results = $this->by_id(
			$this->checker( array( 'TXT mg.shop.com' => array( 'v=spf1 include:mailgun.org ~all' ) ) )
				->check( 'shop.com', new Mailgun(), array( 'mailgun_domain' => 'mg.shop.com' ) )
		);
		$this->assertSame( 'pass', $results['spf']['status'] );
		$this->assertStringContainsString( 'mg.shop.com', $results['spf']['label'] );
	}

	public function test_dkim_custom_selector_and_revoked_key() {
		$checker = $this->checker(
			array(
				'TXT custom._domainkey.shop.com' => array( 'v=DKIM1; k=rsa; p=ABC' ),
				'TXT old._domainkey.shop.com'    => array( 'v=DKIM1; p=' ),
			)
		);

		$this->assertSame( 'info', $checker->check_dkim( 'shop.com', array(), '', null )['status'] );
		$this->assertSame( 'pass', $checker->check_dkim( 'shop.com', array(), 'custom', null )['status'] );
		$this->assertSame( 'fail', $checker->check_dkim( 'shop.com', array(), 'old', null )['status'] );
	}

	public function test_dmarc_policies() {
		$none = $this->checker( array( 'TXT _dmarc.a.com' => array( 'v=DMARC1; p=none' ) ) )->check_dmarc( 'a.com' );
		$this->assertSame( 'info', $none['status'] );

		$bad = $this->checker( array( 'TXT _dmarc.a.com' => array( 'v=DMARC1; rua=mailto:x@a.com' ) ) )->check_dmarc( 'a.com' );
		$this->assertSame( 'fail', $bad['status'] );
	}

	public function test_spf_advice_without_a_known_provider() {
		$result = $this->checker( array() )->check_spf( 'a.com', array(), null );
		$this->assertSame( 'fail', $result['status'] );
		$this->assertStringContainsString( 'as your email provider documents it', $result['fix'] );
	}
}
