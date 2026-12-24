<?php
/**
 * A connected HubSpot, a mapped form and queued entries, for the send tests.
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Tests\Support;

use Performant\FormsToCrm\Core\Clock;
use Performant\FormsToCrm\Core\Jobs;
use Performant\FormsToCrm\Crm\Fields;
use Performant\FormsToCrm\Entries;
use Performant\FormsToCrm\Lifecycle;

require_once __DIR__ . '/RealTables.php';

/**
 * Set-up and helpers shared by SenderTest and SendJobTest. Uses RealTables.
 */
trait SendFixtures {

	use RealTables;

	/**
	 * Connect HubSpot, store its fields and the mapping of form cf7:1, with an empty table and lab.
	 */
	protected function set_up_sending(): void {
		$this->use_real_tables();
		delete_option( 'perfcrm_db_version' );
		Lifecycle::ensure_installed();
		Entries::delete_all();
		foreach ( array( 'perfcrm_mappings', 'perfcrm_log', 'perfcrm_state', 'perfcrm_lock_send' ) as $option ) {
			delete_option( $option );
		}
		$this->clear_send_run();
		perfcrm_lab_reset();
		Clock::set_offset( 0 );
		update_option( 'perfcrm_token', 'test-token-xxxxxxxxxxxxxxxxxxxx', false );
		update_option(
			'perfcrm_connection',
			array(
				'crm'   => 'hubspot',
				'state' => 'connected',
			),
			false
		);
		Fields::store(
			array(
				array(
					'key'     => 'firstname',
					'label'   => 'First name',
					'builtin' => true,
				),
				array(
					'key'     => 'lastname',
					'label'   => 'Last name',
					'builtin' => true,
				),
				array(
					'key'     => 'company',
					'label'   => 'Company',
					'builtin' => true,
				),
			)
		);
		$this->map( 'keep' );
	}

	/**
	 * Connect Pipedrive (company acme) instead of HubSpot, and map the form for it.
	 */
	protected function use_pipedrive(): void {
		update_option(
			'perfcrm_connection',
			array(
				'crm'     => 'pipedrive',
				'state'   => 'connected',
				'company' => 'acme',
			),
			false
		);
		$mappings                 = (array) get_option( 'perfcrm_mappings' );
		$mappings['cf7:1']['crm'] = 'pipedrive';
		update_option( 'perfcrm_mappings', $mappings, false );
	}

	/**
	 * Put everything back.
	 */
	protected function tear_down_sending(): void {
		perfcrm_lab_reset();
		Clock::set_offset( 0 );
		Entries::delete_all();
		$this->clear_send_run();
		$this->remove_our_options();
	}

	/**
	 * Remove the send job's scheduled run.
	 */
	protected function clear_send_run(): void {
		wp_clear_scheduled_hook( Jobs::HOOK_PREFIX . 'send' );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( Jobs::HOOK_PREFIX . 'send', array(), Jobs::GROUP );
		}
	}

	/**
	 * Store the mapping of form cf7:1: the name as the full name, the subject as the company.
	 *
	 * @param string $existing `keep` or `update`.
	 * @param bool   $on       Whether the mapping is on.
	 */
	protected function map( string $existing, bool $on = true ): void {
		update_option(
			'perfcrm_mappings',
			array(
				'cf7:1' => array(
					'crm'           => 'hubspot',
					'source'        => 'cf7',
					'form_id'       => 1,
					'on'            => $on,
					'email_field'   => 'your-email',
					'consent_field' => null,
					'existing'      => $existing,
					'pairs'         => array(
						array(
							'form_field' => 'your-name',
							'crm_field'  => Fields::FULLNAME,
						),
					),
				),
			),
			false
		);
	}

	/**
	 * Insert a queued entry, as F3 stores one.
	 *
	 * @param array<string, string> $values Form field => value.
	 * @return int The row's id.
	 */
	protected function queue( array $values = array( 'your-name' => 'Ada Lovelace' ) ): int {
		$now = Clock::mysql();
		return Entries::insert(
			array(
				'source'   => 'cf7',
				'form_id'  => 1,
				'crm'      => 'hubspot',
				'created'  => $now,
				'status'   => 'queued',
				'email'    => 'ada@example.com',
				'payload'  => (string) wp_json_encode( $values ),
				'next_try' => $now,
				'attempts' => 0,
			)
		);
	}

	/**
	 * The lab's answers, in order, for the next requests.
	 *
	 * @param string ...$answers Answer names.
	 */
	protected function answers( string ...$answers ): void {
		perfcrm_lab_set( array( 'queue' => $answers ) );
	}

	/**
	 * The requests the lab saw.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	protected function requests(): array {
		return perfcrm_lab_requests();
	}

	/**
	 * The `perfcrm_state` option.
	 *
	 * @return array<string, mixed>
	 */
	protected function state(): array {
		return (array) get_option( 'perfcrm_state', array() );
	}

	/**
	 * Move the product's clock (through the lab, which keeps it across perfcrm_lab_set()).
	 *
	 * @param int $seconds Seconds from the real time.
	 */
	protected function clock( int $seconds ): void {
		perfcrm_lab_set( array( 'clock_offset' => $seconds ) );
	}
}
