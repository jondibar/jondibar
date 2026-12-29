<?php

declare(strict_types=1);

namespace OCA\Fotobuch\Service;

final class Place {
	/**
	 * @param int $id Number of the place at GeoNames
	 * @param string $country Two letters, ISO 3166
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $name,
		public readonly string $country,
	) {
	}
}
