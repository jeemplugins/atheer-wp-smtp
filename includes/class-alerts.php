<?php
/**
 * Failure alerts and the weekly summary.
 *
 * @package Atheer_SMTP
 */

namespace Atheer_SMTP;

defined( 'ABSPATH' ) || exit;

/**
 * Tells site owners when an email fails, by email, Slack, Microsoft Teams or
 * any webhook, and sends a weekly summary.
 */
class Alerts {

	/**
	 * Header added to alert and summary emails, so they never trigger alerts or retries themselves.
	 */
	const MARKER_HEADER = 'X-Atheer-Alert';

	const SUMMARY_HOOK      = 'atheer_smtp_weekly_summary';
	const ALERT_HOOK        = 'atheer_smtp_send_alert';
	const THROTTLE_KEY      = 'atheer_smtp_alert_throttle';
	const SUPPRESSED_OPTION = 'atheer_smtp_alert_suppressed';

	/**
	 * Minimum gap between alerts, in seconds. Failures in between are counted and reported in the next alert.
	 */
	const THROTTLE = 600;

	/**
	 * Settings.
	 *
	 * @var Options
	 */
	private $options;

	/**
	 * Email log.
	 *
	 * @var Logger
	 */
	private $logger;

	/**
	 * Constructor.
	 *
	 * @param Options $options Settings.
	 * @param Logger  $logger  Email log.
	 */
	public function __construct( Options $options, Logger $logger ) {
		$this->options = $options;
		$this->logger  = $logger;
	}

	/**
	 * Register hooks.
	 */
	public function register() {
		add_action( 'atheer_smtp_logged', array( $this, 'maybe_alert' ), 20, 5 );
		add_action( 'init', array( $this, 'schedule_summary' ) );
		add_action( self::SUMMARY_HOOK, array( $this, 'send_summary' ) );
		add_action( self::ALERT_HOOK, array( $this, 'send_scheduled' ) );
	}

	/**
	 * Send an alert for a newly failed email.
	 *
	 * @param int    $id        Log entry ID.
	 * @param string $status    Status.
	 * @param string $error     Error message.
	 * @param array  $mail_data wp_mail() arguments.
	 * @param bool   $is_resend Whether this was a resend.
	 */
	public function maybe_alert( $id, $status, $error, $mail_data, $is_resend ) {
		$mail_data = (array) $mail_data;
		if ( Logger::STATUS_FAILED !== $status || $is_resend || Logger::has_header( $mail_data, self::MARKER_HEADER ) ) {
			return;
		}
		if ( ! $this->channels( $this->options->get_all() ) ) {
			return;
		}

		if ( get_transient( self::THROTTLE_KEY ) ) {
			update_option( self::SUPPRESSED_OPTION, (int) get_option( self::SUPPRESSED_OPTION, 0 ) + 1, false );
			return;
		}
		set_transient( self::THROTTLE_KEY, 1, self::THROTTLE );

		$suppressed = (int) get_option( self::SUPPRESSED_OPTION, 0 );
		delete_option( self::SUPPRESSED_OPTION );

		$to = isset( $mail_data['to'] ) ? $mail_data['to'] : array();

		// Sent from WP-Cron, so a failing mail server never slows down the page that tried to send.
		wp_schedule_single_event(
			time(),
			self::ALERT_HOOK,
			array(
				array(
					'event'      => 'email_failed',
					'subject'    => isset( $mail_data['subject'] ) ? Logger::mask( (string) $mail_data['subject'] ) : '',
					'recipients' => is_array( $to ) ? array_values( array_map( 'strval', $to ) ) : array_map( 'trim', explode( ',', (string) $to ) ),
					'error'      => (string) $error,
					'log_id'     => (int) $id,
					'suppressed' => $suppressed,
				),
			)
		);
	}

	/**
	 * Send an alert that was scheduled by maybe_alert().
	 *
	 * @param array $alert Alert.
	 */
	public function send_scheduled( $alert ) {
		if ( is_array( $alert ) && isset( $alert['event'] ) ) {
			$this->send( $alert, true );
		}
	}

	/**
	 * Configured alert channels.
	 *
	 * @param array $settings Settings.
	 * @return array<string, string> Channel => label.
	 */
	public function channels( array $settings ) {
		$channels = array();
		if ( ! empty( $settings['alert_email'] ) ) {
			$channels['email'] = __( 'Email', 'atheer-smtp' );
		}
		if ( ! empty( $settings['alert_slack_webhook'] ) ) {
			$channels['slack'] = 'Slack';
		}
		if ( ! empty( $settings['alert_teams_webhook'] ) ) {
			$channels['teams'] = 'Microsoft Teams';
		}
		if ( ! empty( $settings['alert_webhook'] ) ) {
			$channels['webhook'] = __( 'Webhook', 'atheer-smtp' );
		}
		return $channels;
	}

