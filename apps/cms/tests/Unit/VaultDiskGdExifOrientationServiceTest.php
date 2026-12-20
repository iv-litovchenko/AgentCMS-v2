<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Service\VaultDiskGdExifOrientationService;
use PHPUnit\Framework\TestCase;

final class VaultDiskGdExifOrientationServiceTest extends TestCase
{
    public function testReadOrientationReturnsOneForMissingFile(): void
    {
        $service = new VaultDiskGdExifOrientationService();
        $this->assertSame(1, $service->readOrientation('/nonexistent/path.jpg'));
    }

    public function testSwapsWidthAndHeightForRotatedExifValues(): void
    {
        $service = new VaultDiskGdExifOrientationService();
        $this->assertFalse($service->swapsWidthAndHeightForOrientation(1));
        $this->assertFalse($service->swapsWidthAndHeightForOrientation(3));
        $this->assertTrue($service->swapsWidthAndHeightForOrientation(6));
        $this->assertTrue($service->swapsWidthAndHeightForOrientation(8));
    }

    public function testReadOrientationFromJpegBinaryWithoutExifExtension(): void
    {
        $tmpPath = sys_get_temp_dir() . '/acms-exif-orient-test-' . uniqid('', true) . '.jpg';
        $tiff = 'II' . pack('v', 42) . pack('V', 8);
        $tiff .= pack('v', 1);
        $tiff .= pack('v', 0x0112);
        $tiff .= pack('v', 3);
        $tiff .= pack('V', 1);
        $tiff .= pack('v', 6) . pack('v', 0);
        $tiff .= pack('V', 0);
        $app1 = "Exif\x00\x00" . $tiff;
        $segmentLength = strlen($app1) + 2;
        $jpeg = "\xFF\xD8\xFF\xE1" . pack('n', $segmentLength) . $app1 . "\xFF\xD9";
        file_put_contents($tmpPath, $jpeg);

        $service = new VaultDiskGdExifOrientationService();
        $this->assertSame(6, $service->readOrientation($tmpPath));

        unlink($tmpPath);
    }
}