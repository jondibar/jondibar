<?php

declare(strict_types=1);

namespace OCA\Fotobuch\Tests;

use OCA\Fotobuch\Exception\InvalidInputException;
use OCA\Fotobuch\Service\BookSettings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BookSettingsTest extends TestCase {
	public function testDefaults(): void {
		$this->assertSame([
			'recursive' => true,
			'sort' => 'takenAt',
			'direction' => 'asc',
			'density' => 'mixed',
			'filters' => ['from' => null, 'to' => null, 'favorites' => false, 'tags' => [], 'orientation' => null, 'countries' => [], 'places' => []],
			'sample' => null,
		], BookSettings::fromInput([])->jsonSerialize());
	}

	public function testStoredValuesCanBeReadAgain(): void {
		$input = [
			'recursive' => false,
			'sort' => 'name',
			'direction' => 'desc',
			'density' => 'dense',
			'filters' => ['from' => '2024-02-29', 'to' => '2024-02-29', 'favorites' => true, 'tags' => [3, 5], 'orientation' => 'portrait', 'countries' => ['CH'], 'places' => [3169070]],
			'sample' => ['count' => 100, 'seed' => 0],
		];
		$stored = json_decode(json_encode(BookSettings::fromInput($input)), true);
		$this->assertSame($input, $stored);
		$this->assertSame($input, BookSettings::fromInput($stored)->jsonSerialize());
	}

	#[DataProvider('invalid')]
	public function testRefuses(mixed $input, string $field): void {
		try {
			BookSettings::fromInput($input);
			$this->fail('Accepted');
		} catch (InvalidInputException $e) {
			$this->assertSame($field, $e->field);
		}
	}

	public static function invalid(): array {
		$filter = static fn (string $key, mixed $value): array => [['filters' => [$key => $value]], "settings.filters.$key"];
		return [
			'not an object' => ['x', 'settings'],
			'unknown key' => [['colour' => 'red'], 'settings.colour'],
			'unknown filter' => $filter('camera', 'x'),
			'recursive as text' => [['recursive' => 'false'], 'settings.recursive'],
			'unknown sort' => [['sort' => 'size'], 'settings.sort'],
			'unknown direction' => [['direction' => 'up'], 'settings.direction'],
			'unknown density' => [['density' => 3], 'settings.density'],
			'filters as text' => [['filters' => 'x'], 'settings.filters'],
			'impossible day' => $filter('from', '2026-02-30'),
			'day with time' => $filter('to', '2026-02-20T10:00'),
			'day with line break' => $filter('to', "2026-02-20\n"),
			'end before start' => [['filters' => ['from' => '2026-02-02', 'to' => '2026-02-01']], 'settings.filters.to'],
			'favorites as number' => $filter('favorites', 1),
			'tags as text' => $filter('tags', ['3']),
			'tags as object' => $filter('tags', ['a' => 3]),
			'too many tags' => $filter('tags', range(1, 101)),
			'sample as number' => [['sample' => 100], 'settings.sample'],
			'sample without seed' => [['sample' => ['count' => 100]], 'settings.sample.seed'],
			'sample of nothing' => [['sample' => ['count' => 0, 'seed' => 1]], 'settings.sample.count'],
			'sample too large' => [['sample' => ['count' => 5001, 'seed' => 1]], 'settings.sample.count'],
			'sample as text' => [['sample' => ['count' => '100', 'seed' => 1]], 'settings.sample.count'],
			'country as word' => $filter('countries', ['Italy']),
			'country in small letters' => $filter('countries', ['it']),
			'places as text' => $filter('places', ['3169070']),
			'too many places' => $filter('places', range(1, 501)),
			'unknown orientation' => $filter('orientation', 'square'),
		];
	}
}
