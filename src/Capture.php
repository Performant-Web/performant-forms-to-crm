<?php
/**
 * A finished submission of a mapped form becomes a row (SPEC F3).
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm;

use Performant\FormsToCrm\Core\Clock;
use Performant\FormsToCrm\Core\Events;
use Performant\FormsToCrm\Core\Jobs;
use Throwable;

/**
 * Called by the integrations inside the form plugin's own request: it stores, it never sends.
 */
final class Capture {

	const MAX_LENGTH = 2000;
	const SEND_JOB   = 'send';

	/**
	 * F3 steps 1 to 9. Nothing reaches the form plugin: a failure becomes one event-log line.
	 *
	 * @param string   $source  The source, such as cf7.
	 * @param int      $form_id The form plugin's own id.
	 * @param callable $reader  Returns one named field's submitted value.
	 */
	public static function submission( string $source, int $form_id, callable $reader ): void {
		try {
			self::capture( $source, $form_id, $reader );
		} catch ( Throwable $e ) {
			Events::failure(
				'capture',
				$e->getMessage(),
				array(
					'source'  => $source,
					'form_id' => $form_id,
				)
			);
		}
	}

	/**
	 * The steps, in order.
	 *
	 * @param string   $source  The source.
	 * @param int      $form_id The form id.
	 * @param callable $reader  The field reader.
	 */
	private static function capture( string $source, int $form_id, callable $reader ): void {
		$mapping = Mappings::get( $source, $form_id );
		if ( null === $mapping || empty( $mapping['on'] ) ) {
			return;
		}
		// Absent only: a broken connection still holds entries until it is fixed.
		if ( null === Connection::get() ) {
			return;
		}
		$row = array(
			'source'  => $source,
			'form_id' => $form_id,
			'crm'     => (string) ( $mapping['crm'] ?? '' ),
			'created' => Clock::mysql(),
		);

		$consent = $mapping['consent_field'] ?? null;
		if ( ! empty( $consent ) && self::is_empty( $reader( (string) $consent ) ) ) {
			self::skip( $row, 'consent' );
			return;
		}

		$email_field = (string) ( $mapping['email_field'] ?? '' );
		$email       = $reader( $email_field );
		$email       = is_scalar( $email ) ? trim( (string) $email ) : '';
		if ( '' === $email || ! is_email( $email ) ) {
			self::skip( $row, 'email' );
			return;
		}

		$rules = (array) ( $mapping['rules'] ?? array() );
		if ( array() !== $rules && ( self::rule_field_missing( $mapping, $rules ) || ! Rules::pass( $rules, $reader ) ) ) {
			self::skip( $row, 'rule' );
			return;
		}

		$values = self::values( (array) ( $mapping['pairs'] ?? array() ), $reader );
		if ( ! apply_filters( 'perfcrm_should_send', true, $values + array( $email_field => $email ), $source, $form_id ) ) {
			self::skip( $row, 'filter' );
			return;
		}

		Entries::insert(
			$row + array(
				'status'   => 'queued',
				'email'    => $email,
				'payload'  => wp_json_encode( $values ),
				'next_try' => $row['created'],
				'attempts' => 0,
			)
		);
		Jobs::wake( self::SEND_JOB );
	}

	/**
	 * Whether a rule names a field the form no longer has (F10).
	 *
	 * @param array<string, mixed> $mapping The mapping.
	 * @param array<int, mixed>    $rules   Its rules.
	 */
	private static function rule_field_missing( array $mapping, array $rules ): bool {
		$fields = Mappings::form_fields( (string) $mapping['source'], (int) $mapping['form_id'] );
		$names  = null === $fields ? array() : array_column( $fields, 'name' );
		foreach ( $rules as $rule ) {
			if ( ! is_array( $rule ) || ! in_array( $rule['form_field'] ?? '', $names, true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Insert a skipped row: no email address, no values (F3).
	 *
	 * @param array<string, scalar> $row    The common columns.
	 * @param string                $reason consent, email, rule or filter.
	 */
	private static function skip( array $row, string $reason ): void {
		Entries::insert(
			$row + array(
				'status' => 'skipped',
				'reason' => $reason,
			)
		);
	}

	/**
	 * Whether a consent value counts as not given.
	 *
	 * @param mixed $value The submitted value.
	 */
	private static function is_empty( $value ): bool {
		return null === $value || '' === $value || array() === $value || '0' === $value || false === $value;
	}

	/**
	 * The paired fields' values as plain text, keyed by form field; empty ones left out.
	 * The reader is called for these fields and nothing else (Must never 3).
	 *
	 * @param array<int, mixed> $pairs  The mapping's pairs.
	 * @param callable          $reader The field reader.
	 * @return array<string, string>
	 */
	private static function values( array $pairs, callable $reader ): array {
		$values = array();
		foreach ( $pairs as $pair ) {
			$field = is_array( $pair ) ? (string) ( $pair['form_field'] ?? '' ) : '';
			if ( '' === $field ) {
				continue;
			}
			$text = self::plain_text( $reader( $field ) );
			if ( '' !== $text ) {
				$values[ $field ] = $text;
			}
		}
		return $values;
	}

	/**
	 * One value as plain text: lists joined with ", ", tags stripped, single line feeds, trimmed, cut to 2,000 characters.
	 *
	 * @param mixed $value The submitted value.
	 */
	public static function plain_text( $value ): string {
		if ( is_array( $value ) ) {
			$value = implode( ', ', array_filter( array_map( array( self::class, 'plain_text' ), $value ), static fn( string $part ): bool => '' !== $part ) );
		}
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$text = wp_strip_all_tags( (string) $value );
		$text = (string) preg_replace( '/\n+/', "\n", str_replace( array( "\r\n", "\r" ), "\n", $text ) );
		return mb_substr( trim( $text ), 0, self::MAX_LENGTH );
	}
}
