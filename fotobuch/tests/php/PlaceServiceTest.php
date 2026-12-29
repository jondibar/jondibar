<?php

declare(strict_types=1);

namespace OCA\Fotobuch\Tests;

use OCA\Fotobuch\Service\PlaceService;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PlaceServiceTest extends TestCase {
	private function service(string $language): PlaceService {
		$l10n = $this->createStub(IL10N::class);
		$l10n->method('getLanguageCode')->willReturn($language);
		return new PlaceService($l10n);
	}

	public static function positions(): array {
		return [
			'Colosseum' => [41.8902, 12.4922, 'Rom', 'IT'],
			'edge of Rome' => [41.86, 12.40, 'Rom', 'IT'],
			'Matterhorn' => [45.9763, 7.6586, 'Zermatt', 'CH'],
			'south and west' => [-22.9068, -43.1729, 'Rio de Janeiro', 'BR'],
			'just west of the date line' => [-16.8, 179.99, null, 'FJ'],
			'just east of the date line' => [-16.8, -179.99, null, 'FJ'],
			'far north' => [78.2232, 15.6267, 'Longyearbyen', 'SJ'],
			'middle of the Atlantic' => [30.0, -45.0, null, null],
			'north pole' => [90.0, 180.0, null, null],
			'south pole' => [-90.0, -180.0, null, null],
		];
	}

	#[DataProvider('positions')]
	public function testNearest(float $latitude, float $longitude, ?string $name, ?string $country): void {
		$place = $this->service('de_DE')->nearest($latitude, $longitude);
		$this->assertSame($country, $place?->country);
		if ($name !== null) {
			$this->assertSame($name, $place->name);
		}
	}

	public function testLanguage(): void {
		$this->assertSame('Rome', $this->service('en')->nearest(41.8902, 12.4922)->name);
	}
}
