<?php

declare(strict_types=1);

namespace Omnik\Core\Test\Unit\Helper\Product;

use Omnik\Core\Helper\Product\Data;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Omnik\Core\Helper\Product\Data::normalizeImage
 */
class DataTest extends TestCase
{
    public function testWebpIsReencodedAsJpeg(): void
    {
        if (!function_exists('imagewebp')) {
            $this->markTestSkipped('GD built without webp support.');
        }

        $image = imagecreatetruecolor(4, 3);
        ob_start();
        imagewebp($image);
        $webp = (string) ob_get_clean();

        [$fileName, $mime, $bytes] = Data::normalizeImage('IAMN123-abc.webp', $webp);

        $this->assertSame('IAMN123-abc.jpg', $fileName);
        $this->assertSame('image/jpeg', $mime);
        $size = getimagesizefromstring($bytes);
        $this->assertSame('image/jpeg', $size['mime']);
        $this->assertSame([4, 3], [$size[0], $size[1]]);
    }

    public function testOtherFormatsPassThroughUntouched(): void
    {
        $image = imagecreatetruecolor(2, 2);
        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();

        $this->assertSame(['foto.png', 'image/png', $png], Data::normalizeImage('foto.png', $png));
    }

    public function testUndecodableWebpThrowsInsteadOfUploadingGarbage(): void
    {
        $this->expectException(\RuntimeException::class);

        Data::normalizeImage('quebrada.webp', "RIFF\x1a\x00\x00\x00WEBPVP8 \x0e\x00\x00\x00" . str_repeat("\x00", 14));
    }
}
