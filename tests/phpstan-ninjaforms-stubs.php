<?php
/**
 * Ninja Forms' classes as PHPStan needs to see them (the plugin isn't a dependency; see src/Integrations/README.md).
 *
 * @package Performant\FormsToCrm
 */

// phpcs:ignoreFile

final class Ninja_Forms {
	const VERSION = '3.16.4';

	/** @return NF_Abstracts_ModelFactory */
	public function form( $id = '' ) {
		return new NF_Abstracts_ModelFactory();
	}
}

/** @return Ninja_Forms */
function Ninja_Forms() {
	return new Ninja_Forms();
}

class NF_Abstracts_ModelFactory {
	/** @return NF_Abstracts_Model */
	public function get() {
		return new NF_Abstracts_Model();
	}

	/** @return array<int|string, NF_Abstracts_Model> */
	public function get_fields( $where = array(), $fresh = false ) {
		return array();
	}
}

class NF_Abstracts_Model {
	/** @return int|string */
	public function get_id() {
		return 0;
	}

	/** @return array<string, mixed> */
	public function get_settings() {
		return array();
	}

	/** @return mixed */
	public function get_setting( $setting, $default = false ) {
		return $default;
	}
}
