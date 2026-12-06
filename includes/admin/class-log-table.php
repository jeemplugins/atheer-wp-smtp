<?php
/**
 * Email log list.
 *
 * @package Atheer_SMTP
 */

namespace Atheer_SMTP\Admin;

use Atheer_SMTP\Logger;
use Atheer_SMTP\Options;
use Atheer_SMTP\Providers\Registry;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * The table on the Email log tab.
 */
class Log_Table extends \WP_List_Table {

	/**
	 * Log.
	 *
	 * @var Logger
	 */
	private $logger;

	/**
	 * Providers, for mailer names.
	 *
	 * @var Registry
	 */
	private $registry;

	/**
	 * Admin screens, for URLs.
	 *
	 * @var Admin
	 */
	private $admin;

	/**
	 * Current status filter.
	 *
	 * @var string
	 */
	private $status = '';

	/**
	 * Constructor.
	 *
	 * @param Logger   $logger   Log.
	 * @param Registry $registry Providers.
	 * @param Admin    $admin    Admin screens.
	 */
	public function __construct( Logger $logger, Registry $registry, Admin $admin ) {
		parent::__construct(
			array(
				'singular' => 'email',
				'plural'   => 'emails',
				'ajax'     => false,
			)
		);
		$this->logger   = $logger;
		$this->registry = $registry;
		$this->admin    = $admin;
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
	 * Columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		return array(
			'cb'         => '<input type="checkbox">',
			'subject'    => __( 'Subject', 'atheer-smtp' ),
			'recipients' => __( 'To', 'atheer-smtp' ),
			'status'     => __( 'Status', 'atheer-smtp' ),
			'mailer'     => __( 'Mailer', 'atheer-smtp' ),
			'created_at' => __( 'Date', 'atheer-smtp' ),
		);
	}

	/**
	 * Sortable columns.
	 *
	 * @return array
	 */
	protected function get_sortable_columns() {
		return array(
			'subject'    => array( 'subject', false ),
			'status'     => array( 'status', false ),
			'created_at' => array( 'created_at', true ),
		);
	}

	/**
	 * Bulk actions.
	 *
	 * @return array
	 */
	protected function get_bulk_actions() {
		return array( 'delete' => __( 'Delete', 'atheer-smtp' ) );
	}

	/**
	 * All / Sent / Failed links.
	 *
	 * @return array
	 */
	protected function get_views() {
		$counts = $this->logger->counts();
		$labels = array(
			''                    => __( 'All', 'atheer-smtp' ),
			Logger::STATUS_SENT   => __( 'Sent', 'atheer-smtp' ),
			Logger::STATUS_FAILED => __( 'Failed', 'atheer-smtp' ),
		);
		$views  = array();
		foreach ( $labels as $status => $label ) {
			$count                                     = '' === $status ? $counts['all'] : $counts[ $status ];
			$views[ '' === $status ? 'all' : $status ] = sprintf(
				'<a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>',
				esc_url( $this->url( '' === $status ? array() : array( 'status' => $status ) ) ),
				$status === $this->status ? ' class="current" aria-current="page"' : '',
				esc_html( $label ),
				esc_html( number_format_i18n( $count ) )
			);
		}
		return $views;
	}

