<?php
/**
 * Formidable Forms' classes as PHPStan needs to see them (the plugin isn't a dependency; see src/Integrations/README.md).
 *
 * @package Performant\FormsToCrm
 */

// phpcs:ignoreFile

function load_formidable_forms() {
}

class FrmForm {
	/** @return array|object */
	public static function get_published_form_names( $query = array(), $args = array() ) {
		return array();
	}

	/** @return object|null */
	public static function getOne( $id, $blog_id = false ) {
		return null;
	}
}

class FrmField {
	/** @return array */
	public static function get_all_for_form( $form_id, $limit = '', $inc_embed = 'exclude', $inc_repeat = 'include' ) {
		return array();
	}
}

class FrmEntry {
	/** @return object|null */
	public static function getOne( $id, $meta = false ) {
		return null;
	}
}
