<?php
/**
 * Stable array canonicalization and hashing.
 *
 * @package KodloMenuToolkit
 */

namespace Kodlo\MenuToolkit\Domain;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Canonicalizer {
	/**
	 * Recursively sort associative keys while preserving list order.
	 *
	 * @param mixed $value Value to canonicalize.
	 * @return mixed
	 */
	public function canonicalize( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}

		if ( ! $this->is_list( $value ) ) {
			ksort( $value, SORT_STRING );
		}

		foreach ( $value as $key => $child_value ) {
			$value[ $key ] = $this->canonicalize( $child_value );
		}

		return $value;
	}

	/**
	 * Create a stable SHA-256 fingerprint.
	 *
	 * @param mixed $value Value to fingerprint.
	 * @return string
	 */
	public function fingerprint( $value ) {
		$encoded = json_encode(
			$this->canonicalize( $value ),
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION
		);

		if ( false === $encoded ) {
			throw new \RuntimeException( 'Unable to encode canonical data.' );
		}

		return hash( 'sha256', $encoded );
	}

	/**
	 * PHP 7.4-compatible list detection.
	 *
	 * @param array<mixed> $value Array to inspect.
	 * @return bool
	 */
	private function is_list( array $value ) {
		if ( array() === $value ) {
			return true;
		}

		return array_keys( $value ) === range( 0, count( $value ) - 1 );
	}
}
