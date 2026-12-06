<?php
/**
 * Email log.
 *
 * @package Atheer_SMTP
 */

namespace Atheer_SMTP;

defined( 'ABSPATH' ) || exit;

/**
 * Records every email WordPress sends, or fails to send, in a custom table.
 *
 * Each site in a Multisite network has its own table. Security tokens in
 * links (password resets, account activation) are masked before saving.
 */
class Logger {

	const DB_VERSION        = '1';
	const DB_VERSION_OPTION = 'atheer_smtp_db_version';
	const CLEANUP_HOOK      = 'atheer_smtp_log_cleanup';
	const HIDDEN            = '[hidden]';

	const STATUS_SENT   = 'sent';
	const STATUS_FAILED = 'failed';

	/**
	 * Settings.
	 *
	 * @var Options
	 */
	private $options;

	/**
	 * ID of the entry being resent, so its row is updated instead of a new one added.
	 *
	 * @var int
	 */
	private $resending = 0;

	/**
	 * The arguments of the wp_mail() call in progress.
	 *
	 * The data WordPress passes to wp_mail_succeeded and wp_mail_failed no
	 * longer holds the Cc, Bcc, From or Content-Type headers, so the original
	 * arguments are kept here.
	 *
	 * @var array|null
	 */
	private $pending = null;

	/**
	 * Constructor.
	 *
	 * @param Options $options Settings.
	 */
	public function __construct( Options $options ) {
		$this->options = $options;
	}

	/**
	 * Register hooks.
	 */
	public function register() {
		add_filter( 'wp_mail', array( $this, 'remember' ), PHP_INT_MAX );
		add_action( 'wp_mail_succeeded', array( $this, 'on_success' ) );
		add_action( 'wp_mail_failed', array( $this, 'on_failure' ) );
		add_action( 'init', array( $this, 'schedule_cleanup' ) );
		add_action( self::CLEANUP_HOOK, array( $this, 'cleanup' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_eraser' ) );
	}

	/**
	 * Log table name for the current site.
	 *
	 * @return string
	 */
	public function table() {
		global $wpdb;
		return $wpdb->prefix . 'atheer_smtp_log';
	}

	/**
	 * Create or update the table for the current site when needed.
	 */
	public function maybe_install() {
		if ( self::DB_VERSION === get_option( self::DB_VERSION_OPTION ) ) {
			return;
		}

		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = $this->table();
		$charset = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				status varchar(20) NOT NULL DEFAULT '',
				mailer varchar(40) NOT NULL DEFAULT '',
				from_email varchar(255) NOT NULL DEFAULT '',
				recipients text NOT NULL,
				subject text NOT NULL,
				headers longtext NOT NULL,
				body longtext NULL,
				attachments text NOT NULL,
				error text NOT NULL,
				attempts smallint(5) unsigned NOT NULL DEFAULT 1,
				PRIMARY KEY  (id),
				KEY created_at (created_at),
				KEY status (status)
			) {$charset};"
		);

		update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
	}

	/**
	 * Whether logging is switched on.
	 *
	 * @return bool
	 */
	public function enabled() {
		return (bool) $this->options->get( 'log_enabled' );
	}

	/**
	 * Keep the final wp_mail() arguments, after every other filter has run.
	 *
	 * @param array $atts to, subject, message, headers, attachments.
	 * @return array Unchanged.
	 */
	public function remember( $atts ) {
		$this->pending = is_array( $atts ) ? $atts : null;
		return $atts;
	}

	/**
	 * Arguments to log: the remembered ones, else what WordPress passed.
	 *
	 * @param array $mail_data Data passed to the success or failure hook.
	 * @return array
	 */
	private function take_pending( array $mail_data ) {
		$data          = null !== $this->pending ? $this->pending : $mail_data;
		$this->pending = null;
		return $data;
	}

	/**
	 * Log a sent email.
	 *
	 * @param array $mail_data Data from wp_mail(): to, subject, message, headers, attachments.
	 */
	public function on_success( $mail_data ) {
		$this->record( $this->take_pending( (array) $mail_data ), self::STATUS_SENT, '' );
	}

	/**
	 * Log a failed email.
	 *
	 * @param \WP_Error $error Error from wp_mail(), with the mail data attached.
	 */
	public function on_failure( $error ) {
		if ( ! is_wp_error( $error ) ) {
			return;
		}
		$this->record( $this->take_pending( (array) $error->get_error_data() ), self::STATUS_FAILED, $error->get_error_message() );
	}

