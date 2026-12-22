<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Service\MdBlockPaletteService;
use App\Service\TypeSchemaRegistry;
use PHPUnit\Framework\TestCase;

final class MdBlockPaletteServiceTest extends TestCase
{
    public function testBuildPaletteSkipsTypesWithoutTemplate(): void
    {
        $registry = $this->createMock(TypeSchemaRegistry::class);
        $registry->method('listResolvedTypeIds')->willReturn([
            'md-blocks/headings/h3',
            'md-blocks/mermaid',
            'md-blocks/_base',
        ]);
        $registry->method('resolveType')->willReturnCallback(function (string $id): ?array {
            if ($id === 'md-blocks/headings/h3') {
                return [
                    'name' => 'Заголовок H3',
                    'group' => 'headings',
                    'sort' => 2,
                    'icon' => '3️⃣',
                    'template' => "### Title\n\n",
                    'status' => 'active',
                ];
            }
            if ($id === 'md-blocks/mermaid') {
                return [
                    'name' => 'Mermaid',
                    'status' => 'active',
                    'match' => '```mermaid',
                ];
            }

            return null;
        });

        $platformTypes = dirname(__DIR__, 2) . '/resources/cms/types';
        $service = new MdBlockPaletteService($registry, $platformTypes);
        $palette = $service->buildPalette('');

        $this->assertCount(1, $palette['groups']);
        $this->assertSame('headings', $palette['groups'][0]['id']);
        $this->assertCount(1, $palette['groups'][0]['blocks']);
        $this->assertSame('md-blocks/headings/h3', $palette['groups'][0]['blocks'][0]['id']);
        $this->assertStringContainsString('### Title', $palette['groups'][0]['blocks'][0]['template']);
    }
}