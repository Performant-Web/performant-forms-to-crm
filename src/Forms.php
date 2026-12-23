<?php
/**
 * The registry of form plugin integrations.
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm;

use Performant\FormsToCrm\Integrations\ContactForm7;
use Performant\FormsToCrm\Integrations\FluentForms;
use Performant\FormsToCrm\Integrations\Integration;

/**
 * Knows which integrations have their plugin active. An inactive plugin's integration class is never loaded.
 */
final class Forms {

	/**
	 * Source => [ integration class, the constant that shows the plugin is loaded ]. WPForms comes in milestone 3.
	 */
	private const KNOWN = array(
		'cf7'         => array( ContactForm7::class, 'WPCF7_VERSION' ),
		'fluentforms' => array( FluentForms::class, 'FLUENTFORM_VERSION' ),
	);

	/**
	 * The integrations whose plugin is active, keyed by source.
	 *
	 * @return array<string, Integration>
	 */
	public static function all(): array {
		$active = array();
		foreach ( self::KNOWN as $source => $known ) {
			if ( defined( $known[1] ) ) {
				$active[ $source ] = new $known[0]();
			}
		}
		return $active;
	}

	/**
	 * One integration, or null when its plugin is not active.
	 *
	 * @param string $source The source name, such as cf7.
	 */
	public static function get( string $source ): ?Integration {
		return self::all()[ $source ] ?? null;
	}

	/**
	 * Listens on every active and supported integration.
	 *
	 * @param callable $handler Receives ( string $source, int $form_id, callable $reader ).
	 */
	public static function listen( callable $handler ): void {
		foreach ( self::all() as $integration ) {
			if ( $integration->is_supported() ) {
				$integration->listen( $handler );
			}
		}
	}
}
