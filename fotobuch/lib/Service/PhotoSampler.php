<?php

declare(strict_types=1);

namespace OCA\Fotobuch\Service;

/**
 * Picks some photos at random, spread over the days and without lookalikes.
 *
 * There is no hidden randomness: the same photos and seed always give the same selection. Every
 * photo gets its rank from a hash of its own, so a new photo replaces at most one of the others.
 */
final class PhotoSampler {
	/** Photos that follow each other within this many seconds count as one series */
	private const SERIES_SECONDS = 10;

	/**
	 * @param list<Photo> $photos
	 * @return list<Photo> at most $count, in no particular order
	 */
	public static function pick(array $photos, int $count, int $seed): array {
		$days = [];
		foreach (self::withoutLookalikes($photos, $seed) as $photo) {
			$days[substr($photo->takenAt, 0, 10)][] = $photo;
		}

		// First one photo of every day, then a second one, and so on. So a day with
		// 500 photos fills the book only once the other days have nothing left.
		$ranked = [];
		foreach ($days as $day => $ofDay) {
			usort($ofDay, self::byLot($seed));
			foreach ($ofDay as $round => $photo) {
				$ranked[] = [$round, self::hash("$seed/$day/$round"), $photo];
			}
		}
		usort($ranked, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
		return array_column(array_slice($ranked, 0, $count), 2);
	}

	/**
	 * Keeps one photo of every series and one of identical copies.
	 *
	 * @param list<Photo> $photos
	 * @return list<Photo>
	 */
	private static function withoutLookalikes(array $photos, int $seed): array {
		usort($photos, static fn (Photo $a, Photo $b): int => [$a->takenAt, $a->fileId] <=> [$b->takenAt, $b->fileId]);
		$groups = [];
		$last = null;
		foreach ($photos as $photo) {
			if (!$photo->hasCaptureTime) {
				// File dates say nothing: a whole folder is often copied within seconds. So only sort out copies.
				$groups["copy/$photo->size/$photo->width/$photo->height"][] = $photo;
				continue;
			}
			$time = (int)strtotime($photo->takenAt . 'Z');
			if ($last === null || $time - $last > self::SERIES_SECONDS) {
				$series = "series/$time";
			}
			$groups[$series][] = $photo;
			$last = $time;
		}
		return array_map(static function (array $group) use ($seed): Photo {
			usort($group, self::byLot($seed));
			return $group[0];
		}, array_values($groups));
	}

	/**
	 * @return callable(Photo, Photo): int
	 */
	private static function byLot(int $seed): callable {
		return static fn (Photo $a, Photo $b): int => self::hash("$seed/$a->fileId") <=> self::hash("$seed/$b->fileId");
	}

	private static function hash(string $value): string {
		return hash('xxh128', $value);
	}
}
