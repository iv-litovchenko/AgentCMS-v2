<?php

namespace App\Controller;

use AgentCms\Pages\DemoBlock\DemoBlockService;
use App\Service\StarterToggleService;
use App\Service\VaultsCatalogProtocolFile;
use App\Service\VaultsCatalogTocIndexBuilder;
use App\Service\VaultService;
use App\Service\VaultStoragesSectionsCatalogService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class HomeController extends AbstractController
{
    private DemoBlockService $demoBlockService;

    private VaultService $vaultService;

    private VaultsCatalogTocIndexBuilder $vaultsCatalogTocIndexBuilder;

    private VaultsCatalogProtocolFile $vaultsCatalogProtocolFile;

    private StarterToggleService $starterToggleService;

    private VaultStoragesSectionsCatalogService $vaultStoragesSectionsCatalogService;

    public function __construct(
        DemoBlockService $demoBlockService,
        VaultService $vaultService,
        VaultsCatalogTocIndexBuilder $vaultsCatalogTocIndexBuilder,
        VaultsCatalogProtocolFile $vaultsCatalogProtocolFile,
        StarterToggleService $starterToggleService,
        VaultStoragesSectionsCatalogService $vaultStoragesSectionsCatalogService
    ) {
        $this->demoBlockService = $demoBlockService;
        $this->vaultService = $vaultService;
        $this->vaultsCatalogTocIndexBuilder = $vaultsCatalogTocIndexBuilder;
        $this->vaultsCatalogProtocolFile = $vaultsCatalogProtocolFile;
        $this->starterToggleService = $starterToggleService;
        $this->vaultStoragesSectionsCatalogService = $vaultStoragesSectionsCatalogService;
    }

    #[Route('/', name: 'home')]
    public function index(): Response
    {
        return $this->renderHome(false);
    }

    #[Route('/compact', name: 'home_compact')]
    public function compact(): Response
    {
        return $this->renderHome(true);
    }

    private function renderHome(bool $compact): Response
    {
        $demoBlock = null;
        if ($this->starterToggleService->isPackageEnabled('demo_block')) {
            $demoBlock = $this->demoBlockService->getBlockData();
        }

        $storages = $this->vaultService->listForDisplay();

        return $this->render('home/index.html.twig', [
            'compact' => $compact,
            'demo_block' => $demoBlock,
            'storages' => $storages,
            'storages_acms_id_pad_width' => $this->vaultService->acmsIdPadWidthForRows($storages),
            'vaults_toc_index_build_csrf_id' => VaultsCatalogTocIndexBuilder::CSRF_TOKEN_ID,
            'vaults_catalog_index_exists' => $this->vaultsCatalogTocIndexBuilder->indexExists(),
            'vaults_catalog_protocol_exists' => $this->vaultsCatalogProtocolFile->protocolExists(),
            'vaults_catalog_protocol_body' => $this->vaultsCatalogProtocolFile->readProtocolBody(),
            'storages_sections_catalog' => $this->vaultStoragesSectionsCatalogService->buildGroupedByVault(),
        ]);
    }
}
