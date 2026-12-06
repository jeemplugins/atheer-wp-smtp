<?php
/**
 * Email log tab.
 *
 * @package Atheer_SMTP
 */

namespace Atheer_SMTP\Admin;

use Atheer_SMTP\Logger;
use Atheer_SMTP\Options;
use Atheer_SMTP\Providers\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Lists logged emails, shows one email, and handles resend and delete.
 */
class Log_Page {

	/**
	 * Log.
	 *
	 * @var Logger
	 */
	private $logger;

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
	 * @param Logger   $logger   Log.
	 * @param Registry $registry Providers.
	 * @param Admin    $admin    Admin screens.
	 */
	public function __construct( Logger $logger, Registry $registry, Admin $admin ) {
		$this->logger   = $logger;
		$this->registry = $registry;
		$this->admin    = $admin;
	}

	/**
	 * Capability needed to see and manage the log.
	 *
	 * @return string
	 */
	public static function capability() {
		/**
		 * Filters the capability needed to view and manage the email log.
		 *
		 * @param string $capability Capability. Default manage_options.
		 */
		return (string) apply_filters( 'atheer_smtp_log_capability', 'manage_options' );
	}

	/**
	 * URL of the log tab.
	 *
	 * @param array $args Extra query arguments.
	 * @return string
	 */
	private function url( array $args = array() ) {
		return $this->admin->page_url( Options::SCOPE_SITE, array_merge( array( 'view' => 'log' ), $args ) );
	}

	/**
	 * Handle resend and delete (single, bulk and all).
	 */
	public function handle_action() {
		check_admin_referer( 'atheer_smtp_log' );
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage the email log.', 'atheer-smtp' ), 403 );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Nonce checked above; links use GET, the bulk form uses POST.
		$action = isset( $_REQUEST['log_action'] ) ? sanitize_key( wp_unslash( $_REQUEST['log_action'] ) ) : '';
		$ids    = isset( $_REQUEST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_REQUEST['ids'] ) ) : array();
		// phpcs:enable

		$args = array();
		switch ( $action ) {
			case 'resend':
				$id     = $ids ? (int) $ids[0] : 0;
				$result = $this->logger->resend( $id );
				if ( is_wp_error( $result ) ) {
					$args['log_notice'] = $result->get_error_code();
				} else {
					$args['log_notice'] = $result ? 'resent' : 'resend_failed';
				}
				$args['entry'] = $id;
				break;

			case 'delete':
				$args['log_notice'] = 'deleted';
				$args['count']      = $this->logger->delete( $ids );
				break;

			case 'delete_all':
				$this->logger->delete_all();
				$args['log_notice'] = 'deleted_all';
				break;
		}

