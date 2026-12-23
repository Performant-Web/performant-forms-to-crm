<?php
/**
 * Tools → Forms to CRM (CORE C3, SPEC F1 and F7).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Admin;

use Performant\FormsToCrm\Alert;
use Performant\FormsToCrm\Connection;
use Performant\FormsToCrm\Core\Events;
use Performant\FormsToCrm\Crm\Fields;
use Performant\FormsToCrm\Entries;
use Performant\FormsToCrm\Jobs\CleanupJob;
use Performant\FormsToCrm\Lifecycle;
use Performant\FormsToCrm\Mappings;
use Performant\FormsToCrm\Status;

/**
 * The one screen, rendered by the server: the status header, then the tabs. Its script and stylesheet load
 * only here; nothing of ours shows on any other screen.
 */
final class Screen {

	const HUBSPOT_DOCS = 'https://developers.hubspot.com/docs/apps/legacy-apps/private-apps/overview';

	/**
	 * The screen's hook suffix, once added.
	 *
	 * @var string
	 */
	private static string $hook = '';

	/**
	 * Hook the menu entry and the assets.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
	}

	/**
	 * One submenu under Tools.
	 */
	public static function menu(): void {
		$hook       = add_management_page(
			__( 'Forms to CRM', 'performant-forms-to-crm' ),
			__( 'Forms to CRM', 'performant-forms-to-crm' ),
			(string) apply_filters( 'perfcrm_capability', 'manage_options' ),
			Status::SCREEN,
			array( self::class, 'render' )
		);
		self::$hook = is_string( $hook ) ? $hook : '';
	}

	/**
	 * The script and the stylesheet, on this screen only.
	 *
	 * @param string $hook_suffix The current screen's hook suffix.
	 */
	public static function assets( string $hook_suffix ): void {
		if ( '' === self::$hook || $hook_suffix !== self::$hook ) {
			return;
		}
		$url = plugins_url( 'assets/', PERFCRM_FILE );
		wp_enqueue_style( 'perfcrm-admin', $url . 'admin.css', array(), PERFCRM_VERSION );
		wp_enqueue_script( 'perfcrm-mapping', $url . 'mapping.js', array( 'wp-api-fetch' ), PERFCRM_VERSION, true );
	}

	/**
	 * The screen.
	 */
	public static function render(): void {
		if ( function_exists( 'wp_prime_option_caches' ) ) {
			// One query for the options this screen reads, instead of one each.
			wp_prime_option_caches( array( Connection::OPTION, Connection::STATE_OPTION, Connection::MAPPINGS, Lifecycle::KEEP_OPTION, 'perfcrm_settings', Events::OPTION, 'stylesheet_root' ) );
		}
		$counts     = Entries::count_by_status();
		$header     = Status::header( $counts );
		$connection = Connection::get();
		$empty      = null === $connection && array() === Mappings::all() && 0 === array_sum( $counts );

		echo '<div class="wrap perfcrm">';
		echo '<h1>' . esc_html__( 'Forms to CRM', 'performant-forms-to-crm' ) . '</h1>';
		self::header( $header );
		echo '<div data-perfcrm-notice hidden></div>';
		if ( $empty ) {
			self::hubspot_choice( false );
		} else {
			$has_entries = array_sum( $counts ) > 0;
			$tab         = self::tab( null !== $connection, $has_entries );
			self::tabs( $tab, null !== $connection || $has_entries );
			if ( 'entries' === $tab ) {
				if ( null !== $connection ) {
					self::alert_box();
				}
				EntriesTable::render( self::entries_query(), null !== $connection );
			} elseif ( 'forms' === $tab ) {
				FormsTab::render( null, self::query( 'edit' ) );
			} else {
				null === $connection ? self::hubspot_choice( false ) : self::connected( $connection );
			}
		}
		self::foot();
		self::diagnostics( $header, $counts );
		echo '</div>';
	}

	/**
	 * The foot, on every tab: keep settings on delete, and how long entries are kept (F7, F6).
	 */
	private static function foot(): void {
		$days = CleanupJob::retention_days();
		echo '<form class="perfcrm-foot" id="perfcrm-foot" data-perfcrm-settings>';
		printf( '<p><label><input type="checkbox" name="keep_data" value="1"%s> %s</label></p>', checked( (bool) get_option( Lifecycle::KEEP_OPTION, false ), true, false ), esc_html__( 'Keep settings when the plugin is deleted', 'performant-forms-to-crm' ) );
		printf( '<p><label for="perfcrm-retention">%s</label> <select id="perfcrm-retention" name="retention_days">', esc_html__( 'Keep entries for', 'performant-forms-to-crm' ) );
		foreach ( CleanupJob::CHOICES as $choice ) {
			/* translators: %d: number of days. */
			printf( '<option value="%1$d"%2$s>%3$s</option>', (int) $choice, selected( $days, $choice, false ), esc_html( sprintf( _n( '%d day', '%d days', $choice, 'performant-forms-to-crm' ), $choice ) ) );
		}
		printf( '</select></p><p><button type="submit" class="button">%s</button></p></form>', esc_html__( 'Save', 'performant-forms-to-crm' ) );
	}

