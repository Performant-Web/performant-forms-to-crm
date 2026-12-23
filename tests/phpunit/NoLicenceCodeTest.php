<?php
/**
 * No licence code ships (SPEC §12 P4, §7): a licence key, an activation call or a licensing SDK would mean the
 * basic fields cost extra or an account with us is needed. This greps the files wordpress.org's build keeps.
 *
 * @package Performant\FormsToCrm
 */

namespace Performant\FormsToCrm\Tests;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Covers the build: the shipped PHP and JS files, as .distignore leaves them.
 */
class NoLicenceCodeTest extends TestCase {

	const PATTERN = '/license_key|licence_key|activate_license|edd_sl|freemius/i';

	public function test_no_shipped_file_has_licence_code() {
		$found = array();
		foreach ( $this->shipped_files() as $file ) {
			$source = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
			if ( preg_match( self::PATTERN, $source, $match ) ) {
				$found[] = $this->relative( $file ) . ': ' . $match[0];
			}
		}
		$this->assertSame( array(), $found, 'Licence code in the build (SPEC §12 P4)' );
	}

	public function test_the_scan_sees_the_plugin_file() {
		// Guards the scan itself: an empty list would pass the test above for the wrong reason.
		$this->assertContains( PERFCRM_DIR . '/performant-forms-to-crm.php', $this->shipped_files() );
	}

	/**
	 * The plugin's PHP and JS files, minus the top-level folders and files .distignore leaves out.
	 *
	 * @return string[]
	 */
	private function shipped_files(): array {
		$excluded = $this->excluded_names();
		$files    = array();
		$all      = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( PERFCRM_DIR, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $all as $file ) {
			$relative = $this->relative( $file->getPathname() );
			$top      = explode( '/', $relative )[0];
			if ( in_array( $top, $excluded, true ) || ! preg_match( '/\.(php|js)$/', $relative ) ) {
				continue;
			}
			$files[] = $file->getPathname();
		}
		return $files;
	}

	/**
	 * The names .distignore lists without a wildcard, so the scan can leave the same ones out.
	 *
	 * @return string[]
	 */
	private function excluded_names(): array {
		$lines = file( PERFCRM_DIR . '/.distignore', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file -- A local file.
		$names = array();
		foreach ( (array) $lines as $line ) {
			$line = trim( $line );
			if ( '' === $line || '#' === $line[0] || false !== strpos( $line, '*' ) ) {
				continue;
			}
			$names[] = rtrim( $line, '/' );
		}
		return $names;
	}

	private function relative( string $path ): string {
		return substr( $path, strlen( PERFCRM_DIR ) + 1 );
	}
}