	/**
	 * Save a log entry, or update the one being resent.
	 *
	 * @param array  $mail_data Data from wp_mail().
	 * @param string $status    Status.
	 * @param string $error     Error message.
	 * @return int Entry ID, or 0 when nothing was logged.
	 */
	public function record( array $mail_data, $status, $error ) {
		if ( ! $this->enabled() ) {
			return 0;
		}

		global $wpdb, $phpmailer;
		$this->maybe_install();

		$now   = current_time( 'mysql', true );
		$table = $this->table();

		$mailer = (string) $this->options->get( 'mailer' );
		if ( $phpmailer instanceof PHPMailer_Bridge && '' !== $phpmailer->atheer_used ) {
			$mailer = $phpmailer->atheer_used;
		}

		if ( $this->resending ) {
			$id = $this->resending;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom log table; nothing to cache.
			$wpdb->query(
				$wpdb->prepare(
					'UPDATE %i SET status = %s, error = %s, mailer = %s, attempts = attempts + 1, updated_at = %s WHERE id = %d', // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnsupportedIdentifierPlaceholder -- %i needs WordPress 6.2, our minimum.
					$table,
					$status,
					(string) $error,
					$mailer,
					$now,
					$id
				)
			);
			$this->logged( $id, $status, $error, $mail_data, true );
			return $id;
		}

		$entry = $this->prepare_entry( $mail_data );

		$from = '';
		if ( is_object( $phpmailer ) && isset( $phpmailer->From ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
			$from = (string) $phpmailer->From; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom log table.
		$wpdb->insert(
			$table,
			array(
				'created_at'  => $now,
				'updated_at'  => $now,
				'status'      => $status,
				'mailer'      => $mailer,
				'from_email'  => $from,
				'recipients'  => wp_json_encode( $entry['recipients'] ),
				'subject'     => $entry['subject'],
				'headers'     => wp_json_encode( $entry['headers'] ),
				'body'        => $this->options->get( 'log_store_body' ) ? $entry['body'] : null,
				'attachments' => wp_json_encode( $entry['attachments'] ),
				'error'       => (string) $error,
				'attempts'    => 1,
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d' )
		);

		$id = (int) $wpdb->insert_id;
		$this->logged( $id, $status, $error, $mail_data, false );
		return $id;
	}

	/**
	 * Tell other parts (retries, alerts) that an email was logged.
	 *
	 * @param int    $id        Entry ID.
	 * @param string $status    Status.
	 * @param string $error     Error message.
	 * @param array  $mail_data wp_mail() arguments.
	 * @param bool   $is_resend Whether this was a resend of an existing entry.
	 */
	private function logged( $id, $status, $error, array $mail_data, $is_resend ) {
		/**
		 * Fires after an email is logged.
		 *
		 * @param int    $id        Log entry ID.
		 * @param string $status    sent or failed.
		 * @param string $error     Error message, empty when sent.
		 * @param array  $mail_data wp_mail() arguments: to, subject, message, headers, attachments.
		 * @param bool   $is_resend Whether this was a resend of an existing entry.
		 */
		do_action( 'atheer_smtp_logged', (int) $id, $status, (string) $error, $mail_data, (bool) $is_resend );
	}

	/**
	 * Whether wp_mail() arguments carry a header, such as the alert marker.
	 *
	 * @param array  $mail_data wp_mail() arguments.
	 * @param string $name      Header name.
	 * @return bool
	 */
	public static function has_header( array $mail_data, $name ) {
		$headers = isset( $mail_data['headers'] ) ? $mail_data['headers'] : array();
		if ( ! is_array( $headers ) ) {
			$headers = preg_split( "/\r\n|\r|\n/", (string) $headers );
		}
		foreach ( $headers as $key => $value ) {
			$line = is_string( $key ) ? $key . ':' : (string) $value;
			if ( 0 === stripos( ltrim( $line ), $name . ':' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Count entries by status since a time, and the most common errors.
	 *
	 * @param int $since Unix time.
	 * @return array{sent: int, failed: int, errors: array<string, int>}
	 */
	public function stats_since( $since ) {
		global $wpdb;
		$this->maybe_install();

		$from = gmdate( 'Y-m-d H:i:s', (int) $since );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnsupportedIdentifierPlaceholder -- Custom log table.
		$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) AS total FROM %i WHERE created_at >= %s GROUP BY status', $this->table(), $from ) );
		$errors = $wpdb->get_results( $wpdb->prepare( 'SELECT error, COUNT(*) AS total FROM %i WHERE created_at >= %s AND status = %s GROUP BY error ORDER BY total DESC LIMIT 3', $this->table(), $from, self::STATUS_FAILED ) );
		// phpcs:enable

		$stats = array(
			'sent'   => 0,
			'failed' => 0,
			'errors' => array(),
		);
		foreach ( (array) $rows as $row ) {
			if ( isset( $stats[ $row->status ] ) ) {
				$stats[ $row->status ] = (int) $row->total;
			}
		}
		foreach ( (array) $errors as $row ) {
			$stats['errors'][ (string) $row->error ] = (int) $row->total;
		}
		return $stats;
	}

	/**
	 * Turn wp_mail() data into what is stored.
	 *
	 * @param array $mail_data Data from wp_mail().
	 * @return array{recipients: array, subject: string, headers: string[], body: string, attachments: string[]}
	 */
	public function prepare_entry( array $mail_data ) {
		$headers = isset( $mail_data['headers'] ) ? $mail_data['headers'] : array();
		if ( ! is_array( $headers ) ) {
			$headers = preg_split( "/\r\n|\r|\n/", (string) $headers );
		}
		$lines = array();
		foreach ( $headers as $name => $value ) {
			// Accept both "Name: value" lines and name => value pairs.
			$lines[] = is_string( $name ) ? $name . ': ' . $value : (string) $value;
		}
		$headers = array_values( array_filter( array_map( 'trim', $lines ) ) );

		$to = isset( $mail_data['to'] ) ? $mail_data['to'] : array();
		if ( ! is_array( $to ) ) {
			$to = explode( ',', (string) $to );
		}

		$recipients = array(
			'to'  => $this->clean_addresses( $to ),
			'cc'  => array(),
			'bcc' => array(),
		);
		foreach ( $headers as $header ) {
			if ( preg_match( '/^(cc|bcc)\s*:(.*)$/i', $header, $m ) ) {
				$recipients[ strtolower( $m[1] ) ] = array_merge( $recipients[ strtolower( $m[1] ) ], $this->clean_addresses( explode( ',', $m[2] ) ) );
			}
		}

		$attachments = isset( $mail_data['attachments'] ) ? (array) $mail_data['attachments'] : array();

		return array(
			'recipients'  => $recipients,
			'subject'     => self::mask( isset( $mail_data['subject'] ) ? (string) $mail_data['subject'] : '' ),
			'headers'     => $headers,
			'body'        => self::mask( isset( $mail_data['message'] ) ? (string) $mail_data['message'] : '' ),
			'attachments' => array_values( array_map( 'strval', $attachments ) ),
		);
	}

	/**
	 * Trim a list of addresses and drop empty ones.
	 *
	 * @param array $addresses Addresses, possibly "Name <email>".
	 * @return string[]
	 */
	private function clean_addresses( array $addresses ) {
		return array_values( array_filter( array_map( 'trim', array_map( 'strval', $addresses ) ) ) );
	}

	/**
	 * Hide security tokens in links, such as password reset keys.
	 *
	 * @param string $text Text or HTML.
	 * @return string
	 */
	public static function mask( $text ) {
		$text = (string) preg_replace( '/([?&](?:amp;)?(?:key|confirm_key|token|reset_token|activation_key|auth|pass|password)=)[^&\s"\'<>]+/i', '$1' . self::HIDDEN, $text );

		/**
		 * Filters email text before it is saved to the log, to hide more sensitive data.
		 *
		 * @param string $text Masked text.
		 */
		return (string) apply_filters( 'atheer_smtp_log_mask', $text );
	}

	/**
	 * Find log entries.
	 *
	 * @param array $args status, search, orderby (created_at|status|subject), order, per_page, page.
	 * @return array{items: object[], total: int}
	 */
	public function query( array $args ) {
		global $wpdb;
		$this->maybe_install();

		$args = wp_parse_args(
			$args,
			array(
				'status'   => '',
				'search'   => '',
				'orderby'  => 'created_at',
				'order'    => 'DESC',
				'per_page' => 20,
				'page'     => 1,
			)
		);

		$status = in_array( $args['status'], array( self::STATUS_SENT, self::STATUS_FAILED ), true ) ? $args['status'] : '';
		$search = (string) $args['search'];
		$like   = '%' . $wpdb->esc_like( $search ) . '%';

		$orderby  = in_array( $args['orderby'], array( 'created_at', 'status', 'subject' ), true ) ? $args['orderby'] : 'created_at';
		$per_page = max( 1, min( 200, (int) $args['per_page'] ) );
		$offset   = ( max( 1, (int) $args['page'] ) - 1 ) * $per_page;

		$table = $this->table();

		// Empty status or search values switch their filter off, so the SQL itself never changes.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnsupportedIdentifierPlaceholder -- Our own table; %i needs WordPress 6.2, the minimum version.
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE ( %s = '' OR status = %s ) AND ( %s = '' OR subject LIKE %s OR recipients LIKE %s OR error LIKE %s )",
				$table,
				$status,
				$status,
				$search,
				$like,
				$like,
				$like
			)
		);
		if ( 'ASC' === strtoupper( $args['order'] ) ) {
			$items = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, created_at, status, mailer, recipients, subject, error, attempts FROM %i WHERE ( %s = '' OR status = %s ) AND ( %s = '' OR subject LIKE %s OR recipients LIKE %s OR error LIKE %s ) ORDER BY %i ASC, id ASC LIMIT %d OFFSET %d",
					$table,
					$status,
					$status,
					$search,
					$like,
					$like,
					$like,
					$orderby,
					$per_page,
					$offset
				)
			);
		} else {
			$items = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, created_at, status, mailer, recipients, subject, error, attempts FROM %i WHERE ( %s = '' OR status = %s ) AND ( %s = '' OR subject LIKE %s OR recipients LIKE %s OR error LIKE %s ) ORDER BY %i DESC, id DESC LIMIT %d OFFSET %d",
					$table,
					$status,
					$status,
					$search,
					$like,
					$like,
					$like,
					$orderby,
					$per_page,
					$offset
				)
			);
		}
		// phpcs:enable

		return array(
			'items' => is_array( $items ) ? $items : array(),
			'total' => $total,
		);
	}

