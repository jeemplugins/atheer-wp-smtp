<?php
/**
 * Admin screens.
 *
 * @package Atheer_SMTP
 */

namespace Atheer_SMTP\Admin;

use Atheer_SMTP\Alerts;
use Atheer_SMTP\Logger;
use Atheer_SMTP\Mailer;
use Atheer_SMTP\Options;
use Atheer_SMTP\Providers\Oauth_Provider;
use Atheer_SMTP\Providers\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Settings page, setup wizard and test email, for sites and Multisite networks.
 */
class Admin {

	const PAGE = 'atheer-smtp';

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
	 * Mail routing.
	 *
	 * @var Mailer
	 */
	private $mailer;

	/**
	 * Field renderer.
	 *
	 * @var Fields
	 */
	private $fields;

	/**
	 * Email log tab.
	 *
	 * @var Log_Page
	 */
	private $log_page;

	/**
	 * Failure alerts.
	 *
	 * @var Alerts
	 */
	private $alerts;

	/**
	 * Google and Microsoft sign-in.
	 *
	 * @var Oauth_Controller
	 */
	private $oauth;

	/**
	 * Email log, for the overview counts.
	 *
	 * @var Logger
	 */
	private $logger;

	/**
	 * Mailer status per scope, worked out once per request.
	 *
	 * @var array<string, array>
	 */
	private $status = array();

	/**
	 * Constructor.
	 *
	 * @param Options  $options  Settings.
	 * @param Registry $registry Providers.
	 * @param Mailer   $mailer   Mail routing.
	 * @param Logger   $logger   Email log.
	 * @param Alerts   $alerts   Failure alerts.
	 */
	public function __construct( Options $options, Registry $registry, Mailer $mailer, Logger $logger, Alerts $alerts ) {
		$this->alerts   = $alerts;
		$this->logger   = $logger;
		$this->options  = $options;
		$this->registry = $registry;
		$this->mailer   = $mailer;
		$this->fields   = new Fields( $options );
		$this->log_page = new Log_Page( $logger, $registry, $this );
		$this->oauth    = new Oauth_Controller( $options, $registry, $this );
	}

	/**
	 * Google and Microsoft sign-in controller.
	 *
	 * @return Oauth_Controller
	 */
	public function oauth() {
		return $this->oauth;
	}

	/**
	 * Register hooks.
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'add_site_menu' ) );
		add_action( 'network_admin_menu', array( $this, 'add_network_menu' ) );
		add_action( 'admin_post_atheer_smtp_save', array( $this, 'handle_save' ) );
		add_action( 'admin_post_atheer_smtp_test', array( $this, 'handle_test' ) );
		add_action( 'admin_post_atheer_smtp_log', array( $this->log_page, 'handle_action' ) );
		add_action( 'admin_post_atheer_smtp_test_alert', array( $this, 'handle_test_alert' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		$this->oauth->register();
		add_action( 'admin_notices', array( $this, 'setup_notice' ) );
		add_action( 'network_admin_notices', array( $this, 'setup_notice' ) );
		add_filter( 'plugin_action_links_' . ATHEER_SMTP_BASENAME, array( $this, 'action_links' ) );
		add_filter( 'network_admin_plugin_action_links_' . ATHEER_SMTP_BASENAME, array( $this, 'action_links' ) );
	}

	/**
	 * Add Settings > Atheer SMTP on a site.
	 */
	public function add_site_menu() {
		// The page stays available for the email log even when the network controls the settings.
		$capability = $this->options->site_settings_editable() ? 'manage_options' : Log_Page::capability();
		$hook       = add_options_page(
			__( 'Atheer SMTP', 'atheer-smtp' ),
			__( 'Atheer SMTP', 'atheer-smtp' ),
			$capability,
			self::PAGE,
			array( $this, 'render_page' )
		);
		if ( $hook ) {
			add_action( 'load-' . $hook, array( $this->log_page, 'handle_bulk' ) );
		}
	}