	/**
	 * Copy diagnostics (F7, CORE C8): a button and the block in a read-only box, which works without JavaScript.
	 *
	 * @param array<string, mixed> $header Status::header()'s line, already built.
	 * @param array<string, int>   $counts Entries by status.
	 */
	private static function diagnostics( array $header, array $counts ): void {
		echo '<details class="perfcrm-diagnostics"><summary>' . esc_html__( 'Diagnostics', 'performant-forms-to-crm' ) . '</summary>';
		printf( '<p><label for="perfcrm-diagnostics">%s</label><br>', esc_html__( 'Diagnostics', 'performant-forms-to-crm' ) );
		printf( '<textarea id="perfcrm-diagnostics" class="large-text code" rows="12" readonly>%s</textarea></p>', esc_textarea( Status::diagnostics( $header, $counts ) ) );
		printf( '<p><button type="button" class="button" data-perfcrm-copy="perfcrm-diagnostics" data-perfcrm-copied="%s">%s</button></p></details>', esc_attr__( 'Copied.', 'performant-forms-to-crm' ), esc_html__( 'Copy diagnostics', 'performant-forms-to-crm' ) );
	}

	/**
	 * The alert box (F7), on the Entries and Connection tabs once connected; saved through POST /settings.
	 */
	private static function alert_box(): void {
		echo '<form class="perfcrm-card perfcrm-alert" data-perfcrm-alert>';
		printf( '<p><label><input type="checkbox" name="alert_on" value="1"%s> %s</label></p>', checked( Alert::is_on(), true, false ), esc_html__( 'Email me when entries fail or the connection breaks', 'performant-forms-to-crm' ) );
		printf( '<p><label for="perfcrm-alert-email">%s</label><br>', esc_html__( 'Send the email to', 'performant-forms-to-crm' ) );
		printf( '<input type="email" id="perfcrm-alert-email" name="alert_email" class="regular-text" value="%s" placeholder="%s"></p>', esc_attr( Alert::email() ), esc_attr( (string) get_option( 'admin_email' ) ) );
		printf( '<p><button type="submit" class="button">%s</button></p></form>', esc_html__( 'Save', 'performant-forms-to-crm' ) );
	}

	/**
	 * The status header.
	 *
	 * @param array<string, mixed> $header Status::header()'s line.
	 */
	private static function header( array $header ): void {
		printf( '<div class="perfcrm-status perfcrm-status--%1$s" data-perfcrm-status="%1$s"><p>%2$s', esc_attr( (string) $header['colour'] ), esc_html( (string) $header['text'] ) );
		if ( isset( $header['link'] ) ) {
			printf( ' <a href="%s">%s</a>', esc_url( $header['link']['url'] ), esc_html( $header['link']['label'] ) );
		}
		if ( isset( $header['action'] ) ) {
			printf(
				' <button type="button" class="button" data-perfcrm-action="%s" data-perfcrm-method="%s" data-perfcrm-body="%s">%s</button>',
				esc_attr( $header['action']['route'] ),
				esc_attr( $header['action']['method'] ),
				esc_attr( (string) wp_json_encode( (object) ( $header['action']['body'] ?? array() ) ) ),
				esc_html( $header['action']['label'] )
			);
		}
		echo '</p></div>';
	}

	/**
	 * The tab asked for. Entries is the default once connected; it shows while not connected only when entries are kept.
	 *
	 * @param bool $connected   Whether a CRM is connected.
	 * @param bool $has_entries Whether any entry is kept.
	 */
	private static function tab( bool $connected, bool $has_entries ): string {
		$asked = self::query( 'tab' );
		if ( 'entries' === $asked && ( $connected || $has_entries ) ) {
			return 'entries';
		}
		if ( 'forms' === $asked ) {
			return 'forms';
		}
		return '' === $asked && $connected ? 'entries' : 'connection';
	}

	/**
	 * The Entries tab's filters and page, from the URL.
	 *
	 * @return array<string, string>
	 */
	private static function entries_query(): array {
		$query = array();
		foreach ( array( 'status', 'form', 's', 'paged' ) as $name ) {
			$query[ $name ] = self::query( $name );
		}
		return $query;
	}

	/**
	 * One query argument of this screen's URL, for choosing what to show; no data is changed by it.
	 *
	 * @param string $name The argument.
	 */
	private static function query( string $name ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation.
		return isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ? sanitize_text_field( wp_unslash( $_GET[ $name ] ) ) : '';
	}

