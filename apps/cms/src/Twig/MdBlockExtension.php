<?php

namespace App\Twig;

use App\Service\MdBlockPaletteService;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class MdBlockExtension extends AbstractExtension
{
    private MdBlockPaletteService $mdBlockPaletteService;

    public function __construct(MdBlockPaletteService $mdBlockPaletteService)
    {
        $this->mdBlockPaletteService = $mdBlockPaletteService;
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('md_block_palette', [$this, 'buildPalette']),
        ];
    }

    /**
     * @return array{groups: list<array{id: string, label: string, blocks: list<array{id: string, label: string, icon: string, template: string}>}>}
     */
    public function buildPalette(string $vaultSlug = ''): array
    {
        return $this->mdBlockPaletteService->buildPalette($vaultSlug);
    }
}