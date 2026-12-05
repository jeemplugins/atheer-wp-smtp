<?php

use Atheer_SMTP\Crypto;
use Atheer_SMTP\Options;
use Atheer_SMTP\Providers\Registry;
use PHPUnit\Framework\TestCase;

class OptionsTest extends TestCase {

	private $options;

	protected function setUp(): void {
		WP_Stub::reset();
		$this->options = new Options( new Crypto( 'test-key' ), new Registry() );
	}

	public function test_defaults() {
		$all = $this->options->get_all();
		$this->assertSame( '', $all['mailer'] );
		$this->assertSame( 587, $all['smtp_port'] );
		$this->assertTrue( $all['force_from_email'] );
	}

	public function test_secrets_are_encrypted_at_rest_and_decrypted_on_read() {
		$this->options->save( array( 'mailer' => 'smtp', 'smtp_password' => 'hunter2' ), Options::SCOPE_SITE );

		$stored = WP_Stub::$options[ Options::OPTION ];
		$this->assertTrue( Crypto::is_encrypted( $stored['smtp_password'] ) );
		$this->assertStringNotContainsString( 'hunter2', serialize( $stored ) );
		$this->assertSame( 'hunter2', $this->options->get( 'smtp_password' ) );
	}

	public function test_blank_secret_keeps_saved_one_and_clear_removes_it() {
		$this->options->save( array( 'smtp_password' => 'hunter2' ), Options::SCOPE_SITE );
		$this->options->save( array( 'smtp_password' => '' ), Options::SCOPE_SITE );
		$this->assertSame( 'hunter2', $this->options->get( 'smtp_password' ) );

		$this->options->save( array( '_clear' => array( 'smtp_password', 'smtp_host' ) ), Options::SCOPE_SITE );
		$this->assertSame( '', $this->options->get( 'smtp_password' ) );
	}

	public function test_values_are_sanitized() {
		$this->options->save(
			array(
				'mailer'          => 'not-a-mailer',
				'smtp_host'       => "smtp.example.com<script>\n",
				'smtp_port'       => '99999',
				'smtp_encryption' => 'weird',
				'from_email'      => 'not an email',
				'from_name'       => " <b>Shop</b>\n",
				'unknown_key'     => 'x',
			),
			Options::SCOPE_SITE
		);
		$all = $this->options->get_all();

		$this->assertSame( '', $all['mailer'] );
		$this->assertSame( 'smtp.example.com', $all['smtp_host'] );
		$this->assertSame( 587, $all['smtp_port'] );
		$this->assertSame( 'tls', $all['smtp_encryption'] );
		$this->assertSame( '', $all['from_email'] );
		$this->assertSame( 'Shop', $all['from_name'] );
		$this->assertArrayNotHasKey( 'unknown_key', WP_Stub::$options[ Options::OPTION ] );
	}

	public function test_checkboxes_only_change_when_their_group_was_on_the_form() {
		$this->options->save( array( '_groups' => array( 'general' ) ), Options::SCOPE_SITE );
		$this->assertFalse( $this->options->get( 'force_from_email' ) );
		$this->assertTrue( $this->options->get( 'smtp_auth' ), 'SMTP group was not on the form, so its default stays.' );
	}

	public function test_constants_win_and_are_never_saved() {
		define( 'ATHEER_SMTP_BREVO_API_KEY', 'from-config' );
		$this->options->save( array( 'brevo_api_key' => 'from-form' ), Options::SCOPE_SITE );

		$this->assertTrue( $this->options->is_constant( 'brevo_api_key' ) );
		$this->assertSame( 'from-config', $this->options->get( 'brevo_api_key' ) );
		$this->assertArrayNotHasKey( 'brevo_api_key', WP_Stub::$options[ Options::OPTION ] );
	}

	public function test_single_site_uses_site_scope() {
		$this->assertSame( Options::SCOPE_SITE, $this->options->active_scope() );
		$this->assertTrue( $this->options->site_settings_editable() );
	}

	public function test_network_settings_apply_when_network_active() {
		WP_Stub::$multisite      = true;
		WP_Stub::$network_active = true;
		$this->options->save( array( 'mailer' => 'postmark' ), Options::SCOPE_NETWORK );
		WP_Stub::$options[ Options::OPTION ] = array( 'mailer' => 'brevo' );

		$this->assertFalse( $this->options->site_settings_editable() );
		$this->assertSame( Options::SCOPE_NETWORK, $this->options->active_scope() );
		$this->assertSame( 'postmark', $this->options->get( 'mailer' ) );
	}

	public function test_sites_may_use_their_own_mailer_when_allowed() {
		WP_Stub::$multisite      = true;
		WP_Stub::$network_active = true;
		$this->options->save( array( 'mailer' => 'postmark', 'allow_site_override' => '1', '_groups' => array( 'network' ) ), Options::SCOPE_NETWORK );

		$this->assertTrue( $this->options->site_settings_editable() );
		$this->assertSame( 'postmark', $this->options->get( 'mailer' ), 'Site has not chosen one, so the network mailer applies.' );

		$this->options->save( array( 'mailer' => 'brevo' ), Options::SCOPE_SITE );
		$this->assertSame( Options::SCOPE_SITE, $this->options->active_scope() );
		$this->assertSame( 'brevo', $this->options->get( 'mailer' ) );
	}

	public function test_per_site_activation_on_multisite_uses_site_settings() {
		WP_Stub::$multisite = true;
		$this->assertSame( Options::SCOPE_SITE, $this->options->active_scope() );
		$this->assertTrue( $this->options->site_settings_editable() );
	}
}
