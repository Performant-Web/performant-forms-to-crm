<?php
/**
 * The Entries tab's list (SPEC F5).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Admin;

use Performant\FormsToCrm\Connection;
use Performant\FormsToCrm\Crm\Fields;
use Performant\FormsToCrm\Entries;
use Performant\FormsToCrm\Forms;
use Performant\FormsToCrm\Status;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * WordPress's own list table over `Entries::list()`. Rows hold no values: `payload` is never read.
 */
final class EntriesTable extends \WP_List_Table {

	const PER_PAGE = 50;

	/**
	 * The filters in use.
	 *
	 * @var array{status: string, form: string, s: string}
	 */
	private array $filters;

	/**
	 * Whether a CRM is connected (Resend is offered only then).
	 *
	 * @var bool
	 */
	private bool $connected;

	/**
	 * Form titles and CRM names already looked up.
	 *
	 * @var array<string, string>
	 */
	private array $names = array();

	/**
	 * Each source's form titles by id, listed once per source however many forms it has rows for.
	 *
	 * @var array<string, array<int, string>>
	 */
	private array $titles = array();

	/**
	 * The stored CRM field labels by key, read once for the "Left out" lines.
	 *
	 * @var array<string, string>|null
	 */
	private ?array $field_labels = null;

	/**
	 * The database error of the read, if any.
	 *
	 * @var string
	 */
	private string $error = '';

	/**
	 * Set up the table.
	 *
	 * @param array{status: string, form: string, s: string} $filters   The filters.
	 * @param bool                                           $connected Whether a CRM is connected.
	 */
	public function __construct( array $filters, bool $connected ) {
		parent::__construct(
			array(
				'singular' => 'entry',
				'plural'   => 'entries',
				'ajax'     => false,
			)
		);
		$this->filters   = $filters;
		$this->connected = $connected;
	}

	/**
	 * Render the whole tab: the failed buttons, the filters and the table, or an empty state.
	 *
	 * @param array<string, string> $query The request's query arguments (status, form, s, paged).
	 * @param bool                  $connected Whether a CRM is connected.
	 * @param array<string, int>    $counts    Entries::count_by_status(), when the caller already has it: one query fewer.
	 */
	public static function render( array $query, bool $connected, ?array $counts = null ): void {
		$counts  = $counts ?? Entries::count_by_status();
		$filters = array(
			'status' => (string) ( $query['status'] ?? '' ),
			'form'   => (string) ( $query['form'] ?? '' ),
			's'      => trim( (string) ( $query['s'] ?? '' ) ),
		);
		$table   = new self( $filters, $connected );
		$table->prepare_items( max( 1, (int) ( $query['paged'] ?? 1 ) ) );
		echo '<div class="perfcrm-entries">';
		$table->failed_buttons( (int) ( $counts['failed'] ?? 0 ) );
		if ( '' !== $table->error ) {
			/* translators: %s: the database error. */
			printf( '<p class="notice notice-error inline">%s</p>', esc_html( sprintf( __( 'The entries could not be loaded: %s', 'performant-forms-to-crm' ), $table->error ) ) );
		} elseif ( 0 === $table->get_pagination_arg( 'total_items' ) && ! $table->filtered() && 0 === array_sum( $counts ) ) {
			echo '<p>' . esc_html__( 'No entries yet. Entries appear here when a mapped form is submitted.', 'performant-forms-to-crm' ) . '</p>';
		} else {
			echo '<form method="get">';
			printf( '<input type="hidden" name="page" value="%s"><input type="hidden" name="tab" value="entries">', esc_attr( Status::SCREEN ) );
			$table->search_box( __( 'Search by email', 'performant-forms-to-crm' ), 'perfcrm-entries' );
			$table->display();
			echo '</form>';
		}
		echo '</div>';
	}

