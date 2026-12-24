<?php
/**
 * The alert email: its default, its content and its 24-hour limit (SPEC F7).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Tests;

use Performant\FormsToCrm\Admin\Screen;
use Performant\FormsToCrm\Core\Events;
use Performant\FormsToCrm\Core\Jobs;
use Performant\FormsToCrm\Entries;
use Performant\FormsToCrm\Jobs\SendJob;
use Performant\FormsToCrm\Tests\Support\SendFixtures;
use WP_UnitTestCase;

require_once __DIR__ . '/Support/SendFixtures.php';

/**
 * Batches against the CRM lab, with wp_mail captured through `pre_wp_mail`.
 */
class AlertTest extends WP_UnitTestCase {

	use SendFixtures;

	/**
	 * The emails wp_mail was asked to send.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $mails = array();

	public function set_up() {
		parent::set_up();
		$this->set_up_sending();
		delete_option( 'perfcrm_settings' );
		update_option( 'admin_email', 'owner@example.com' );
		update_option( 'blogname', 'Ada &amp; Co' );
		$this->mails = array();
		add_filter( 'pre_wp_mail', array( $this, 'capture' ), 20, 2 );
	}

	public function tear_down() {
		remove_filter( 'pre_wp_mail', array( $this, 'capture' ), 20 );
		$this->tear_down_sending();
		unset( $_GET['tab'] );
		parent::tear_down();
	}

	/**
	 * Record the email, unless the lab's switch already made it fail.
	 *
	 * @param mixed                $short_circuit The earlier filters' answer.
	 * @param array<string, mixed> $atts          The email.
	 * @return mixed
	 */
	public function capture( $short_circuit, array $atts ) {
		if ( false === $short_circuit ) {
			return false;
		}
		$this->mails[] = $atts;
		return true;
	}

	/**
	 * Switch the alert on.
	 *
	 * @param string $email The address, or empty.
	 */
	private function alert_on( string $email = '' ): void {
		update_option(
			'perfcrm_settings',
			array(
				'alert_on'    => true,
				'alert_email' => $email,
			),
			false
		);
	}

	/**
	 * Run one batch as the scheduler would.
	 */
	private function run_job(): void {
		$this->clear_send_run();
		Jobs::run_now( SendJob::NAME );
	}

	/**
	 * Queue entries that the lab rejects with 400, and run a batch.
	 *
	 * @param int $count How many.
	 */
	private function failing_batch( int $count ): void {
		for ( $i = 0; $i < $count; $i++ ) {
			$this->queue(
				array(
					'your-name' => 'Ada Secretvalue',
				)
			);
		}
		$this->answers( ...array_fill( 0, $count, '400' ) );
		$this->run_job();
	}

	/**
	 * The event-log lines of a type.
	 *
	 * @param string $type The type.
	 */
	private function events( string $type ): int {
		return count( array_filter( Events::lines( 100 ), static fn( $line ) => $type === $line['type'] ) );
	}

	public function test_a_fresh_install_sends_no_email() {
		$this->failing_batch( 1 );
		$this->assertSame( 1, Entries::count_by_status()['failed'] ?? 0 );
		$this->assertSame( array(), $this->mails );
	}

	public function test_an_empty_address_means_the_admin_address() {
		$this->alert_on();
		$this->failing_batch( 1 );
		$this->assertCount( 1, $this->mails );
		$this->assertSame( 'owner@example.com', $this->mails[0]['to'] );
		$this->assertStringContainsString( '1 entry was not delivered', $this->mails[0]['subject'] );
		$this->assertStringStartsWith( '[Ada & Co] Forms to CRM: ', $this->mails[0]['subject'] );
		$this->assertNotEmpty( $this->state()['last_alert'] );
		$this->assertSame( 1, $this->events( 'alert' ) );
	}

