<?php
/**
 * Plugin entry point.
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm;

use Performant\FormsToCrm\Core\Jobs;
use Performant\FormsToCrm\Jobs\CleanupJob;

/**
 * Wires the components together on plugins_loaded. Components are added as they're built (SPEC §9, ROADMAP).
 */
final class Plugin {

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Hook everything up, once.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		Lifecycle::register();
		Rest::register();
		Jobs::register(
			CleanupJob::NAME,
			array(
				'callback'   => array( CleanupJob::class, 'batch' ),
				'time_limit' => 20,
			)
		);
		Forms::listen( array( Capture::class, 'submission' ) );

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perfcrm_loaded' );
	}
}
