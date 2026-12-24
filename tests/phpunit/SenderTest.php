<?php
/**
 * One entry's try against the CRM lab (SPEC F4, HubSpot).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Tests;

use Performant\FormsToCrm\Entries;
use Performant\FormsToCrm\Sender;
use Performant\FormsToCrm\Tests\Support\SendFixtures;
use WP_UnitTestCase;

require_once __DIR__ . '/Support/SendFixtures.php';

/**
 * F4's HubSpot table, the properties built, and the developer hooks.
 */
class SenderTest extends WP_UnitTestCase {

	use SendFixtures;

	public function set_up() {
		parent::set_up();
		$this->set_up_sending();
	}

	public function tear_down() {
		$this->tear_down_sending();
		parent::tear_down();
	}

	/**
	 * Try an entry by id and read it back.
	 *
	 * @param int $id Row id.
	 * @return array{0: string, 1: array<string, string|null>}
	 */
	private function try_entry( int $id ): array {
		$result = Sender::try( (array) Entries::get( $id ) );
		return array( $result, (array) Entries::get( $id ) );
	}

	public function test_create_201_sends_and_forgets_the_values(): void {
		$id                = $this->queue();
		list( $r, $entry ) = $this->try_entry( $id );
		$requests          = $this->requests();
		$this->assertSame( 'sent', $r );
		$this->assertCount( 1, $requests );
		$this->assertSame( 'POST', $requests[0]['method'] );
		$this->assertSame( '/crm/v3/objects/contacts', $requests[0]['path'] );
		$this->assertSame(
			array(
				'email'     => 'ada@example.com',
				'firstname' => 'Ada',
				'lastname'  => 'Lovelace',
			),
			$requests[0]['body']['properties']
		);
		$this->assertContains( 'Authorization', $requests[0]['headers'] );
		$this->assertSame( 'sent', $entry['status'] );
		$this->assertNull( $entry['reason'] );
		$this->assertSame( '501', $entry['crm_id'] );
		$this->assertSame( '1', $entry['crm_new'] );
		$this->assertSame( '["email","firstname","lastname"]', $entry['fields'] );
		$this->assertNull( $entry['payload'] );
		$this->assertNull( $entry['next_try'] );
		$this->assertNotNull( $entry['sent_at'] );
		$this->assertSame( '1', $entry['attempts'] );
		$this->assertSame( '201', $entry['last_code'] );
		$this->assertSame( 201, $this->state()['last_code'] );
		$this->assertArrayHasKey( 'last_success', $this->state() );
	}

	public function test_create_409_is_matched(): void {
		$this->answers( 'create-409' );
		list( $r, $entry ) = $this->try_entry( $this->queue() );
		$this->assertSame( 'sent', $r );
		$this->assertCount( 1, $this->requests() );
		$this->assertSame( 'sent', $entry['status'] );
		$this->assertSame( 'matched', $entry['reason'] );
		$this->assertSame( '0', $entry['crm_new'] );
		$this->assertNull( $entry['crm_id'] );
		$this->assertSame( '[]', $entry['fields'] );
		$this->assertNull( $entry['payload'] );
	}

	public function test_update_upserts_by_email(): void {
		$this->map( 'update' );
		$this->answers( 'upsert-200-updated' );
		list( $r, $entry ) = $this->try_entry( $this->queue() );
		$requests          = $this->requests();
		$this->assertSame( 'sent', $r );
		$this->assertCount( 1, $requests );
		$this->assertSame( '/crm/v3/objects/contacts/batch/upsert', $requests[0]['path'] );
		$this->assertSame( 'ada@example.com', $requests[0]['body']['inputs'][0]['id'] );
		$this->assertSame( 'email', $requests[0]['body']['inputs'][0]['idProperty'] );
		$this->assertSame( '501', $entry['crm_id'] );
		$this->assertSame( '0', $entry['crm_new'] );
	}

	public function test_400_is_rejected_and_keeps_the_values(): void {
		$this->answers( '400' );
		list( $r, $entry ) = $this->try_entry( $this->queue() );
		$this->assertSame( 'rejected', $r );
		$this->assertSame( 'failed', $entry['status'] );
		$this->assertSame( 'rejected', $entry['reason'] );
		$this->assertSame( 'Property values were not valid', $entry['last_error'] );
		$this->assertNotNull( $entry['payload'] );
		$this->assertSame( '1', $entry['attempts'] );
		$this->assertNull( $entry['next_try'] );
		$this->assertSame( '400', $entry['last_code'] );
	}

