<?php
/**
 * Automatic retries.
 *
 * @package Atheer_SMTP
 */

namespace Atheer_SMTP;

defined( 'ABSPATH' ) || exit;

/**
 * Tries failed emails again later, with growing gaps, using WP-Cron.
 */
class Retrier {

	const HOOK = 'atheer_smtp_retry';

	/**
	 * Wait before each retry, in seconds.
	 */
	const DELAYS = array( 300, 900, 3600, 10800, 21600 );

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
	 * Whether a scheduled retry is running now.
	 *
	 * @var bool
	 */
	private $running = false;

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
		add_action( 'atheer_smtp_logged', array( $this, 'maybe_schedule' ), 10, 5 );
		add_action( self::HOOK, array( $this, 'retry' ) );
	}

	/**
	 * After a failure, schedule the next retry if any are left.
	 *
	 * @param int    $id        Log entry ID.
	 * @param string $status    Status.
	 * @param string $error     Error message.
	 * @param array  $mail_data wp_mail() arguments.
	 * @param bool   $is_resend Whether this was a resend.
	 */
	public function maybe_schedule( $id, $status, $error, $mail_data, $is_resend ) {
		if ( Logger::STATUS_FAILED !== $status || ! $id ) {
			return;
		}
		// Manual resends are not retried automatically, and alerts never are, to avoid loops.
		if ( ( $is_resend && ! $this->running ) || Logger::has_header( (array) $mail_data, Alerts::MARKER_HEADER ) ) {
			return;
		}
		if ( ! $this->options->get( 'log_store_body' ) ) {
			return;
		}

		$entry    = $this->logger->get( $id );
		$max      = (int) $this->options->get( 'retry_attempts' );
		$attempts = $entry ? (int) $entry->attempts : 1;
		$retries  = $attempts - 1;

		if ( $retries >= $max || $retries >= count( self::DELAYS ) ) {
			return;
		}

		wp_schedule_single_event( time() + self::DELAYS[ $retries ], self::HOOK, array( (int) $id ) );
	}

	/**
	 * Run a scheduled retry.
	 *
	 * @param int $id Log entry ID.
	 */
	public function retry( $id ) {
		$entry = $this->logger->get( (int) $id );
		if ( ! $entry || Logger::STATUS_FAILED !== $entry->status ) {
			return; // Deleted, or already sent by a manual resend.
		}

		$this->running = true;
		$this->logger->resend( (int) $id );
		$this->running = false;
	}
}
