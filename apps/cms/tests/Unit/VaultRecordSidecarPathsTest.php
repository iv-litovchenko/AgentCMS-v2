<?php

namespace App\Tests\Unit;

use App\Service\VaultRecordSidecarPaths;
use PHPUnit\Framework\TestCase;

class VaultRecordSidecarPathsTest extends TestCase
{
    public function testCanonFilenameForSource(): void
    {
        $this->assertSame(
            '0-sidecar--foto.jpg.md',
            VaultRecordSidecarPaths::sidecarFilenameForSourceBasename('foto.jpg')
        );
        $this->assertSame(
            'slot--files/0-sidecar--foto.jpg.md',
            VaultRecordSidecarPaths::sidecarDiskPathForSource('slot--files/foto.jpg')
        );
    }

    public function testSourceBasenameFromCanonSidecar(): void
    {
        $this->assertTrue(VaultRecordSidecarPaths::isSidecarFilename('0-sidecar--foto.jpg.md'));
        $this->assertSame(
            'foto.jpg',
            VaultRecordSidecarPaths::sourceBasenameFromSidecarFilename('0-sidecar--foto.jpg.md')
        );
        $this->assertSame(
            'slot--files/foto.jpg',
            VaultRecordSidecarPaths::sourceDiskPathForSidecar('slot--files/0-sidecar--foto.jpg.md')
        );
    }

    public function testLegacyDottedAndPlainStillRecognized(): void
    {
        $this->assertTrue(VaultRecordSidecarPaths::isSidecarFilename('.foto.jpg.sidecar.md'));
        $this->assertSame(
            'foto.jpg',
            VaultRecordSidecarPaths::sourceBasenameFromSidecarFilename('.foto.jpg.sidecar.md')
        );
        $this->assertTrue(VaultRecordSidecarPaths::isSidecarFilename('foto.jpg.sidecar.md'));
        $this->assertSame(
            'foto.jpg',
            VaultRecordSidecarPaths::sourceBasenameFromSidecarFilename('foto.jpg.sidecar.md')
        );
    }
}