	/**
	 * Send an alert to every configured channel.
	 *
	 * @param array      $alert    event, subject, recipients, error, log_id, suppressed.
	 * @param bool       $wait     Wait for webhook replies (for test alerts) instead of sending in the background.
	 * @param array|null $settings Settings to use, or null for the current ones.
	 * @return array<string, true|string> Channel label => true, or an error message.
	 */
	public function send( array $alert, $wait, $settings = null ) {
		$settings = null === $settings ? $this->options->get_all() : $settings;
		$text     = $this->text( $alert );
		$results  = array();

		foreach ( $this->channels( $settings ) as $channel => $label ) {
			if ( 'email' === $channel ) {
				$results[ $label ] = $this->send_email( (string) $settings['alert_email'], $this->email_subject( $alert ), $text );
				continue;
			}

			$url  = (string) $settings[ 'alert_' . ( 'webhook' === $channel ? 'webhook' : $channel . '_webhook' ) ];
			$body = $this->webhook_body( $channel, $alert, $text );

			$results[ $label ] = $this->post_json( $url, $body, $wait );
		}

		return $results;
	}

	/**
	 * Send a test alert to every configured channel and report the results.
	 *
	 * @param array $settings Settings to test.
	 * @return array<string, true|string>
	 */
	public function send_test( array $settings ) {
		return $this->send(
			array(
				'event'      => 'test',
				'subject'    => __( 'Test alert', 'atheer-smtp' ),
				'recipients' => array(),
				'error'      => '',
				'log_id'     => 0,
				'suppressed' => 0,
			),
			true,
			$settings
		);
	}

	/**
	 * Subject line for alert emails.
	 *
	 * @param array $alert Alert.
	 * @return string
	 */
	private function email_subject( array $alert ) {
		$site = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		if ( 'test' === $alert['event'] ) {
			/* translators: %s: site name. */
			return sprintf( __( '[%s] Atheer SMTP test alert', 'atheer-smtp' ), $site );
		}
		/* translators: %s: site name. */
		return sprintf( __( '[%s] An email failed to send', 'atheer-smtp' ), $site );
	}

	/**
	 * Plain text alert message.
	 *
	 * @param array $alert Alert.
	 * @return string
	 */
	public function text( array $alert ) {
		$site  = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		$lines = array();

		if ( 'test' === $alert['event'] ) {
			/* translators: %s: site name. */
			$lines[] = sprintf( __( 'This is a test alert from Atheer SMTP on %s. Alerts are working.', 'atheer-smtp' ), $site );
			$lines[] = home_url( '/' );
			return implode( "\n", $lines );
		}

		/* translators: %s: site name. */
		$lines[] = sprintf( __( 'An email from %s could not be sent.', 'atheer-smtp' ), $site );
		$lines[] = '';
		/* translators: %s: email subject. */
		$lines[] = sprintf( __( 'Subject: %s', 'atheer-smtp' ), $alert['subject'] );
		/* translators: %s: comma-separated email addresses. */
		$lines[] = sprintf( __( 'To: %s', 'atheer-smtp' ), implode( ', ', $alert['recipients'] ) );
		/* translators: %s: error message. */
		$lines[] = sprintf( __( 'Error: %s', 'atheer-smtp' ), $alert['error'] );

		if ( (int) $this->options->get( 'retry_attempts' ) > 0 && $this->options->get( 'log_store_body' ) ) {
			$lines[] = __( 'It will be retried automatically.', 'atheer-smtp' );
		}
		if ( $alert['suppressed'] > 0 ) {
			/* translators: %d: number of failed emails. */
			$lines[] = sprintf( _n( '%d more email failed since the last alert.', '%d more emails failed since the last alert.', $alert['suppressed'], 'atheer-smtp' ), $alert['suppressed'] );
		}
		if ( $alert['log_id'] ) {
			$lines[] = '';
			/* translators: %s: URL. */
			$lines[] = sprintf( __( 'Details: %s', 'atheer-smtp' ), $this->log_url( (int) $alert['log_id'] ) );
		}

		return implode( "\n", $lines );
	}

	/**
	 * Link to a log entry, or to the log.
	 *
	 * @param int $id Entry ID, or 0.
	 * @return string
	 */
	private function log_url( $id ) {
		$args = array(
			'page' => 'atheer-smtp',
			'view' => 'log',
		);
		if ( $id ) {
			$args['entry'] = $id;
		}
		return add_query_arg( $args, admin_url( 'options-general.php' ) );
	}

	/**
	 * Request body for a webhook channel.
	 *
	 * @param string $channel slack, teams or webhook.
	 * @param array  $alert   Alert.
	 * @param string $text    Plain text message.
	 * @return array
	 */
	public function webhook_body( $channel, array $alert, $text ) {
		if ( 'slack' === $channel ) {
			return array( 'text' => $text );
		}

		if ( 'teams' === $channel ) {
			// Teams Workflows webhooks expect an Adaptive Card.
			return array(
				'type'        => 'message',
				'attachments' => array(
					array(
						'contentType' => 'application/vnd.microsoft.card.adaptive',
						'content'     => array(
							'type'    => 'AdaptiveCard',
							'$schema' => 'http://adaptivecards.io/schemas/adaptive-card.json',
							'version' => '1.4',
							'body'    => array(
								array(
									'type' => 'TextBlock',
									'text' => $text,
									'wrap' => true,
								),
							),
						),
					),
				),
			);
		}

		return array(
			'event'      => $alert['event'],
			'site'       => array(
				'name' => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
				'url'  => home_url( '/' ),
			),
			'subject'    => $alert['subject'],
			'recipients' => $alert['recipients'],
			'error'      => $alert['error'],
			'suppressed' => (int) $alert['suppressed'],
			'log_url'    => $alert['log_id'] ? $this->log_url( (int) $alert['log_id'] ) : '',
			'time'       => gmdate( 'c' ),
			'message'    => $text,
		);
	}

