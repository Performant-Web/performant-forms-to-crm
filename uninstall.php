<?php
/**
 * Uninstall: the table, every option and the scheduled jobs, on every site (SPEC §14). The work is Lifecycle::uninstall().
 *
 * @package Performant\FormsToCrm
 */

// This file must parse on old PHP, as the bootstrap does: no PHP 8 syntax here.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/src/Requirements.php';

// Below the minimums the PHP 8 classes can't load: delete nothing and return quietly (provisional, issue #12).
if ( ! Performant\FormsToCrm\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\FormsToCrm\Autoloader::register( __DIR__ . '/src' );
Performant\FormsToCrm\Lifecycle::uninstall();
