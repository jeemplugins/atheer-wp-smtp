<?php
/**
 * Setup wizard.
 *
 * @package Atheer_SMTP
 */

namespace Atheer_SMTP\Admin;

use Atheer_SMTP\Options;
use Atheer_SMTP\Providers\Oauth_Provider;
use Atheer_SMTP\Providers\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Three steps: choose a mailer, enter its details, send a test email.
 */
class Wizard {

	/**
	 * Admin screens.
	 *
	 * @var Admin
	 */
	private $admin;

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
	 * Field renderer.
	 *
	 * @var Fields
	 */
	private $fields;

	/**
	 * Constructor.
	 *
	 * @param Admin    $admin    Admin screens.
	 * @param Options  $options  Settings.
	 * @param Registry $registry Providers.
	 * @param Fields   $fields   Field renderer.
	 */
	public function __construct( Admin $admin, Options $options, Registry $registry, Fields $fields ) {
		$this->admin    = $admin;
		$this->options  = $options;
		$this->registry = $registry;
		$this->fields   = $fields;
	}

	/**
	 * Print the current step.
	 *
	 * @param string $scope Scope.
	 */
	public function render( $scope ) {
		// Read-only navigation parameters. Saving happens in Admin::handle_save() with a nonce.
		$step   = isset( $_GET['step'] ) ? absint( $_GET['step'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$mailer = isset( $_GET['mailer'] ) ? sanitize_key( wp_unslash( $_GET['mailer'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$step = max( 1, min( 3, $step ) );
		if ( 2 === $step && ! $this->registry->get( $mailer ) ) {
			$step = 1;
		}

		$this->steps( $step );

		if ( 3 === $step ) {
			$this->step_test( $scope );
		} elseif ( 2 === $step ) {
			$this->step_details( $scope, $mailer );
		} else {
			$this->step_choose( $scope );
		}
	}

	/**
	 * Step indicator.
	 *
	 * @param int $current Current step.
	 */
	private function steps( $current ) {
		$labels = array(
			1 => __( 'Choose your mailer', 'atheer-smtp' ),
			2 => __( 'Enter its details', 'atheer-smtp' ),
			3 => __( 'Send a test email', 'atheer-smtp' ),
		);
		echo '<ol class="atheer-smtp-steps" aria-label="' . esc_attr__( 'Setup progress', 'atheer-smtp' ) . '">';
		foreach ( $labels as $number => $label ) {
			$class = $number === $current ? 'is-current' : ( $number < $current ? 'is-done' : '' );
			printf(
				'<li class="%1$s"%2$s>%3$s%4$s</li>',
				esc_attr( $class ),
				$number === $current ? ' aria-current="step"' : '',
				$number < $current ? '<span class="screen-reader-text">' . esc_html__( 'Done:', 'atheer-smtp' ) . ' </span>' : '',
				esc_html( $label )
			);
		}
		echo '</ol>';

		echo '<h2 class="atheer-smtp-step-title">' . esc_html(
			sprintf(
				/* translators: 1: current step number, 2: step name. */
				__( 'Step %1$d of 3: %2$s', 'atheer-smtp' ),
				$current,
				$labels[ $current ]
			)
		) . '</h2>';
	}

	/**
	 * Step 1: pick a mailer.
	 *
	 * @param string $scope Scope.
	 */
	private function step_choose( $scope ) {
		$settings = $this->options->get_all( $scope );
		$current  = (string) $settings['mailer'];

		echo '<p>' . esc_html__( 'Which service should send your site\'s email? If you are not sure, choose the one you already have an account with.', 'atheer-smtp' ) . '</p>';

		// A GET form: it only moves to step 2 and changes nothing.
		$action = Options::SCOPE_NETWORK === $scope ? network_admin_url( 'settings.php' ) : admin_url( 'options-general.php' );
		echo '<form method="get" action="' . esc_url( $action ) . '">';
		echo '<input type="hidden" name="page" value="' . esc_attr( Admin::PAGE ) . '">';
		echo '<input type="hidden" name="view" value="setup">';
		echo '<input type="hidden" name="step" value="2">';

		echo '<fieldset class="atheer-smtp-mailers"><legend class="screen-reader-text">' . esc_html__( 'Mailer', 'atheer-smtp' ) . '</legend>';
		$first = true;
		foreach ( $this->registry->all() as $slug => $provider ) {
			$checked = '' !== $current ? $current === $slug : $first;
			printf(
				'<label class="atheer-smtp-mailer"><input type="radio" name="mailer" value="%1$s"%2$s required> <strong>%3$s</strong><span class="description">%4$s</span></label>',
				esc_attr( $slug ),
				checked( $checked, true, false ),
				esc_html( $provider->label() ),
				esc_html( $provider->description() )
			);
			$first = false;
		}
		echo '</fieldset>';

		submit_button( __( 'Continue', 'atheer-smtp' ), 'primary', '', true );
		echo '</form>';
	}

	/**
	 * Step 2: sender and provider details.
	 *
	 * @param string $scope  Scope.
	 * @param string $mailer Chosen provider slug.
	 */
	private function step_details( $scope, $mailer ) {
		$provider = $this->registry->get( $mailer );
		$settings = $this->options->get_all( $scope );
		$fields   = $this->options->fields();

		if ( '' === (string) $settings['from_email'] ) {
			$settings['from_email'] = (string) get_option( 'admin_email' );
		}
		if ( '' === (string) $settings['from_name'] ) {
			$settings['from_name'] = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="atheer-smtp-form">';
		$this->admin->form_hidden( 'atheer_smtp_save', $scope );
		echo '<input type="hidden" name="wizard" value="1">';
		echo '<input type="hidden" name="atheer_smtp[mailer]" value="' . esc_attr( $mailer ) . '">';
		echo '<input type="hidden" name="atheer_smtp[_groups][]" value="general">';
		echo '<input type="hidden" name="atheer_smtp[_groups][]" value="' . esc_attr( $mailer ) . '">';

		echo '<h3>' . esc_html( $provider->label() ) . '</h3>';
		if ( $provider instanceof Oauth_Provider ) {
			echo '<p>' . esc_html(
				sprintf(
					/* translators: %s: name of the developer console. */
					__( 'Create an app in the %s, add the redirect URI below, then paste its client ID and secret here. You connect your account in the next step.', 'atheer-smtp' ),
					$provider->console_name()
				)
			) . '</p>';
		}
		echo '<table class="form-table" role="presentation"><tbody>';
		foreach ( $provider->fields() as $key => $field ) {
			$this->fields->row( $key, $field, $settings, $scope );
		}
		if ( $provider instanceof Oauth_Provider ) {
			$this->admin->oauth()->redirect_row( $provider, $scope );
		}
		echo '</tbody></table>';

		echo '<h3>' . esc_html__( 'Sender', 'atheer-smtp' ) . '</h3><table class="form-table" role="presentation"><tbody>';
		foreach ( array( 'from_email', 'from_name', 'force_from_email' ) as $key ) {
			$this->fields->row( $key, $fields[ $key ], $settings, $scope );
		}
		echo '</tbody></table>';

		echo '<p class="submit">';
		printf(
			'<a class="button" href="%1$s">%2$s</a> ',
			esc_url( $this->admin->page_url( $scope, array( 'view' => 'setup' ) ) ),
			esc_html__( 'Back', 'atheer-smtp' )
		);
		submit_button( __( 'Save and continue', 'atheer-smtp' ), 'primary', 'submit', false );
		echo '</p></form>';
	}

	/**
	 * Step 3: test email.
	 *
	 * @param string $scope Scope.
	 */
	private function step_test( $scope ) {
		$settings = $this->options->get_all( $scope );
		$provider = $this->registry->get( (string) $settings['mailer'] );
		$result   = $this->admin->test_result();

		if ( true === $result ) {
			echo '<div class="atheer-smtp-done">';
			echo '<h3>' . esc_html__( 'You are all set', 'atheer-smtp' ) . '</h3>';
			echo '<p>' . esc_html__( 'Your site now sends email through the mailer you chose. A few optional extras:', 'atheer-smtp' ) . '</p>';
			echo '<ul class="atheer-smtp-next">';
			$next    = array(
				array( array( 'view' => 'domain' ), __( 'Check your domain', 'atheer-smtp' ), __( 'Make sure SPF, DKIM and DMARC are in place so emails land in the inbox.', 'atheer-smtp' ) ),
				array( array(), __( 'Turn on failure alerts', 'atheer-smtp' ), __( 'Get an email, Slack or webhook message when sending fails.', 'atheer-smtp' ) ),
				array( array(), __( 'Add a backup mailer', 'atheer-smtp' ), __( 'Send through a second service if the main one is down.', 'atheer-smtp' ) ),
			);
			$anchors = array( '', '#atheer-smtp-section-alerts', '#atheer-smtp-section-delivery' );
			foreach ( $next as $i => $item ) {
				printf(
					'<li><a href="%1$s"><strong>%2$s</strong><span>%3$s</span></a></li>',
					esc_url( $this->admin->page_url( $scope, $item[0] ) . $anchors[ $i ] ),
					esc_html( $item[1] ),
					esc_html( $item[2] )
				);
			}
			echo '</ul>';
			printf(
				'<p><a class="button button-primary" href="%1$s">%2$s</a></p>',
				esc_url( $this->admin->page_url( $scope ) ),
				esc_html__( 'Go to settings', 'atheer-smtp' )
			);
			echo '</div>';
			return;
		}

		if ( false === $result && $provider ) {
			echo '<p>' . esc_html__( 'Check the details you entered, then try again.', 'atheer-smtp' ) . '</p>';
			printf(
				'<p><a class="button" href="%1$s">%2$s</a></p>',
				esc_url(
					$this->admin->page_url(
						$scope,
						array(
							'view'   => 'setup',
							'step'   => 2,
							'mailer' => $provider->slug(),
						)
					)
				),
				esc_html__( 'Back to the details', 'atheer-smtp' )
			);
		}

		if ( $provider instanceof Oauth_Provider && ! $provider->is_connected( $scope ) ) {
			echo '<h3>' . esc_html__( 'Connect your account', 'atheer-smtp' ) . '</h3>';
			echo '<table class="form-table" role="presentation"><tbody>';
			$this->admin->oauth()->account_row( $provider, $scope, 'wizard' );
			echo '</tbody></table>';
		}

		if ( $provider ) {
			$missing = $provider->missing_fields( $settings );
			if ( $missing ) {
				echo '<div class="notice notice-warning inline"><p>' . esc_html(
					sprintf(
						/* translators: %s: comma-separated list of settings. */
						__( 'Still missing: %s.', 'atheer-smtp' ),
						implode( ', ', $missing )
					)
				) . '</p></div>';
			}
		}

		echo '<p>' . esc_html__( 'Send yourself a test email to make sure everything works.', 'atheer-smtp' ) . '</p>';
		$this->admin->test_form( $scope, true );
	}
}
