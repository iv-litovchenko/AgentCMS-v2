<?php

namespace App\Twig;

use App\Service\MaterialFileIconService;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class MaterialFileIconExtension extends AbstractExtension
{
    private MaterialFileIconService $materialFileIconService;

    public function __construct(MaterialFileIconService $materialFileIconService)
    {
        $this->materialFileIconService = $materialFileIconService;
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('material_file_icon_url', [$this, 'resolveMaterialFileIconUrl']),
        ];
    }

    public function resolveMaterialFileIconUrl(
        string $extension = '',
        string $fileName = '',
        bool $isDir = false
    ): string {
        return $this->materialFileIconService->resolvePublicUrl($extension, $fileName, $isDir);
    }
}