	/**
	 * Add Settings > Atheer SMTP in the network admin.
	 */
	public function add_network_menu() {
		if ( ! $this->options->is_network_active() ) {
			return;
		}
		add_submenu_page(
			'settings.php',
			__( 'Atheer SMTP', 'atheer-smtp' ),
			__( 'Atheer SMTP', 'atheer-smtp' ),
			'manage_network_options',
			self::PAGE,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Scope being edited on the current screen.
	 *
	 * @return string
	 */
	private function screen_scope() {
		return is_network_admin() ? Options::SCOPE_NETWORK : Options::SCOPE_SITE;
	}

	/**
	 * Whether the current user may edit a scope.
	 *
	 * @param string $scope Scope.
	 * @return bool
	 */
	public function can_edit( $scope ) {
		if ( Options::SCOPE_NETWORK === $scope ) {
			return $this->options->is_network_active() && current_user_can( 'manage_network_options' );
		}
		return $this->options->site_settings_editable() && current_user_can( 'manage_options' );
	}

	/**
	 * URL of the plugin page for a scope.
	 *
	 * @param string $scope Scope.
	 * @param array  $args  Extra query arguments.
	 * @return string
	 */
	public function page_url( $scope, array $args = array() ) {
		$base = Options::SCOPE_NETWORK === $scope
			? network_admin_url( 'settings.php' )
			: admin_url( 'options-general.php' );

		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), $base );
	}

