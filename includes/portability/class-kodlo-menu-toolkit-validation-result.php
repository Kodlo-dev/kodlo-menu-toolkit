<?php
/**
 * Complete portable JSON validation result.
 *
 * @package KodloMenuToolkit
 */

namespace Kodlo\MenuToolkit\Portability;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ValidationResult {
	/** @var array<string,mixed> */
	private $data;

	/** @var array<int,string> */
	private $errors;

	/** @var array<int,string> */
	private $warnings;

	/** @var array<string,mixed> */
	private $summary;

	/**
	 * @param array<string,mixed> $data     Validated data.
	 * @param array<int,string>   $errors   Blocking errors.
	 * @param array<int,string>   $warnings Warnings.
	 * @param array<string,mixed> $summary  Summary.
	 */
	public function __construct( array $data, array $errors, array $warnings, array $summary ) {
		$this->data     = $data;
		$this->errors   = array_values( array_unique( $errors ) );
		$this->warnings = array_values( array_unique( $warnings ) );
		$this->summary  = $summary;
	}

	/** @return bool */
	public function is_valid() {
		return empty( $this->errors );
	}

	/** @return array<string,mixed> */
	public function data() {
		return $this->data;
	}

	/** @return array<int,string> */
	public function errors() {
		return $this->errors;
	}

	/** @return array<int,string> */
	public function warnings() {
		return $this->warnings;
	}

	/** @return array<string,mixed> */
	public function summary() {
		return $this->summary;
	}

	/** @return array<string,mixed> */
	public function to_array() {
		return array(
			'valid'    => $this->is_valid(),
			'errors'   => $this->errors,
			'warnings' => $this->warnings,
			'summary'  => $this->summary,
		);
	}
}
