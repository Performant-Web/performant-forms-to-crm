<?php
/**
 * Contact Form 7's classes as PHPStan needs to see them (the plugin isn't a dependency; see src/Integrations/README.md).
 *
 * @package Performant\FormsToCrm
 */

// phpcs:ignoreFile

class WPCF7_FormTag {
	/** @var string */
	public $name = '';
	/** @var string */
	public $basetype = '';
}

class WPCF7_ContactForm {
	/** @return array<int, WPCF7_ContactForm> */
	public static function find( $args = '' ) {
		return array();
	}

	/** @return WPCF7_ContactForm|null */
	public static function get_instance( $post ) {
		return null;
	}

	/** @return array<int, WPCF7_FormTag> */
	public function scan_form_tags( $cond = null ) {
		return array();
	}

	public function id() {
		return 0;
	}

	public function title() {
		return '';
	}
}

class WPCF7_Submission {
	/** @return WPCF7_Submission|null */
	public static function get_instance( $contact_form = null, $options = '' ) {
		return null;
	}

	public function get_posted_data( $name = '' ) {
		return null;
	}
}
