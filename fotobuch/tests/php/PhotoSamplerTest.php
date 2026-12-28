<?php

declare(strict_types=1);

namespace OCA\Fotobuch\Tests;

use OCA\Fotobuch\Service\Photo;
use OCA\Fotobuch\Service\PhotoSampler;
use PHPUnit\Framework\TestCase;

class PhotoSamplerTest extends TestCase {
	private int $lastId = 0;

	private function photo(string $takenAt, bool $hasCaptureTime = true, ?int $size = null): Photo {
		$id = ++$this->lastId;
		return new Photo($id, "$id.jpg", $takenAt, 30, 20, 0, $size ?? 1000 + $id, $hasCaptureTime);
	}

	/**
	 * @return list<Photo> A minute apart
	 */
	private function day(string $day, int $count): array {
		return array_map(fn (int $i): Photo => $this->photo(sprintf('%sT%02d:%02d:00', $day, intdiv($i, 60), $i % 60)), range(0, $count - 1));
	}

	/**
	 * @param list<Photo> $photos
	 * @return list<int> sorted
	 */
	private static function ids(array $photos, int $count, int $seed = 1): array {
		$ids = array_column(PhotoSampler::pick($photos, $count, $seed), 'fileId');
		sort($ids);
		return $ids;
	}

	public function testSameSeedSamePhotosWhateverTheirOrder(): void {
		$photos = [...$this->day('2026-07-01', 200), ...$this->day('2026-07-02', 200)];
		$ids = self::ids($photos, 100);
		$this->assertCount(100, array_unique($ids));
		$this->assertSame($ids, self::ids(array_reverse($photos), 100));
		$this->assertNotSame($ids, self::ids($photos, 100, 2));
	}

	public function testABusyDayDoesNotFillTheBook(): void {
		$photos = $this->day('2026-07-01', 500);
		foreach (range(2, 21) as $day) {
			array_push($photos, ...$this->day(sprintf('2026-07-%02d', $day), 10));
		}
		$days = array_count_values(array_map(static fn (Photo $p): string => substr($p->takenAt, 0, 10), PhotoSampler::pick($photos, 100, 1)));
		$this->assertCount(21, $days);
		$this->assertLessThanOrEqual(5, max($days));
		// The busy day fills up only what the others cannot
		$this->assertCount(300, self::ids($photos, 300));
	}

	public function testMoreDaysThanPhotos(): void {
		$photos = [];
		foreach (range(1, 12) as $month) {
			foreach (range(1, 28) as $day) {
				array_push($photos, ...$this->day(sprintf('2026-%02d-%02d', $month, $day), 6));
			}
		}
		$picked = PhotoSampler::pick($photos, 100, 1);
		$this->assertCount(100, array_unique(array_map(static fn (Photo $p): string => substr($p->takenAt, 0, 10), $picked)));
		$this->assertCount(12, array_unique(array_map(static fn (Photo $p): string => substr($p->takenAt, 0, 7), $picked)));
	}

	public function testANewPhotoReplacesAtMostOne(): void {
		$photos = [...$this->day('2026-07-01', 300), ...$this->day('2026-07-02', 50), ...$this->day('2026-07-03', 20)];
		$before = self::ids($photos, 100);
		foreach (['2026-07-01T23:00:00', '2026-07-03T23:00:00', '2026-08-01T10:00:00'] as $time) {
			$after = self::ids([...$photos, $this->photo($time)], 100);
			$this->assertLessThanOrEqual(1, count(array_diff($before, $after)), $time);
		}
	}

	public function testSeriesAreTakenOnce(): void {
		$series = array_map(fn (int $s): Photo => $this->photo(sprintf('2026-07-01T10:00:%02d', $s)), [0, 10, 20, 31]);
		$this->assertCount(2, self::ids($series, 10));
		$midnight = [$this->photo('2026-07-01T23:59:58'), $this->photo('2026-07-02T00:00:01')];
		$this->assertCount(1, self::ids($midnight, 10));
	}

	public function testWithoutCaptureTimeOnlyCopiesAreSortedOut(): void {
		$copiedTogether = array_map(fn (): Photo => $this->photo('2026-07-01T10:00:00', false), range(1, 50));
		$this->assertCount(50, self::ids($copiedTogether, 100));
		$copies = [$this->photo('2026-07-01T10:00:00', false, 5), $this->photo('2026-09-01T10:00:00', false, 5)];
		$this->assertCount(1, self::ids($copies, 100));
	}

	public function testNothingToPickFrom(): void {
		$this->assertSame([], PhotoSampler::pick([], 100, 1));
	}
}
