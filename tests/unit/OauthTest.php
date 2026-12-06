<?php

use Atheer_SMTP\Crypto;
use Atheer_SMTP\Options;
use Atheer_SMTP\Providers\Gmail;
use Atheer_SMTP\Providers\Microsoft;
use Atheer_SMTP\Providers\Oauth_Provider;
use Atheer_SMTP\Send_Exception;
use Atheer_SMTP\Token_Store;

require_once __DIR__ . '/MessageTestCase.php';

class OauthTest extends MessageTestCase {

	/** @var Token_Store */
	private $tokens;

	protected function setUp(): void {
		parent::setUp();
		$this->tokens = new Token_Store( new Crypto( 'test-key' ) );
	}

	private function gmail() {
		$provider = new Gmail();
		$provider->set_token_store( $this->tokens );
		return $provider;
	}

	private function microsoft() {
		$provider = new Microsoft();
		$provider->set_token_store( $this->tokens );
		return $provider;
	}

	private function settings( $slug, array $extra = array() ) {
		return array_merge(
			array(
				$slug . '_client_id'     => 'client-1',
				$slug . '_client_secret' => 'secret-1',
				'_scope'                 => Options::SCOPE_SITE,
			),
			$extra
		);
	}

	private function respond( array $body ) {
		WP_Stub::$http_response = array(
			'response' => array( 'code' => 200 ),
			'body'     => json_encode( $body ),
		);
	}

	private function id_token( array $claims ) {
		return 'eyJhbGciOiJub25lIn0.' . Oauth_Provider::base64url( json_encode( $claims ) ) . '.sig';
	}

	public function test_code_challenge_matches_rfc_7636_example() {
		$this->assertSame(
			'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM',
			Oauth_Provider::code_challenge( 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk' )
		);
	}

	public function test_gmail_authorization_url() {
		$url = $this->gmail()->authorization_url( $this->settings( 'gmail' ), 'atheer_state', 'verifier', 'https://site.test/wp-admin/admin-post.php' );
		$this->assertStringStartsWith( 'https://accounts.google.com/o/oauth2/v2/auth?', $url );
		parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $query );
		$this->assertSame( 'client-1', $query['client_id'] );
		$this->assertSame( 'code', $query['response_type'] );
		$this->assertSame( 'https://site.test/wp-admin/admin-post.php', $query['redirect_uri'] );
		$this->assertSame( 'openid email https://www.googleapis.com/auth/gmail.send', $query['scope'] );
		$this->assertSame( 'atheer_state', $query['state'] );
		$this->assertSame( Oauth_Provider::code_challenge( 'verifier' ), $query['code_challenge'] );
		$this->assertSame( 'S256', $query['code_challenge_method'] );
		$this->assertSame( 'offline', $query['access_type'] );
		$this->assertSame( 'consent', $query['prompt'] );
		$this->assertArrayNotHasKey( 'client_secret', $query );
	}

	public function test_microsoft_uses_tenant_and_rejects_bad_tenant() {
		$url = $this->microsoft()->authorization_url( $this->settings( 'microsoft', array( 'microsoft_tenant' => 'contoso.onmicrosoft.com' ) ), 's', 'v', 'https://r' );
		$this->assertStringStartsWith( 'https://login.microsoftonline.com/contoso.onmicrosoft.com/oauth2/v2.0/authorize?', $url );
		parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $query );
		$this->assertStringContainsString( 'offline_access', $query['scope'] );
		$this->assertStringContainsString( 'Mail.Send', $query['scope'] );