	public function test_500_retries_then_sends(): void {
		$id = $this->queue();
		$this->answers( '500' );
		list( $r, $entry ) = $this->try_entry( $id );
		$this->assertSame( 'temporary', $r );
		$this->assertSame( 'retry', $entry['status'] );
		$this->assertSame( '1', $entry['attempts'] );
		$this->assertEqualsWithDelta( time() + 300, strtotime( $entry['next_try'] . ' UTC' ), 2 );
		$this->assertSame( array(), Entries::due( gmdate( 'Y-m-d H:i:s' ), 20 ) );

		$this->clock( 301 );
		$this->assertCount( 1, Entries::due( gmdate( 'Y-m-d H:i:s', time() + 301 ), 20 ) );
		list( $r, $entry ) = $this->try_entry( $id );
		$this->assertSame( 'sent', $r );
		$this->assertSame( 'sent', $entry['status'] );
		$this->assertSame( '2', $entry['attempts'] );
	}

	public function test_five_temporary_tries_give_up(): void {
		$id     = $this->queue();
		$offset = 0;
		$this->answers( '500', '500', '500', '500', '500' );
		foreach ( array( 300, 1800, 7200, 43200, 0 ) as $delay ) {
			list( $r, $entry ) = $this->try_entry( $id );
			$this->assertSame( 'temporary', $r );
			$offset += $delay + 1;
			$this->clock( $offset );
		}
		$this->assertSame( 'failed', $entry['status'] );
		$this->assertSame( 'gave_up', $entry['reason'] );
		$this->assertSame( '5', $entry['attempts'] );
		$this->assertNull( $entry['next_try'] );
		$this->assertNotNull( $entry['payload'] );
		$this->assertSame( array(), Entries::due( gmdate( 'Y-m-d H:i:s', time() + $offset + DAY_IN_SECONDS ), 20 ) );
	}

	/**
	 * F4's table for the answers the acceptance criteria name.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string, 3: string|null, 4: string, 5: int}>
	 */
	public function answer_table(): array {
		return array(
			'upsert 207' => array( 'upsert-207', 'rejected', 'failed', 'rejected', '1', 207 ),
			'477'        => array( '477', 'pause', 'queued', null, '0', 477 ),
			'200 empty'  => array( '200-empty', 'temporary', 'retry', null, '1', 200 ),
			'timeout'    => array( 'timeout', 'temporary', 'retry', null, '1', 0 ),
			'403'        => array( '403', 'broken', 'queued', null, '0', 403 ),
		);
	}

	/**
	 * Each answer ends as F4's table says.
	 *
	 * @dataProvider answer_table
	 * @param string      $answer   The lab's answer.
	 * @param string      $result   Sender::try()'s result.
	 * @param string      $status   The entry's status.
	 * @param string|null $reason   The entry's reason.
	 * @param string      $attempts The entry's attempts.
	 * @param int         $code     `perfcrm_state.last_code`.
	 */
	public function test_answers( string $answer, string $result, string $status, ?string $reason, string $attempts, int $code ): void {
		if ( 'upsert-207' === $answer ) {
			$this->map( 'update' );
		}
		$this->answers( $answer );
		list( $r, $entry ) = $this->try_entry( $this->queue() );
		$this->assertSame( $result, $r );
		$this->assertSame( $status, $entry['status'] );
		$this->assertSame( $reason, $entry['reason'] );
		$this->assertSame( $attempts, $entry['attempts'] );
		$this->assertNotNull( $entry['payload'] );
		$state = $this->state();
		$this->assertSame( $code, $state['last_code'] );
		if ( 200 !== $code ) {
			$this->assertArrayNotHasKey( 'last_success', $state );
		}
		if ( '477' === $answer ) {
			$this->assertEqualsWithDelta( time() + HOUR_IN_SECONDS, strtotime( $state['paused_until'] . ' UTC' ), 2 );
			$this->assertSame( 0, (int) ( $state['consecutive_429'] ?? 0 ) );
		}
		if ( '403' === $answer ) {
			$connection = (array) get_option( 'perfcrm_connection' );
			$this->assertSame( 'broken', $connection['state'] );
			$this->assertSame( 'scope', $connection['reason'] );
		}
		if ( 'upsert-207' === $answer ) {
			$this->assertSame( 'Property values were not valid', $entry['last_error'] );
		}
	}

	public function test_deleted_mapping_is_rejected_without_a_request(): void {
		delete_option( 'perfcrm_mappings' );
		list( $r, $entry ) = $this->try_entry( $this->queue() );
		$this->assertSame( 'rejected', $r );
		$this->assertSame( array(), $this->requests() );
		$this->assertSame( 'failed', $entry['status'] );
		$this->assertSame( 'rejected', $entry['reason'] );
		$this->assertSame( 'This form is no longer mapped', $entry['last_error'] );
	}

