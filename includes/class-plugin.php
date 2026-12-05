<?php
/**
 * Plugin bootstrap.
 *
 * @package Atheer_SMTP
 */

namespace Atheer_SMTP;

use Atheer_SMTP\Admin\Admin;
use Atheer_SMTP\Providers\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the plugin's parts together.
 */
final class Plugin {

	/**
	 * The single instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Settings.
	 *
	 * @var Options
	 */
	public $options;

	/**
	 * Providers.
	 *
	 * @var Registry
	 */
	public $registry;

	/**
	 * Mail routing.
	 *
	 * @var Mailer
	 */
	public $mailer;

	/**
	 * Email log.
	 *
	 * @var Logger
	 */
	public $logger;

	/**
	 * Failure alerts.
	 *
	 * @var Alerts
	 */
	public $alerts;

	/**
	 * Get (and on first call, start) the plugin.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->boot();
		}
		return self::$instance;
	}

	/**
	 * Create services and register hooks.
	 */
	private function boot() {
		$this->registry = new Registry();
		$this->options  = new Options( new Crypto(), $this->registry );
		$this->mailer   = new Mailer( $this->options, $this->registry );
		$this->mailer->register();
		$this->logger = new Logger( $this->options );
		$this->logger->register();
		( new Retrier( $this->options, $this->logger ) )->register();
		$this->alerts = new Alerts( $this->options, $this->logger );
		$this->alerts->register();

		if ( is_admin() ) {
			( new Admin( $this->options, $this->registry, $this->mailer, $this->logger, $this->alerts ) )->register();
		}
	}
}