	/**
	 * Count entries per status.
	 *
	 * @return array{all: int, sent: int, failed: int}
	 */
	public function counts() {
		global $wpdb;
		$this->maybe_install();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnsupportedIdentifierPlaceholder -- Custom log table.
		$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) AS total FROM %i GROUP BY status', $this->table() ) );
		$counts = array(
			'all'               => 0,
			self::STATUS_SENT   => 0,
			self::STATUS_FAILED => 0,
		);
		foreach ( (array) $rows as $row ) {
			if ( isset( $counts[ $row->status ] ) ) {
				$counts[ $row->status ] = (int) $row->total;
			}
			$counts['all'] += (int) $row->total;
		}
		return $counts;
	}

	/**
	 * One entry, with its JSON fields decoded.
	 *
	 * @param int $id Entry ID.
	 * @return object|null
	 */
	public function get( $id ) {
		global $wpdb;
		$this->maybe_install();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnsupportedIdentifierPlaceholder -- Custom log table.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $this->table(), $id ) );
		if ( ! $row ) {
			return null;
		}
		foreach ( array( 'recipients', 'headers', 'attachments' ) as $field ) {
			$decoded     = json_decode( (string) $row->$field, true );
			$row->$field = is_array( $decoded ) ? $decoded : array();
		}
		return $row;
	}

	/**
	 * Delete entries.
	 *
	 * @param int[] $ids Entry IDs.
	 * @return int Rows deleted.
	 */
	public function delete( array $ids ) {
		global $wpdb;
		$ids = array_filter( array_map( 'absint', $ids ) );
		if ( ! $ids ) {
			return 0;
		}
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnsupportedIdentifierPlaceholder -- Placeholders are built from the ID count.
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE id IN ({$placeholders})", array_merge( array( $this->table() ), $ids ) ) );
	}

	/**
	 * Delete every entry.
	 */
	public function delete_all() {
		global $wpdb;
		$this->maybe_install();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnsupportedIdentifierPlaceholder -- Emptying our own table.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $this->table() ) );
	}

	/**
	 * Send a logged email again.
	 *
	 * @param int $id Entry ID.
	 * @return bool|\WP_Error True when sent, false when sending failed, WP_Error when it cannot be resent.
	 */
	public function resend( $id ) {
		$entry = $this->get( $id );
		if ( ! $entry ) {
			return new \WP_Error( 'atheer_smtp_not_found', __( 'That log entry no longer exists.', 'atheer-smtp' ) );
		}
		if ( null === $entry->body ) {
			return new \WP_Error( 'atheer_smtp_no_body', __( 'This email cannot be resent because its content was not saved.', 'atheer-smtp' ) );
		}

		$to = isset( $entry->recipients['to'] ) ? $entry->recipients['to'] : array();
		if ( ! $to ) {
			return new \WP_Error( 'atheer_smtp_no_recipient', __( 'This email has no recipient to resend to.', 'atheer-smtp' ) );
		}

		$attachments = array_values( array_filter( $entry->attachments, 'is_readable' ) );

		$this->resending = (int) $id;
		$sent            = wp_mail( $to, $entry->subject, $entry->body, $entry->headers, $attachments );
		$this->resending = 0;

		return (bool) $sent;
	}

	/**
	 * Make sure the daily cleanup is scheduled.
	 */
	public function schedule_cleanup() {
		if ( ! wp_next_scheduled( self::CLEANUP_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CLEANUP_HOOK );
		}
	}

	/**
	 * Delete entries older than the retention period, in batches.
	 *
	 * @return int Rows deleted.
	 */
	public function cleanup() {
		$days = (int) $this->options->get( 'log_retention_days' );
		if ( $days <= 0 ) {
			return 0;
		}

		global $wpdb;
		$this->maybe_install();

		$cutoff  = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$deleted = 0;

		for ( $i = 0; $i < 50; $i++ ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnsupportedIdentifierPlaceholder -- Custom log table.
			$rows     = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s LIMIT 1000', $this->table(), $cutoff ) );
			$deleted += $rows;
			if ( $rows < 1000 ) {
				break;
			}
		}

		return $deleted;
	}

	/**
	 * Register the personal data exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public function register_exporter( $exporters ) {
		$exporters['atheer-smtp'] = array(
			'exporter_friendly_name' => __( 'Atheer SMTP email log', 'atheer-smtp' ),
			'callback'               => array( $this, 'export_personal_data' ),
		);
		return $exporters;
	}

	/**
	 * Register the personal data eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public function register_eraser( $erasers ) {
		$erasers['atheer-smtp'] = array(
			'eraser_friendly_name' => __( 'Atheer SMTP email log', 'atheer-smtp' ),
			'callback'             => array( $this, 'erase_personal_data' ),
		);
		return $erasers;
	}

	/**
	 * Log entries sent to an email address, for the privacy tools.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page, from 1.
	 * @return array{ids: int[], done: bool}
	 */
	private function entries_for_email( $email, $page ) {
		global $wpdb;
		$this->maybe_install();

		$per_page = 100;
		$like     = '%' . $wpdb->esc_like( '"' . $email . '"' ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnsupportedIdentifierPlaceholder -- Custom log table.
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE recipients LIKE %s ORDER BY id LIMIT %d OFFSET %d', $this->table(), $like, $per_page, ( max( 1, (int) $page ) - 1 ) * $per_page ) );

		return array(
			'ids'  => array_map( 'intval', (array) $ids ),
			'done' => count( (array) $ids ) < $per_page,
		);
	}

	/**
	 * Export log entries for an email address.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page.
	 * @return array
	 */
	public function export_personal_data( $email, $page = 1 ) {
		$found = $this->entries_for_email( $email, $page );
		$data  = array();

		foreach ( $found['ids'] as $id ) {
			$entry = $this->get( $id );
			if ( ! $entry ) {
				continue;
			}
			$data[] = array(
				'group_id'    => 'atheer-smtp-log',
				'group_label' => __( 'Emails sent', 'atheer-smtp' ),
				'item_id'     => 'atheer-smtp-log-' . $id,
				'data'        => array(
					array(
						'name'  => __( 'Date (UTC)', 'atheer-smtp' ),
						'value' => $entry->created_at,
					),
					array(
						'name'  => __( 'Subject', 'atheer-smtp' ),
						'value' => $entry->subject,
					),
					array(
						'name'  => __( 'Status', 'atheer-smtp' ),
						'value' => $entry->status,
					),
				),
			);
		}

		return array(
			'data' => $data,
			'done' => $found['done'],
		);
	}

	/**
	 * Erase log entries for an email address.
	 *
	 * Always reads page 1, because the matching rows are deleted as it goes.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page (ignored).
	 * @return array
	 */
	public function erase_personal_data( $email, $page = 1 ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Signature set by WordPress.
		$found   = $this->entries_for_email( $email, 1 );
		$removed = $this->delete( $found['ids'] );

		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => $found['done'],
		);
	}
}
