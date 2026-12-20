<?php
/**
 * Event log tests.
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Tests;

use Performant\FormsToCrm\Core\Clock;
use Performant\FormsToCrm\Core\Events;
use WP_UnitTestCase;

/**
 * Covers CORE C6.
 */
class EventsTest extends WP_UnitTestCase {

	public function tear_down() {
		Clock::set_offset( 0 );
		delete_option( Events::OPTION );
		parent::tear_down();
	}

	public function test_keeps_the_newest_thousand() {
		for ( $i = 0; $i < 1005; $i++ ) {
			Events::record( 'test', array( 'n' => $i ) );
		}
		$lines = Events::lines( 5000 );
		$this->assertCount( 1000, $lines );
		$this->assertSame( 1004, $lines[0]['context']['n'] );
		$this->assertSame( 5, $lines[999]['context']['n'] );
	}

	public function test_drops_lines_older_than_thirty_days_on_the_next_write() {
		Events::record( 'old' );
		Clock::set_offset( 31 * DAY_IN_SECONDS );
		Events::record( 'new' );
		$lines = Events::lines();
		$this->assertCount( 1, $lines );
		$this->assertSame( 'new', $lines[0]['type'] );
	}

	public function test_failure_has_error_level_and_message() {
		Events::failure( 'capture', 'Could not save' );
		$line = Events::lines( 1 )[0];
		$this->assertSame( 'error', $line['level'] );
		$this->assertSame( 'Could not save', $line['message'] );
	}

	public function test_log_is_not_autoloaded() {
		Events::record( 'x' );
		$this->assertArrayNotHasKey( Events::OPTION, wp_load_alloptions() );
	}
}
