<?php
/**
 * The Connection tab and the empty state's choices (SPEC F1).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Admin;

use Performant\FormsToCrm\Connection;
use Performant\FormsToCrm\Crm\Fields;
use Performant\FormsToCrm\Crm\HubSpot;
use Performant\FormsToCrm\Crm\Pipedrive;
use Performant\FormsToCrm\Status;

/**
 * Two choices, each with numbered steps and a link to the CRM's own help page; once connected, the connected
 * view, the replace form, and the other CRM's choice under "Switch to ...". Server-rendered; mapping.js sends it.
 */
final class ConnectionTab {

	const HUBSPOT_DOCS   = 'https://developers.hubspot.com/docs/apps/legacy-apps/private-apps/overview';
	const PIPEDRIVE_DOCS = 'https://pipedrive.readme.io/docs/how-to-find-the-api-token';

	/**
	 * Both choices: the empty state, and the tab while not connected.
	 */
	public static function choices(): void {
		self::hubspot( false, false );
		self::pipedrive( false, false );
	}

	/**
	 * The tab while connected (or broken).
	 *
	 * @param array<string, mixed> $connection The connection, without the token.
	 * @param callable             $alert_box  Renders the alert box.
	 */
	public static function connected( array $connection, callable $alert_box ): void {
		$name   = (string) ( $connection['crm'] ?? '' );
		$client = Connection::client( $name );
		$crm    = null === $client ? $name : $client->label();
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
		$alert_box();

		if ( Pipedrive::NAME === $name ) {
			self::pipedrive( true, false, (string) ( $connection['company'] ?? '' ) );
			self::hubspot( false, true );
		} else {
			self::hubspot( true, false );
			self::pipedrive( false, true );
		}
	}

	/**
	 * The HubSpot choice: the steps, the token field and Connect.
	 *
	 * @param bool $replace Whether HubSpot is connected (the field then replaces the token).
	 * @param bool $other  Whether this is the other CRM's choice, shown while connected.
	 */
	private static function hubspot( bool $replace, bool $other ): void {
		echo '<div class="perfcrm-card">';
		if ( ! $replace ) {
			self::heading( __( 'HubSpot', 'performant-forms-to-crm' ), $other );
			echo '<ol>';
			echo '<li>' . esc_html__( 'In HubSpot, create a private app.', 'performant-forms-to-crm' ) . '</li>';
			echo '<li>' . esc_html__( 'Give it the one permission crm.objects.contacts.write.', 'performant-forms-to-crm' ) . '</li>';
			echo '<li>' . esc_html__( 'Copy its access token and paste it here.', 'performant-forms-to-crm' ) . '</li></ol>';
			printf( '<p><a href="%s" target="_blank" rel="noopener noreferrer">%s</a></p>', esc_url( self::HUBSPOT_DOCS ), esc_html__( 'How to create a HubSpot private app', 'performant-forms-to-crm' ) );
		}
		$label = $replace ? __( 'Replace the access token', 'performant-forms-to-crm' ) : __( 'HubSpot access token', 'performant-forms-to-crm' );
		self::token_field( 'perfcrm-hubspot-token', $label );
		self::connect_button( HubSpot::NAME, 'perfcrm-hubspot-token' );
		echo '</div>';
	}

	/**
	 * The Pipedrive choice: the steps, the token and company fields and Connect.
	 *
	 * @param bool   $replace Whether Pipedrive is connected (the token field then replaces the token).
	 * @param bool   $other  Whether this is the other CRM's choice, shown while connected.
	 * @param string $company The stored company address (not a secret).
	 */
	private static function pipedrive( bool $replace, bool $other, string $company = '' ): void {
		echo '<div class="perfcrm-card">';
		if ( ! $replace ) {
			self::heading( __( 'Pipedrive', 'performant-forms-to-crm' ), $other );
			echo '<ol>';
			echo '<li>' . esc_html__( 'In Pipedrive, open Personal preferences, then API, and copy your personal API token.', 'performant-forms-to-crm' ) . '</li>';
			echo '<li>' . esc_html__( 'Paste it here with your company address: the part before .pipedrive.com in your Pipedrive address.', 'performant-forms-to-crm' ) . '</li></ol>';
			printf( '<p><a href="%s" target="_blank" rel="noopener noreferrer">%s</a></p>', esc_url( self::PIPEDRIVE_DOCS ), esc_html__( 'How to find your Pipedrive API token', 'performant-forms-to-crm' ) );
		}
		$label = $replace ? __( 'Replace the API token', 'performant-forms-to-crm' ) : __( 'Pipedrive API token', 'performant-forms-to-crm' );
		self::token_field( 'perfcrm-pipedrive-token', $label );
		printf( '<p><label for="perfcrm-company">%s</label><br>', esc_html__( 'Company address', 'performant-forms-to-crm' ) );
		printf( '<input type="text" id="perfcrm-company" name="company" class="regular-text" maxlength="63" autocomplete="off" value="%s"> .pipedrive.com</p>', esc_attr( $company ) );
		self::connect_button( Pipedrive::NAME, 'perfcrm-pipedrive-token perfcrm-company' );
		echo '</div>';
	}

	/**
	 * A choice's heading.
	 *
	 * @param string $name   The CRM's name.
	 * @param bool   $other Whether to say "Switch to".
	 */
	private static function heading( string $name, bool $other ): void {
		/* translators: %s: the CRM's name. */
		echo '<h2>' . esc_html( $other ? sprintf( __( 'Switch to %s', 'performant-forms-to-crm' ), $name ) : $name ) . '</h2>';
	}

	/**
	 * The token field: never filled.
	 *
	 * @param string $id    The input's id.
	 * @param string $label Its label.
	 */
	private static function token_field( string $id, string $label ): void {
		printf( '<p><label for="%1$s">%2$s</label><br>', esc_attr( $id ), esc_html( $label ) );
		printf( '<input type="password" id="%s" name="token" class="regular-text" autocomplete="off" value=""></p>', esc_attr( $id ) );
	}

	/**
	 * The Connect button, which sends the inputs through mapping.js.
	 *
	 * @param string $crm    The CRM's name.
	 * @param string $inputs Space-separated input ids.
	 */
	private static function connect_button( string $crm, string $inputs ): void {
		printf(
			'<p><button type="button" class="button button-primary" data-perfcrm-action="/connection" data-perfcrm-method="POST" data-perfcrm-body="%s" data-perfcrm-inputs="%s">%s</button></p>',
			esc_attr( (string) wp_json_encode( array( 'crm' => $crm ) ) ),
			esc_attr( $inputs ),
			esc_html__( 'Connect', 'performant-forms-to-crm' )
		);
	}
}
