<?php
/**
 * Hooks into wp_mail().
 *
 * @package Atheer_SMTP
 */

namespace Atheer_SMTP;

use Atheer_SMTP\Providers\Api_Provider;
use Atheer_SMTP\Providers\Provider;
use Atheer_SMTP\Providers\Registry;
use Atheer_SMTP\Providers\Smtp;

defined( 'ABSPATH' ) || exit;

/**
 * Routes every wp_mail() call through the chosen mailer.
 */
class Mailer {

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
	 * Settings to use instead of the saved ones (for test emails), or null.
	 *
	 * @var array|null
	 */
	private $override = null;

	/**
	 * SMTP conversation lines collected while debugging, or null when off.
	 *
	 * @var string[]|null
	 */
	private $debug_lines = null;

	/**
	 * Constructor.
	 *
	 * @param Options  $options  Settings.
	 * @param Registry $registry Providers.
	 */
	public function __construct( Options $options, Registry $registry ) {
		$this->options  = $options;
		$this->registry = $registry;
	}

	/**
	 * Register hooks.
	 */
	public function register() {
		add_filter( 'pre_wp_mail', array( $this, 'install_bridge' ), PHP_INT_MAX );
		add_action( 'phpmailer_init', array( $this, 'configure' ) );
		add_filter( 'wp_mail_from', array( $this, 'filter_from_email' ), 1000 );
		add_filter( 'wp_mail_from_name', array( $this, 'filter_from_name' ), 1000 );
	}

	/**
	 * Settings in effect for the next email.
	 *
	 * @return array
	 */
	public function settings() {
		return null !== $this->override ? $this->override : $this->options->get_all();
	}

	/**
	 * Make sure wp_mail() uses our PHPMailer subclass.
	 *
	 * Runs on pre_wp_mail, just before wp_mail() creates its PHPMailer.
	 *
	 * @param null|bool $short_circuit Value from other filters, passed through unchanged.
	 * @return null|bool
	 */
	public function install_bridge( $short_circuit ) {
		global $phpmailer;

		$settings = $this->settings();
		if ( empty( $settings['mailer'] ) || $phpmailer instanceof PHPMailer_Bridge ) {
			return $short_circuit;
		}

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Replacing the mailer is the purpose of this plugin; wp_mail() accepts any PHPMailer subclass.
		$phpmailer = new PHPMailer_Bridge( true );

		return $short_circuit;
	}