	/**
	 * Load the current page of entries.
	 */
	public function prepare_items() {
		// Read-only list filters and sorting; nothing is changed based on them.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$this->status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$search       = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$orderby      = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'created_at';
		$order        = isset( $_GET['order'] ) ? sanitize_key( wp_unslash( $_GET['order'] ) ) : 'desc';
		// phpcs:enable

		$per_page = $this->get_items_per_page( 'atheer_smtp_log_per_page', 20 );
		$result   = $this->logger->query(
			array(
				'status'   => $this->status,
				'search'   => $search,
				'orderby'  => $orderby,
				'order'    => $order,
				'per_page' => $per_page,
				'page'     => $this->get_pagenum(),
			)
		);

		$this->items           = $result['items'];
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'subject' );
		$this->set_pagination_args(
			array(
				'total_items' => $result['total'],
				'per_page'    => $per_page,
			)
		);
	}

	/**
	 * Message when there are no entries.
	 */
	public function no_items() {
		// Read-only filter values, used only to choose the message.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$filtered = ! empty( $_GET['s'] ) || ! empty( $_GET['status'] );
		// phpcs:enable
		if ( $filtered ) {
			esc_html_e( 'No emails match this filter.', 'atheer-smtp' );
			return;
		}
		esc_html_e( 'No emails logged yet. Every email your site sends will appear here, with its status and any error.', 'atheer-smtp' );
		if ( $this->admin->can_edit( Options::SCOPE_SITE ) ) {
			printf(
				' <a href="%1$s">%2$s</a>',
				esc_url( $this->admin->page_url( Options::SCOPE_SITE, array( 'view' => 'test' ) ) ),
				esc_html__( 'Send a test email', 'atheer-smtp' )
			);
		}
	}

	/**
	 * Checkbox column.
	 *
	 * @param object $item Entry.
	 * @return string
	 */
	protected function column_cb( $item ) {
		return sprintf(
			'<label class="screen-reader-text" for="atheer-smtp-log-%1$d">%2$s</label><input type="checkbox" id="atheer-smtp-log-%1$d" name="ids[]" value="%1$d">',
			(int) $item->id,
			esc_html__( 'Select email', 'atheer-smtp' )
		);
	}

	/**
	 * Subject column, with row actions.
	 *
	 * @param object $item Entry.
	 * @return string
	 */
	protected function column_subject( $item ) {
		$view    = $this->url( array( 'entry' => (int) $item->id ) );
		$subject = '' !== (string) $item->subject ? $item->subject : __( '(no subject)', 'atheer-smtp' );

		$actions = array(
			'view'   => sprintf( '<a href="%1$s">%2$s</a>', esc_url( $view ), esc_html__( 'View', 'atheer-smtp' ) ),
			'resend' => $this->action_link( 'resend', (int) $item->id, __( 'Resend', 'atheer-smtp' ) ),
			'delete' => $this->action_link( 'delete', (int) $item->id, __( 'Delete', 'atheer-smtp' ) ),
		);

		return sprintf( '<strong><a class="row-title" href="%1$s">%2$s</a></strong>', esc_url( $view ), esc_html( $subject ) ) . $this->row_actions( $actions );
	}

	/**
	 * A nonce-protected action link.
	 *
	 * @param string $action resend or delete.
	 * @param int    $id     Entry ID.
	 * @param string $label  Link text.
	 * @return string
	 */
	private function action_link( $action, $id, $label ) {
		$url = wp_nonce_url(
			add_query_arg(
				array(
					'action'     => 'atheer_smtp_log',
					'log_action' => $action,
					'ids[]'      => $id,
				),
				admin_url( 'admin-post.php' )
			),
			'atheer_smtp_log'
		);
		return sprintf( '<a href="%1$s"%2$s>%3$s</a>', esc_url( $url ), 'delete' === $action ? ' class="submitdelete"' : '', esc_html( $label ) );
	}

	/**
	 * Recipients column.
	 *
	 * @param object $item Entry.
	 * @return string
	 */
	protected function column_recipients( $item ) {
		$recipients = json_decode( (string) $item->recipients, true );
		$to         = is_array( $recipients ) && isset( $recipients['to'] ) ? (array) $recipients['to'] : array();
		$extra      = is_array( $recipients ) ? count( (array) ( isset( $recipients['cc'] ) ? $recipients['cc'] : array() ) ) + count( (array) ( isset( $recipients['bcc'] ) ? $recipients['bcc'] : array() ) ) : 0;
		$out        = esc_html( implode( ', ', array_slice( $to, 0, 3 ) ) );
		$more       = max( 0, count( $to ) - 3 ) + $extra;
		if ( $more ) {
			/* translators: %d: number of other recipients. */
			$out .= ' <span class="description">' . esc_html( sprintf( _n( '+%d more', '+%d more', $more, 'atheer-smtp' ), $more ) ) . '</span>';
		}
		return $out;
	}

	/**
	 * Status column.
	 *
	 * @param object $item Entry.
	 * @return string
	 */
	protected function column_status( $item ) {
		$out = self::status_badge( (string) $item->status );
		if ( (int) $item->attempts > 1 ) {
			/* translators: %d: number of attempts. */
			$out .= ' <span class="description">' . esc_html( sprintf( __( '%d attempts', 'atheer-smtp' ), (int) $item->attempts ) ) . '</span>';
		}
		if ( Logger::STATUS_FAILED === $item->status && '' !== (string) $item->error ) {
			$out .= '<br><span class="atheer-smtp-error">' . esc_html( wp_html_excerpt( (string) $item->error, 120, '…' ) ) . '</span>';
		}
		return $out;
	}

	/**
	 * A coloured status label.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	public static function status_badge( $status ) {
		$label = Logger::STATUS_SENT === $status ? __( 'Sent', 'atheer-smtp' ) : __( 'Failed', 'atheer-smtp' );
		return sprintf( '<span class="atheer-smtp-badge is-%1$s">%2$s</span>', esc_attr( $status ), esc_html( $label ) );
	}

	/**
	 * Mailer column.
	 *
	 * @param object $item Entry.
	 * @return string
	 */
	protected function column_mailer( $item ) {
		$provider = $this->registry->get( (string) $item->mailer );
		return esc_html( $provider ? $provider->label() : __( 'PHP mail', 'atheer-smtp' ) );
	}

	/**
	 * Date column, in the site's time zone.
	 *
	 * @param object $item Entry.
	 * @return string
	 */
	protected function column_created_at( $item ) {
		return esc_html( self::local_date( (string) $item->created_at ) );
	}

	/**
	 * Format a stored UTC date in the site's time zone.
	 *
	 * @param string $gmt UTC date (Y-m-d H:i:s).
	 * @return string
	 */
	public static function local_date( $gmt ) {
		return get_date_from_gmt( $gmt, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) );
	}
}
