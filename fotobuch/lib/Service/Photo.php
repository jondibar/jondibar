<?php

declare(strict_types=1);

namespace OCA\Fotobuch\Service;

/**
 * One photo as the browser gets it
 */
final class Photo implements \JsonSerializable {
	/**
	 * @param string $takenAt Local time where the photo was taken, YYYY-MM-DDTHH:MM:SS without time zone.
	 *                        That is what belongs in a book: 23:30 on July 31 stays in July, wherever it is read.
	 * @param int $size In bytes
	 * @param bool $hasCaptureTime Whether the camera has recorded $takenAt, otherwise it is only an assumption
	 */
	public function __construct(
		public readonly int $fileId,
		public readonly string $name,
		public readonly string $takenAt,
		public readonly ?int $width,
		public readonly ?int $height,
		public readonly int $modified,
		public readonly int $size,
		public readonly bool $hasCaptureTime,
		public readonly ?float $latitude = null,
		public readonly ?float $longitude = null,
	) {
	}

	/** Square counts as landscape, unknown is neither */
	public function orientation(): ?string {
		if ($this->width === null || $this->height === null) {
			return null;
		}
		return $this->height > $this->width ? 'portrait' : 'landscape';
	}

	#[\Override]
	public function jsonSerialize(): array {
		return [
			'fileId' => $this->fileId,
			'name' => $this->name,
			'takenAt' => $this->takenAt,
			'width' => $this->width,
			'height' => $this->height,
		];
	}
}
