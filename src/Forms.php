<?php
/**
 * The registry of form plugin integrations.
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm;

use Performant\FormsToCrm\Integrations\ContactForm7;
use Performant\FormsToCrm\Integrations\FluentForms;
use Performant\FormsToCrm\Integrations\FormidableForms;
use Performant\FormsToCrm\Integrations\Integration;
use Performant\FormsToCrm\Integrations\NinjaForms;
use Performant\FormsToCrm\Integrations\WPForms;

/**
 * Knows which integrations have their plugin active. An inactive plugin's integration class is never loaded.
 */
final class Forms {

	/**
	 * Source => [ integration class, the constant (or, with no constant, the function) that shows the plugin is loaded ].
	 */
	private const KNOWN = array(
		'cf7'         => array( ContactForm7::class, 'WPCF7_VERSION' ),
		'fluentforms' => array( FluentForms::class, 'FLUENTFORM_VERSION' ),
		'formidable'  => array( FormidableForms::class, 'load_formidable_forms' ),
		'ninjaforms'  => array( NinjaForms::class, 'Ninja_Forms::VERSION' ),
		'wpforms'     => array( WPForms::class, 'WPFORMS_VERSION' ),
	);

	/**
	 * The integrations whose plugin is active, keyed by source.
	 *
	 * @return array<string, Integration>
	 */
	public static function all(): array {
		$active = array();
		foreach ( self::KNOWN as $source => $known ) {
			if ( defined( $known[1] ) || function_exists( $known[1] ) ) {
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
	 * A source's readable plugin name, whether or not its plugin is active.
	 *
	 * Constructing a known integration calls nothing of the form plugin, so an inactive plugin
	 * still gets its name; an unknown source is shown as it is.
	 *
	 * @param string $source The source name, such as cf7.
	 */
	public static function label( string $source ): string {
		if ( ! isset( self::KNOWN[ $source ] ) ) {
			return $source;
		}
		$class = self::KNOWN[ $source ][0];
		return ( new $class() )->label();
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
