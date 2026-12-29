<?php

namespace App\Tests\Unit;

use App\Service\VaultRecordMaterialsStorage;
use PHPUnit\Framework\TestCase;

class VaultRecordMaterialsStorageTest extends TestCase
{
    public function testResolveOwnerRecordFromEnvelopeMaterialsPath(): void
    {
        $record = VaultRecordMaterialsStorage::resolveOwnerRecordDiskPathFromMaterialsLocationDiskPath(
            'slot--flex/foo/0--storage/note.md/materials/img.png'
        );
        $this->assertSame('slot--flex/foo/note.md', $record);
    }

    public function testDiskPathSuffixIsRecordMaterialsLocationEnvelope(): void
    {
        $this->assertTrue(VaultRecordMaterialsStorage::diskPathSuffixIsRecordMaterialsLocation(
            '0--storage/note.md/materials/sub'
        ));
    }

    public function testDiskPathSuffixIsRecordMaterialsLocationSibling(): void
    {
        $this->assertTrue(VaultRecordMaterialsStorage::diskPathSuffixIsRecordMaterialsLocation(
            '0m--note-slug/extra'
        ));
    }
}