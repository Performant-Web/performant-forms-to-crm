<?php
/**
 * Plugin entry point.
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm;

use Performant\FormsToCrm\Core\Jobs;
use Performant\FormsToCrm\Jobs\CleanupJob;
use Performant\FormsToCrm\Jobs\SendJob;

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
		Admin\Screen::register();
		Privacy::register();
		if ( is_admin() ) {
			add_filter( 'debug_information', array( Status::class, 'debug_information' ) );
		}
		Jobs::register(
			CleanupJob::NAME,
			array(
				'callback'   => array( CleanupJob::class, 'batch' ),
				'time_limit' => 20,
			)
		);
		Jobs::register(
			SendJob::NAME,
			array(
				'callback'   => array( SendJob::class, 'batch' ),
				'time_limit' => SendJob::TIME_LIMIT,
			)
		);
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'performant-crm', Cli::class );
		}
		Forms::listen( array( Capture::class, 'submission' ) );

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perfcrm_loaded' );
	}
}
