<?php
/**
 * Google and Microsoft sign-in screens.
 *
 * @package Atheer_SMTP
 */

namespace Atheer_SMTP\Admin;

use Atheer_SMTP\Options;
use Atheer_SMTP\Providers\Oauth_Provider;
use Atheer_SMTP\Providers\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Starts sign-in, handles the return from Google or Microsoft, disconnects,
 * and prints the connection box on the settings and wizard screens.
 */
class Oauth_Controller {

	const STATE_PREFIX = 'atheer_';

	/**
	 * Settings.
	 *
	 * @var Options
	 */
	private $options;

	/**
	 * Providers.
	 *
	 * @var Registry
	 */
	private $registry;

	/**
	 * Admin screens.
	 *
	 * @var Admin
	 */
	private $admin;

	/**
	 * Constructor.
	 *
	 * @param Options  $options  Settings.
	 * @param Registry $registry Providers.
	 * @param Admin    $admin    Admin screens.
	 */
	public function __construct( Options $options, Registry $registry, Admin $admin ) {
		$this->options  = $options;
		$this->registry = $registry;
		$this->admin    = $admin;
	}

	/**
	 * Register hooks.
	 */
	public function register() {
		add_action( 'admin_post_atheer_smtp_oauth_start', array( $this, 'start' ) );
		add_action( 'admin_post_atheer_smtp_oauth_disconnect', array( $this, 'disconnect' ) );
		// The redirect URI is admin-post.php with no query string, because Microsoft
		// does not allow query strings in redirect URIs. That request fires 'admin_post'.
		add_action( 'admin_post', array( $this, 'callback' ) );
	}

	/**
	 * Redirect URI to register with Google or Microsoft.
	 *
	 * @param string $scope Scope.
	 * @return string
	 */
	public static function redirect_uri( $scope ) {
		if ( Options::SCOPE_NETWORK === $scope && is_multisite() ) {
			return get_admin_url( get_main_site_id(), 'admin-post.php' );
		}
		return admin_url( 'admin-post.php' );
	}

	/**
	 * An OAuth provider by slug.
	 *
	 * @param string $slug Slug.
	 * @return Oauth_Provider|null
	 */
	private function provider( $slug ) {
		$provider = $this->registry->get( $slug );
		return $provider instanceof Oauth_Provider ? $provider : null;
	}

	/**
	 * Read the scope from a request value.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private static function scope_from( $value ) {
		return Options::SCOPE_NETWORK === $value ? Options::SCOPE_NETWORK : Options::SCOPE_SITE;
	}

	/**
	 * Where to go after signing in.
	 *
	 * @param string $scope  Scope.
	 * @param string $target settings or wizard.
	 * @return string
	 */
	private function return_url( $scope, $target ) {
		$args          = 'wizard' === $target
			? array(
				'view' => 'setup',
				'step' => 3,
			)
			: array();
		$args['oauth'] = 1;
		return $this->admin->page_url( $scope, $args );
	}

	/**
	 * Remember a message to show after the redirect.
	 *
	 * @param string $type    success or error.
	 * @param string $message Message.
	 */
	private function flash( $type, $message ) {
		set_transient(
			'atheer_smtp_oauth_notice_' . get_current_user_id(),
			array(
				'type'    => $type,
				'message' => $message,
			),
			10 * MINUTE_IN_SECONDS
		);
	}

