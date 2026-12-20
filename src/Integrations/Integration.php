<?php
/**
 * What a form plugin integration offers.
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Integrations;

/**
 * One form plugin: its forms, the fields of a form that can be mapped, and its "submission finished" hook.
 */
interface Integration {

	/**
	 * The short name stored with an entry, such as cf7.
	 */
	public function source(): string;

	/**
	 * The plugin's name for people.
	 */
	public function label(): string;

	/**
	 * Whether the form plugin is loaded.
	 */
	public function is_active(): bool;

	/**
	 * Whether every class and method the integration calls exists in the installed version.
	 */
	public function is_supported(): bool;

	/**
	 * The forms, ordered by title.
	 *
	 * @return array<int, array{id: int, title: string}>
	 */
	public function forms(): array;

	/**
	 * One form's fields that can be mapped, in the form's order.
	 *
	 * @param int $form_id The form plugin's own id.
	 * @return array<int, array{name: string, label: string, type: string, consent: bool}>|null Null when the form doesn't exist.
	 */
	public function fields( int $form_id ): ?array;

	/**
	 * Calls $handler( string $source, int $form_id, callable $reader ) for each finished submission.
	 * $reader( string $name ) returns that field's submitted value, or null.
	 *
	 * @param callable $handler Receives the finished submission.
	 */
	public function listen( callable $handler ): void;
}
