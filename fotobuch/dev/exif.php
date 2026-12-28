<?php

declare(strict_types=1);

/** Minimal EXIF block with orientation and local capture time (no time zone, as many cameras do) */
function exif(string $date, int $orientation): string {
	$date .= "\0";
	$entry = static fn (int $tag, int $type, int $count, string $value): string
		=> pack('vvV', $tag, $type, $count) . str_pad($value, 4, "\0");
	// IFD0 starts at 8 with 2 entries, the EXIF IFD follows at 38, its date string at 56
	$tiff = "II*\0" . pack('V', 8)
		. pack('v', 2) . $entry(0x0112, 3, 1, pack('v', $orientation)) . $entry(0x8769, 4, 1, pack('V', 38)) . pack('V', 0)
		. pack('v', 1) . $entry(0x9003, 2, strlen($date), pack('V', 56)) . pack('V', 0)
		. $date;
	$body = "Exif\0\0" . $tiff;
	return "\xFF\xE1" . pack('n', strlen($body) + 2) . $body;
}
