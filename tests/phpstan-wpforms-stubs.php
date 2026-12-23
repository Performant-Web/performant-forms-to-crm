<?php
/**
 * WPForms' functions as PHPStan needs to see them (the plugin isn't a dependency; see src/Integrations/README.md).
 *
 * @package Performant\FormsToCrm
 */

// phpcs:ignoreFile

/** @return array|false|null */
function wpforms_decode( $data ) {
	return false;
}
