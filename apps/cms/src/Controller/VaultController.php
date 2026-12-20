<?php

namespace App\Controller;

use App\Form\VaultData;
use App\Form\VaultFormType;
use App\Service\AcmsIdIncrementService;
use App\Service\SlugGenerator;
use App\Service\TypeSchemaRegistry;
use App\Service\TypeViewResolver;
use App\Service\VaultBreadcrumbBuilder;
use App\Service\VaultHubTocIndexBuilder;
use App\Service\VaultsCatalogProtocolFile;
use App\Service\VaultsCatalogTocIndexBuilder;
use App\Service\VaultStorageTocIndexBuilder;
use App\Service\VaultStoragesSectionsCatalogService;
use App\Service\VaultViewAssembler;
use App\Service\VaultModuleRegistry;
use App\Service\VaultNodeCreator;
use App\Service\VaultRootFileCreator;
use App\Service\NodeDiskManifestRegistry;
use App\Service\VaultNodeScanner;
use App\Service\VaultService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class VaultController extends AbstractController
{
    private VaultService $vaultService;

    private TypeSchemaRegistry $typeSchemaRegistry;

    private VaultModuleRegistry $vaultModuleRegistry;

    private VaultNodeScanner $vaultNodeScanner;

    private VaultNodeCreator $vaultNodeCreator;

    private VaultRootFileCreator $vaultRootFileCreator;

    private NodeDiskManifestRegistry $nodeDiskManifestRegistry;

    private VaultViewAssembler $vaultViewAssembler;

    private TypeViewResolver $typeViewResolver;

    private VaultBreadcrumbBuilder $vaultBreadcrumbBuilder;

    private VaultHubTocIndexBuilder $vaultHubTocIndexBuilder;

    private VaultStorageTocIndexBuilder $vaultStorageTocIndexBuilder;

    private VaultsCatalogTocIndexBuilder $vaultsCatalogTocIndexBuilder;

    private VaultsCatalogProtocolFile $vaultsCatalogProtocolFile;

    private VaultStoragesSectionsCatalogService $vaultStoragesSectionsCatalogService;

    private SlugGenerator $slugGenerator;

    private AcmsIdIncrementService $acmsIdIncrementService;

    public function __construct(
        VaultService $vaultService,
        TypeSchemaRegistry $typeSchemaRegistry,
        VaultModuleRegistry $vaultModuleRegistry,
        VaultNodeScanner $vaultNodeScanner,
        VaultNodeCreator $vaultNodeCreator,
        VaultRootFileCreator $vaultRootFileCreator,
        NodeDiskManifestRegistry $nodeDiskManifestRegistry,
        VaultViewAssembler $vaultViewAssembler,
        TypeViewResolver $typeViewResolver,
        VaultBreadcrumbBuilder $vaultBreadcrumbBuilder,
        VaultHubTocIndexBuilder $vaultHubTocIndexBuilder,
        VaultStorageTocIndexBuilder $vaultStorageTocIndexBuilder,
        VaultsCatalogTocIndexBuilder $vaultsCatalogTocIndexBuilder,
        VaultsCatalogProtocolFile $vaultsCatalogProtocolFile,
        VaultStoragesSectionsCatalogService $vaultStoragesSectionsCatalogService,
        SlugGenerator $slugGenerator,
        AcmsIdIncrementService $acmsIdIncrementService
    ) {
        $this->vaultService = $vaultService;
        $this->typeSchemaRegistry = $typeSchemaRegistry;
        $this->vaultModuleRegistry = $vaultModuleRegistry;
        $this->vaultNodeScanner = $vaultNodeScanner;
        $this->vaultNodeCreator = $vaultNodeCreator;
        $this->vaultRootFileCreator = $vaultRootFileCreator;
        $this->nodeDiskManifestRegistry = $nodeDiskManifestRegistry;
        $this->vaultViewAssembler = $vaultViewAssembler;
        $this->typeViewResolver = $typeViewResolver;
        $this->vaultBreadcrumbBuilder = $vaultBreadcrumbBuilder;
        $this->vaultHubTocIndexBuilder = $vaultHubTocIndexBuilder;
        $this->vaultStorageTocIndexBuilder = $vaultStorageTocIndexBuilder;
        $this->vaultsCatalogTocIndexBuilder = $vaultsCatalogTocIndexBuilder;
        $this->vaultsCatalogProtocolFile = $vaultsCatalogProtocolFile;
        $this->vaultStoragesSectionsCatalogService = $vaultStoragesSectionsCatalogService;
        $this->slugGenerator = $slugGenerator;
        $this->acmsIdIncrementService = $acmsIdIncrementService;
    }

    #[Route('/storages/build-vaults-toc-index', name: 'vault_build_vaults_toc_index', methods: ['POST'], priority: 14)]
    public function buildVaultsTocIndex(Request $request): Response
    {
        $token = $request->request->getString('_token');
        if (!$this->isCsrfTokenValid(VaultsCatalogTocIndexBuilder::CSRF_TOKEN_ID, $token)) {
            throw $this->createAccessDeniedException('Неверный CSRF-токен.');
        }

        try {
            $this->vaultsCatalogTocIndexBuilder->writeIndex();
        } catch (\RuntimeException $exception) {
            $this->addFlash('error', $exception->getMessage());

            return $this->redirectToRoute('vault_index');
        }

        $this->addFlash('success', 'INDEX каталога обновлён.');

        return $this->redirectToRoute('vault_storages_catalog_index_view');
    }

    #[Route('/storages/catalog-index~view', name: 'vault_storages_catalog_index_view', methods: ['GET'], priority: 14)]
    public function viewVaultsCatalogIndex(): Response
    {
        if (!$this->vaultsCatalogTocIndexBuilder->indexExists()) {
            throw $this->createNotFoundException('INDEX каталога ещё не собран.');
        }

        return $this->render('vault/storages_catalog_index_view.html.twig', [
            'index_body' => $this->vaultsCatalogTocIndexBuilder->readIndexBody(),
            'index_path' => VaultsCatalogTocIndexBuilder::INDEX_RELATIVE_PATH,
            'vaults_toc_index_build_csrf_id' => VaultsCatalogTocIndexBuilder::CSRF_TOKEN_ID,
        ]);
    }

    #[Route('/{slug}/build-vault-toc-index', name: 'vault_build_vault_toc_index', requirements: ['slug' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?'], methods: ['POST'], priority: 5)]
    public function buildVaultTocIndex(string $slug, Request $request): Response
    {
        $vault = $this->vaultService->findBySlug($slug);
        if ($vault === null) {
            throw $this->createNotFoundException('Хранилище не найдено.');
        }

        $csrfId = 'vault_toc_index_build_' . md5($slug);
        $token = $request->request->getString('_token');
        if (!$this->isCsrfTokenValid($csrfId, $token)) {
            throw $this->createAccessDeniedException('Неверный CSRF-токен.');
        }

        try {
            $indexDiskPath = $this->vaultStorageTocIndexBuilder->writeIndex($vault['slug']);
        } catch (\RuntimeException $exception) {
            $this->addFlash('error', $exception->getMessage());

            return $this->redirectBack($request);
        }

        $this->addFlash('success', 'INDEX обновлён.');

        return $this->redirectToRoute('vault_disk_file_view', [
            'slug' => $slug,
            'nodePath' => $indexDiskPath . '~view',
        ]);
    }

    #[Route('/storages', name: 'vault_index', methods: ['GET'], priority: 15)]
    public function index(): Response
    {
        $storages = $this->vaultService->listForDisplay();

        return $this->render('vault/index.html.twig', [
            'storages' => $storages,
            'storages_acms_id_pad_width' => $this->vaultService->acmsIdPadWidthForRows($storages),
            'vaults_toc_index_build_csrf_id' => VaultsCatalogTocIndexBuilder::CSRF_TOKEN_ID,
            'vaults_catalog_index_exists' => $this->vaultsCatalogTocIndexBuilder->indexExists(),
            'vaults_catalog_protocol_exists' => $this->vaultsCatalogProtocolFile->protocolExists(),
            'vaults_catalog_protocol_body' => $this->vaultsCatalogProtocolFile->readProtocolBody(),
            'storages_sections_catalog' => $this->vaultStoragesSectionsCatalogService->buildGroupedByVault(),
        ]);
    }

    #[Route('/avatars/{filename}', name: 'vault_avatar', requirements: ['filename' => '[a-zA-Z0-9._-]+'], methods: ['GET'], priority: 20)]
    public function avatar(string $filename): Response
    {
        $path = $this->vaultService->resolveAvatarPath($filename);
        if ($path === null) {
            throw $this->createNotFoundException('Изображение не найдено.');
        }

        $response = new BinaryFileResponse($path);
        $response->setPublic();
        $response->setMaxAge(3600);

        return $response;
    }

    #[Route('/{slug}/preview/{filename}', name: 'vault_storage_preview', requirements: ['slug' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?', 'filename' => '[a-zA-Z0-9._-]+'], methods: ['GET'], priority: 12)]
    public function storagePreview(string $slug, string $filename): Response
    {
        $path = $this->vaultService->resolveVaultPreviewPath($slug, $filename);
        if ($path === null) {
            throw $this->createNotFoundException('Превью не найдено.');
        }

        $response = new BinaryFileResponse($path);
        $response->setPublic();
        $response->setMaxAge(3600);

        return $response;
    }

    #[Route('/storages/new', name: 'vault_new', methods: ['GET', 'POST'], priority: 15)]
    public function create(Request $request): Response
    {
        $data = new VaultData();
        $data->status = $this->typeSchemaRegistry->defaultAcmsStatus('');
        $form = $this->createForm(VaultFormType::class, $data, [
            'submit_label' => 'Создать',
            'status_choices' => $this->vaultService->acmsStatusFormChoices(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            $data->slug = $this->slugGenerator->resolveFromRequest($data->slug, $data->name, 'vault');
        }

        if ($form->isSubmitted() && !$form->isValid()) {
            foreach ($form->getErrors(true, true) as $error) {
                $origin = $error->getOrigin();
                $fieldName = 'форма';
                if ($origin !== null) {
                    $fieldName = $origin->getName();
                }
                $this->addFlash('error', $fieldName . ': ' . $error->getMessage());
            }
        }

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->vaultService->create([
                    'name' => $data->name,
                    'description' => $data->description,
                    'slug' => $data->slug,
                    'location' => $data->location,
                    'access' => $data->access,
                    'status' => $data->status,
                    'sort_order' => $data->sort_order,
                ], $data->previewUpload);
            } catch (\InvalidArgumentException $exception) {
                $this->addFlash('error', $exception->getMessage());

                return $this->render('vault/form.html.twig', array_merge([
                    'form' => $form->createView(),
                    'page_title' => 'Новое хранилище',
                    'vault_slug_locked' => false,
                    'vault_slug_folder_prefix' => $this->vaultFormSlugFolderPrefix(),
                ], $this->acmsIdIncrementService->formAcmsIdContext(0)));
            } catch (\RuntimeException $exception) {
                $this->addFlash('error', 'Не удалось создать хранилище: ' . $exception->getMessage());

                return $this->render('vault/form.html.twig', array_merge([
                    'form' => $form->createView(),
                    'page_title' => 'Новое хранилище',
                    'vault_slug_locked' => false,
                    'vault_slug_folder_prefix' => $this->vaultFormSlugFolderPrefix(),
                ], $this->acmsIdIncrementService->formAcmsIdContext(0)));
            }

            $this->addFlash('success', 'Хранилище создано.');

            return $this->redirectToRoute('vault_index');
        }

        return $this->render('vault/form.html.twig', array_merge([
            'form' => $form->createView(),
            'page_title' => 'Новое хранилище',
            'vault_slug_locked' => false,
            'vault_slug_folder_prefix' => $this->vaultFormSlugFolderPrefix(),
        ], $this->acmsIdIncrementService->formAcmsIdContext(0)));
    }

    #[Route('/storages/{id}/edit', name: 'vault_edit', requirements: ['id' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?'], methods: ['GET', 'POST'], priority: 15)]
    public function edit(string $id, Request $request): Response
    {
        $vault = $this->vaultService->findById($id);
        if ($vault === null) {
            throw $this->createNotFoundException('Хранилище не найдено.');
        }

        $data = new VaultData();
        $data->name = $vault['name'];
        $data->description = $vault['description'];
        $data->slug = $vault['slug'];
        $data->location = $vault['location'];
        $data->access = $vault['access'];
        $data->status = $this->vaultService->readRootManifestStatus($vault['slug']);
        $data->sort_order = $vault['sort_order'];

        $form = $this->createForm(VaultFormType::class, $data, [
            'submit_label' => 'Сохранить',
            'status_choices' => $this->vaultService->acmsStatusFormChoices(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $removePreview = $request->request->getString('preview_remove') === '1';
                $updated = $this->vaultService->update($id, [
                    'name' => $data->name,
                    'description' => $data->description,
                    'slug' => $data->slug,
                    'location' => $data->location,
                    'access' => $data->access,
                    'status' => $data->status,
                    'sort_order' => $data->sort_order,
                ], $data->previewUpload, $removePreview);
            } catch (\InvalidArgumentException $exception) {
                $this->addFlash('error', $exception->getMessage());

                return $this->render('vault/form.html.twig', array_merge([
                    'form' => $form->createView(),
                    'page_title' => 'Редактирование: ' . $vault['name'],
                    'current_preview' => $vault['avatar'],
                    'preview_vault_slug' => $vault['slug'],
                    'vault_slug_locked' => true,
                    'vault_slug_folder_prefix' => $this->vaultFormSlugFolderPrefix(),
                ], $this->acmsIdIncrementService->formAcmsIdContext($vault['acms_id'])));
            }

            if ($updated === null) {
                throw $this->createNotFoundException('Хранилище не найдено.');
            }

            $this->addFlash('success', 'Хранилище обновлено.');

            return $this->redirectToRoute('vault_show', ['slug' => $updated['slug']]);
        }

        return $this->render('vault/form.html.twig', array_merge([
            'form' => $form->createView(),
            'page_title' => 'Редактирование: ' . $vault['name'],
            'current_preview' => $vault['avatar'],
            'preview_vault_slug' => $vault['slug'],
            'vault_slug_locked' => true,
            'vault_slug_folder_prefix' => $this->vaultFormSlugFolderPrefix(),
        ], $this->acmsIdIncrementService->formAcmsIdContext($vault['acms_id'])));
    }

    #[Route('/storages/{id}/delete', name: 'vault_delete', requirements: ['id' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?'], methods: ['POST'], priority: 15)]
    #[Route('/vaults/{id}/delete', name: 'vault_delete_legacy', requirements: ['id' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?'], methods: ['POST'], priority: 25)]
    public function delete(string $id, Request $request): Response
    {
        $token = $request->request->getString('_token');
        if (!$this->isCsrfTokenValid('delete_vault_' . $id, $token)) {
            throw $this->createAccessDeniedException('Неверный CSRF-токен.');
        }

        $deleted = $this->vaultService->delete($id);
        if (!$deleted) {
            throw $this->createNotFoundException('Хранилище не найдено.');
        }

        $this->addFlash('success', 'Хранилище удалено.');

        return $this->redirectToRoute('vault_index');
    }

    #[Route('/{slug}/root/create-root-file', name: 'vault_hub_create_root_file', requirements: ['slug' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?'], methods: ['POST'], priority: 9)]
    #[Route('/{slug}/hubs/root/create-root-file', name: 'vault_hub_create_root_file_legacy', requirements: ['slug' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?'], methods: ['POST'], priority: 10)]
    public function hubCreateRootFile(string $slug, Request $request): Response
    {
        $vault = $this->vaultService->findBySlug($slug);
        if ($vault === null) {
            throw $this->createNotFoundException('Хранилище не найдено.');
        }

        $token = $request->request->getString('_token');
        if (!$this->isCsrfTokenValid('hub_create_root_file', $token)) {
            throw $this->createAccessDeniedException('Неверный CSRF-токен.');
        }

        $filename = trim($request->request->getString('root_file'));

        try {
            $created = $this->vaultRootFileCreator->createRootFile($vault['slug'], $filename);
        } catch (\InvalidArgumentException $exception) {
            $this->addFlash('error', $exception->getMessage());

            return $this->redirect(
                $this->generateUrl('vault_module_show', [
                    'slug' => $slug,
                    'module' => 'create',
                ]) . '?family=root'
            );
        }

        $this->addFlash('success', 'Файл ' . $created['file'] . ' создан.');

        return $this->redirectToRoute('vault_disk_node_show', [
            'slug' => $slug,
            'nodePath' => $created['disk_path'],
        ]);
    }

    #[Route('/{slug}/hubs/{family}/create-node', name: 'vault_hub_create_node_legacy', requirements: ['slug' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?', 'family' => '[a-z][a-z0-9]*'], methods: ['POST'], priority: 10)]
    public function hubCreateNodeLegacy(string $slug, string $family, Request $request): Response
    {
        return $this->hubCreateNode($slug, $request);
    }

    #[Route('/{slug}/module/create-node', name: 'vault_module_create_node', requirements: ['slug' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?'], methods: ['POST'], priority: 9)]
    public function moduleCreateNode(string $slug, Request $request): Response
    {
        $vault = $this->vaultService->findBySlug($slug);
        if ($vault === null) {
            throw $this->createNotFoundException('Хранилище не найдено.');
        }

        $token = $request->request->getString('_token');
        if (!$this->isCsrfTokenValid('module_create_node', $token)) {
            throw $this->createAccessDeniedException('Неверный CSRF-токен.');
        }

        $nodeTypeId = trim($request->request->getString('node_type'));
        $hubFamily = $this->typeSchemaRegistry->resolvePrimaryHubFamilyForSectionType($nodeTypeId, $vault['slug']);
        if ($hubFamily === '') {
            $this->addFlash('error', 'Неизвестный тип node.');

            return $this->redirectToRoute('vault_module_show', [
                'slug' => $slug,
                'module' => 'create',
            ]);
        }

        return $this->submitHubCreateNode($slug, $vault, $hubFamily, $request);
    }

    #[Route('/{slug}/{zone}/create-node', name: 'vault_hub_create_node', requirements: ['slug' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?', 'zone' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?'], methods: ['POST'], priority: 8)]
    public function hubCreateNode(string $slug, Request $request): Response
    {
        $vault = $this->vaultService->findBySlug($slug);
        if ($vault === null) {
            throw $this->createNotFoundException('Хранилище не найдено.');
        }

        $zone = $this->resolveHubUrlSegmentFromRequest($request);
        if ($zone === '') {
            throw $this->createNotFoundException('Зона hub не указана.');
        }

        $family = $this->typeSchemaRegistry->hubFamilyForUrlSegment($zone, $vault['slug']);
        if ($family === null) {
            $family = trim($zone);
        } else {
            $family = trim($family);
        }
        $token = $request->request->getString('_token');
        if (!$this->isCsrfTokenValid('hub_create_node_' . $family, $token)) {
            throw $this->createAccessDeniedException('Неверный CSRF-токен.');
        }

        return $this->submitHubCreateNode($slug, $vault, $family, $request);
    }

    /**
     * @param array<string, mixed> $vault
     */
    private function submitHubCreateNode(string $slug, array $vault, string $family, Request $request): Response
    {
        $nodeTypeId = trim($request->request->getString('node_type'));
        $nodeName = trim($request->request->getString('node_name'));
        $nodeDescription = trim($request->request->getString('node_description'));
        $nodeTags = trim($request->request->getString('node_tags'));
        $nodeStatus = trim($request->request->getString('node_status'));
        $nodeSlug = $this->slugGenerator->resolveFromRequest(
            $request->request->getString('node_slug'),
            $nodeName,
            'node'
        );
        $parentDiskPath = trim(str_replace('\\', '/', $request->request->getString('parent_disk_path')), '/');

        try {
            $created = $this->vaultNodeCreator->createInHub(
                $vault['slug'],
                $family,
                $nodeTypeId,
                $nodeSlug,
                $nodeName,
                $nodeDescription,
                $nodeTags,
                $nodeStatus,
                $parentDiskPath
            );
        } catch (\InvalidArgumentException $exception) {
            $this->addFlash('error', $exception->getMessage());

            $redirectUrl = $this->generateUrl('vault_module_create_form', [
                'slug' => $slug,
            ]);
            $queryParts = [];
            if ($nodeTypeId !== '') {
                $queryParts[] = 'type=' . rawurlencode($nodeTypeId);
            }
            if ($parentDiskPath !== '') {
                $queryParts[] = 'parent=' . rawurlencode($parentDiskPath);
            }
            if (count($queryParts) > 0) {
                $redirectUrl .= '?' . implode('&', $queryParts);
            }

            return $this->redirect($redirectUrl);
        }

        $diskPath = $created['disk_path'];
        $nodePath = $diskPath;
        if ($nodePath === '') {
            $nodePath = '_';
        }
        $this->addFlash('success', 'Узел создан.');

        return $this->redirectToRoute('vault_disk_node_show', [
            'slug' => $slug,
            'nodePath' => $nodePath,
        ]);
    }

    #[Route('/{slug}/hubs/{family}', name: 'vault_hub_family_legacy', requirements: ['slug' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?', 'family' => '[a-z][a-z0-9]*'], methods: ['GET'], priority: 12)]
    public function hubFamilyLegacyRedirect(string $slug, string $family): Response
    {
        $family = trim($family);
        $zone = $this->typeSchemaRegistry->hubUrlSegmentForFamily($family, $slug);

        return $this->redirectToRoute('vault_hub_family_show', [
            'slug' => $slug,
            'zone' => $zone,
        ], Response::HTTP_MOVED_PERMANENTLY);
    }

    #[Route('/{slug}/{zone}', name: 'vault_hub_build_toc_index', requirements: ['slug' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?', 'zone' => '.+~build-hub-toc-index'], methods: ['POST'], priority: 3)]
    public function buildHubTocIndex(string $slug, Request $request): Response
    {
        $vault = $this->vaultService->findBySlug($slug);
        if ($vault === null) {
            throw $this->createNotFoundException('Хранилище не найдено.');
        }

        $zoneRaw = $this->resolveHubUrlSegmentFromRequest($request);
        $zone = $this->stripBuildHubTocIndexSuffix($zoneRaw);
        if ($zone === '') {
            throw $this->createNotFoundException('Семья hub не найдена.');
        }

        $family = $this->typeSchemaRegistry->hubFamilyForUrlSegment($zone, $vault['slug']);
        if ($family === null) {
            throw $this->createNotFoundException('Семья hub не найдена.');
        }

        $family = trim($family);
        $hubGroup = $this->typeSchemaRegistry->findHubTreeGroupByFamily($family, $vault['slug']);
        if ($hubGroup === null) {
            throw $this->createNotFoundException('Семья hub не найдена.');
        }

        $csrfId = 'hub_toc_index_build_' . md5($family);
        $token = $request->request->getString('_token');
        if (!$this->isCsrfTokenValid($csrfId, $token)) {
            throw $this->createAccessDeniedException('Неверный CSRF-токен.');
        }

        $hubFolder = '';
        if (isset($hubGroup['folder']) && is_string($hubGroup['folder'])) {
            $hubFolder = trim($hubGroup['folder']);
        }

        $hubZoneFolderOnly = !$this->typeSchemaRegistry->hubAllowsSectionChildren($family, $vault['slug']);

        try {
            $indexDiskPath = $this->vaultHubTocIndexBuilder->writeIndex(
                $vault['slug'],
                $hubFolder,
                $hubZoneFolderOnly
            );
        } catch (\RuntimeException $exception) {
            $this->addFlash('error', $exception->getMessage());

            $canonicalZone = $this->typeSchemaRegistry->hubUrlSegmentForFamily($family, $vault['slug']);

            return $this->redirectToRoute('vault_hub_family_show', [
                'slug' => $slug,
                'zone' => $canonicalZone,
            ]);
        }

        $this->addFlash('success', 'Индекс оглавлений хаба обновлён.');

        return $this->redirectToRoute('vault_disk_file_view', [
            'slug' => $slug,
            'nodePath' => $indexDiskPath . '~view',
        ]);
    }

    #[Route('/{slug}/{zone}', name: 'vault_hub_family_show', requirements: ['slug' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?', 'zone' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?'], methods: ['GET'], priority: 4)]
    public function hubFamilyShow(string $slug, Request $request): Response
    {
        $vault = $this->vaultService->findBySlug($slug);
        if ($vault === null) {
            throw $this->createNotFoundException('Хранилище не найдено.');
        }

        $zone = $this->resolveHubUrlSegmentFromRequest($request);
        if ($zone === '') {
            throw $this->createNotFoundException('Семья hub не найдена.');
        }

        $zone = trim($zone);
        $family = $this->typeSchemaRegistry->hubFamilyForUrlSegment($zone, $vault['slug']);
        if ($family === null) {
            return $this->forward('App\\Controller\\VaultDiskNodeController::show', [
                'slug' => $slug,
                'nodePath' => $zone,
            ]);
        }

        $family = trim($family);
        $hubGroup = $this->typeSchemaRegistry->findHubTreeGroupByFamily($family, $vault['slug']);
        if ($hubGroup === null) {
            throw $this->createNotFoundException('Семья hub не найдена.');
        }

        $canonicalZone = $this->typeSchemaRegistry->hubUrlSegmentForFamily($family, $vault['slug']);
        if ($canonicalZone !== $zone) {
            return $this->redirectToRoute('vault_hub_family_show', [
                'slug' => $slug,
                'zone' => $canonicalZone,
            ], Response::HTTP_MOVED_PERMANENTLY);
        }

        $hubTree = $this->vaultNodeScanner->attachDiskNodesToHubTree([$hubGroup], $vault['slug']);
        $hubGroup = $hubTree[0];

        $hubFolderEntries = [];
        $hubZoneFolderOnly = !$this->typeSchemaRegistry->hubAllowsSectionChildren($family, $vault['slug']);
        if ($hubZoneFolderOnly) {
            $hubFolder = '';
            if (isset($hubGroup['folder']) && is_string($hubGroup['folder'])) {
                $hubFolder = trim($hubGroup['folder']);
            }
            if ($hubFolder !== '' && $hubFolder !== '.') {
                $listing = $this->vaultNodeScanner->readDiskDirectoryListing($vault['slug'], $hubFolder);
                if ($listing !== null && isset($listing['entries']) && is_array($listing['entries'])) {
                    $hubFolderEntries = $listing['entries'];
                }
            }
        }

        $familyBase = $this->typeSchemaRegistry->resolveType('hubs/' . $family, $vault['slug']);
        $defaultNodeTypeId = $this->typeSchemaRegistry->resolveDefaultNodeTypeIdForHub($family, $vault['slug']);

        $rootCreatableFiles = [];
        $existingRootFiles = [];
        if ($family === 'root') {
            $rootCreatableFiles = $this->nodeDiskManifestRegistry->listRootCreatableFiles($vault['slug']);
            $existingRootFiles = $this->vaultNodeScanner->mapExistingRootCreatableFiles($vault['slug']);
        }

        if (isset($hubGroup['type_items']) && is_array($hubGroup['type_items'])) {
            foreach ($hubGroup['type_items'] as $idx => $typeItem) {
                $typeId = '';
                if (isset($typeItem['id']) && is_string($typeItem['id'])) {
                    $typeId = $typeItem['id'];
                }
                $hubGroup['type_items'][$idx]['family_view_template'] = $this->typeViewResolver->resolveFamilySectionTemplate(
                    $typeId,
                    $vault['slug']
                );
            }
        }

        $vault['initials'] = $this->vaultService->initialsFromName($vault['name']);

        $hubFolder = '';
        if (isset($hubGroup['folder']) && is_string($hubGroup['folder'])) {
            $hubFolder = trim($hubGroup['folder']);
        }
        $hubTocIndexContext = $this->buildHubTocIndexViewContext($vault['slug'], $family, $hubFolder);

        return $this->render('vault/hub_family.html.twig', array_merge(
            $this->vaultViewAssembler->buildViewContext($vault),
            $hubTocIndexContext,
            [
                'hub_group' => $hubGroup,
                'hub_folder_entries' => $hubFolderEntries,
                'hub_zone_folder_only' => $hubZoneFolderOnly,
                'hub_family' => $family,
                'hub_url_zone' => $canonicalZone,
                'hub_family_base' => $familyBase,
                'default_node_type_id' => $defaultNodeTypeId,
                'root_creatable_files' => $rootCreatableFiles,
                'existing_root_files' => $existingRootFiles,
                'active_hub_path' => '',
                'active_hub_family' => $family,
                'active_hub_family_page' => true,
                'active_module_slug' => '',
                'vault_breadcrumbs' => $this->vaultBreadcrumbBuilder->buildForHubFamily($vault, $hubGroup),
                'vault_toolbar' => $this->vaultBreadcrumbBuilder->buildToolbarForHubFamily($vault, $hubGroup),
            ]
        ));
    }

    #[Route('/{slug}/reveal-path', name: 'vault_reveal_path', requirements: ['slug' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?'], methods: ['POST'], priority: 9)]
    public function revealPath(string $slug, Request $request): Response
    {
        $vault = $this->vaultService->findBySlug($slug);
        if ($vault === null) {
            throw $this->createNotFoundException('Хранилище не найдено.');
        }

        $token = $request->request->getString('_token');
        if (!$this->isCsrfTokenValid('vault_reveal_path', $token)) {
            throw $this->createAccessDeniedException('Неверный CSRF-токен.');
        }

        if (!isset($vault['location']) || $vault['location'] !== 'local') {
            $this->addFlash('error', 'Открытие в приложении доступно только для локального хранилища.');

            return $this->redirectBack($request);
        }

        $relativePath = trim($request->request->getString('relative_path'));
        $application = trim($request->request->getString('open_application'));
        if ($application === '') {
            $application = 'finder';
        }

        $allowed = ['finder', 'cursor', 'vscode', 'antigravity'];
        if (!in_array($application, $allowed, true)) {
            $this->addFlash('error', 'Неизвестное приложение.');

            return $this->redirectBack($request);
        }

        $ok = $this->vaultService->openPathInApplication($slug, $relativePath, $application);
        if (!$ok) {
            if ($application === 'finder') {
                $this->addFlash('error', 'Не удалось открыть папку в Finder.');
            } else {
                $this->addFlash('error', 'Не удалось открыть путь в выбранном приложении.');
            }
        }

        return $this->redirectBack($request);
    }

    private function redirectBack(Request $request): Response
    {
        $target = trim($request->request->getString('_redirect'));
        if ($target !== '' && str_starts_with($target, '/')) {
            return $this->redirect($target);
        }

        $referer = $request->headers->get('referer');
        if (is_string($referer) && $referer !== '') {
            return $this->redirect($referer);
        }

        return $this->redirectToRoute('vault_index');
    }

    #[Route('/{slug}/hub/{hub}', name: 'vault_hub_show', requirements: ['slug' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?', 'hub' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:/[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)*'], methods: ['GET'], priority: 6)]
    public function hubShow(string $slug, string $hub): Response
    {
        return $this->redirectToRoute('vault_node_show', [
            'slug' => $slug,
            'node' => trim(str_replace('\\', '/', $hub), '/'),
        ], Response::HTTP_MOVED_PERMANENTLY);
    }

    #[Route('/{slug}/node/{node}', name: 'vault_node_show', requirements: ['slug' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?', 'node' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:/[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)*'], methods: ['GET'], priority: 6)]
    public function nodeShow(string $slug, string $node): Response
    {
        $vault = $this->vaultService->findBySlug($slug);
        if ($vault === null) {
            throw $this->createNotFoundException('Хранилище не найдено.');
        }

        $node = trim(str_replace('\\', '/', $node), '/');
        $typeId = 'sections/' . $node;
        $hubType = $this->typeSchemaRegistry->resolveType($typeId, $vault['slug']);
        if ($hubType === null) {
            throw $this->createNotFoundException('Тип node не найден.');
        }

        $vault['initials'] = $this->vaultService->initialsFromName($vault['name']);

        $hubLabel = $typeId;
        if (isset($hubType['name']) && is_string($hubType['name']) && $hubType['name'] !== '') {
            $hubLabel = $hubType['name'];
        }

        $schemaView = $this->typeViewResolver->resolveSchemaNodeView($node, $vault['slug']);
        $viewTemplate = $schemaView['template'];

        $hubRootManifest = null;
        if ($node === 'root/root') {
            $hubRootManifest = $this->vaultService->readRootNodeManifest($vault['slug']);
        }

        $hubFamily = '';
        if (isset($hubType['hub']) && is_string($hubType['hub']) && $hubType['hub'] !== '') {
            $hubFamily = $hubType['hub'];
        } else {
            $slashPos = strpos($node, '/');
            if ($slashPos !== false) {
                $hubFamily = substr($node, 0, $slashPos);
            } else {
                $hubFamily = $node;
            }
        }

        return $this->render('vault/hub.html.twig', array_merge(
            $this->vaultViewAssembler->buildViewContext($vault),
            [
                'hub_type' => $hubType,
                'hub_id' => $typeId,
                'hub_path' => $node,
                'hub_label' => $hubLabel,
                'hub_view_template' => $viewTemplate,
                'hub_root_manifest' => $hubRootManifest,
                'active_hub_path' => $node,
                'active_hub_family' => $hubFamily,
                'active_hub_family_page' => false,
                'active_module_slug' => '',
            ]
        ));
    }

    #[Route('/{slug}/module/create/new', name: 'vault_module_create_form', requirements: ['slug' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?'], methods: ['GET'], priority: 6)]
    public function moduleCreateForm(string $slug, Request $request): Response
    {
        $vault = $this->vaultService->findBySlug($slug);
        if ($vault === null) {
            throw $this->createNotFoundException('Хранилище не найдено.');
        }

        $moduleMeta = $this->vaultModuleRegistry->findModule($vault['slug'], 'create');
        if ($moduleMeta === null) {
            throw $this->createNotFoundException('Модуль не найден.');
        }

        $vault['initials'] = $this->vaultService->initialsFromName($vault['name']);

        $extra = [
            'module' => $moduleMeta,
            'active_module_slug' => $moduleMeta['slug'],
            'active_hub_path' => '',
            'create_wizard_page' => 'form',
            'vault_breadcrumbs' => $this->vaultBreadcrumbBuilder->buildForModule(
                $vault,
                'Новая секция',
                $moduleMeta['slug']
            ),
            'vault_toolbar' => ['reveal_enabled' => false, 'reveal_relative_path' => ''],
        ];
        $extra = array_merge($extra, $this->buildCreateWizardContext($vault['slug'], $request, 'form'));

        $createParentQuery = trim($request->query->getString('parent'));

        return $this->render('vault/module.html.twig', array_merge(
            $this->vaultViewAssembler->buildViewContext($vault, '', $createParentQuery),
            $extra
        ));
    }

    #[Route('/{slug}/module/{module}', name: 'vault_module_show', requirements: ['slug' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?', 'module' => '[a-z][a-z0-9-]*'], methods: ['GET'], priority: 5)]
    public function moduleShow(string $slug, string $module, Request $request): Response
    {
        $vault = $this->vaultService->findBySlug($slug);
        if ($vault === null) {
            throw $this->createNotFoundException('Хранилище не найдено.');
        }

        $moduleMeta = $this->vaultModuleRegistry->findModule($vault['slug'], $module);
        if ($moduleMeta === null) {
            throw $this->createNotFoundException('Модуль не найден.');
        }

        $vault['initials'] = $this->vaultService->initialsFromName($vault['name']);

        $searchQuery = trim($request->query->getString('q'));

        $extra = [
            'module' => $moduleMeta,
            'active_module_slug' => $moduleMeta['slug'],
            'active_hub_path' => '',
            'search_query' => $searchQuery,
            'vault_breadcrumbs' => $this->vaultBreadcrumbBuilder->buildForModule(
                $vault,
                $moduleMeta['label'],
                $moduleMeta['slug']
            ),
            'vault_toolbar' => ['reveal_enabled' => false, 'reveal_relative_path' => ''],
        ];

        if ($moduleMeta['slug'] === 'create') {
            $createFamily = trim($request->query->getString('family'));
            if ($createFamily !== '' && !$this->typeSchemaRegistry->hubAllowsSectionChildren($createFamily, $vault['slug'])) {
                $createZone = $this->typeSchemaRegistry->hubUrlSegmentForFamily($createFamily, $vault['slug']);

                return $this->redirectToRoute('vault_hub_family_show', [
                    'slug' => $slug,
                    'zone' => $createZone,
                ]);
            }
            $extra = array_merge($extra, $this->buildCreateWizardContext($vault['slug'], $request, 'index'));
            $extra['create_wizard_page'] = 'index';
        }

        $createParentQuery = '';
        if ($moduleMeta['slug'] === 'create') {
            $createParentQuery = trim($request->query->getString('parent'));
        }

        return $this->render('vault/module.html.twig', array_merge(
            $this->vaultViewAssembler->buildViewContext($vault, '', $createParentQuery),
            $extra
        ));
    }

    #[Route('/{slug}', name: 'vault_show', requirements: ['slug' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?'], methods: ['GET'], priority: -10)]
    public function show(string $slug): Response
    {
        $vault = $this->vaultService->findBySlug($slug);
        if ($vault === null) {
            throw $this->createNotFoundException('Хранилище не найдено.');
        }

        $vault['initials'] = $this->vaultService->initialsFromName($vault['name']);

        $vaultRootManifest = $this->vaultService->readRootNodeManifest($vault['slug']);
        $vaultRootSections = $this->vaultNodeScanner->listNodeFilesInHubFolder($vault['slug'], '');

        return $this->render('vault/show.html.twig', array_merge(
            $this->vaultViewAssembler->buildViewContext($vault),
            [
                'active_module_slug' => '',
                'active_hub_path' => '',
                'vault_root_manifest' => $vaultRootManifest,
                'disk_node_section_children_enabled' => true,
                'disk_node_section_children' => $vaultRootSections,
                'disk_node_section_children_title' => 'Секции',
                'vault_readme_body' => $this->vaultService->readRootMarkdownBody($vault['slug'], 'README.md'),
                'vault_breadcrumbs' => $this->vaultBreadcrumbBuilder->buildForVaultOverview($vault),
                'vault_toolbar' => ['reveal_enabled' => false, 'reveal_relative_path' => ''],
            ]
        ));
    }

    #[Route('/vaults', name: 'vault_legacy_index', methods: ['GET'], priority: 25)]
    public function legacyVaultsIndex(): Response
    {
        return $this->redirectToRoute('vault_index', [], Response::HTTP_MOVED_PERMANENTLY);
    }

    #[Route('/vaults/new', name: 'vault_legacy_new', methods: ['GET', 'POST'], priority: 25)]
    public function legacyVaultsNew(): Response
    {
        return $this->redirectToRoute('vault_new', [], Response::HTTP_MOVED_PERMANENTLY);
    }

    #[Route('/vaults/{path}', name: 'vault_legacy_path', requirements: ['path' => '.+'], priority: 25)]
    public function legacyVaultsPath(string $path): Response
    {
        if (preg_match('#^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?/edit$#', $path)) {
            $id = preg_replace('#/edit$#', '', $path);
            return $this->redirectToRoute('vault_edit', ['id' => $id], Response::HTTP_MOVED_PERMANENTLY);
        }

        return $this->redirect('/' . $path, Response::HTTP_MOVED_PERMANENTLY);
    }

    private function resolveHubUrlSegmentFromRequest(Request $request): string
    {
        $zone = $request->attributes->get('zone');
        if (is_string($zone) && trim($zone) !== '') {
            return trim($zone);
        }

        $family = $request->attributes->get('family');
        if (is_string($family) && trim($family) !== '') {
            return trim($family);
        }

        return '';
    }

    private function stripBuildHubTocIndexSuffix(string $zone): string
    {
        $suffix = '~build-hub-toc-index';
        if (!str_ends_with($zone, $suffix)) {
            throw $this->createNotFoundException('Семья hub не найдена.');
        }

        return trim(substr($zone, 0, -strlen($suffix)));
    }

    /**
     * @return array{hub_toc_index_enabled: bool, hub_toc_index_build_csrf_id: string}
     */
    private function buildHubTocIndexViewContext(string $vaultSlug, string $family, string $hubFolder): array
    {
        $enabled = false;
        $hubFolder = trim(str_replace('\\', '/', $hubFolder), '/');
        if ($hubFolder !== '' && $hubFolder !== '.') {
            $absoluteDir = $this->vaultNodeScanner->resolveAbsoluteDiskPath($vaultSlug, $hubFolder);
            if ($absoluteDir !== null && is_dir($absoluteDir)) {
                $enabled = true;
            }
        }

        $csrfId = 'hub_toc_index_build_' . md5($family);

        return [
            'hub_toc_index_enabled' => $enabled,
            'hub_toc_index_build_csrf_id' => $csrfId,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildCreateWizardContext(string $vaultSlug, Request $request, string $page = 'index'): array
    {
        $rootCreatableFiles = $this->nodeDiskManifestRegistry->listRootCreatableFiles($vaultSlug);
        $existingRootFiles = $this->vaultNodeScanner->mapExistingRootCreatableFiles($vaultSlug);
        $typeGroups = $this->typeSchemaRegistry->listCreateWizardTypeGroups($vaultSlug);

        $filterFamily = trim($request->query->getString('family'));
        if ($page === 'form' && $filterFamily !== '') {
            $narrowed = [];
            foreach ($typeGroups as $group) {
                if (!isset($group['family']) || !is_string($group['family'])) {
                    continue;
                }
                if ($group['family'] === $filterFamily) {
                    $narrowed[] = $group;
                }
            }
            if (count($narrowed) > 0) {
                $typeGroups = $narrowed;
            }
        }

        $defaultNodeTypeId = trim($request->query->getString('type'));
        if ($defaultNodeTypeId === '') {
            $selectedFamily = trim($request->query->getString('family'));
            if ($selectedFamily !== '') {
                $defaultNodeTypeId = $this->typeSchemaRegistry->resolveDefaultNodeTypeIdForHub($selectedFamily, $vaultSlug);
            }
        }

        if ($defaultNodeTypeId !== '') {
            $found = false;
            foreach ($typeGroups as $group) {
                if (!isset($group['types']) || !is_array($group['types'])) {
                    continue;
                }
                foreach ($group['types'] as $typeRow) {
                    if (!isset($typeRow['id']) || !is_string($typeRow['id'])) {
                        continue;
                    }
                    if ($typeRow['id'] === $defaultNodeTypeId) {
                        $found = true;
                        break 2;
                    }
                }
            }
            if (!$found) {
                $defaultNodeTypeId = '';
            }
        }

        if ($defaultNodeTypeId === '' && count($typeGroups) > 0) {
            $firstGroup = $typeGroups[0];
            if (isset($firstGroup['types']) && is_array($firstGroup['types']) && count($firstGroup['types']) > 0) {
                $firstType = $firstGroup['types'][0];
                if (isset($firstType['id']) && is_string($firstType['id'])) {
                    $defaultNodeTypeId = $firstType['id'];
                }
            }
        }

        return [
            'create_wizard_type_groups' => $typeGroups,
            'create_wizard_participant_sections' => $this->vaultNodeScanner->listCreateWizardParticipantSections($vaultSlug),
            'default_node_type_id' => $defaultNodeTypeId,
            'root_creatable_files' => $rootCreatableFiles,
            'existing_root_files' => $existingRootFiles,
        ] + $this->acmsIdIncrementService->formAcmsIdContext(0);
    }

    private function vaultFormSlugFolderPrefix(): string
    {
        return $this->typeSchemaRegistry->resolveFolderSlugPrefix('sections/root/vault', '');
    }

}
