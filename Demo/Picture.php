<?php

namespace ForumForge\DevKit\Demo;

use XF\Util\File;

/**
 * Draws the example pictures, so that nothing has to be downloaded.
 */
class Picture
{
	const SKIES = [
		[[250, 196, 120], [120, 110, 160]], [[214, 234, 246], [92, 150, 204]], [[255, 214, 190], [208, 110, 110]], [[200, 220, 224], [120, 146, 160]], [[250, 230, 180], [96, 160, 180]],
	];

	/** @return string path of a temporary JPEG file */
	public static function landscape(int $seed, int $width = 1280, int $height = 800): string
	{
		mt_srand($seed);
		[$low, $high] = self::SKIES[mt_rand(0, count(self::SKIES) - 1)];
		$image = imagecreatetruecolor($width, $height);
		imageantialias($image, true);
		for ($y = 0; $y < $height; $y++)
		{
			$part = min(1, $y / ($height * 0.7));
			$color = imagecolorallocate($image, ...array_map(fn($a, $b) => (int) ($b + ($a - $b) * $part), $low, $high));
			imageline($image, 0, $y, $width, $y, $color);
		}

		$sunX = mt_rand((int) ($width * 0.15), (int) ($width * 0.85));
		$sunY = (int) ($height * mt_rand(22, 48) / 100);
		$size = (int) ($height * mt_rand(9, 15) / 100);
		imagealphablending($image, true);
		for ($i = 14; $i > 0; $i--)
		{
			imagefilledellipse($image, $sunX, $sunY, $size + $i * 26, $size + $i * 26, imagecolorallocatealpha($image, 255, 244, 214, 121));
		}
		imagefilledellipse($image, $sunX, $sunY, $size, $size, imagecolorallocate($image, 255, 248, 226));

		$layers = mt_rand(3, 5);
		$tone = [[70, 100, 90], [60, 84, 112], [104, 84, 92], [84, 104, 70]][mt_rand(0, 3)];
		for ($layer = 1; $layer <= $layers; $layer++)
		{
			$base = $height * (0.45 + 0.42 * $layer / $layers);
			$rough = $height * (0.16 - 0.02 * $layer);
			$waves = [];
			for ($i = 1; $i <= 5; $i++)
			{
				$waves[] = [mt_rand(5, 13) / 10 * $i, mt_rand(0, 628) / 100, 1 / $i];
			}
			$points = [0, $height];
			for ($x = 0; $x <= $width; $x += 4)
			{
				$y = $base;
				foreach ($waves AS [$speed, $offset, $strength])
				{
					$y -= sin($x / $width * 6.28 * $speed + $offset) * $rough * $strength * 0.55;
				}
				array_push($points, $x, (int) $y);
			}
			array_push($points, $width, $height);
			$near = $layer / $layers;
			$color = imagecolorallocate($image, ...array_map(fn($t, $l) => (int) ($l * (1 - $near) * 0.75 + $t * (0.35 + 0.35 * $near)), $tone, $low));
			imagefilledpolygon($image, $points, $color);
		}
		return self::save($image, false);
	}

	/** @return string path of a temporary PNG file */
	public static function avatar(int $seed): string
	{
		mt_srand($seed);
		$size = 400;
		$image = imagecreatetruecolor($size, $size);
		$skies = [[232, 176, 120], [142, 178, 160], [130, 160, 200], [212, 140, 130], [176, 160, 200], [204, 190, 130], [120, 170, 180]];
		$skin = [[246, 212, 184], [226, 180, 146], [190, 138, 104], [140, 96, 72], [104, 70, 54]][mt_rand(0, 4)];
		$hair = [[48, 36, 32], [96, 62, 40], [190, 140, 76], [150, 72, 44], [120, 120, 124]][mt_rand(0, 4)];
		$shirt = [[60, 90, 130], [150, 70, 70], [70, 120, 90], [90, 80, 120], [60, 66, 74], [200, 150, 70]][mt_rand(0, 5)];
		$color = fn(array $c) => imagecolorallocate($image, ...$c);

		imagefill($image, 0, 0, $color($skies[mt_rand(0, 6)]));
		$long = mt_rand(0, 1);
		if ($long)
		{
			imagefilledellipse($image, 200, 190, 212, 236, $color($hair));
			imagefilledrectangle($image, 94, 190, 306, 300, $color($hair));
		}
		imagefilledellipse($image, 200, 420, 300, 230, $color($shirt));
		imagefilledrectangle($image, 170, 250, 230, 320, $color(array_map(fn($v) => (int) ($v * 0.9), $skin)));
		imagefilledellipse($image, 200, 200, 166, 200, $color($skin));
		imagefilledarc($image, 200, 172, 190, 180, 180, 360, $color($hair), IMG_ARC_PIE);
		if (mt_rand(0, 1))
		{
			imagefilledellipse($image, 150, 170, 90, 46, $color($hair));
		}
		$dark = $color([44, 36, 34]);
		imagefilledellipse($image, 168, 208, 13, 15, $dark);
		imagefilledellipse($image, 232, 208, 13, 15, $dark);
		imagesetthickness($image, 5);
		if (!mt_rand(0, 2))
		{
			imageellipse($image, 168, 208, 46, 42, $dark);
			imageellipse($image, 169, 208, 48, 44, $dark);
			imageellipse($image, 232, 208, 46, 42, $dark);
			imageellipse($image, 233, 208, 48, 44, $dark);
			imageline($image, 191, 206, 209, 206, $dark);
		}
		imagearc($image, 200, 238, 60, 40, 20, 160, $dark);
		return self::save($image, true);
	}

	protected static function save($image, bool $png): string
	{
		$file = File::getTempFile();
		$png ? imagepng($image, $file) : imagejpeg($image, $file, 86);
		mt_srand();
		return $file;
	}
}