	public function test_the_email_holds_no_personal_data_and_waits_24_hours() {
		$this->alert_on( 'ops@example.com' );
		$this->failing_batch( 3 );
		$this->assertCount( 1, $this->mails );
		$mail = $this->mails[0];
		$this->assertSame( 'ops@example.com', $mail['to'] );
		$this->assertStringContainsString( '3 entries were not delivered', $mail['subject'] );
		$this->assertStringContainsString( 'page=performant-forms-to-crm', $mail['message'] );
		foreach ( array( 'ada@example.com', 'Secretvalue', 'test-token' ) as $secret ) {
			$this->assertStringNotContainsString( $secret, $mail['subject'] . $mail['message'] );
		}
		$this->assertDoesNotMatchRegularExpression( '/[<>]/', $mail['message'], 'the body is plain text' );
		$this->assertStringNotContainsString( 'ops@example.com', (string) wp_json_encode( Events::lines( 100 ) ) );

		$this->clock( 23 * HOUR_IN_SECONDS );
		$this->failing_batch( 1 );
		$this->assertCount( 1, $this->mails );

		$this->clock( 25 * HOUR_IN_SECONDS );
		$this->failing_batch( 1 );
		$this->assertCount( 2, $this->mails );
	}

	public function test_a_broken_connection_gets_its_own_subject() {
		$this->alert_on();
		$this->queue();
		$this->answers( '401' );
		$this->run_job();
		$this->assertCount( 1, $this->mails );
		$this->assertStringEndsWith( 'the connection to HubSpot needs attention', $this->mails[0]['subject'] );
		$body = $this->mails[0]['message'];
		$this->assertDoesNotMatchRegularExpression( '/[<>]/', $body, 'the body is plain text' );
		$this->assertStringNotContainsString( 'ada@example.com', $body );
		$this->assertStringNotContainsString( 'test-token', $body );
	}

	public function test_failures_then_a_401_send_one_connection_email() {
		$this->alert_on();
		$this->queue();
		$this->queue();
		$this->queue();
		$this->answers( '400', '400', '401' );
		$this->run_job();
		$this->assertCount( 1, $this->mails );
		$this->assertStringEndsWith( 'the connection to HubSpot needs attention', $this->mails[0]['subject'] );
	}

	public function test_nothing_new_while_already_broken_sends_nothing() {
		$this->alert_on();
		update_option(
			'perfcrm_connection',
			array(
				'crm'    => 'hubspot',
				'state'  => 'broken',
				'reason' => 'token',
			),
			false
		);
		$this->queue();
		$this->run_job();
		$this->assertSame( array(), $this->mails );
	}

	public function test_the_lab_switch_makes_wp_mail_return_false() {
		perfcrm_lab_set( array( 'mail_fails' => true ) );
		$this->assertFalse( wp_mail( 'owner@example.com', 'Check', 'Body' ) );
		$this->assertSame( array(), $this->mails, 'the switch stops the mail before it is captured' );
	}

	public function test_a_failed_send_is_logged_and_tried_again() {
		$this->alert_on();
		perfcrm_lab_set( array( 'mail_fails' => true ) );
		$this->failing_batch( 1 );
		$this->assertArrayNotHasKey( 'last_alert', $this->state() );
		$this->assertSame( 1, $this->events( 'alert_failed' ) );
		$this->assertSame( array(), $this->mails );

		perfcrm_lab_set( array( 'mail_fails' => false ) );
		$this->failing_batch( 1 );
		$this->assertCount( 1, $this->mails );
		$this->assertNotEmpty( $this->state()['last_alert'] );
	}

	public function test_the_box_shows_on_entries_and_connection_once_connected() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->queue();
		foreach ( array( 'entries', 'connection' ) as $tab ) {
			$html = $this->render( $tab );
			$this->assertStringContainsString( 'Email me when entries fail or the connection breaks', $html, $tab );
			$this->assertDoesNotMatchRegularExpression( '/name="alert_on"[^>]*checked/', $html, $tab );
			$this->assertMatchesRegularExpression( '/type="email"[^>]*name="alert_email"[^>]*value=""[^>]*placeholder="owner@example.com"/', $html, $tab );
			$this->assertStringContainsString( 'Send the email to', $html, $tab );
		}

		delete_option( 'perfcrm_connection' );
		delete_option( 'perfcrm_token' );
		foreach ( array( 'entries', 'connection' ) as $tab ) {
			$this->assertStringNotContainsString( 'name="alert_on"', $this->render( $tab ), $tab );
		}
	}

	/**
	 * The screen's HTML on a tab.
	 *
	 * @param string $tab The tab.
	 */
	private function render( string $tab ): string {
		$_GET['tab'] = $tab; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		ob_start();
		Screen::render();
		return (string) ob_get_clean();
	}
}
