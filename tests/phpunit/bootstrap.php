<?php
/**
 * PHPUnit bootstrap: loads the WordPress test suite (wp-env tests-cli sets WP_TESTS_DIR) and the plugin.
 *
 * @package Performant\FormsToCrm
 */

$perfcrm_tests_dir = getenv( 'WP_TESTS_DIR' );
if ( ! $perfcrm_tests_dir ) {
	$perfcrm_tests_dir = '/wordpress-phpunit';
}

if ( ! file_exists( $perfcrm_tests_dir . '/includes/functions.php' ) ) {
	fwrite( STDERR, "WordPress test suite not found in {$perfcrm_tests_dir}. Run the tests inside wp-env (see CLAUDE.md).\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.Security.EscapeOutput.OutputNotEscaped
	exit( 1 );
}

// The WordPress test suite reads this exact name.
define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__, 2 ) . '/vendor/yoast/phpunit-polyfills' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound

require_once $perfcrm_tests_dir . '/includes/functions.php';
require_once __DIR__ . '/accessible.php';

// WooCommerce, when the site has it (bin/dev up with WOOCOMMERCE=on); its tests skip without it.
$perfcrm_woocommerce = dirname( __DIR__, 3 ) . '/woocommerce/woocommerce.php';

// Contact Form 7 (bin/dev up with CONTACT_FORM_7=on, the default).
$perfcrm_cf7 = dirname( __DIR__, 3 ) . '/contact-form-7/wp-contact-form-7.php';

// Fluent Forms (bin/dev up with FLUENT_FORMS=on, the default).
$perfcrm_fluent = dirname( __DIR__, 3 ) . '/fluentform/fluentform.php';

// WPForms Lite (bin/dev up with WPFORMS=on, the default).
$perfcrm_wpforms = dirname( __DIR__, 3 ) . '/wpforms-lite/wpforms.php';

// Formidable Forms (bin/dev up with FORMIDABLE=on, the default).
$perfcrm_formidable = dirname( __DIR__, 3 ) . '/formidable/formidable.php';

// Ninja Forms (bin/dev up with NINJA_FORMS=on, the default).
$perfcrm_ninja = dirname( __DIR__, 3 ) . '/ninja-forms/ninja-forms.php';

tests_add_filter(
	'muplugins_loaded',
	static function () use ( $perfcrm_woocommerce, $perfcrm_cf7, $perfcrm_fluent, $perfcrm_wpforms, $perfcrm_formidable, $perfcrm_ninja ) {
		// The dev-only CRM lab (SPEC §12): recorded HubSpot answers, a mail switch and the test clock.
		require_once dirname( __DIR__ ) . '/e2e/fixtures/crm-lab.php';
		if ( file_exists( $perfcrm_cf7 ) ) {
			require $perfcrm_cf7;
		}
		if ( file_exists( $perfcrm_fluent ) ) {
			require $perfcrm_fluent;
		}
		if ( file_exists( $perfcrm_wpforms ) ) {
			require $perfcrm_wpforms;
		}
		if ( file_exists( $perfcrm_formidable ) ) {
			require $perfcrm_formidable;
		}
		if ( file_exists( $perfcrm_ninja ) ) {
			require $perfcrm_ninja;
		}
		if ( file_exists( $perfcrm_woocommerce ) ) {
			require $perfcrm_woocommerce;
		}
		require dirname( __DIR__, 2 ) . '/performant-forms-to-crm.php';
	}
);

// Fluent Forms' tables in the test database (its activation creates them in the site's database, not this one).
tests_add_filter(
	'setup_theme',
	static function () {
		if ( class_exists( '\\FluentForm\\Database\\DBMigrator' ) ) {
			\FluentForm\Database\DBMigrator::run();
		}
	}
);

// Formidable Forms' tables in the test database (its activation creates them in the site's database, not this one).
tests_add_filter(
	'setup_theme',
	static function () {
		if ( class_exists( 'FrmMigrate' ) ) {
			( new FrmMigrate() )->upgrade();
		}
	}
);

// Ninja Forms' tables in the test database (its activation creates them in the site's database, not this one).
tests_add_filter(
	'setup_theme',
	static function () {
		if ( class_exists( 'NF_Database_Migrations' ) ) {
			( new NF_Database_Migrations() )->migrate();
		}
	}
);

// WooCommerce's tables in the test database, as its own test suite creates them.
tests_add_filter(
	'setup_theme',
	static function () {
		if ( class_exists( 'WC_Install' ) ) {
			WC_Install::install();
			// Headers are already sent in a test run: no session cookie at logout.
			add_filter( 'woocommerce_set_cookie_enabled', '__return_false' );
		}
	}
);

require $perfcrm_tests_dir . '/includes/bootstrap.php';

// get_plugin_data() for the header tests.
require_once ABSPATH . 'wp-admin/includes/plugin.php';