	public function test_one_word_name_sends_the_first_name_only(): void {
		$this->try_entry( $this->queue( array( 'your-name' => 'Ada' ) ) );
		$this->assertSame(
			array(
				'email'     => 'ada@example.com',
				'firstname' => 'Ada',
			),
			$this->requests()[0]['body']['properties']
		);
	}

	public function test_values_no_longer_paired_or_known_are_left_out(): void {
		$mappings                     = (array) get_option( 'perfcrm_mappings' );
		$mappings['cf7:1']['pairs'][] = array(
			'form_field' => 'your-subject',
			'crm_field'  => 'gone_from_hubspot',
		);
		update_option( 'perfcrm_mappings', $mappings, false );
		$this->try_entry(
			$this->queue(
				array(
					'your-name'    => 'Ada Lovelace',
					'your-subject' => 'Engines',
					'unpaired'     => 'x',
				)
			)
		);
		$this->assertSame( array( 'email', 'firstname', 'lastname' ), array_keys( $this->requests()[0]['body']['properties'] ) );
	}

	public function test_request_properties_filter_cannot_add_a_key_or_remove_email(): void {
		$seen = null;
		add_filter(
			'perfcrm_request_properties',
			static function ( array $properties, array $entry ) use ( &$seen ) {
				$seen = $entry;
				unset( $properties['email'] );
				$properties['lastname'] = 'Byron';
				$properties['phone']    = '123';
				return $properties;
			},
			10,
			2
		);
		$this->try_entry( $this->queue() );
		$this->assertSame(
			array(
				'email'     => 'ada@example.com',
				'firstname' => 'Ada',
				'lastname'  => 'Byron',
			),
			$this->requests()[0]['body']['properties']
		);
		$this->assertIsArray( $seen );
		$this->assertArrayNotHasKey( 'payload', $seen );
	}

	public function test_sent_action_fires_once(): void {
		$calls = array();
		add_action(
			'perfcrm_entry_sent',
			static function ( ...$args ) use ( &$calls ) {
				$calls[] = $args;
			},
			10,
			3
		);
		$id = $this->queue();
		$this->try_entry( $id );
		$this->assertSame( array( array( $id, 'hubspot', '501' ) ), $calls );
	}

	public function test_failed_action_fires_once(): void {
		$calls = array();
		add_action(
			'perfcrm_entry_failed',
			static function ( ...$args ) use ( &$calls ) {
				$calls[] = $args;
			},
			10,
			3
		);
		$this->answers( '400' );
		$id = $this->queue();
		$this->try_entry( $id );
		$this->assertSame( array( array( $id, 'rejected', 400 ) ), $calls );
	}

	public function test_pipedrive_402_breaks_the_connection_and_holds_the_entry(): void {
		$this->use_pipedrive();
		$id = $this->queue();
		$this->answers( '402' );
		list( $r, $entry ) = $this->try_entry( $id );
		$this->assertSame( 'broken', $r );
		$this->assertSame( 'queued', $entry['status'] );
		$this->assertSame( '0', $entry['attempts'] );
		$this->assertSame( 'broken', get_option( 'perfcrm_connection' )['state'] );
		$this->assertSame( 'account', get_option( 'perfcrm_connection' )['reason'] );
	}

	public function test_pipedrive_403_pauses_an_hour_and_counts_the_try(): void {
		$this->use_pipedrive();
		update_option( 'perfcrm_state', array( 'consecutive_429' => 2 ), false );
		$id = $this->queue();
		$this->answers( '403' );
		list( $r, $entry ) = $this->try_entry( $id );
		$this->assertSame( 'pause', $r );
		$this->assertSame( 'retry', $entry['status'] );
		$this->assertSame( '1', $entry['attempts'] );
		$this->assertSame( 2, $this->state()['consecutive_429'] );
		$this->assertEqualsWithDelta( time() + 3600, strtotime( $this->state()['paused_until'] . ' UTC' ), 3 );
	}

	public function test_five_pipedrive_403s_give_up(): void {
		$this->use_pipedrive();
		$id     = $this->queue();
		$offset = 0;
		$this->answers( '403', '403', '403', '403', '403' );
		foreach ( array( 3601, 7201, 10801, 50000, 0 ) as $delay ) {
			list( $r, $entry ) = $this->try_entry( $id );
			$this->assertSame( 'pause', $r );
			$offset += $delay;
			$this->clock( $offset );
		}
		$this->assertSame( 'failed', $entry['status'] );
		$this->assertSame( 'gave_up', $entry['reason'] );
		$this->assertSame( '5', $entry['attempts'] );
	}
}