	/**
	 * Load CSS and JS on the plugin page only.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public function enqueue( $hook_suffix ) {
		if ( ! in_array( $hook_suffix, array( 'settings_page_' . self::PAGE ), true ) ) {
			return;
		}
		wp_enqueue_style( 'atheer-smtp-admin', ATHEER_SMTP_URL . 'assets/css/admin.css', array(), ATHEER_SMTP_VERSION );
		wp_enqueue_script( 'atheer-smtp-admin', ATHEER_SMTP_URL . 'assets/js/admin.js', array(), ATHEER_SMTP_VERSION, true );
		wp_localize_script(
			'atheer-smtp-admin',
			'atheerSmtpAdmin',
			array(
				'show'        => __( 'Show', 'atheer-smtp' ),
				'hide'        => __( 'Hide', 'atheer-smtp' ),
				'showLabel'   => __( 'Show what you typed', 'atheer-smtp' ),
				'confirmBulk' => __( 'Delete the selected log entries? This cannot be undone.', 'atheer-smtp' ),
			)
		);
	}

	/**
	 * Add a Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function action_links( $links ) {
		$scope = $this->screen_scope();
		if ( $this->can_edit( $scope ) ) {
			array_unshift(
				$links,
				sprintf( '<a href="%s">%s</a>', esc_url( $this->page_url( $scope ) ), esc_html__( 'Settings', 'atheer-smtp' ) )
			);
		}
		return $links;
	}

	/**
	 * On the Plugins screen, point to the setup wizard until a mailer is chosen.
	 */
	public function setup_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'plugins-network' ), true ) ) {
			return;
		}
		$scope = $this->screen_scope();
		if ( ! $this->can_edit( $scope ) ) {
			return;
		}
		$settings = $this->options->get_all( $scope );
		if ( ! empty( $settings['mailer'] ) ) {
			return;
		}
		if ( Options::SCOPE_SITE === $scope && $this->options->is_network_active() ) {
			return; // The network's settings already apply to this site.
		}
		printf(
			'<div class="notice notice-info"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
			esc_html__( 'Atheer SMTP is active but not set up yet, so emails still go out through PHP mail().', 'atheer-smtp' ),
			esc_url( $this->page_url( $scope, array( 'view' => 'setup' ) ) ),
			esc_html__( 'Run the setup wizard', 'atheer-smtp' )
		);
	}

	/**
	 * Save settings (settings page and wizard step 2).
	 */
	public function handle_save() {
		check_admin_referer( 'atheer_smtp_save' );

		$scope = isset( $_POST['scope'] ) && Options::SCOPE_NETWORK === $_POST['scope'] ? Options::SCOPE_NETWORK : Options::SCOPE_SITE;
		if ( ! $this->can_edit( $scope ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to change these settings.', 'atheer-smtp' ), 403 );
		}

		// Each value is sanitized by its field type in Options::save().
		$input = isset( $_POST['atheer_smtp'] ) && is_array( $_POST['atheer_smtp'] ) ? wp_unslash( $_POST['atheer_smtp'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$this->options->save( $input, $scope );

		$wizard = isset( $_POST['wizard'] ) && '1' === $_POST['wizard'];
		$args   = $wizard ? array(
			'view' => 'setup',
			'step' => 3,
		) : array( 'updated' => 1 );

		wp_safe_redirect( $this->page_url( $scope, $args ) );
		exit;
	}

	/**
	 * Send a test email.
	 */
	public function handle_test() {
		check_admin_referer( 'atheer_smtp_test' );

		$scope = isset( $_POST['scope'] ) && Options::SCOPE_NETWORK === $_POST['scope'] ? Options::SCOPE_NETWORK : Options::SCOPE_SITE;
		if ( ! $this->can_edit( $scope ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to send test emails.', 'atheer-smtp' ), 403 );
		}

		$to   = isset( $_POST['to'] ) ? sanitize_email( wp_unslash( $_POST['to'] ) ) : '';
		$html = ! empty( $_POST['html'] );

		if ( ! is_email( $to ) ) {
			$result = array(
				'success' => false,
				'error'   => __( 'Please enter a valid email address to send the test to.', 'atheer-smtp' ),
				'log'     => array(),
			);
		} else {
			$result = $this->mailer->send_test( $to, $this->options->get_all( $scope ), $html );
		}
		$result['to'] = $to;

		set_transient( 'atheer_smtp_test_' . get_current_user_id(), $result, 10 * MINUTE_IN_SECONDS );

		$wizard = isset( $_POST['wizard'] ) && '1' === $_POST['wizard'];
		$args   = $wizard ? array(
			'view'   => 'setup',
			'step'   => 3,
			'tested' => 1,
		) : array(
			'view'   => 'test',
			'tested' => 1,
		);

		wp_safe_redirect( $this->page_url( $scope, $args ) );
		exit;
	}

	/**
	 * Tabs the current user may open on this screen.
	 *
	 * @param string $scope Scope.
	 * @return array<string, string> View slug => label.
	 */
	private function tabs( $scope ) {
		$tabs = array();
		if ( $this->can_edit( $scope ) ) {
			$tabs['settings'] = __( 'Settings', 'atheer-smtp' );
			$tabs['test']     = __( 'Send a test', 'atheer-smtp' );
		}
		if ( Options::SCOPE_SITE === $scope && current_user_can( Log_Page::capability() ) ) {
			$tabs['log'] = __( 'Email log', 'atheer-smtp' );
		}
		if ( $this->can_edit( $scope ) ) {
			$tabs['domain'] = __( 'Domain check', 'atheer-smtp' );
			$tabs['setup']  = __( 'Setup wizard', 'atheer-smtp' );
		}
		return $tabs;
	}

	/**
	 * Print the plugin page.
	 */
	public function render_page() {
		$scope = $this->screen_scope();
		$tabs  = $this->tabs( $scope );
		if ( ! $tabs ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'atheer-smtp' ), 403 );
		}

		// Read-only navigation parameters; nothing is changed based on them.
		$view   = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$status = $this->mailer_status( $scope );
		if ( ! isset( $tabs[ $view ] ) ) {
			// Until a mailer is chosen, the wizard is the most useful first screen.
			$view = 'none' === $status['state'] && ! $status['inherited'] && isset( $tabs['setup'] ) ? 'setup' : (string) key( $tabs );
		}

		echo '<div class="wrap atheer-smtp">';
		$this->header( $status );

		echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'Atheer SMTP sections', 'atheer-smtp' ) . '">';
		foreach ( $tabs as $slug => $label ) {
			printf(
				'<a href="%1$s" class="nav-tab%2$s"%3$s>%4$s</a>',
				esc_url( $this->page_url( $scope, array( 'view' => $slug ) ) ),
				$slug === $view ? ' nav-tab-active' : '',
				$slug === $view ? ' aria-current="page"' : '',
				esc_html( $label )
			);
		}
		echo '</nav>';

		if ( 'log' !== $view ) {
			$this->scope_notice( $scope );
			$this->oauth->notice();
		}

		if ( 'log' === $view ) {
			$this->log_page->render();
		} elseif ( 'domain' === $view ) {
			( new Domain_Page( $this->options, $this->registry, $this ) )->render( $scope );
		} elseif ( 'setup' === $view ) {
			( new Wizard( $this, $this->options, $this->registry, $this->fields ) )->render( $scope );
		} elseif ( 'test' === $view ) {
			$this->render_test( $scope );
		} else {
			$this->render_settings( $scope );
		}

		echo '</div>';
	}

	/**
	 * Where the current screen's email goes, and whether that is ready.
	 *
	 * @param string $scope Scope.
	 * @return array{state: string, label: string, provider: \Atheer_SMTP\Providers\Provider|null, missing: string[], inherited: bool, settings: array}
	 */
	public function mailer_status( $scope ) {
		if ( isset( $this->status[ $scope ] ) ) {
			return $this->status[ $scope ];
		}
		$inherited = Options::SCOPE_SITE === $scope
			&& $this->options->is_network_active()
			&& Options::SCOPE_NETWORK === $this->options->active_scope();
		$settings  = $this->options->get_all( $inherited ? Options::SCOPE_NETWORK : $scope );
		$provider  = $this->registry->get( (string) $settings['mailer'] );
		$missing   = $provider ? $provider->missing_fields( $settings ) : array();

		if ( ! $provider ) {
			$state = 'none';
			$label = $inherited
				? __( 'The network has not set up a mailer yet', 'atheer-smtp' )
				: __( 'Not set up: emails go out through PHP mail()', 'atheer-smtp' );
		} elseif ( $missing ) {
			$state = 'incomplete';
			$label = sprintf(
				/* translators: %s: provider name. */
				__( '%s: setup not finished', 'atheer-smtp' ),
				$provider->label()
			);
		} else {
			$state = 'ready';
			$label = sprintf(
				/* translators: %s: provider name. */
				$inherited ? __( 'Using %s (network settings)', 'atheer-smtp' ) : __( 'Using %s', 'atheer-smtp' ),
				$provider->label()
			);
		}

		$this->status[ $scope ] = array(
			'state'     => $state,
			'label'     => $label,
			'provider'  => $provider,
			'missing'   => $missing,
			'inherited' => $inherited,
			'settings'  => $settings,
		);
		return $this->status[ $scope ];
	}

	/**
	 * Page header: logo, name, version and mailer status.
	 *
	 * @param array $status Result of mailer_status().
	 */
	private function header( array $status ) {
		echo '<div class="atheer-smtp-header">';
		printf(
			'<img class="atheer-smtp-header__logo" src="%s" width="40" height="40" alt="">',
			esc_url( ATHEER_SMTP_URL . 'assets/images/logo-mark.svg' )
		);
		echo '<h1 class="atheer-smtp-header__title">' . esc_html__( 'Atheer SMTP', 'atheer-smtp' ) . '</h1>';
		echo '<span class="atheer-smtp-header__version">' . esc_html(
			sprintf(
				/* translators: %s: plugin version number. */
				__( 'Version %s', 'atheer-smtp' ),
				ATHEER_SMTP_VERSION
			)
		) . '</span>';
		printf(
			'<span class="atheer-smtp-status is-%1$s"><span class="screen-reader-text">%2$s </span>%3$s</span>',
			esc_attr( $status['state'] ),
			esc_html__( 'Status:', 'atheer-smtp' ),
			esc_html( $status['label'] )
		);
		echo '</div>';
		// Notices from WordPress and other plugins are moved below this line.
		echo '<hr class="wp-header-end">';
	}

	/**
	 * Explain how network and site settings relate, on Multisite.
	 *
	 * @param string $scope Scope.
	 */
	private function scope_notice( $scope ) {
		if ( ! $this->options->is_network_active() ) {
			return;
		}
		if ( Options::SCOPE_NETWORK === $scope ) {
			$message = $this->options->sites_may_override()
				? __( 'These settings apply to every site in the network, except sites whose admins chose their own mailer.', 'atheer-smtp' )
				: __( 'These settings apply to every site in the network.', 'atheer-smtp' );
		} else {
			$message = __( 'Your network lets this site use its own mailer. Choose "Use network settings" as the mailer to go back to the network\'s settings.', 'atheer-smtp' );
		}
		echo '<div class="notice notice-info inline"><p>' . esc_html( $message ) . '</p></div>';
	}

	/**
	 * Hidden fields every form needs.
	 *
	 * @param string $action Action name.
	 * @param string $scope  Scope.
	 */
	public function form_hidden( $action, $scope ) {
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
		echo '<input type="hidden" name="scope" value="' . esc_attr( $scope ) . '">';
		wp_nonce_field( $action );
	}

	/**
	 * Mailer choices for a scope.
	 *
	 * @param string $scope Scope.
	 * @return array<string, string>
	 */
	public function mailer_choices( $scope ) {
		$none = Options::SCOPE_SITE === $scope && $this->options->is_network_active()
			? __( 'Use network settings', 'atheer-smtp' )
			: __( 'Default (PHP mail)', 'atheer-smtp' );
		return array( '' => $none ) + $this->registry->choices();
	}

	/**
	 * Settings view.
	 *
	 * @param string $scope Scope.
	 */
	private function render_settings( $scope ) {
		// Read-only flag set by our own redirect after saving.
		if ( isset( $_GET['updated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			printf(
				'<div class="notice notice-success is-dismissible"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
				esc_html__( 'Settings saved.', 'atheer-smtp' ),
				esc_url( $this->page_url( $scope, array( 'view' => 'test' ) ) ),
				esc_html__( 'Send a test email to check them.', 'atheer-smtp' )
			);
		}

		$settings                    = $this->options->get_all( $scope );
		$fields                      = $this->options->fields();
		$fields['mailer']['choices'] = $this->mailer_choices( $scope );
		$groups                      = array_merge( array( 'general', 'delivery', 'log', 'alerts' ), array_keys( $this->registry->all() ) );
		if ( Options::SCOPE_NETWORK === $scope ) {
			$groups[] = 'network';
		}

		$this->overview( $scope );

		$sections = array(
			'mailer'   => __( 'Mailer', 'atheer-smtp' ),
			'details'  => __( 'Mailer details', 'atheer-smtp' ),
			'sender'   => __( 'Sender', 'atheer-smtp' ),
			'delivery' => __( 'Backup and retries', 'atheer-smtp' ),
			'log'      => __( 'Email log', 'atheer-smtp' ),
			'alerts'   => __( 'Failure alerts and weekly summary', 'atheer-smtp' ),
		);
		if ( Options::SCOPE_NETWORK === $scope ) {
			$sections['network'] = __( 'Network', 'atheer-smtp' );
		}

		echo '<div class="atheer-smtp-settings">';
		echo '<nav class="atheer-smtp-jump" aria-label="' . esc_attr__( 'Settings sections', 'atheer-smtp' ) . '"><ul>';
		foreach ( $sections as $id => $title ) {
			printf( '<li><a href="#atheer-smtp-section-%1$s">%2$s</a></li>', esc_attr( $id ), esc_html( $title ) );
		}
		echo '</ul></nav>';

		printf(
			'<form method="post" action="%1$s" class="atheer-smtp-form" data-unsaved="%2$s">',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'You have unsaved changes.', 'atheer-smtp' )
		);
		$this->form_hidden( 'atheer_smtp_save', $scope );
		foreach ( $groups as $group ) {
			echo '<input type="hidden" name="atheer_smtp[_groups][]" value="' . esc_attr( $group ) . '">';
		}

		$this->card_open( 'mailer', $sections['mailer'], __( 'The service that sends your site\'s email. Its settings appear below once you pick one.', 'atheer-smtp' ) );
		$this->mailer_radios( $fields['mailer'], (string) $settings['mailer'] );
		echo '</section>';

		$this->card_open( 'details', $sections['details'] );
		echo '<p class="atheer-smtp-details-empty">' . esc_html__( 'Choose a mailer above to see its settings.', 'atheer-smtp' ) . '</p>';
		foreach ( $this->registry->all() as $slug => $provider ) {
			printf( '<div class="atheer-smtp-provider" data-mailer="%s">', esc_attr( $slug ) );
			echo '<h3>' . esc_html( $provider->label() ) . '</h3><table class="form-table" role="presentation"><tbody>';
			foreach ( $provider->fields() as $key => $field ) {
				$this->fields->row( $key, $field, $settings, $scope );
			}
			if ( $provider instanceof Oauth_Provider ) {
				$this->oauth->rows( $provider, $scope, 'settings' );
			}
			echo '</tbody></table></div>';
		}
		echo '</section>';

		$this->card_open( 'sender', $sections['sender'], __( 'Who your emails come from.', 'atheer-smtp' ) );
		echo '<table class="form-table" role="presentation"><tbody>';
		foreach ( $fields as $key => $field ) {
			if ( 'general' === $field['group'] && 'mailer' !== $key ) {
				$this->fields->row( $key, $field, $settings, $scope );
			}
		}
		echo '</tbody></table></section>';

		$intros = array(
			'delivery' => __( 'What happens when the main mailer fails.', 'atheer-smtp' ),
			'log'      => __( 'Keep a record of the emails your site sends.', 'atheer-smtp' ),
			'alerts'   => __( 'Hear about failures before your users do.', 'atheer-smtp' ),
		);
		foreach ( $intros as $group => $intro ) {
			$this->card_open( $group, $sections[ $group ], $intro );
			echo '<table class="form-table" role="presentation"><tbody>';
			foreach ( $fields as $key => $field ) {
				if ( $group === $field['group'] ) {
					$this->fields->row( $key, $field, $settings, $scope );
				}
			}
			echo '</tbody></table></section>';
		}

		if ( Options::SCOPE_NETWORK === $scope ) {
			$this->card_open( 'network', $sections['network'] );
			echo '<table class="form-table" role="presentation"><tbody>';
			$this->fields->row(
				'allow_site_override',
				array(
					'type'    => 'checkbox',
					'default' => false,
					'label'   => __( 'Let site admins choose their own mailer for their site', 'atheer-smtp' ),
					'help'    => __( 'Off by default: every site uses the settings above.', 'atheer-smtp' ),
				),
				array( 'allow_site_override' => $this->options->sites_may_override() ),
				$scope
			);
			echo '</tbody></table></section>';
		}

		echo '<div class="atheer-smtp-savebar">';
		submit_button( __( 'Save changes', 'atheer-smtp' ), 'primary', 'submit', false );
		echo ' <span class="atheer-smtp-savebar__note" aria-live="polite"></span>';
		echo '</div>';
		echo '</form></div>';
	}

	/**
	 * Open a settings card. The caller closes the section.
	 *
	 * @param string $id    Section slug.
	 * @param string $title Heading.
	 * @param string $intro Optional one-line explanation.
	 */
	private function card_open( $id, $title, $intro = '' ) {
		printf(
			'<section class="atheer-smtp-card" id="atheer-smtp-section-%1$s" aria-labelledby="atheer-smtp-heading-%1$s"><h2 id="atheer-smtp-heading-%1$s">%2$s</h2>',
			esc_attr( $id ),
			esc_html( $title )
		);
		if ( '' !== $intro ) {
			echo '<p class="atheer-smtp-card__intro">' . esc_html( $intro ) . '</p>';
		}
	}

	/**
	 * At-a-glance cards above the settings: mailer state, recent emails, next steps.
	 *
	 * @param string $scope Scope.
	 */
	private function overview( $scope ) {
		$status = $this->mailer_status( $scope );

		echo '<div class="atheer-smtp-overview">';

		// Mailer.
		echo '<div class="atheer-smtp-tile is-' . esc_attr( $status['state'] ) . '"><h2 class="atheer-smtp-tile__label">' . esc_html__( 'Mailer', 'atheer-smtp' ) . '</h2>';
		echo '<p class="atheer-smtp-tile__value">' . esc_html( $status['provider'] ? $status['provider']->label() : __( 'PHP mail()', 'atheer-smtp' ) ) . '</p>';
		if ( 'none' === $status['state'] && ! $status['inherited'] ) {
			printf(
				'<p><a class="button button-primary" href="%1$s">%2$s</a></p>',
				esc_url( $this->page_url( $scope, array( 'view' => 'setup' ) ) ),
				esc_html__( 'Run the setup wizard', 'atheer-smtp' )
			);
		} elseif ( 'incomplete' === $status['state'] ) {
			echo '<p>' . esc_html(
				sprintf(
					/* translators: %s: comma-separated list of settings. */
					__( 'Still missing: %s.', 'atheer-smtp' ),
					implode( ', ', $status['missing'] )
				)
			) . '</p>';
		} else {
			echo '<p>' . esc_html( $status['inherited'] ? __( 'Set up by the network, ready to send.', 'atheer-smtp' ) : __( 'Set up and ready to send.', 'atheer-smtp' ) ) . '</p>';
		}
		echo '</div>';

		// Recent emails, from this site's log.
		if ( Options::SCOPE_SITE === $scope && current_user_can( Log_Page::capability() ) ) {
			$stats = $this->logger->stats_since( time() - WEEK_IN_SECONDS );
			echo '<div class="atheer-smtp-tile' . ( $stats['failed'] ? ' is-incomplete' : '' ) . '"><h2 class="atheer-smtp-tile__label">' . esc_html__( 'Last 7 days', 'atheer-smtp' ) . '</h2>';
			echo '<p class="atheer-smtp-tile__value">' . esc_html(
				sprintf(
					/* translators: 1: number of sent emails, 2: number of failed emails. */
					__( '%1$s sent, %2$s failed', 'atheer-smtp' ),
					number_format_i18n( $stats['sent'] ),
					number_format_i18n( $stats['failed'] )
				)
			) . '</p>';
			printf(
				'<p><a href="%1$s">%2$s</a></p>',
				esc_url( $this->page_url( $scope, array( 'view' => 'log' ) + ( $stats['failed'] ? array( 'status' => 'failed' ) : array() ) ) ),
				$stats['failed'] ? esc_html__( 'See the failed emails', 'atheer-smtp' ) : esc_html__( 'Open the email log', 'atheer-smtp' )
			);
			echo '</div>';
		}

		// Next steps.
		echo '<div class="atheer-smtp-tile"><h2 class="atheer-smtp-tile__label">' . esc_html__( 'Check your setup', 'atheer-smtp' ) . '</h2><ul class="atheer-smtp-tile__links">';
		printf( '<li><a href="%1$s">%2$s</a></li>', esc_url( $this->page_url( $scope, array( 'view' => 'test' ) ) ), esc_html__( 'Send a test email', 'atheer-smtp' ) );
		printf( '<li><a href="%1$s">%2$s</a></li>', esc_url( $this->page_url( $scope, array( 'view' => 'domain' ) ) ), esc_html__( 'Check your domain\'s DNS records', 'atheer-smtp' ) );
		if ( ! $this->alerts->channels( $status['settings'] ) ) {
			printf( '<li><a href="%1$s">%2$s</a></li>', esc_url( '#atheer-smtp-section-alerts' ), esc_html__( 'Turn on failure alerts', 'atheer-smtp' ) );
		}
		echo '</ul></div>';

		echo '</div>';
	}

	/**
	 * Mailer radio buttons.
	 *
	 * @param array  $field   Mailer field definition.
	 * @param string $current Current mailer.
	 */
	public function mailer_radios( array $field, $current ) {
		$constant = $this->options->is_constant( 'mailer' );
		echo '<fieldset class="atheer-smtp-mailers"><legend class="screen-reader-text">' . esc_html__( 'Mailer', 'atheer-smtp' ) . '</legend>';
		foreach ( $field['choices'] as $slug => $label ) {
			$provider = $this->registry->get( (string) $slug );
			printf(
				'<label class="atheer-smtp-mailer"><input type="radio" name="atheer_smtp[mailer]" value="%1$s"%2$s%3$s> <strong>%4$s</strong>%5$s</label>',
				esc_attr( $slug ),
				checked( $current, (string) $slug, false ),
				$constant ? ' disabled' : '',
				esc_html( $label ),
				$provider ? '<span class="description">' . esc_html( $provider->description() ) . '</span>' : ''
			);
		}
		echo '</fieldset>';
		if ( $constant ) {
			echo '<p class="description">' . esc_html__( 'The mailer is set by the ATHEER_SMTP_MAILER constant in wp-config.php.', 'atheer-smtp' ) . '</p>';
		}
	}

	/**
	 * Test email view.
	 *
	 * @param string $scope Scope.
	 */
	private function render_test( $scope ) {
		$this->test_result();

		$settings = $this->options->get_all( $scope );
		if ( empty( $settings['mailer'] ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'No mailer is chosen yet, so the test will use PHP mail().', 'atheer-smtp' ) . '</p></div>';
		}

		echo '<h2>' . esc_html__( 'Send a test email', 'atheer-smtp' ) . '</h2>';
		echo '<p>' . esc_html__( 'Sends a short email through your saved settings, so you can see that it arrives.', 'atheer-smtp' ) . '</p>';
		$this->test_form( $scope, false );

		echo '<hr><h2>' . esc_html__( 'Test your alerts', 'atheer-smtp' ) . '</h2>';
		$this->alert_test_result();
		$channels = $this->alerts->channels( $settings );
		if ( ! $channels ) {
			printf(
				'<p>%1$s <a href="%2$s">%3$s</a></p>',
				esc_html__( 'No alerts are set up yet.', 'atheer-smtp' ),
				esc_url( $this->page_url( $scope ) ),
				esc_html__( 'Set them up in Settings.', 'atheer-smtp' )
			);
			return;
		}
		echo '<p>' . esc_html(
			sprintf(
				/* translators: %s: comma-separated list such as "Email, Slack". */
				__( 'Sends a test alert to: %s.', 'atheer-smtp' ),
				implode( ', ', $channels )
			)
		) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="atheer-smtp-busy-form" data-busy="' . esc_attr__( 'Sending…', 'atheer-smtp' ) . '">';
		$this->form_hidden( 'atheer_smtp_test_alert', $scope );
		submit_button( __( 'Send test alert', 'atheer-smtp' ), 'secondary' );
		echo '</form>';
	}

	/**
	 * Send a test alert to every configured channel.
	 */
	public function handle_test_alert() {
		check_admin_referer( 'atheer_smtp_test_alert' );

		$scope = isset( $_POST['scope'] ) && Options::SCOPE_NETWORK === $_POST['scope'] ? Options::SCOPE_NETWORK : Options::SCOPE_SITE;
		if ( ! $this->can_edit( $scope ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to send test alerts.', 'atheer-smtp' ), 403 );
		}

		$results = $this->alerts->send_test( $this->options->get_all( $scope ) );
		set_transient( 'atheer_smtp_alert_test_' . get_current_user_id(), $results, 10 * MINUTE_IN_SECONDS );

		wp_safe_redirect(
			$this->page_url(
				$scope,
				array(
					'view'         => 'test',
					'alert_tested' => 1,
				)
			)
		);
		exit;
	}

	/**
	 * Show the result of the last test alert, once.
	 */
	private function alert_test_result() {
		// Read-only flag set by our own redirect.
		if ( ! isset( $_GET['alert_tested'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$key     = 'atheer_smtp_alert_test_' . get_current_user_id();
		$results = get_transient( $key );
		delete_transient( $key );
		if ( ! is_array( $results ) ) {
			return;
		}
		foreach ( $results as $label => $result ) {
			if ( true === $result ) {
				/* translators: %s: channel name such as Slack. */
				$message = sprintf( __( '%s: test alert sent.', 'atheer-smtp' ), $label );
				$class   = 'success';
			} else {
				/* translators: 1: channel name such as Slack, 2: error message. */
				$message = sprintf( __( '%1$s: %2$s', 'atheer-smtp' ), $label, $result );
				$class   = 'error';
			}
			printf( '<div class="notice notice-%1$s inline"><p>%2$s</p></div>', esc_attr( $class ), esc_html( $message ) );
		}
	}

	/**
	 * The test email form.
	 *
	 * @param string $scope  Scope.
	 * @param bool   $wizard Whether it is shown inside the wizard.
	 */
	public function test_form( $scope, $wizard ) {
		$user = wp_get_current_user();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="atheer-smtp-busy-form" data-busy="' . esc_attr__( 'Sending…', 'atheer-smtp' ) . '">';
		$this->form_hidden( 'atheer_smtp_test', $scope );
		if ( $wizard ) {
			echo '<input type="hidden" name="wizard" value="1">';
		}
		echo '<table class="form-table" role="presentation"><tbody>';
		printf(
			'<tr><th scope="row"><label for="atheer-smtp-test-to">%1$s</label></th><td><input type="email" class="regular-text" id="atheer-smtp-test-to" name="to" value="%2$s" required></td></tr>',
			esc_html__( 'Send to', 'atheer-smtp' ),
			esc_attr( $user->user_email )
		);
		printf(
			'<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="html" value="1" checked> %2$s</label></td></tr>',
			esc_html__( 'Format', 'atheer-smtp' ),
			esc_html__( 'Send as HTML', 'atheer-smtp' )
		);
		echo '</tbody></table>';
		submit_button( __( 'Send test email', 'atheer-smtp' ) );
		echo '</form>';
	}

	/**
	 * Show the result of the last test email, once.
	 *
	 * @return bool|null True on success, false on failure, null when there is no result.
	 */
	public function test_result() {
		// Read-only flag set by our own redirect after a test.
		if ( ! isset( $_GET['tested'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return null;
		}
		$key    = 'atheer_smtp_test_' . get_current_user_id();
		$result = get_transient( $key );
		delete_transient( $key );
		if ( ! is_array( $result ) ) {
			return null;
		}

		if ( $result['success'] ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html(
				sprintf(
					/* translators: %s: email address. */
					__( 'Test email sent to %s. Check that inbox, and the spam folder too.', 'atheer-smtp' ),
					$result['to']
				)
			) . '</p></div>';
		} else {
			echo '<div class="notice notice-error inline atheer-smtp-test-failed"><p><strong>' . esc_html__( 'The test email was not sent.', 'atheer-smtp' ) . '</strong></p><p>' . esc_html( $result['error'] ) . '</p>';
			echo '<p>' . esc_html__( 'Things to check:', 'atheer-smtp' ) . '</p><ul>';
			echo '<li>' . esc_html__( 'The username and password, or the API key, are correct, and the key is allowed to send email.', 'atheer-smtp' ) . '</li>';
			echo '<li>' . esc_html__( 'The From email uses a domain or sender address you verified with your provider.', 'atheer-smtp' ) . '</li>';
			echo '<li>' . esc_html__( 'For SMTP, the port matches the encryption: 587 with TLS, or 465 with SSL. Some hosts block these ports; your host can tell you.', 'atheer-smtp' ) . '</li>';
			echo '</ul></div>';
		}

		if ( ! empty( $result['log'] ) ) {
			echo '<details class="atheer-smtp-log"' . ( $result['success'] ? '' : ' open' ) . '><summary>' . esc_html__( 'SMTP conversation (passwords hidden)', 'atheer-smtp' ) . '</summary><pre>' . esc_html( implode( "\n", $result['log'] ) ) . '</pre></details>';
		}

		return (bool) $result['success'];
	}
}