	/**
	 * Show the message saved by flash(), once.
	 */
	public function notice() {
		// Read-only flag set by our own redirect.
		if ( ! isset( $_GET['oauth'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$key    = 'atheer_smtp_oauth_notice_' . get_current_user_id();
		$notice = get_transient( $key );
		delete_transient( $key );
		if ( is_array( $notice ) ) {
			printf(
				'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
				esc_attr( 'success' === $notice['type'] ? 'success' : 'error' ),
				esc_html( $notice['message'] )
			);
		}
	}

	/**
	 * Send the user to Google or Microsoft to sign in.
	 */
	public function start() {
		check_admin_referer( 'atheer_smtp_oauth' );

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Nonce checked above.
		$scope    = self::scope_from( isset( $_GET['scope'] ) ? sanitize_key( wp_unslash( $_GET['scope'] ) ) : '' );
		$provider = $this->provider( isset( $_GET['provider'] ) ? sanitize_key( wp_unslash( $_GET['provider'] ) ) : '' );
		$target   = isset( $_GET['return'] ) && 'wizard' === $_GET['return'] ? 'wizard' : 'settings';
		// phpcs:enable

		if ( ! $this->admin->can_edit( $scope ) || ! $provider ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'atheer-smtp' ), 403 );
		}

		$settings = $this->options->get_all( $scope );
		if ( '' === trim( (string) $settings[ $provider->client_id_key() ] ) || '' === trim( (string) $settings[ $provider->client_secret_key() ] ) ) {
			$this->flash( 'error', __( 'Save the client ID and client secret first, then connect.', 'atheer-smtp' ) );
			wp_safe_redirect( $this->return_url( $scope, $target ) );
			exit;
		}

		$state    = self::STATE_PREFIX . wp_generate_password( 32, false );
		$verifier = wp_generate_password( 64, false );

		set_transient(
			'atheer_smtp_oauth_' . $state,
			array(
				'user'     => get_current_user_id(),
				'provider' => $provider->slug(),
				'scope'    => $scope,
				'verifier' => $verifier,
				'return'   => $target,
			),
			15 * MINUTE_IN_SECONDS
		);

		$url  = $provider->authorization_url( $settings, $state, $verifier, self::redirect_uri( $scope ) );
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		add_filter(
			'allowed_redirect_hosts',
			static function ( $hosts ) use ( $host ) {
				$hosts[] = $host;
				return $hosts;
			}
		);
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Handle the return from Google or Microsoft.
	 */
	public function callback() {
		// The random state (checked against what start() saved for this user) protects this request, not a nonce.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		if ( 0 !== strpos( $state, self::STATE_PREFIX ) ) {
			return; // Not ours.
		}

		$key  = 'atheer_smtp_oauth_' . preg_replace( '/[^A-Za-z0-9_]/', '', $state );
		$data = get_transient( $key );
		delete_transient( $key );

		if ( ! is_array( $data ) || get_current_user_id() !== (int) $data['user'] ) {
			wp_die( esc_html__( 'This sign-in link has expired or was started by someone else. Please start again from the Atheer SMTP settings.', 'atheer-smtp' ), 400 );
		}

		$scope    = self::scope_from( $data['scope'] );
		$provider = $this->provider( (string) $data['provider'] );
		if ( ! $provider || ! $this->admin->can_edit( $scope ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'atheer-smtp' ), 403 );
		}

		if ( isset( $_GET['error'] ) ) {
			$reason = isset( $_GET['error_description'] ) ? sanitize_text_field( wp_unslash( $_GET['error_description'] ) ) : sanitize_text_field( wp_unslash( $_GET['error'] ) );
			/* translators: 1: provider name, 2: reason given by the provider. */
			$this->flash( 'error', sprintf( __( '%1$s sign-in was not completed: %2$s', 'atheer-smtp' ), $provider->label(), $reason ) );
		} else {
			$code   = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
			$result = $provider->exchange_code( $this->options->get_all( $scope ), $code, (string) $data['verifier'], self::redirect_uri( $scope ), $scope );
			if ( is_wp_error( $result ) ) {
				/* translators: 1: provider name, 2: error message. */
				$this->flash( 'error', sprintf( __( 'Could not connect to %1$s: %2$s', 'atheer-smtp' ), $provider->label(), $result->get_error_message() ) );
			} else {
				$account = $provider->account( $scope );
				$this->flash(
					'success',
					'' !== $account
						/* translators: %s: email address. */
						? sprintf( __( 'Connected as %s.', 'atheer-smtp' ), $account )
						: __( 'Connected.', 'atheer-smtp' )
				);
			}
		}
		// phpcs:enable

		wp_safe_redirect( $this->return_url( $scope, (string) $data['return'] ) );
		exit;
	}

	/**
	 * Forget the connected account.
	 */
	public function disconnect() {
		check_admin_referer( 'atheer_smtp_oauth' );

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Nonce checked above.
		$scope    = self::scope_from( isset( $_GET['scope'] ) ? sanitize_key( wp_unslash( $_GET['scope'] ) ) : '' );
		$provider = $this->provider( isset( $_GET['provider'] ) ? sanitize_key( wp_unslash( $_GET['provider'] ) ) : '' );
		// phpcs:enable

		if ( ! $provider || ! $this->admin->can_edit( $scope ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'atheer-smtp' ), 403 );
		}

