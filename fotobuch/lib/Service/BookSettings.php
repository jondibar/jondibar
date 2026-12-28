<?php

declare(strict_types=1);

namespace OCA\Fotobuch\Service;

use OCA\Fotobuch\Exception\InvalidInputException;

/**
 * Which photos a book shows and how. Only valid combinations can exist.
 */
final class BookSettings implements \JsonSerializable {
	public const SORTS = ['takenAt', 'name', 'modified'];
	public const DIRECTIONS = ['asc', 'desc'];
	public const DENSITIES = ['airy', 'mixed', 'dense'];
	public const ORIENTATIONS = ['portrait', 'landscape'];
	private const MAX_TAGS = 100;
	private const MAX_SAMPLE = 5000;
	private const MAX_SEED = 2 ** 31 - 1;

	/**
	 * @param ?string $from First day, YYYY-MM-DD
	 * @param ?string $to Last day (included), YYYY-MM-DD
	 * @param list<int> $tags One of them is enough
	 * @param ?int $sampleCount Show only this many photos, picked at random. null: all
	 * @param int $sampleSeed Another number gives another selection
	 */
	private function __construct(
		public readonly bool $recursive,
		public readonly string $sort,
		public readonly string $direction,
		public readonly string $density,
		public readonly ?string $from,
		public readonly ?string $to,
		public readonly bool $favorites,
		public readonly array $tags,
		public readonly ?string $orientation,
		public readonly ?int $sampleCount,
		public readonly int $sampleSeed,
	) {
	}

	/**
	 * Missing values get their default, unknown keys and values are refused.
	 *
	 * @throws InvalidInputException
	 */
	public static function fromInput(mixed $input): self {
		$input = self::object($input, ['recursive', 'sort', 'direction', 'density', 'filters', 'sample'], 'settings');
		$filters = self::object($input['filters'] ?? [], ['from', 'to', 'favorites', 'tags', 'orientation'], 'settings.filters');
		$sample = isset($input['sample']) ? self::object($input['sample'], ['count', 'seed'], 'settings.sample') : null;

		$settings = new self(
			self::bool($input['recursive'] ?? true, 'settings.recursive'),
			self::choice($input['sort'] ?? 'takenAt', self::SORTS, 'settings.sort'),
			self::choice($input['direction'] ?? 'asc', self::DIRECTIONS, 'settings.direction'),
			self::choice($input['density'] ?? 'mixed', self::DENSITIES, 'settings.density'),
			self::day($filters['from'] ?? null, 'settings.filters.from'),
			self::day($filters['to'] ?? null, 'settings.filters.to'),
			self::bool($filters['favorites'] ?? false, 'settings.filters.favorites'),
			self::tags($filters['tags'] ?? []),
			isset($filters['orientation'])
				? self::choice($filters['orientation'], self::ORIENTATIONS, 'settings.filters.orientation')
				: null,
			$sample === null ? null : self::int($sample['count'] ?? null, 1, self::MAX_SAMPLE, 'settings.sample.count'),
			$sample === null ? 0 : self::int($sample['seed'] ?? null, 0, self::MAX_SEED, 'settings.sample.seed'),
		);
		if ($settings->from !== null && $settings->to !== null && $settings->from > $settings->to) {
			throw new InvalidInputException('settings.filters.to');
		}
		return $settings;
	}

	#[\Override]
	public function jsonSerialize(): array {
		return [
			'recursive' => $this->recursive,
			'sort' => $this->sort,
			'direction' => $this->direction,
			'density' => $this->density,
			'filters' => [
				'from' => $this->from,
				'to' => $this->to,
				'favorites' => $this->favorites,
				'tags' => $this->tags,
				'orientation' => $this->orientation,
			],
			'sample' => $this->sampleCount === null ? null : ['count' => $this->sampleCount, 'seed' => $this->sampleSeed],
		];
	}

	/**
	 * @param list<string> $keys
	 */
	private static function object(mixed $value, array $keys, string $field): array {
		if (!is_array($value)) {
			throw new InvalidInputException($field);
		}
		foreach (array_keys($value) as $key) {
			if (!in_array($key, $keys, true)) {
				throw new InvalidInputException("$field.$key");
			}
		}
		return $value;
	}

	private static function bool(mixed $value, string $field): bool {
		return is_bool($value) ? $value : throw new InvalidInputException($field);
	}

	private static function int(mixed $value, int $min, int $max, string $field): int {
		return is_int($value) && $value >= $min && $value <= $max ? $value : throw new InvalidInputException($field);
	}

	/**
	 * @param list<string> $allowed
	 */
	private static function choice(mixed $value, array $allowed, string $field): string {
		return in_array($value, $allowed, true) ? $value : throw new InvalidInputException($field);
	}

	private static function day(mixed $value, string $field): ?string {
		if ($value === null) {
			return null;
		}
		if (!is_string($value) || !preg_match('/^(\d{4})-(\d\d)-(\d\d)$/D', $value, $parts)
			|| !checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1])) {
			throw new InvalidInputException($field);
		}
		return $value;
	}

	/**
	 * @return list<int>
	 */
	private static function tags(mixed $value): array {
		if (!is_array($value) || !array_is_list($value) || count($value) > self::MAX_TAGS
			|| array_filter($value, static fn (mixed $id): bool => !is_int($id) || $id < 1) !== []) {
			throw new InvalidInputException('settings.filters.tags');
		}
		return array_values(array_unique($value));
	}
}
