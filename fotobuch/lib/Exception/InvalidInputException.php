<?php

declare(strict_types=1);

namespace OCA\Fotobuch\Exception;

/** Input from the browser that is not accepted. The field name goes back to the browser. */
class InvalidInputException extends \Exception {
	public function __construct(
		public readonly string $field,
	) {
		parent::__construct("Invalid value for $field");
	}
}