	/**
	 * Read one page.
	 *
	 * @param int $page The page.
	 */
	public function prepare_items( int $page = 1 ): void {
		global $wpdb;
		$this->_column_headers = array( $this->get_columns(), array(), array() );
		$this->items           = Entries::list( $this->filters, $page, self::PER_PAGE );
		$this->error           = (string) $wpdb->last_error;
		$total                 = Entries::count( $this->filters );
		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => self::PER_PAGE,
			)
		);
	}

	/**
	 * The row shown when no entry matches.
	 */
	public function no_items(): void {
		echo esc_html__( 'No entries match.', 'performant-forms-to-crm' ) . ' <a href="' . esc_url( Status::screen_url( 'entries' ) ) . '">' . esc_html__( 'Clear filters', 'performant-forms-to-crm' ) . '</a>';
	}

	/**
	 * Whether any filter or search is in use.
	 */
	private function filtered(): bool {
		return '' !== $this->filters['status'] || '' !== $this->filters['form'] || '' !== $this->filters['s'];
	}

	/**
	 * "Resend all failed (n)" and "Delete all failed (n)", when any row failed.
	 *
	 * @param int $failed How many rows failed.
	 */
	private function failed_buttons( int $failed ): void {
		if ( $failed < 1 ) {
			return;
		}
		echo '<p class="perfcrm-failed-actions">';
		if ( $this->connected ) {
			/* translators: %d: number of entries. */
			printf( '<button type="button" class="button" data-perfcrm-action="/entries/resend" data-perfcrm-body="%s">%s</button> ', esc_attr( '{"failed":true}' ), esc_html( sprintf( __( 'Resend all failed (%d)', 'performant-forms-to-crm' ), $failed ) ) );
		}
		printf(
			'<button type="button" class="button" data-perfcrm-action="/entries/delete" data-perfcrm-body="%s" data-perfcrm-confirm="%s">%s</button>',
			esc_attr( '{"failed":true}' ),
			/* translators: %d: number of entries. */
			esc_attr( sprintf( __( 'Delete %d failed entries? They will not be sent. This can\'t be undone.', 'performant-forms-to-crm' ), $failed ) ),
			/* translators: %d: number of entries. */
			esc_html( sprintf( __( 'Delete all failed (%d)', 'performant-forms-to-crm' ), $failed ) )
		);
		echo '</p>';
	}

	/**
	 * The columns.
	 *
	 * @return array<string, string>
	 */
	public function get_columns(): array {
		return array(
			'cb'       => '<input type="checkbox">',
			'created'  => __( 'Time', 'performant-forms-to-crm' ),
			'form'     => __( 'Form', 'performant-forms-to-crm' ),
			'email'    => __( 'Email', 'performant-forms-to-crm' ),
			'state'    => __( 'State', 'performant-forms-to-crm' ),
			'attempts' => __( 'Tries', 'performant-forms-to-crm' ),
		);
	}

	/**
	 * The bulk actions.
	 *
	 * @return array<string, string>
	 */
	protected function get_bulk_actions(): array {
		$actions = $this->connected ? array( 'resend' => __( 'Resend', 'performant-forms-to-crm' ) ) : array();
		return $actions + array( 'delete' => __( 'Delete', 'performant-forms-to-crm' ) );
	}

	/**
	 * The filters above the table.
	 *
	 * @param string $which `top` or `bottom`.
	 */
	protected function extra_tablenav( $which ): void {
		if ( 'top' !== $which ) {
			return;
		}
		$statuses = array(
			''            => __( 'All states', 'performant-forms-to-crm' ),
			'undelivered' => __( 'Undelivered', 'performant-forms-to-crm' ),
			'queued'      => __( 'Waiting', 'performant-forms-to-crm' ),
			'retry'       => __( 'Will retry', 'performant-forms-to-crm' ),
			'sent'        => __( 'Sent', 'performant-forms-to-crm' ),
			'failed'      => __( 'Failed', 'performant-forms-to-crm' ),
			'skipped'     => __( 'Not sent', 'performant-forms-to-crm' ),
		);
		echo '<div class="alignleft actions"><select name="status" aria-label="' . esc_attr__( 'Filter by state', 'performant-forms-to-crm' ) . '">';
		foreach ( $statuses as $value => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $value ), selected( $this->filters['status'], $value, false ), esc_html( $label ) );
		}
		echo '</select><select name="form" aria-label="' . esc_attr__( 'Filter by form', 'performant-forms-to-crm' ) . '"><option value="">' . esc_html__( 'All forms', 'performant-forms-to-crm' ) . '</option>';
		foreach ( Entries::forms_with_rows() as $form ) {
			$value = $form['source'] . ':' . $form['form_id'];
			printf( '<option value="%s"%s>%s</option>', esc_attr( $value ), selected( $this->filters['form'], $value, false ), esc_html( $this->form_name( $form['source'], $form['form_id'] ) ) );
		}
		echo '</select> <button type="submit" class="button">' . esc_html__( 'Filter', 'performant-forms-to-crm' ) . '</button></div>';
	}

	/**
	 * The row's checkbox.
	 *
	 * @param array<string, string|null> $item The row.
	 */
	protected function column_cb( $item ): string {
		return sprintf( '<input type="checkbox" name="ids[]" value="%d" aria-label="%s">', (int) $item['id'], esc_attr__( 'Select entry', 'performant-forms-to-crm' ) );
	}

	/**
	 * A column without its own method.
	 *
	 * @param array<string, string|null> $item        The row.
	 * @param string                     $column_name The column.
	 */
	protected function column_default( $item, $column_name ): string {
		return esc_html( (string) ( $item[ $column_name ] ?? '' ) );
	}

	/**
	 * The time column.
	 *
	 * @param array<string, string|null> $item The row.
	 */
	protected function column_created( $item ): string {
		return esc_html( Status::local_time( (string) $item['created'] ) );
	}

	/**
	 * The row actions: Resend (when a CRM is connected and the row is undelivered) and Delete.
	 *
	 * @param array<string, string|null> $item The row.
	 */
	private function item_actions( array $item ): string {
		$actions = array();
		if ( $this->connected && in_array( $item['status'], Entries::UNDELIVERED, true ) ) {
			$actions['resend'] = $this->row_action( '/entries/resend', (int) $item['id'], __( 'Resend', 'performant-forms-to-crm' ) );
		}
		$actions['delete'] = $this->row_action( '/entries/delete', (int) $item['id'], __( 'Delete', 'performant-forms-to-crm' ) );
		return $this->row_actions( $actions );
	}

	/**
	 * The primary column is the email, which WordPress keeps visible when the table collapses to one column (#117).
	 * Core ignores the default unless the screen filters its columns, so this overrides the choice itself.
	 */
	protected function get_primary_column_name(): string {
		return 'email';
	}

	/**
	 * One row action.
	 *
	 * @param string $route The route.
	 * @param int    $id    The row.
	 * @param string $label The link's text.
	 */
	private function row_action( string $route, int $id, string $label ): string {
		return sprintf( '<a href="#" data-perfcrm-action="%s" data-perfcrm-body="%s">%s</a>', esc_attr( $route ), esc_attr( (string) wp_json_encode( array( 'ids' => array( $id ) ) ) ), esc_html( $label ) );
	}

	/**
	 * The form column.
	 *
	 * @param array<string, string|null> $item The row.
	 */
	protected function column_form( $item ): string {
		return esc_html( $this->form_name( (string) $item['source'], (int) $item['form_id'] ) );
	}

	/**
	 * The email column: the address, the state (shown inline when the table collapses; the State column has it otherwise) and the row actions.
	 *
	 * @param array<string, string|null> $item The row.
	 */
	protected function column_email( $item ): string {
		$email = null === $item['email'] || '' === $item['email'] ? '—' : esc_html( (string) $item['email'] );
		return $email . '<span class="perfcrm-state-inline">' . esc_html( $this->label( $item ) ) . '</span>' . $this->item_actions( $item );
	}

	/**
	 * The state column.
	 *
	 * @param array<string, string|null> $item The row.
	 */
	protected function column_state( $item ): string {
		$details = $this->details( $item );
		$label   = esc_html( $this->label( $item ) );
		return '' === $details ? $label : '<details><summary>' . $label . '</summary>' . $details . '</details>';
	}

	/**
	 * The plugin's and the form's name.
	 *
	 * @param string $source  The source.
	 * @param int    $form_id The form's id.
	 */
	private function form_name( string $source, int $form_id ): string {
		$key = $source . ':' . $form_id;
		if ( isset( $this->names[ $key ] ) ) {
			return $this->names[ $key ];
		}
		$integration = Forms::get( $source );
		if ( null === $integration ) {
			/* translators: %s: a form plugin's short name. */
			$this->names[ $key ] = sprintf( __( '%s (inactive)', 'performant-forms-to-crm' ), Forms::label( $source ) );
			return $this->names[ $key ];
		}
		if ( ! isset( $this->titles[ $source ] ) ) {
			$this->titles[ $source ] = array_column( $integration->forms(), 'title', 'id' );
		}
		$title = $this->titles[ $source ][ $form_id ] ?? '';
		/* translators: %d: a form's id. */
		$title = '' === $title ? sprintf( __( 'Form #%d', 'performant-forms-to-crm' ), $form_id ) : $title;

		$this->names[ $key ] = $integration->label() . ': ' . $title;

		return $this->names[ $key ];
	}

	/**
	 * The CRM's name for a row.
	 *
	 * @param string $crm The stored CRM.
	 */
	private function crm( string $crm ): string {
		if ( ! isset( $this->names[ 'crm:' . $crm ] ) ) {
			$client                       = Connection::client( $crm );
			$this->names[ 'crm:' . $crm ] = null === $client ? ( '' === $crm ? 'CRM' : $crm ) : $client->label();
		}
		return $this->names[ 'crm:' . $crm ];
	}

	/**
	 * The state's label (SPEC F5's table).
	 *
	 * @param array<string, string|null> $item The row.
	 */
	private function label( array $item ): string {
		$crm    = $this->crm( (string) $item['crm'] );
		$reason = (string) $item['reason'];
		switch ( $item['status'] ) {
			case 'retry':
				/* translators: %s: a time. */
				return sprintf( __( 'Will retry at %s', 'performant-forms-to-crm' ), Status::local_time( (string) $item['next_try'] ) );
			case 'sent':
				if ( 'matched' === $reason ) {
					/* translators: %s: the CRM's name. */
					return sprintf( __( 'Sent (already in %s, left unchanged)', 'performant-forms-to-crm' ), $crm );
				}
				return '0' === (string) $item['crm_new'] ? __( 'Sent (updated)', 'performant-forms-to-crm' ) : __( 'Sent (created)', 'performant-forms-to-crm' );
			case 'failed':
				/* translators: %s: the CRM's name. */
				return 'rejected' === $reason ? sprintf( __( 'Refused by %s', 'performant-forms-to-crm' ), $crm ) : __( 'Not delivered', 'performant-forms-to-crm' );
			case 'skipped':
				$skipped = array(
					'consent' => __( 'Not sent: box not ticked', 'performant-forms-to-crm' ),
					'email'   => __( 'Not sent: no email address', 'performant-forms-to-crm' ),
					'rule'    => __( 'Not sent: a rule did not match', 'performant-forms-to-crm' ),
				);
				return $skipped[ $reason ] ?? __( 'Not sent: stopped by a filter', 'performant-forms-to-crm' );
			default:
				return __( 'Waiting', 'performant-forms-to-crm' );
		}
	}

	/**
	 * What opens under a state: the fix, the code and message, or the CRM's record and the field names sent.
	 *
	 * @param array<string, string|null> $item The row.
	 */
	private function details( array $item ): string {
		$crm    = $this->crm( (string) $item['crm'] );
		$lines  = array();
		$reason = (string) $item['reason'];
		if ( 'sent' === $item['status'] ) {
			if ( null !== $item['crm_id'] && '' !== $item['crm_id'] ) {
				/* translators: %s: the CRM's record number. */
				$lines[] = sprintf( __( 'Record number: %s', 'performant-forms-to-crm' ), $item['crm_id'] );
			}
			$names = json_decode( (string) $item['fields'], true );
			if ( is_array( $names ) && array() !== $names ) {
				/* translators: %s: CRM field names. */
				$lines[] = sprintf( __( 'Fields sent: %s', 'performant-forms-to-crm' ), implode( ', ', array_map( 'strval', $names ) ) );
			}
			$left_out = $this->left_out( $item['left_out'] ?? null );
			if ( '' !== $left_out ) {
				/* translators: %s: CRM field labels. */
				$lines[] = sprintf( __( 'Left out: %s', 'performant-forms-to-crm' ), $left_out );
			}
		} elseif ( 'failed' === $item['status'] || 'retry' === $item['status'] ) {
			if ( 'rejected' === $reason ) {
				$lines[] = __( 'Correct the form\'s mapping, then press Resend.', 'performant-forms-to-crm' );
			} elseif ( 'failed' === $item['status'] ) {
				/* translators: %s: the CRM's name. */
				$lines[] = sprintf( __( 'Check %s\'s status, then press Resend.', 'performant-forms-to-crm' ), $crm );
			} else {
				$lines[] = __( 'Press Resend to try now.', 'performant-forms-to-crm' );
			}
			if ( null !== $item['last_code'] ) {
				/* translators: %s: an HTTP code. */
				$lines[] = sprintf( __( 'Code: %s', 'performant-forms-to-crm' ), $item['last_code'] );
			}
			if ( null !== $item['last_error'] && '' !== $item['last_error'] ) {
				/* translators: %s: the CRM's message. */
				$lines[] = sprintf( __( 'Message: %s', 'performant-forms-to-crm' ), $item['last_error'] );
			}
		} elseif ( 'skipped' === $item['status'] && 'email' === $reason ) {
			$lines[] = __( 'Make the email field required in the form.', 'performant-forms-to-crm' );
		} elseif ( 'skipped' === $item['status'] && 'rule' === $reason ) {
			$lines[] = __( 'Change the form\'s rules if this entry should have been sent', 'performant-forms-to-crm' );
		}
		return implode( '', array_map( static fn( string $line ): string => '<p>' . esc_html( $line ) . '</p>', $lines ) );
	}

	/**
	 * The labels of the CRM fields a row left out (F9), from the stored field list; the key when the label is gone.
	 *
	 * @param string|null $json The row's `left_out`: a JSON list of keys, or null.
	 */
	private function left_out( ?string $json ): string {
		$keys = null === $json ? null : json_decode( $json, true );
		if ( ! is_array( $keys ) || array() === $keys ) {
			return '';
		}
		if ( null === $this->field_labels ) {
			$this->field_labels = array_column( Fields::stored(), 'label', 'key' );
		}
		$labels = array();
		foreach ( $keys as $key ) {
			$labels[] = (string) ( $this->field_labels[ (string) $key ] ?? $key );
		}
		return implode( ', ', $labels );
	}
}