	/**
	 * Configure PHPMailer for the chosen mailer.
	 *
	 * @param \PHPMailer\PHPMailer\PHPMailer $mailer Mailer prepared by wp_mail().
	 */
	public function configure( $mailer ) {
		$settings = $this->settings();

		if ( $mailer instanceof PHPMailer_Bridge ) {
			$mailer->atheer_reset();
		}

		$provider = empty( $settings['mailer'] ) ? null : $this->registry->get( $settings['mailer'] );
		if ( null === $provider ) {
			return;
		}

		if ( ! empty( $settings['return_path'] ) ) {
			$mailer->Sender = $mailer->From; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
		}

		if ( null !== $this->debug_lines ) {
			$mailer->SMTPDebug   = 2; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
			$mailer->Debugoutput = array( $this, 'collect_debug' ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
		}

		if ( $provider instanceof Smtp ) {
			$provider->configure( $mailer, $settings );
		} elseif ( $provider instanceof Api_Provider && $mailer instanceof PHPMailer_Bridge ) {
			// A custom mailer name keeps To and Subject in the MIME headers (PHP mail() would add them itself).
			$mailer->Mailer = PHPMailer_Bridge::API_MAILER; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
		}

		if ( $mailer instanceof PHPMailer_Bridge ) {
			$mailer->atheer_settings  = $settings;
			$mailer->atheer_providers = array( $provider );

			$backup = $this->backup_provider( $settings );
			if ( $backup ) {
				$mailer->atheer_providers[] = $backup;
			}
		}
	}

	/**
	 * The backup mailer, when one is chosen and fully set up.
	 *
	 * @param array $settings Settings.
	 * @return Provider|null
	 */
	public function backup_provider( array $settings ) {
		$slug = isset( $settings['backup_mailer'] ) ? (string) $settings['backup_mailer'] : '';
		if ( '' === $slug || $slug === $settings['mailer'] ) {
			return null;
		}
		$backup = $this->registry->get( $slug );
		if ( ! $backup || $backup->missing_fields( $settings ) ) {
			return null;
		}
		return $backup;
	}

	/**
	 * Replace the From email when set.
	 *
	 * @param string $email From email chosen so far.
	 * @return string
	 */
	public function filter_from_email( $email ) {
		$settings = $this->settings();
		if ( empty( $settings['mailer'] ) || empty( $settings['from_email'] ) || ! is_email( $settings['from_email'] ) ) {
			return $email;
		}
		if ( ! empty( $settings['force_from_email'] ) || $email === $this->default_from_email() ) {
			return $settings['from_email'];
		}
		return $email;
	}

	/**
	 * Replace the From name when set.
	 *
	 * @param string $name From name chosen so far.
	 * @return string
	 */
	public function filter_from_name( $name ) {
		$settings = $this->settings();
		if ( empty( $settings['mailer'] ) || '' === (string) $settings['from_name'] ) {
			return $name;
		}
		if ( ! empty( $settings['force_from_name'] ) || 'WordPress' === $name ) {
			return $settings['from_name'];
		}
		return $name;
	}

	/**
	 * The From address WordPress uses when nobody sets one.
	 *
	 * @return string
	 */
	public function default_from_email() {
		$host = strtolower( (string) wp_parse_url( network_home_url(), PHP_URL_HOST ) );
		if ( 0 === strpos( $host, 'www.' ) ) {
			$host = substr( $host, 4 );
		}
		return 'wordpress@' . $host;
	}

	/**
	 * Send a test email with the given settings and report what happened.
	 *
	 * @param string $to       Recipient.
	 * @param array  $settings Settings to test.
	 * @param bool   $html     Send as HTML.
	 * @return array{success: bool, error: string, log: string[]}
	 */
	public function send_test( $to, array $settings, $html = true ) {
		$this->override    = $settings;
		$this->debug_lines = array();
		$error             = '';

		$capture = static function ( $wp_error ) use ( &$error ) {
			if ( is_wp_error( $wp_error ) ) {
				$error = $wp_error->get_error_message();
			}
		};
		add_action( 'wp_mail_failed', $capture );

		$site    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$subject = sprintf(
			/* translators: %s: site name. */
			__( 'Atheer SMTP test email from %s', 'atheer-smtp' ),
			$site
		);
		$mailer_label = $this->registry->get( (string) $settings['mailer'] );
		$mailer_label = $mailer_label ? $mailer_label->label() : __( 'Default (PHP mail)', 'atheer-smtp' );

		if ( $html ) {
			$body = '<p>' . esc_html__( 'Congratulations! Your site can send email.', 'atheer-smtp' ) . '</p>'
				. '<p>' . esc_html(
					sprintf(
						/* translators: %s: mailer name. */
						__( 'This test was sent through: %s', 'atheer-smtp' ),
						$mailer_label
					)
				) . '</p>';
			$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		} else {
			$body = __( 'Congratulations! Your site can send email.', 'atheer-smtp' ) . "\n\n" . sprintf(
				/* translators: %s: mailer name. */
				__( 'This test was sent through: %s', 'atheer-smtp' ),
				$mailer_label
			);
			$headers = array();
		}

		$sent = wp_mail( $to, $subject, $body, $headers );

		remove_action( 'wp_mail_failed', $capture );
		$log               = Debug_Redactor::redact( $this->debug_lines );
		$this->override    = null;
		$this->debug_lines = null;

		return array(
			'success' => (bool) $sent,
			'error'   => $sent ? '' : ( '' !== $error ? $error : __( 'The email could not be sent, and no reason was given.', 'atheer-smtp' ) ),
			'log'     => $log,
		);
	}

	/**
	 * Collect PHPMailer debug output.
	 *
	 * @param string $line  Debug line.
	 * @param int    $level Debug level.
	 */
	public function collect_debug( $line, $level = 0 ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Signature set by PHPMailer.
		if ( null !== $this->debug_lines && count( $this->debug_lines ) < 300 ) {
			$this->debug_lines[] = rtrim( (string) $line );
		}
	}
}
