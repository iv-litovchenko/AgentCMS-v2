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

    public function testOmitNestedStorageInsideEnvelopeMaterialsListing(): void
    {
        $parent = 'repo/slot--flex/0--storage/note.md/materials';
        $this->assertTrue(VaultRecordMaterialsStorage::shouldOmitNestedStorageContainerFromEnvelopeMaterialsListing(
            '0--storage',
            $parent
        ));
        $this->assertFalse(VaultRecordMaterialsStorage::shouldOmitNestedStorageContainerFromEnvelopeMaterialsListing(
            '0--storage',
            'repo/slot--flex'
        ));
    }
}