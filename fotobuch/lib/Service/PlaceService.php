<?php

declare(strict_types=1);

namespace OCA\Fotobuch\Service;

use OCP\IL10N;

/**
 * Finds the town where a photo was taken, with the list in places/. Nothing is asked on the internet.
 */
class PlaceService {
	private const DIRECTORY = __DIR__ . '/../../places/';
	/** Further away than this there is no place, for example on the high seas */
	private const MAX_KM = 100;
	private const KM_PER_DEGREE = 111.2;

	/** @var resource|null */
	private $list = null;
	private string $index = '';
	/** @var array<int, list<array{int, float, float, float, string, string}>> places by cell */
	private array $cells = [];
	/** @var array<string, ?Place> */
	private array $known = [];

	public function __construct(
		private IL10N $l10n,
	) {
	}

	/**
	 * A photo without a position gets the place of the photo taken closest to it on the same day.
	 *
	 * @param list<Photo> $photos All photos of the folder, so that other filters do not change the result
	 * @return array<int, Place> by file id, photos without any place are missing
	 */
	public function locate(array $photos): array {
		$places = [];
		$days = [];
		foreach ($photos as $photo) {
			$place = $photo->latitude === null || $photo->longitude === null ? null : $this->nearest($photo->latitude, $photo->longitude);
			$time = (int)strtotime($photo->takenAt . 'Z');
			$day = substr($photo->takenAt, 0, 10);
			if ($place === null) {
				$days[$day]['open'][$photo->fileId] = $time;
			} else {
				$places[$photo->fileId] = $place;
				$days[$day]['known'][$time] ??= $place;
			}
		}

		foreach ($days as $day) {
			$open = $day['open'] ?? [];
			$known = $day['known'] ?? [];
			if (!$open || !$known) {
				continue;
			}
			ksort($known);
			$times = array_keys($known);
			asort($open);
			$i = 0;
			foreach ($open as $fileId => $time) {
				while (isset($times[$i + 1]) && abs($times[$i + 1] - $time) < abs($times[$i] - $time)) {
					$i++;
				}
				$places[$fileId] = $known[$times[$i]];
			}
		}
		return $places;
	}

	public function nearest(float $latitude, float $longitude): ?Place {
		// About 100 m, photos of the same spot are looked up only once
		$key = sprintf('%.3F/%.3F', $latitude, $longitude);
		if (!array_key_exists($key, $this->known)) {
			$this->known[$key] = $this->search($latitude, $longitude);
		}
		return $this->known[$key];
	}

	private function search(float $latitude, float $longitude): ?Place {
		$shrink = max(cos(deg2rad($latitude)), 0.01);
		$row = min((int)floor($latitude + 90), 179);
		$column = min((int)floor($longitude + 180), 359);
		$span = min((int)ceil(self::MAX_KM / self::KM_PER_DEGREE / $shrink), 179);

		$found = null;
		$best = INF;
		for ($r = max($row - 1, 0); $r <= min($row + 1, 179); $r++) {
			for ($c = $column - $span; $c <= $column + $span; $c++) {
				foreach ($this->cell($r * 360 + ($c + 360) % 360) as $place) {
					$east = abs($place[2] - $longitude);
					$km = self::KM_PER_DEGREE * hypot($place[1] - $latitude, min($east, 360 - $east) * $shrink);
					// Measured from the edge of the town, not from its centre
					if ($km <= self::MAX_KM && $km - $place[3] < $best) {
						$best = $km - $place[3];
						$found = $place;
					}
				}
			}
		}
		return $found === null ? null : new Place($found[0], $found[5], $found[4]);
	}

	/**
	 * @return list<array{int, float, float, float, string, string}> id, latitude, longitude, radius, country, name
	 */
	private function cell(int $number): array {
		if (isset($this->cells[$number])) {
			return $this->cells[$number];
		}
		if ($this->list === null) {
			$this->list = fopen(self::DIRECTORY . 'places.tsv', 'rb') ?: throw new \RuntimeException('The list of places is missing');
			$this->index = (string)file_get_contents(self::DIRECTORY . 'places.idx');
		}
		['start' => $start, 'end' => $end] = unpack('Vstart/Vend', $this->index, $number * 4);
		$places = [];
		if ($end > $start) {
			fseek($this->list, $start);
			$german = str_starts_with($this->l10n->getLanguageCode(), 'de');
			foreach (explode("\n", rtrim((string)stream_get_contents($this->list, $end - $start), "\n")) as $line) {
				[$id, $latitude, $longitude, $radius, $country, $name, $germanName] = explode("\t", $line);
				$places[] = [(int)$id, (float)$latitude, (float)$longitude, (float)$radius, $country, $german && $germanName !== '' ? $germanName : $name];
			}
		}
		return $this->cells[$number] = $places;
	}
}