		$url = $this->microsoft()->authorization_url( $this->settings( 'microsoft', array( 'microsoft_tenant' => 'evil.com/x?' ) ), 's', 'v', 'https://r' );
		$this->assertStringStartsWith( 'https://login.microsoftonline.com/common/oauth2/v2.0/authorize?', $url );
	}

	public function test_exchange_code_saves_encrypted_tokens_and_account() {
		$this->respond(
			array(
				'access_token'  => 'at-1',
				'refresh_token' => 'rt-1',
				'expires_in'    => 3599,
				'id_token'      => $this->id_token( array( 'email' => 'owner@example.com' ) ),
			)
		);
		$provider = $this->gmail();
		$result   = $provider->exchange_code( $this->settings( 'gmail' ), 'code-1', 'verifier', 'https://r', Options::SCOPE_SITE );

		$this->assertTrue( $result );
		$request = WP_Stub::$http[0];
		$this->assertSame( 'https://oauth2.googleapis.com/token', $request['url'] );
		$this->assertSame( 'authorization_code', $request['args']['body']['grant_type'] );
		$this->assertSame( 'verifier', $request['args']['body']['code_verifier'] );
		$this->assertSame( 'secret-1', $request['args']['body']['client_secret'] );
		$this->assertSame( 0, $request['args']['redirection'] );

		$this->assertTrue( $provider->is_connected( Options::SCOPE_SITE ) );
		$this->assertFalse( $provider->is_connected( Options::SCOPE_NETWORK ) );
		$this->assertSame( 'owner@example.com', $provider->account( Options::SCOPE_SITE ) );

		$stored = WP_Stub::$options[ Token_Store::OPTION ]['gmail'];
		$this->assertStringNotContainsString( 'rt-1', $stored );
		$this->assertStringNotContainsString( 'owner@example.com', $stored );
	}

	public function test_microsoft_account_comes_from_preferred_username() {
		$this->respond(
			array(
				'access_token'  => 'at',
				'refresh_token' => 'rt',
				'expires_in'    => 3600,
				'id_token'      => $this->id_token( array( 'preferred_username' => 'me@contoso.com' ) ),
			)
		);
		$provider = $this->microsoft();
		$provider->exchange_code( $this->settings( 'microsoft' ), 'c', 'v', 'https://r', Options::SCOPE_NETWORK );
		$this->assertSame( 'me@contoso.com', $provider->account( Options::SCOPE_NETWORK ) );
	}

	public function test_exchange_without_refresh_token_fails() {
		$this->respond( array( 'access_token' => 'at' ) );
		$result = $this->gmail()->exchange_code( $this->settings( 'gmail' ), 'c', 'v', 'https://r', Options::SCOPE_SITE );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertFalse( $this->gmail()->is_connected( Options::SCOPE_SITE ) );
	}

	public function test_exchange_error_is_returned() {
		$this->respond( array( 'error' => 'invalid_client', 'error_description' => 'Bad client secret.' ) );
		$result = $this->gmail()->exchange_code( $this->settings( 'gmail' ), 'c', 'v', 'https://r', Options::SCOPE_SITE );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'Bad client secret.', $result->get_error_message() );
	}

	public function test_valid_access_token_is_reused() {
		$this->tokens->save( 'gmail', Options::SCOPE_SITE, array( 'refresh_token' => 'rt', 'access_token' => 'cached', 'expires' => time() + 600 ) );
		$this->assertSame( 'cached', $this->gmail()->access_token( $this->settings( 'gmail' ) ) );
		$this->assertSame( array(), WP_Stub::$http );
	}

	public function test_expired_access_token_is_refreshed_and_rotated_refresh_token_kept() {
		$this->tokens->save( 'microsoft', Options::SCOPE_SITE, array( 'refresh_token' => 'rt-old', 'access_token' => 'old', 'expires' => time() + 30, 'account' => 'me@contoso.com' ) );
		$this->respond( array( 'access_token' => 'new', 'refresh_token' => 'rt-new', 'expires_in' => 3600 ) );

		$this->assertSame( 'new', $this->microsoft()->access_token( $this->settings( 'microsoft' ) ) );
		$this->assertSame( 'refresh_token', WP_Stub::$http[0]['args']['body']['grant_type'] );
		$this->assertSame( 'rt-old', WP_Stub::$http[0]['args']['body']['refresh_token'] );

		$saved = $this->tokens->get( 'microsoft', Options::SCOPE_SITE );
		$this->assertSame( 'rt-new', $saved['refresh_token'] );
		$this->assertSame( 'me@contoso.com', $saved['account'] );
	}

	public function test_revoked_refresh_token_explains_what_to_do() {
		$this->tokens->save( 'gmail', Options::SCOPE_SITE, array( 'refresh_token' => 'rt', 'access_token' => '', 'expires' => 0 ) );
		$this->respond( array( 'error' => 'invalid_grant', 'error_description' => 'Token has been expired or revoked.' ) );

		try {
			$this->gmail()->access_token( $this->settings( 'gmail' ) );
			$this->fail( 'Expected a Send_Exception.' );
		} catch ( Send_Exception $e ) {
			$this->assertStringContainsString( 'Connect the account again', $e->getMessage() );
			$this->assertStringContainsString( 'Token has been expired or revoked.', $e->getMessage() );
		}
	}

	public function test_not_connected_is_reported() {
		$provider = $this->gmail();
		$this->assertSame( array( 'a connected account (use the Connect button)' ), $provider->missing_fields( $this->settings( 'gmail' ) ) );

		$this->expectException( Send_Exception::class );
		$provider->access_token( $this->settings( 'gmail' ) );
	}

	public function test_missing_client_id_is_reported_first() {
		$settings = $this->settings( 'gmail', array( 'gmail_client_id' => '' ) );
		$missing  = $this->gmail()->missing_fields( $settings );
		$this->assertCount( 1, $missing );
		$this->assertStringNotContainsString( 'connected account', $missing[0] );
	}

	public function test_gmail_send_request_includes_bcc_in_raw() {
		$this->tokens->save( 'gmail', Options::SCOPE_SITE, array( 'refresh_token' => 'rt', 'access_token' => 'at', 'expires' => time() + 600 ) );
		$request = $this->gmail()->build_request( $this->message(), $this->settings( 'gmail' ) );
		$body    = json_decode( $request['body'], true );
		$raw     = base64_decode( strtr( $body['raw'], '-_', '+/' ) );

		$this->assertSame( 'https://gmail.googleapis.com/gmail/v1/users/me/messages/send', $request['url'] );
		$this->assertSame( 'Bearer at', $request['headers']['Authorization'] );
		$this->assertStringStartsWith( "Bcc: hidden@example.com\r\n", $raw );
		$this->assertStringContainsString( 'To: One <one@example.com>, two@example.com', $raw );
		$this->assertStringNotContainsString( '=', $body['raw'] );
	}

	public function test_microsoft_send_request_is_base64_mime() {
		$this->tokens->save( 'microsoft', Options::SCOPE_SITE, array( 'refresh_token' => 'rt', 'access_token' => 'at', 'expires' => time() + 600 ) );
		$request = $this->microsoft()->build_request( $this->message(), $this->settings( 'microsoft' ) );

		$this->assertSame( 'https://graph.microsoft.com/v1.0/me/sendMail', $request['url'] );
		$this->assertSame( 'text/plain', $request['headers']['Content-Type'] );
		$raw = base64_decode( $request['body'], true );
		$this->assertNotFalse( $raw );
		$this->assertStringStartsWith( "Bcc: hidden@example.com\r\n", $raw );
	}

	public function test_disconnect_forgets_only_that_provider() {
		$this->tokens->save( 'gmail', Options::SCOPE_SITE, array( 'refresh_token' => 'a' ) );
		$this->tokens->save( 'microsoft', Options::SCOPE_SITE, array( 'refresh_token' => 'b' ) );
		$this->gmail()->disconnect( Options::SCOPE_SITE );
		$this->assertFalse( $this->gmail()->is_connected( Options::SCOPE_SITE ) );
		$this->assertTrue( $this->microsoft()->is_connected( Options::SCOPE_SITE ) );
	}
}
