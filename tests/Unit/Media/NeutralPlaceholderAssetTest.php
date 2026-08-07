<?php

namespace Tests\Unit\Media;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Guards every shared media placeholder against founding-client branding.
 *
 * These assets are the fallbacks for EVERY tenant and every nullable image path
 * (CMS banners, member avatars, associate logos, API `image_url` payloads). They
 * historically shipped as the founding client's (LAK, a liquor association)
 * material and leaked onto unrelated tenants such as NCDA:
 *
 *  - `600_100_paceholder.png` was a strip of whisky/beer/cocktail bottles.
 *  - `samle-profile-picture.jpeg` was a photograph of a real, identifiable
 *    person, served as the default avatar for every member of every tenant.
 *  - `CERT-20251013-VOQUX.png` was a generated certificate naming a real
 *    individual and "LIQUOR ASSOCIATION KATHMANDU" (removed; it was orphaned).
 *
 * A sector-neutral placeholder is greyscale by construction; photographic and
 * product imagery is not. Asserting near-zero chroma pins the invariant "these
 * assets carry no sector, brand, or personal identity" without hard-coding
 * brittle checksums.
 */
class NeutralPlaceholderAssetTest extends TestCase
{
    /** Max allowed per-pixel channel spread. Grey ink/borders sit at 0. */
    private const MAX_CHROMA = 24;

    private function placeholderDir(): string
    {
        return dirname(__DIR__, 3).'/public/placeholders';
    }

    /**
     * The placeholders whose exact geometry is baked into provisioned tenant
     * rows and settings defaults, so they must be replaced in place rather than
     * renamed or resized. Note `paceholder`/`samle` are long-standing typos in
     * the shipped paths — do NOT "fix" them, that would orphan tenant data.
     *
     * @return array<string, array{0: string, 1: int, 2: int}>
     */
    public static function labelledPlaceholderProvider(): array
    {
        return [
            'banner / universal MediaResolver fallback' => ['600_100_paceholder.png', 600, 100],
            'default member avatar' => ['samle-profile-picture.jpeg', 225, 225],
        ];
    }

    #[DataProvider('labelledPlaceholderProvider')]
    public function test_placeholder_exists_and_keeps_its_geometry(string $file, int $width, int $height): void
    {
        $path = $this->placeholderDir().'/'.$file;

        $this->assertFileExists($path, "The shared media placeholder {$file} is missing.");

        [$actualWidth, $actualHeight] = getimagesize($path);

        $this->assertSame($width, $actualWidth, "{$file} must keep its {$width}x{$height} geometry.");
        $this->assertSame($height, $actualHeight, "{$file} must keep its {$width}x{$height} geometry.");
    }

    /**
     * Scans the whole directory rather than a fixed list, so a NEW branded
     * asset dropped in here is caught too — that is how the liquor certificate
     * and the real person's photograph survived unnoticed for so long.
     */
    public function test_every_image_in_the_placeholders_dir_is_sector_neutral(): void
    {
        $images = array_values(array_filter(
            glob($this->placeholderDir().'/*') ?: [],
            fn (string $p) => in_array(
                strtolower(pathinfo($p, PATHINFO_EXTENSION)),
                ['png', 'jpg', 'jpeg', 'gif', 'webp', 'bmp'],
                true
            )
        ));

        $this->assertNotEmpty($images, 'Expected to find placeholder images to guard.');

        foreach ($images as $path) {
            $name = basename($path);
            $image = @imagecreatefromstring((string) file_get_contents($path));

            $this->assertNotFalse($image, "Could not decode placeholder {$name}.");

            [$maxChroma, $saturatedPixels] = $this->measureChroma($image);

            $this->assertLessThanOrEqual(
                self::MAX_CHROMA,
                $maxChroma,
                "{$name} contains saturated colour (max chroma {$maxChroma}), which means it is branded, "
                .'photographic, or sector-specific imagery. Placeholders are served to every tenant and '
                .'must stay neutral.'
            );

            $this->assertSame(
                0,
                $saturatedPixels,
                "{$name} must not contain colourful (branded) pixels."
            );
        }
    }

    /**
     * @return array{0: int, 1: int} [maxChroma, saturatedPixelCount]
     */
    private function measureChroma(\GdImage $image): array
    {
        [$width, $height] = [imagesx($image), imagesy($image)];
        $maxChroma = 0;
        $saturated = 0;

        for ($x = 0; $x < $width; $x += 2) {
            for ($y = 0; $y < $height; $y += 2) {
                $rgb = imagecolorat($image, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;

                // Chroma = spread across channels. Grey => 0. Brand/product
                // colour (amber whisky, green bottles, skin tones) => large.
                $chroma = max($r, $g, $b) - min($r, $g, $b);
                $maxChroma = max($maxChroma, $chroma);

                if ($chroma > self::MAX_CHROMA) {
                    $saturated++;
                }
            }
        }

        return [$maxChroma, $saturated];
    }
}
