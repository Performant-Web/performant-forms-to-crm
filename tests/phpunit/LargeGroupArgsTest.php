<?php
/**
 * The command line check that decides whether LargeFixtureTest runs (issue #86).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Tests;

use WP_UnitTestCase;

require_once __DIR__ . '/LargeFixtureTest.php';

/**
 * Covers LargeFixtureTest::asks_for_large_group(), which must read every form PHPUnit accepts, so a nightly run
 * invoked as `--group=large` isn't skipped and reported green.
 */
class LargeGroupArgsTest extends WP_UnitTestCase {

	/**
	 * Command lines and whether they ask for the large group.
	 *
	 * @return array<string, array{string[], bool}>
	 */
	public static function command_lines(): array {
		return array(
			'space form'                => array( array( 'phpunit', '--group', 'large' ), true ),
			'equals form'               => array( array( 'phpunit', '--group=large' ), true ),
			'comma list, space form'    => array( array( 'phpunit', '--group', 'foo,large' ), true ),
			'comma list, equals form'   => array( array( 'phpunit', '--group=foo,large' ), true ),
			'large is not the first'    => array( array( 'phpunit', '--group', 'foo', '--group', 'large' ), true ),
			'large is the first of two' => array( array( 'phpunit', '--group', 'large', '--group=foo' ), true ),
			'no group at all'           => array( array( 'phpunit' ), false ),
			'another group'             => array( array( 'phpunit', '--group', 'small' ), false ),
			'a longer name'             => array( array( 'phpunit', '--group=largely' ), false ),
			'large as a filter'         => array( array( 'phpunit', '--filter', 'large' ), false ),
			'group as the last token'   => array( array( 'phpunit', '--group' ), false ),
		);
	}

	/**
	 * Each command line gives the answer PHPUnit would.
	 *
	 * @dataProvider command_lines
	 * @param string[] $argv     The command line.
	 * @param bool     $expected Whether the large group is asked for.
	 */
	public function test_reads_every_form_of_the_group_option( array $argv, bool $expected ): void {
		$this->assertSame( $expected, LargeFixtureTest::asks_for_large_group( $argv ) );
	}
}
