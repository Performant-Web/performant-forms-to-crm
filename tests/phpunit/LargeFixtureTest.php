<?php
/**
 * SPEC §10's budgets at 10,000 entries (SPEC §12, Must never 9). Nightly only:
 * `phpunit --group large`. Without it every test here skips: WordPress's test bootstrap sets its own
 * --exclude-group, which replaces any exclusion in phpunit.xml.dist, so the group can't be left out there.
 * Time is written to stderr as a trend; it is not asserted.
 *
 * @package Performant\FormsToCrm
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Tests read our own table directly.

namespace Performant\FormsToCrm\Tests;

use Performant\FormsToCrm\Admin\Screen;
use Performant\FormsToCrm\Core\Clock;
use Performant\FormsToCrm\Core\Jobs;
use Performant\FormsToCrm\Entries;
use Performant\FormsToCrm\Jobs\CleanupJob;
use Performant\FormsToCrm\Jobs\SendJob;
use Performant\FormsToCrm\Tests\Support\SendFixtures;
use PHPUnit\Framework\Assert;
use ReflectionProperty;
use WP_REST_Request;
use WP_UnitTestCase;

require_once __DIR__ . '/Support/SendFixtures.php';

/**
 * The large product fixture through each screen tab, the jobs and a submission.
 *
 * The group is declared here, not in the file docblock: PHPUnit reads only the class's.
 *
 * @group large
 */
class LargeFixtureTest extends WP_UnitTestCase {

	use SendFixtures;

	/**
	 * Whether set-up got as far as creating the fixture.
	 *
	 * @var bool
	 */
	private bool $ready = false;

