<?php

declare(strict_types=1);

/**
 * Minimal EXIF block with orientation and local capture time (no time zone, as many cameras do)
 *
 * @param ?array{float, float} $position Latitude and longitude
 */
function exif(string $date, int $orientation, ?array $position = null): string {
	$date .= "\0";
	$entry = static fn (int $tag, int $type, int $count, string $value): string
		=> pack('vvV', $tag, $type, $count) . str_pad($value, 4, "\0");
	$degrees = static function (float $value): string {
		$seconds = (int)round(abs($value) * 360000);
		return pack('V6', intdiv($seconds, 360000), 1, intdiv($seconds, 6000) % 60, 1, $seconds % 6000, 100);
	};

	// IFD0 starts at 8, followed by the EXIF IFD with the date string and the GPS IFD with two times 24 bytes
	$exifAt = 8 + 2 + 12 * ($position ? 3 : 2) + 4;
	$dateAt = $exifAt + 2 + 12 + 4;
	$gpsAt = $dateAt + strlen($date);
	$valuesAt = $gpsAt + 2 + 12 * 4 + 4;
	$tiff = "II*\0" . pack('V', 8)
		. pack('v', $position ? 3 : 2)
		. $entry(0x0112, 3, 1, pack('v', $orientation))
		. $entry(0x8769, 4, 1, pack('V', $exifAt))
		. ($position ? $entry(0x8825, 4, 1, pack('V', $gpsAt)) : '')
		. pack('V', 0)
		. pack('v', 1) . $entry(0x9003, 2, strlen($date), pack('V', $dateAt)) . pack('V', 0)
		. $date;
	if ($position) {
		[$latitude, $longitude] = $position;
		$tiff .= pack('v', 4)
			. $entry(1, 2, 2, $latitude < 0 ? "S\0" : "N\0") . $entry(2, 5, 3, pack('V', $valuesAt))
			. $entry(3, 2, 2, $longitude < 0 ? "W\0" : "E\0") . $entry(4, 5, 3, pack('V', $valuesAt + 24))
			. pack('V', 0) . $degrees($latitude) . $degrees($longitude);
	}
	$body = "Exif\0\0" . $tiff;
	return "\xFF\xE1" . pack('n', strlen($body) + 2) . $body;
}
