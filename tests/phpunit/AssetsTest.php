<?php
/**
 * The admin script and stylesheet stay within their gzipped budgets, and load only on our screen (SPEC §10, P6, P7).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Tests;

use Performant\FormsToCrm\Admin\Screen;
use Performant\FormsToCrm\Status;
use WP_UnitTestCase;

/**
 * Covers the asset budgets and Admin\Screen::assets().
 */
class AssetsTest extends WP_UnitTestCase {

	const SCRIPT_BUDGET = 15 * 1024;
	const STYLE_BUDGET  = 4 * 1024;
	const SCRIPT_HANDLE = 'perfcrm-mapping';
	const STYLE_HANDLE  = 'perfcrm-admin';
	const OTHER_SCREENS = array( 'index.php', 'plugins.php', 'tools.php' );

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		wp_dequeue_script( self::SCRIPT_HANDLE );
		wp_dequeue_style( self::STYLE_HANDLE );
		parent::tear_down();
	}

	/**
	 * The gzipped size, in bytes, of every file matching the pattern, added together.
	 *
	 * @param string $pattern A glob under assets/.
	 */
	private function gzipped_total( string $pattern ): int {
		$files = glob( dirname( __DIR__, 2 ) . '/assets/' . $pattern );
		$this->assertNotEmpty( $files, "No assets match $pattern." );
		$total = 0;
		foreach ( (array) $files as $file ) {
			$total += strlen( (string) gzencode( (string) file_get_contents( $file ), 9 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
		}
		return $total;
	}

	public function test_the_script_stays_within_its_gzipped_budget(): void {
		$this->assertLessThanOrEqual( self::SCRIPT_BUDGET, $this->gzipped_total( '*.js' ), 'assets/*.js, gzipped' );
	}

	public function test_the_stylesheet_stays_within_its_gzipped_budget(): void {
		$this->assertLessThanOrEqual( self::STYLE_BUDGET, $this->gzipped_total( '*.css' ), 'assets/*.css, gzipped' );
	}

	public function test_the_script_and_stylesheet_load_on_no_other_screen(): void {
		Screen::menu();
		foreach ( self::OTHER_SCREENS as $screen ) {
			Screen::assets( $screen );
			$this->assertFalse( wp_script_is( self::SCRIPT_HANDLE, 'enqueued' ), "Script on $screen." );
			$this->assertFalse( wp_style_is( self::STYLE_HANDLE, 'enqueued' ), "Stylesheet on $screen." );
		}
	}

	public function test_the_script_and_stylesheet_load_on_our_screen(): void {
		Screen::menu();
		$hook = get_plugin_page_hookname( Status::SCREEN, 'tools.php' );
		Screen::assets( $hook );
		$this->assertTrue( wp_script_is( self::SCRIPT_HANDLE, 'enqueued' ), 'Script on our screen.' );
		$this->assertTrue( wp_style_is( self::STYLE_HANDLE, 'enqueued' ), 'Stylesheet on our screen.' );
	}
}
