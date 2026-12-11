<?php

namespace App\Twig;

use App\Service\UiAssetPackageService;
use App\Service\ViteManifestService;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class UiAssetExtension extends AbstractExtension
{
    private UiAssetPackageService $uiAssetPackageService;

    private ViteManifestService $viteManifestService;

    public function __construct(
        UiAssetPackageService $uiAssetPackageService,
        ViteManifestService $viteManifestService,
    ) {
        $this->uiAssetPackageService = $uiAssetPackageService;
        $this->viteManifestService = $viteManifestService;
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('ui_asset_active_packages', [$this, 'resolveActivePackages']),
            new TwigFunction('ui_asset_core_stylesheets', [$this, 'resolveCoreStylesheets']),
            new TwigFunction('vite_entry_assets', [$this, 'resolveViteEntryAssets']),
        ];
    }

    /**
     * @return array{stylesheets: list<string>, scripts: list<string>}
     */
    public function resolveViteEntryAssets(string $entry): array
    {
        return $this->viteManifestService->resolveEntryAssets($entry);
    }

    /**
     * @return list<string>
     */
    public function resolveCoreStylesheets(): array
    {
        return $this->uiAssetPackageService->resolveCoreStylesheets();
    }

    /**
     * @param list<string>|mixed $extraIds
     *
     * @return list<array{
     *     id: string,
     *     stylesheets: list<array{href: string}>,
     *     scripts: list<array{src: string}>
     * }>
     */
    public function resolveActivePackages($extraIds = []): array
    {
        $ids = [];
        if (is_array($extraIds)) {
            foreach ($extraIds as $extraId) {
                if (is_string($extraId)) {
                    $ids[] = $extraId;
                }
            }
        }

        return $this->uiAssetPackageService->resolveActivePackages($ids);
    }
}