		wp_safe_redirect( $this->url( $args ) );
		exit;
	}

	/**
	 * Handle the list's bulk Delete, which posts back to the log page itself.
	 *
	 * Runs on the page's load hook, before any output.
	 */
	public function handle_bulk() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only checks whether this is a bulk request; the nonce is verified next.
		if ( empty( $_POST['ids'] ) ) {
			return;
		}
		check_admin_referer( 'bulk-emails' );
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage the email log.', 'atheer-smtp' ), 403 );
		}

		$action = '-1';
		foreach ( array( 'action', 'action2' ) as $field ) {
			if ( isset( $_POST[ $field ] ) && '-1' !== $_POST[ $field ] ) {
				$action = sanitize_key( wp_unslash( $_POST[ $field ] ) );
				break;
			}
		}
		if ( 'delete' !== $action ) {
			return;
		}

		$ids     = array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) );
		$deleted = $this->logger->delete( $ids );

		wp_safe_redirect(
			$this->url(
				array(
					'log_notice' => 'deleted',
					'count'      => $deleted,
				)
			)
		);
		exit;
	}

	/**
	 * Print the tab.
	 */
	public function render() {
		$this->notice();

		// Read-only navigation parameter.
		$entry_id = isset( $_GET['entry'] ) ? absint( $_GET['entry'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $entry_id ) {
			$entry = $this->logger->get( $entry_id );
			if ( $entry ) {
				$this->render_entry( $entry );
				return;
			}
		}

		$this->render_list();
	}

	/**
	 * Result notices after an action.
	 */
	private function notice() {
		// Read-only flags set by our own redirect.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$notice = isset( $_GET['log_notice'] ) ? sanitize_key( wp_unslash( $_GET['log_notice'] ) ) : '';
		$count  = isset( $_GET['count'] ) ? absint( $_GET['count'] ) : 0;
		// phpcs:enable

		$messages = array(
			'resent'                   => array( 'success', __( 'The email was sent again.', 'atheer-smtp' ) ),
			'resend_failed'            => array( 'error', __( 'The email could not be sent again. The error is shown below.', 'atheer-smtp' ) ),
			'atheer_smtp_no_body'      => array( 'error', __( 'This email cannot be resent because its content was not saved.', 'atheer-smtp' ) ),
			'atheer_smtp_not_found'    => array( 'error', __( 'That log entry no longer exists.', 'atheer-smtp' ) ),
			'atheer_smtp_no_recipient' => array( 'error', __( 'This email has no recipient to resend to.', 'atheer-smtp' ) ),
			/* translators: %d: number of log entries. */
			'deleted'                  => array( 'success', sprintf( _n( '%d log entry deleted.', '%d log entries deleted.', $count, 'atheer-smtp' ), $count ) ),
			'deleted_all'              => array( 'success', __( 'The email log was emptied.', 'atheer-smtp' ) ),
		);

		if ( isset( $messages[ $notice ] ) ) {
			printf(
				'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
				esc_attr( $messages[ $notice ][0] ),
				esc_html( $messages[ $notice ][1] )
			);
		}
	}

	/**
	 * The list of emails.
	 */
	private function render_list() {
		if ( ! $this->logger->enabled() ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The email log is switched off, so new emails are not being recorded.', 'atheer-smtp' ) . '</p></div>';
		}

		$table = new Log_Table( $this->logger, $this->registry, $this->admin );
		$table->prepare_items();

		$table->views();

		// Search uses GET so results can be bookmarked.
		echo '<form method="get" action="' . esc_url( admin_url( 'options-general.php' ) ) . '">';
		echo '<input type="hidden" name="page" value="' . esc_attr( Admin::PAGE ) . '">';
		echo '<input type="hidden" name="view" value="log">';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter, passed through.
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		if ( '' !== $status ) {
			echo '<input type="hidden" name="status" value="' . esc_attr( $status ) . '">';
		}
		$table->search_box( __( 'Search emails', 'atheer-smtp' ), 'atheer-smtp-log' );
		echo '</form>';

		// Bulk actions post back here and are handled by handle_bulk(); the table adds its own nonce.
		echo '<form method="post" action="' . esc_url( $this->url() ) . '" class="atheer-smtp-log-form">';
		$table->display();
		echo '</form>';

		$counts = $this->logger->counts();
		if ( $counts['all'] > 0 ) {
			$url = wp_nonce_url(
				add_query_arg(
					array(
						'action'     => 'atheer_smtp_log',
						'log_action' => 'delete_all',
					),
					admin_url( 'admin-post.php' )
				),
				'atheer_smtp_log'
			);
			printf(
				'<p><a href="%1$s" class="button atheer-smtp-confirm" data-confirm="%2$s">%3$s</a></p>',
				esc_url( $url ),
				esc_attr__( 'Delete every entry in the email log? This cannot be undone.', 'atheer-smtp' ),
				esc_html__( 'Empty the log', 'atheer-smtp' )
			);
		}
	}

	/**
	 * One email.
	 *
	 * @param object $entry Entry from Logger::get().
	 */
	private function render_entry( $entry ) {
		printf( '<p><a href="%1$s">&larr; %2$s</a></p>', esc_url( $this->url() ), esc_html__( 'Back to the email log', 'atheer-smtp' ) );

		echo '<h2>' . esc_html( '' !== (string) $entry->subject ? $entry->subject : __( '(no subject)', 'atheer-smtp' ) ) . '</h2>';

		$provider = $this->registry->get( (string) $entry->mailer );
		$rows     = array(
			__( 'Status', 'atheer-smtp' )   => Log_Table::status_badge( (string) $entry->status ),
			__( 'Date', 'atheer-smtp' )     => esc_html( Log_Table::local_date( (string) $entry->created_at ) ),
			__( 'Mailer', 'atheer-smtp' )   => esc_html( $provider ? $provider->label() : __( 'PHP mail', 'atheer-smtp' ) ),
			__( 'From', 'atheer-smtp' )     => esc_html( (string) $entry->from_email ),
			__( 'To', 'atheer-smtp' )       => esc_html( implode( ', ', (array) ( isset( $entry->recipients['to'] ) ? $entry->recipients['to'] : array() ) ) ),
			__( 'CC', 'atheer-smtp' )       => esc_html( implode( ', ', (array) ( isset( $entry->recipients['cc'] ) ? $entry->recipients['cc'] : array() ) ) ),
			__( 'BCC', 'atheer-smtp' )      => esc_html( implode( ', ', (array) ( isset( $entry->recipients['bcc'] ) ? $entry->recipients['bcc'] : array() ) ) ),
			__( 'Attempts', 'atheer-smtp' ) => esc_html( number_format_i18n( (int) $entry->attempts ) ),
		);
		if ( (int) $entry->attempts > 1 ) {
			$rows[ __( 'Last attempt', 'atheer-smtp' ) ] = esc_html( Log_Table::local_date( (string) $entry->updated_at ) );
		}
		if ( Logger::STATUS_FAILED === $entry->status ) {
			$rows[ __( 'Error', 'atheer-smtp' ) ] = '<span class="atheer-smtp-error">' . esc_html( (string) $entry->error ) . '</span>';
		}
		if ( $entry->attachments ) {
			$items = array();
			foreach ( $entry->attachments as $path ) {
				$items[] = esc_html( wp_basename( (string) $path ) ) . ( is_readable( (string) $path ) ? '' : ' <span class="description">' . esc_html__( '(file no longer exists)', 'atheer-smtp' ) . '</span>' );
			}
			$rows[ __( 'Attachments', 'atheer-smtp' ) ] = implode( '<br>', $items );
		}
		if ( $entry->headers ) {
			$rows[ __( 'Headers', 'atheer-smtp' ) ] = '<code>' . implode( '</code><br><code>', array_map( 'esc_html', $entry->headers ) ) . '</code>';
		}

		echo '<table class="widefat striped atheer-smtp-entry"><tbody>';
		foreach ( $rows as $label => $html ) {
			if ( '' === $html ) {
				continue;
			}
			// Each value is escaped where it is built above.
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . wp_kses_post( $html ) . '</td></tr>';
		}
		echo '</tbody></table>';

		echo '<div class="atheer-smtp-entry-actions">';
		if ( null !== $entry->body ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="atheer-smtp-busy-form" data-busy="' . esc_attr__( 'Sending…', 'atheer-smtp' ) . '">';
			echo '<input type="hidden" name="action" value="atheer_smtp_log">';
			echo '<input type="hidden" name="log_action" value="resend">';
			echo '<input type="hidden" name="ids[]" value="' . esc_attr( (string) (int) $entry->id ) . '">';
			wp_nonce_field( 'atheer_smtp_log' );
			submit_button( __( 'Resend this email', 'atheer-smtp' ), 'primary', 'submit', false );
			echo '</form>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="atheer-smtp-confirm-form" data-confirm="' . esc_attr__( 'Delete this log entry? This cannot be undone.', 'atheer-smtp' ) . '">';
		echo '<input type="hidden" name="action" value="atheer_smtp_log">';
		echo '<input type="hidden" name="log_action" value="delete">';
		echo '<input type="hidden" name="ids[]" value="' . esc_attr( (string) (int) $entry->id ) . '">';
		wp_nonce_field( 'atheer_smtp_log' );
		submit_button( __( 'Delete', 'atheer-smtp' ), 'delete', 'submit', false );
		echo '</form></div>';

		echo '<h3>' . esc_html__( 'Content', 'atheer-smtp' ) . '</h3>';
		if ( null === $entry->body ) {
			echo '<p class="description">' . esc_html__( 'The content of this email was not saved. You can turn this on in Settings, under Email log.', 'atheer-smtp' ) . '</p>';
			return;
		}

		if ( false !== strpos( (string) $entry->body, Logger::HIDDEN ) ) {
			echo '<p class="description">' . esc_html__( 'Security keys in links were hidden before saving. Resending this email sends those links without their keys, so they will not work.', 'atheer-smtp' ) . '</p>';
		}

		if ( $this->is_html( $entry ) ) {
			// sandbox="" blocks scripts, forms, plugins and access to this admin page.
			printf(
				'<iframe class="atheer-smtp-preview" sandbox="" referrerpolicy="no-referrer" title="%1$s" srcdoc="%2$s"></iframe>',
				esc_attr__( 'Email preview', 'atheer-smtp' ),
				esc_attr( (string) $entry->body )
			);
		} else {
			echo '<pre class="atheer-smtp-preview-text">' . esc_html( (string) $entry->body ) . '</pre>';
		}
	}

	/**
	 * Whether an email is HTML.
	 *
	 * @param object $entry Entry.
	 * @return bool
	 */
	private function is_html( $entry ) {
		foreach ( (array) $entry->headers as $header ) {
			if ( preg_match( '/^content-type\s*:\s*text\/html/i', (string) $header ) ) {
				return true;
			}
		}
		return (bool) preg_match( '/<(html|body|p|div|table|br)\b/i', (string) $entry->body );
	}
}
