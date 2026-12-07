<?php
/**
 * Domain check tab.
 *
 * @package Atheer_SMTP
 */

namespace Atheer_SMTP\Admin;

use Atheer_SMTP\Domain_Checker;
use Atheer_SMTP\Options;
use Atheer_SMTP\Providers\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Shows the SPF, DKIM, DMARC and MX checks for the From domain.
 */
class Domain_Page {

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
	 * Print the tab.
	 *
	 * @param string $scope Scope.
	 */
	public function render( $scope ) {
		$settings = $this->options->get_all( $scope );
		$provider = $this->registry->get( (string) $settings['mailer'] );
		$from     = (string) $settings['from_email'];
		$domain   = false !== strpos( $from, '@' ) ? substr( strrchr( $from, '@' ), 1 ) : '';

		if ( '' === $domain ) {
			printf(
				'<div class="notice notice-warning inline"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
				esc_html__( 'Set a From email first: the check looks at the domain in that address.', 'atheer-smtp' ),
				esc_url( $this->admin->page_url( $scope ) ),
				esc_html__( 'Go to settings', 'atheer-smtp' )
			);
			return;
		}

		// Read-only parameters for the lookup; nothing is saved.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$selector = isset( $_GET['selector'] ) ? strtolower( (string) preg_replace( '/[^A-Za-z0-9._-]/', '', sanitize_text_field( wp_unslash( $_GET['selector'] ) ) ) ) : '';
		$refresh  = isset( $_GET['refresh'] );
		// phpcs:enable

		$cache_key = 'atheer_smtp_dns_' . md5( $domain . '|' . $selector . '|' . $settings['mailer'] . '|' . ( isset( $settings['mailgun_domain'] ) ? $settings['mailgun_domain'] : '' ) );
		$results   = $refresh ? false : get_transient( $cache_key );
		if ( ! is_array( $results ) ) {
			$results = ( new Domain_Checker() )->check( $domain, $provider, $settings, $selector );
			set_transient( $cache_key, $results, 5 * MINUTE_IN_SECONDS );
		}

		echo '<p>' . esc_html(
			sprintf(
				/* translators: %s: domain name. */
				__( 'These DNS records decide whether inboxes trust email from %s. Changes to DNS can take a few hours to show up.', 'atheer-smtp' ),
				$domain
			)
		) . '</p>';

		$tally = array(
			Domain_Checker::PASS => 0,
			Domain_Checker::WARN => 0,
			Domain_Checker::FAIL => 0,
		);
		foreach ( $results as $result ) {
			if ( isset( $tally[ $result['status'] ] ) ) {
				++$tally[ $result['status'] ];
			}
		}
		if ( $tally[ Domain_Checker::FAIL ] ) {
			$summary_class = 'error';
		} elseif ( $tally[ Domain_Checker::WARN ] ) {
			$summary_class = 'warning';
		} else {
			$summary_class = 'success';
		}
		echo '<div class="notice notice-' . esc_attr( $summary_class ) . ' inline atheer-smtp-dns-summary"><p>' . esc_html(
			sprintf(
				/* translators: 1: number of checks that passed, 2: number that need attention, 3: number with problems. */
				__( 'OK: %1$d. Needs attention: %2$d. Problems: %3$d.', 'atheer-smtp' ),
				$tally[ Domain_Checker::PASS ],
				$tally[ Domain_Checker::WARN ],
				$tally[ Domain_Checker::FAIL ]
			)
		) . ( 'success' === $summary_class ? ' ' . esc_html__( 'Your domain is set up well for sending.', 'atheer-smtp' ) : ' ' . esc_html__( 'Each row below says how to fix it.', 'atheer-smtp' ) ) . '</p></div>';

		echo '<table class="widefat striped atheer-smtp-dns"><tbody>';
		foreach ( $results as $result ) {
			echo '<tr><td class="atheer-smtp-dns-status">' . wp_kses_post( self::badge( $result['status'] ) ) . '</td><td>';
			echo '<strong>' . esc_html( $result['label'] ) . '</strong>';
			echo '<p>' . esc_html( $result['message'] ) . '</p>';
			if ( '' !== $result['record'] ) {
				echo '<p class="description">' . esc_html__( 'Current record:', 'atheer-smtp' ) . '</p><pre>' . esc_html( $result['record'] ) . '</pre>';
			}
			if ( '' !== $result['fix'] ) {
				echo '<p class="atheer-smtp-dns-fix"><strong>' . esc_html__( 'How to fix:', 'atheer-smtp' ) . '</strong> ' . esc_html( $result['fix'] ) . '</p>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';

		$action = Options::SCOPE_NETWORK === $scope ? network_admin_url( 'settings.php' ) : admin_url( 'options-general.php' );
		echo '<form method="get" action="' . esc_url( $action ) . '" class="atheer-smtp-dns-form">';
		echo '<input type="hidden" name="page" value="' . esc_attr( Admin::PAGE ) . '">';
		echo '<input type="hidden" name="view" value="domain">';
		echo '<input type="hidden" name="refresh" value="1">';
		printf(
			'<p><label for="atheer-smtp-selector">%1$s</label> <input type="text" id="atheer-smtp-selector" name="selector" value="%2$s" placeholder="%3$s"> ',
			esc_html__( 'DKIM selector (optional)', 'atheer-smtp' ),
			esc_attr( $selector ),
			esc_attr__( 'for example: s1', 'atheer-smtp' )
		);
		submit_button( __( 'Check again', 'atheer-smtp' ), 'secondary', '', false );
		echo '</p></form>';
	}

	/**
	 * Status label.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	public static function badge( $status ) {
		$labels = array(
			Domain_Checker::PASS => __( 'OK', 'atheer-smtp' ),
			Domain_Checker::WARN => __( 'Needs attention', 'atheer-smtp' ),
			Domain_Checker::FAIL => __( 'Problem', 'atheer-smtp' ),
			Domain_Checker::INFO => __( 'Info', 'atheer-smtp' ),
		);
		$label  = isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
		return sprintf( '<span class="atheer-smtp-badge is-dns-%1$s">%2$s</span>', esc_attr( $status ), esc_html( $label ) );
	}
}