	/**
	 * POST JSON to a webhook.
	 *
	 * @param string $url  HTTPS URL.
	 * @param array  $body Data.
	 * @param bool   $wait Wait for the reply.
	 * @return true|string True, or an error message.
	 */
	private function post_json( $url, array $body, $wait ) {
		// wp_safe_remote_post() also refuses local and private network addresses.
		if ( 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) ) {
			return __( 'The webhook URL must start with https://.', 'atheer-smtp' );
		}

		$response = wp_safe_remote_post(
			$url,
			array(
				'headers'     => array( 'Content-Type' => 'application/json' ),
				'body'        => wp_json_encode( $body ),
				'timeout'     => $wait ? 10 : 3,
				'blocking'    => (bool) $wait,
				'redirection' => 0,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response->get_error_message();
		}
		if ( ! $wait ) {
			return true;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			/* translators: %d: HTTP status code. */
			return sprintf( __( 'The webhook answered with HTTP %d.', 'atheer-smtp' ), $code );
		}
		return true;
	}

	/**
	 * Send an alert or summary email.
	 *
	 * @param string $to      Comma-separated addresses.
	 * @param string $subject Subject.
	 * @param string $text    Plain text body.
	 * @return true|string True, or an error message.
	 */
	private function send_email( $to, $subject, $text ) {
		$error   = '';
		$capture = static function ( $wp_error ) use ( &$error ) {
			if ( is_wp_error( $wp_error ) ) {
				$error = $wp_error->get_error_message();
			}
		};
		add_action( 'wp_mail_failed', $capture );
		$sent = wp_mail( array_map( 'trim', explode( ',', $to ) ), $subject, $text, array( self::MARKER_HEADER . ': 1' ) );
		remove_action( 'wp_mail_failed', $capture );

		if ( $sent ) {
			return true;
		}
		return '' !== $error ? $error : __( 'The alert email could not be sent.', 'atheer-smtp' );
	}

	/**
	 * Keep the weekly summary scheduled only while it is switched on.
	 */
	public function schedule_summary() {
		$next = wp_next_scheduled( self::SUMMARY_HOOK );

		if ( ! $this->options->get( 'summary_enabled' ) ) {
			if ( $next ) {
				wp_clear_scheduled_hook( self::SUMMARY_HOOK );
			}
			return;
		}

		if ( ! $next ) {
			// Mondays at 8:00 in the site's time zone.
			$when = new \DateTimeImmutable( 'next monday 08:00', wp_timezone() );
			wp_schedule_event( $when->getTimestamp(), 'weekly', self::SUMMARY_HOOK );
		}
	}

	/**
	 * Email the weekly summary.
	 *
	 * @return bool Whether it was sent.
	 */
	public function send_summary() {
		if ( ! $this->options->get( 'summary_enabled' ) ) {
			return false;
		}

		$stats = $this->logger->stats_since( time() - WEEK_IN_SECONDS );
		$site  = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		$to    = (string) $this->options->get( 'summary_email' );
		if ( '' === $to ) {
			$to = (string) get_option( 'admin_email' );
		}

		$subject = sprintf(
			/* translators: 1: site name, 2: number sent, 3: number failed. */
			__( '[%1$s] Weekly email summary: %2$d sent, %3$d failed', 'atheer-smtp' ),
			$site,
			$stats['sent'],
			$stats['failed']
		);

		/* translators: %s: site name. */
		$lines = array( sprintf( __( 'Emails from %s in the last 7 days:', 'atheer-smtp' ), $site ), '' );
		/* translators: %d: number of emails. */
		$lines[] = sprintf( __( 'Sent: %d', 'atheer-smtp' ), $stats['sent'] );
		/* translators: %d: number of emails. */
		$lines[] = sprintf( __( 'Failed: %d', 'atheer-smtp' ), $stats['failed'] );

		if ( $stats['errors'] ) {
			$lines[] = '';
			$lines[] = __( 'Most common errors:', 'atheer-smtp' );
			foreach ( $stats['errors'] as $error => $count ) {
				$lines[] = sprintf( '- %1$s (%2$d)', $error, $count );
			}
		}

		$lines[] = '';
		/* translators: %s: URL. */
		$lines[] = sprintf( __( 'Email log: %s', 'atheer-smtp' ), $this->log_url( 0 ) );

		return true === $this->send_email( $to, $subject, implode( "\n", $lines ) );
	}
}