	/**
	 * Whether the command line asks for the large group. PHPUnit 9.6 takes `--group large` and `--group=large`, each
	 * with an optional comma list, and a repeated option adds groups, so every `--group` is read.
	 *
	 * @param string[] $argv The command line.
	 * @return bool
	 */
	public static function asks_for_large_group( array $argv ): bool {
		$args = array_values( $argv );
		foreach ( $args as $at => $arg ) {
			if ( '--group' === $arg ) {
				$value = (string) ( $args[ $at + 1 ] ?? '' );
			} elseif ( str_starts_with( (string) $arg, '--group=' ) ) {
				$value = substr( (string) $arg, strlen( '--group=' ) );
			} else {
				continue;
			}
			if ( in_array( 'large', explode( ',', $value ), true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Remove the fixture's rows if a run left any behind: they belong to no test and would change the next run's counts.
	 */
	public static function tear_down_after_class(): void {
		global $wpdb;
		$left = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Entries::table() . " WHERE source = 'cf7' AND form_id = 1 AND email LIKE 'user%@example.com'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Our own table; no values from outside.
		Assert::assertSame( 0, $left, 'Fixture rows left behind by the large group.' );
		parent::tear_down_after_class();
	}

	public function set_up() {
		parent::set_up();
		if ( ! self::asks_for_large_group( (array) ( $GLOBALS['argv'] ?? array() ) ) ) {
			$this->markTestSkipped( 'Nightly only: run with --group large.' );
		}
		$this->set_up_sending();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( 10000, require dirname( __DIR__ ) . '/fixtures/entries-large.php' );
		$this->ready = true;
		$this->assertSame( 10000, array_sum( Entries::count_by_status() ) );
	}

	public function tear_down() {
		unset( $_GET['tab'] );
		if ( $this->ready ) {
			$this->tear_down_sending();
		}
		parent::tear_down();
	}

	/**
	 * Write a time to stderr.
	 *
	 * @param string $what  What ran.
	 * @param float  $start microtime(true) before it.
	 */
	private function record( string $what, float $start ): void {
		fwrite( STDERR, sprintf( "\n[large] %s: %d ms\n", $what, round( ( microtime( true ) - $start ) * 1000 ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Our queries (SPEC §10's definition) while a callable runs.
	 *
	 * @param callable $run What to run.
	 * @return string[] One line each.
	 */
	private function ours( callable $run ): array {
		global $wpdb;
		if ( ! defined( 'SAVEQUERIES' ) ) {
			define( 'SAVEQUERIES', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own constant.
		}
		if ( ! SAVEQUERIES ) {
			$this->markTestSkipped( 'SAVEQUERIES is defined false.' );
		}
		wp_cache_flush();
		$wpdb->queries = array();
		$run();
		$ours = array_filter(
			$wpdb->queries,
			static fn( $query ) => 1 === preg_match( '/Performant\\\\FormsToCrm\\\\(?!Tests\\\\)/', (string) $query[2] ) && ! str_contains( (string) $query[2], 'Performant\\FormsToCrm\\Core\\Jobs' ) && ! str_contains( (string) $query[2], 'ActionScheduler' )
		);
		return array_map( static fn( $query ) => $query[0] . ' <- ' . $query[2], $ours );
	}

	/**
	 * The three tabs.
	 *
	 * @return array<string, array{string}>
	 */
	public static function tabs(): array {
		return array(
			'Entries'    => array( 'entries' ),
			'Forms'      => array( 'forms' ),
			'Connection' => array( 'connection' ),
		);
	}

	/**
	 * One tab's budget.
	 *
	 * @dataProvider tabs
	 * @param string $tab The tab.
	 */
	public function test_each_tab_stays_within_twelve_queries_of_ours( string $tab ): void {
		$_GET['tab'] = $tab;
		$start       = microtime( true );
		$ours        = $this->ours(
			static function (): void {
				ob_start();
				Screen::render();
				ob_end_clean();
			}
		);
		$this->record( "{$tab} tab", $start );
		$this->assertLessThanOrEqual( 12, count( $ours ), "Our queries:\n" . implode( "\n", $ours ) );
	}

	public function test_a_send_batch_sends_at_most_twenty_entries(): void {
		$this->clock( 3 * HOUR_IN_SECONDS ); // The fixture's queued and retry rows are due 2 hours from now.
		$this->answers( ...array_fill( 0, 25, 'create-201' ) );
		$this->clear_send_run();
		$start = microtime( true );
		Jobs::run_now( SendJob::NAME );
		$this->record( 'send batch', $start );
		$this->assertCount( 20, $this->requests() );
		$this->assertSame( 2522, Entries::count_by_status()['sent'], '2,502 sent in the fixture and 20 more.' );
	}

	public function test_a_cleanup_batch_deletes_five_hundred_rows(): void {
		Clock::set_offset( 31 * DAY_IN_SECONDS );
		$start = microtime( true );
		CleanupJob::batch();
		$this->record( 'cleanup batch', $start );
		$this->assertSame( 9500, array_sum( Entries::count_by_status() ) );
	}

	public function test_a_submission_at_ten_thousand_rows_leaves_ten_thousand(): void {
		if ( ! defined( 'WPCF7_VERSION' ) ) {
			$this->markTestSkipped( 'Contact Form 7 is not active.' );
		}
		add_filter( 'wpcf7_skip_spam_check', '__return_true' );
		add_filter( 'pre_wp_mail', '__return_true' );
		// Contact Form 7 connects to the filesystem on a submission and raises a notice when the web root isn't the test user's.
		add_filter(
			'filesystem_method',
			static function () {
				return 'direct';
			}
		);
		$form = \WPCF7_ContactForm::get_template();
		$form->set_title( 'Large' );
		$form->set_properties( array( 'form' => '[text* your-name] [email* your-email] [submit]' ) );
		$id = (int) $form->save();
		$this->map( 'keep' );
		$mappings                 = (array) get_option( 'perfcrm_mappings' );
		$mappings[ 'cf7:' . $id ] = array_merge( $mappings['cf7:1'], array( 'form_id' => $id ) );
		update_option( 'perfcrm_mappings', $mappings, false );

		$post     = array(
			'_wpcf7_unit_tag' => 'wpcf7-f' . $id . '-o1',
			'your-name'       => 'Ada Lovelace',
			'your-email'      => 'ada@example.com',
		);
		$_POST    = $post; // phpcs:ignore WordPress.Security.NonceVerification
		$property = new ReflectionProperty( 'WPCF7_Submission', 'instance' );
		$property->setAccessible( true );
		$property->setValue( null, null );
		$request = new WP_REST_Request( 'POST', "/contact-form-7/v1/contact-forms/{$id}/feedback" );
		$request->set_header( 'content-type', 'multipart/form-data' );
		$request->set_body_params( $post );
		$start = microtime( true );
		rest_do_request( $request );
		$this->record( 'submission', $start );
		$property->setValue( null, null );

		$this->assertSame( 10000, array_sum( Entries::count_by_status() ) );
		$this->assertSame( 1, (int) $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( 'SELECT COUNT(*) FROM ' . Entries::table() . ' WHERE form_id = %d', $id ) ) );
	}
}
