<?php

declare(strict_types=1);

/*
 * Draws test photos. Usage: php make-photos.php <directory> [count]
 * Without count: the small mixed set. With count: that many simple photos.
 */

/** Draws a landscape; $hour (0 to 1) sets the light, $seed the shape of the hills */
function scene(int $width, int $height, int $seed, float $hour): GdImage {
	mt_srand($seed);
	$image = imagecreatetruecolor($width, $height);
	$skies = [
		[[28, 52, 99], [244, 162, 107]],
		[[64, 132, 196], [214, 234, 244]],
		[[38, 98, 150], [250, 214, 165]],
		[[58, 44, 96], [236, 112, 99]],
	];
	[$top, $bottom] = $skies[$seed % count($skies)];
	$horizon = $height * 0.7;
	for ($y = 0; $y < $height; $y++) {
		$t = min(1, $y / $horizon);
		$rgb = array_map(static fn (int $a, int $b): int => (int)($a + ($b - $a) * $t), $top, $bottom);
		imageline($image, 0, $y, $width, $y, imagecolorallocate($image, ...$rgb));
	}

	$size = min($width, $height);
	$sun = imagecolorallocate($image, 255, 244, 214);
	imagefilledellipse($image, (int)($width * (0.15 + 0.7 * $hour)), (int)($height * (0.18 + 0.25 * abs($hour - 0.5))), (int)($size * 0.12), (int)($size * 0.12), $sun);

	for ($layer = 0; $layer < 5; $layer++) {
		$depth = $layer / 4;
		$rgb = array_map(static fn (int $far, int $near): int => (int)($far + ($near - $far) * $depth), $bottom, [22, 44, 48]);
		$rgb = array_map(static fn (int $c): int => (int)($c * (0.86 - 0.1 * $depth)), $rgb);
		$waves = array_map(static fn (int $i): array => [mt_rand(4, 14) * ($i + 1) / 10, mt_rand(0, 628) / 100, 0.5 ** $i], range(0, 5));
		$points = [];
		for ($x = 0; $x <= $width + 4; $x += 4) {
			$sum = 0;
			foreach ($waves as [$frequency, $phase, $weight]) {
				$sum += sin($x / $size * $frequency * 2.4 + $phase) * $weight;
			}
			array_push($points, $x, (int)($height * (0.48 + 0.115 * $layer) + $sum * $size * (0.075 - 0.008 * $layer)));
		}
		array_push($points, $width + 4, $height, 0, $height);
		imagefilledpolygon($image, $points, imagecolorallocate($image, ...$rgb));
	}
	return $image;
}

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

function saveJpeg(GdImage $image, string $path, ?string $date = null, int $orientation = 1): void {
	ob_start();
	imagejpeg($image, null, 88);
	$jpeg = ob_get_clean();
	if ($date !== null) {
		$jpeg = substr($jpeg, 0, 2) . exif($date, $orientation) . substr($jpeg, 2);
	}
	file_put_contents($path, $jpeg);
}

$directory = $argv[1] ?? exit("Usage: php make-photos.php <directory> [count]\n");
$count = (int)($argv[2] ?? 0);
if (!is_dir($directory) && !mkdir($directory, 0755, true)) {
	exit("Cannot create $directory\n");
}

if ($count > 0) {
	// 40 pictures repeated with different dates: enough to test lists and lazy loading
	$start = new DateTimeImmutable('2020-01-01 12:00');
	$pictures = array_map(static fn (int $i): GdImage => $i % 3 === 0 ? scene(600, 900, $i, 0.4) : scene(900, 600, $i, 0.6), range(0, 39));
	for ($i = 0; $i < $count; $i++) {
		saveJpeg($pictures[$i % 40], sprintf('%s/massentest-%04d.jpg', $directory, $i + 1), $start->modify("+$i day")->format('Y:m:d H:i:s'));
	}
	exit(0);
}

$sub = "$directory/Unterordner";
if (!is_dir($sub)) {
	mkdir($sub);
}
for ($i = 0; $i < 20; $i++) {
	$portrait = $i % 3 === 2;
	$image = $portrait ? scene(1600, 2133, $i + 1, $i / 20) : scene(2400, 1600, $i + 1, $i / 20);
	saveJpeg($image, sprintf('%s/%s-%02d.jpg', $i < 16 ? $directory : $sub, $portrait ? 'hoch' : 'quer', $i + 1), sprintf('2026:07:%02d 14:30:00', $i + 1));
}
// Stored sideways, EXIF says: turn 90 degrees clockwise
saveJpeg(imagerotate(scene(1600, 2133, 21, 0.3), 90, 0), "$directory/gedreht.jpg", '2026:07:21 10:00:00', 6);
// Both sides of a month change
saveJpeg(scene(2400, 1600, 22, 0.9), "$directory/monatsende.jpg", '2026:07:31 23:59:30');
saveJpeg(scene(2400, 1600, 23, 0.1), "$directory/monatsanfang.jpg", '2026:08:01 00:00:30');
imagepng(scene(1500, 1500, 24, 0.5), "$directory/ohne-exif.png");
file_put_contents("$directory/defekt.jpg", "\xFF\xD8\xFF\xE0" . str_repeat('kaputt', 200));