	/**
	 * The tabs: Entries (when it shows), Forms, Connection.
	 *
	 * @param string $current The current tab.
	 * @param bool   $entries Whether the Entries tab shows.
	 */
	private static function tabs( string $current, bool $entries ): void {
		$tabs = ( $entries ? array( 'entries' => __( 'Entries', 'performant-forms-to-crm' ) ) : array() ) + array(
			'forms'      => __( 'Forms', 'performant-forms-to-crm' ),
			'connection' => __( 'Connection', 'performant-forms-to-crm' ),
		);
		echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'Forms to CRM sections', 'performant-forms-to-crm' ) . '">';
		foreach ( $tabs as $tab => $label ) {
			$active = $tab === $current;
			printf( '<a href="%s" class="nav-tab%s"%s>%s</a>', esc_url( Status::screen_url( $tab ) ), $active ? ' nav-tab-active' : '', $active ? ' aria-current="page"' : '', esc_html( $label ) );
		}
		echo '</nav>';
	}

	/**
	 * The HubSpot choice: the steps, the token field and Connect.
	 *
	 * @param bool $replace Whether a token is already saved (the field then replaces it).
	 */
	private static function hubspot_choice( bool $replace ): void {
		echo '<div class="perfcrm-card">';
		if ( ! $replace ) {
			echo '<h2>' . esc_html__( 'HubSpot', 'performant-forms-to-crm' ) . '</h2><ol>';
			echo '<li>' . esc_html__( 'In HubSpot, create a private app.', 'performant-forms-to-crm' ) . '</li>';
			echo '<li>' . esc_html__( 'Give it the one permission crm.objects.contacts.write.', 'performant-forms-to-crm' ) . '</li>';
			echo '<li>' . esc_html__( 'Copy its access token and paste it here.', 'performant-forms-to-crm' ) . '</li></ol>';
			printf( '<p><a href="%s" target="_blank" rel="noopener noreferrer">%s</a></p>', esc_url( self::HUBSPOT_DOCS ), esc_html__( 'How to create a HubSpot private app', 'performant-forms-to-crm' ) );
		}
		$label = $replace ? __( 'Replace the access token', 'performant-forms-to-crm' ) : __( 'HubSpot access token', 'performant-forms-to-crm' );
		printf( '<p><label for="perfcrm-token">%s</label><br>', esc_html( $label ) );
		echo '<input type="password" id="perfcrm-token" name="token" class="regular-text" autocomplete="off" value=""></p>';
		printf(
			'<p><button type="button" class="button button-primary" data-perfcrm-action="/connection" data-perfcrm-method="POST" data-perfcrm-body="%s" data-perfcrm-inputs="perfcrm-token">%s</button></p>',
			esc_attr( (string) wp_json_encode( array( 'crm' => 'hubspot' ) ) ),
			esc_html__( 'Connect', 'performant-forms-to-crm' )
		);
		echo '</div>';
	}

	/**
	 * The Connection tab while connected (or broken).
	 *
	 * @param array<string, mixed> $connection The connection, without the token.
	 */
	private static function connected( array $connection ): void {
		$client = Connection::client( (string) ( $connection['crm'] ?? '' ) );
		$crm    = null === $client ? (string) ( $connection['crm'] ?? '' ) : $client->label();
		$fields = count( Fields::stored() );

		echo '<div class="perfcrm-card">';
		/* translators: 1: the CRM's name, 2: a date and time. */
		printf( '<p>%s</p>', esc_html( sprintf( __( 'Connected to %1$s since %2$s', 'performant-forms-to-crm' ), $crm, Status::local_time( (string) ( $connection['connected_at'] ?? '' ) ) ) ) );
		/* translators: %d: number of contact fields. */
		printf( '<p>%s</p>', esc_html( sprintf( _n( '%d contact field found', '%d contact fields found', $fields, 'performant-forms-to-crm' ), $fields ) ) );
		echo '<p>';
		printf( '<button type="button" class="button" data-perfcrm-action="/fields/refresh" data-perfcrm-method="POST">%s</button> ', esc_html__( 'Refresh fields', 'performant-forms-to-crm' ) );
		printf(
			'<button type="button" class="button" data-perfcrm-action="/connection" data-perfcrm-method="DELETE" data-perfcrm-confirm="%s">%s</button>',
			/* translators: %s: the CRM's name. */
			esc_attr( sprintf( __( 'Disconnect from %s? The saved token is deleted. Your form mappings and entries are kept, and waiting entries are sent when you connect again.', 'performant-forms-to-crm' ), $crm ) ),
			esc_html__( 'Disconnect', 'performant-forms-to-crm' )
		);
		echo '</p></div>';
		self::alert_box();
		self::hubspot_choice( true );
	}
}