		$provider->disconnect( $scope );
		/* translators: %s: provider name. */
		$this->flash( 'success', sprintf( __( 'Disconnected from %s.', 'atheer-smtp' ), $provider->label() ) );
		wp_safe_redirect( $this->return_url( $scope, 'settings' ) );
		exit;
	}

	/**
	 * Link for an action (connect or disconnect).
	 *
	 * @param string         $action   oauth_start or oauth_disconnect.
	 * @param Oauth_Provider $provider Provider.
	 * @param string         $scope    Scope.
	 * @param string         $target   settings or wizard.
	 * @return string
	 */
	private function action_url( $action, Oauth_Provider $provider, $scope, $target ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action'   => 'atheer_smtp_' . $action,
					'provider' => $provider->slug(),
					'scope'    => $scope,
					'return'   => $target,
				),
				admin_url( 'admin-post.php' )
			),
			'atheer_smtp_oauth'
		);
	}

	/**
	 * Print the redirect URI and the connect or disconnect controls as form-table rows.
	 *
	 * @param Oauth_Provider $provider Provider.
	 * @param string         $scope    Scope.
	 * @param string         $target   settings or wizard.
	 */
	public function rows( Oauth_Provider $provider, $scope, $target ) {
		$this->redirect_row( $provider, $scope );
		$this->account_row( $provider, $scope, $target );
	}

	/**
	 * Print the read-only redirect URI row.
	 *
	 * @param Oauth_Provider $provider Provider.
	 * @param string         $scope    Scope.
	 */
	public function redirect_row( Oauth_Provider $provider, $scope ) {
		$id = 'atheer-smtp-redirect-' . $provider->slug();
		printf(
			'<tr><th scope="row"><label for="%1$s">%2$s</label></th><td><input type="text" class="large-text code" id="%1$s" value="%3$s" readonly><p class="description">%4$s</p></td></tr>',
			esc_attr( $id ),
			esc_html__( 'Redirect URI', 'atheer-smtp' ),
			esc_attr( self::redirect_uri( $scope ) ),
			esc_html(
				sprintf(
					/* translators: %s: name of the developer console. */
					__( 'Copy this exactly into your app\'s redirect URIs in the %s.', 'atheer-smtp' ),
					$provider->console_name()
				)
			)
		);
	}

	/**
	 * Print the account status row with connect or disconnect controls.
	 *
	 * @param Oauth_Provider $provider Provider.
	 * @param string         $scope    Scope.
	 * @param string         $target   settings or wizard.
	 */
	public function account_row( Oauth_Provider $provider, $scope, $target ) {
		echo '<tr><th scope="row">' . esc_html__( 'Account', 'atheer-smtp' ) . '</th><td>';
		if ( $provider->is_connected( $scope ) ) {
			$account = $provider->account( $scope );
			echo '<p><span class="atheer-smtp-badge is-sent">' . esc_html__( 'Connected', 'atheer-smtp' ) . '</span> ' . esc_html( $account ) . '</p>';
			printf(
				'<p><a class="button" href="%1$s">%2$s</a> <a class="button-link atheer-smtp-confirm" data-confirm="%3$s" href="%4$s">%5$s</a></p>',
				esc_url( $this->action_url( 'oauth_start', $provider, $scope, $target ) ),
				esc_html__( 'Connect a different account', 'atheer-smtp' ),
				esc_attr__( 'Disconnect this account? Emails will fail until you connect again.', 'atheer-smtp' ),
				esc_url( $this->action_url( 'oauth_disconnect', $provider, $scope, $target ) ),
				esc_html__( 'Disconnect', 'atheer-smtp' )
			);
		} else {
			$settings = $this->options->get_all( $scope );
			$ready    = '' !== trim( (string) $settings[ $provider->client_id_key() ] ) && '' !== trim( (string) $settings[ $provider->client_secret_key() ] );
			if ( $ready ) {
				printf(
					'<p><a class="button button-primary" href="%1$s">%2$s</a></p>',
					esc_url( $this->action_url( 'oauth_start', $provider, $scope, $target ) ),
					esc_html(
						sprintf(
							/* translators: %s: provider name. */
							__( 'Connect with %s', 'atheer-smtp' ),
							$provider->label()
						)
					)
				);
			} else {
				echo '<p class="description">' . esc_html__( 'Save the client ID and client secret, then a Connect button appears here.', 'atheer-smtp' ) . '</p>';
			}
		}
		echo '</td></tr>';
	}
}
