<?php

namespace App\Controller;

use App\Service\AcmsIdIncrementService;
use App\Service\AcmsManifestPropertyBridge;
use App\Service\ContentFileViewResolver;
use App\Service\TypeSchemaRegistry;
use App\Service\TypeViewResolver;
use App\Service\VaultBlogPostsFeedBuilder;
use App\Service\VaultBreadcrumbBuilder;
use App\Service\VaultCategoriesCsvReader;
use App\Service\VaultDiskFileRecordSidecarListingSupport;
use App\Service\VaultDiskImageDerivativeService;
use App\Service\VaultDiskMediaDimensionsService;
use App\Service\VaultDiskMediaThumbService;
use App\Service\VaultDiskNeighborNavService;
use App\Service\VaultDiskNodeEditService;
use App\Service\VaultShieldSecretService;
use App\Service\VaultNodeCreator;
use App\Service\VaultNodeScanner;
use App\Service\VaultNodeStorage;
use App\Service\VaultService;
use App\Service\SlugGenerator;
use App\Service\VaultRecordEnvelopeCommentService;
use App\Service\VaultRecordAttachmentStorage;
use App\Service\VaultRecordBodyAssetPathLister;
use App\Service\VaultRecordMaterialsStorage;
use App\Service\VaultRecordPreviewStorage;
use App\Service\VaultRecordSidecarPaths;
use App\Service\VaultSlotFolderWriter;
use App\Service\VaultSlotTocIndexBuilder;
use App\Service\VaultViewAssembler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class VaultDiskNodeController extends AbstractController
{
    private VaultService $vaultService;

    private VaultNodeScanner $vaultNodeScanner;

    private TypeViewResolver $typeViewResolver;

    private VaultViewAssembler $vaultViewAssembler;

    private VaultBreadcrumbBuilder $vaultBreadcrumbBuilder;

    private TypeSchemaRegistry $typeSchemaRegistry;

    private AcmsManifestPropertyBridge $acmsManifestPropertyBridge;

    private VaultDiskNodeEditService $vaultDiskNodeEditService;

    private VaultNodeCreator $vaultNodeCreator;

    private VaultSlotFolderWriter $vaultSlotFolderWriter;

    private VaultSlotTocIndexBuilder $vaultSlotTocIndexBuilder;

    private SlugGenerator $slugGenerator;

    private AcmsIdIncrementService $acmsIdIncrementService;

    private VaultRecordEnvelopeCommentService $vaultRecordEnvelopeCommentService;

    private VaultRecordPreviewStorage $vaultRecordPreviewStorage;

    private VaultRecordAttachmentStorage $vaultRecordAttachmentStorage;

    private VaultRecordMaterialsStorage $vaultRecordMaterialsStorage;

    private VaultRecordBodyAssetPathLister $vaultRecordBodyAssetPathLister;

    private ContentFileViewResolver $contentFileViewResolver;

    private VaultDiskNeighborNavService $vaultDiskNeighborNavService;

    private VaultCategoriesCsvReader $vaultCategoriesCsvReader;

    private VaultBlogPostsFeedBuilder $vaultBlogPostsFeedBuilder;

    private VaultDiskMediaThumbService $vaultDiskMediaThumbService;

    private VaultDiskImageDerivativeService $vaultDiskImageDerivativeService;

    private VaultDiskMediaDimensionsService $vaultDiskMediaDimensionsService;

    private VaultDiskFileRecordSidecarListingSupport $diskFileRecordSidecarListingSupport;

    private VaultShieldSecretService $vaultShieldSecretService;

    public function __construct(
        VaultService $vaultService,
        VaultNodeScanner $vaultNodeScanner,
        TypeViewResolver $typeViewResolver,
        VaultViewAssembler $vaultViewAssembler,
        VaultBreadcrumbBuilder $vaultBreadcrumbBuilder,
        TypeSchemaRegistry $typeSchemaRegistry,
        AcmsManifestPropertyBridge $acmsManifestPropertyBridge,
        VaultDiskNodeEditService $vaultDiskNodeEditService,
        VaultNodeCreator $vaultNodeCreator,
        VaultSlotFolderWriter $vaultSlotFolderWriter,
        VaultSlotTocIndexBuilder $vaultSlotTocIndexBuilder,
        SlugGenerator $slugGenerator,
        AcmsIdIncrementService $acmsIdIncrementService,
        VaultRecordEnvelopeCommentService $vaultRecordEnvelopeCommentService,
        VaultRecordPreviewStorage $vaultRecordPreviewStorage,
        VaultRecordAttachmentStorage $vaultRecordAttachmentStorage,
        VaultRecordMaterialsStorage $vaultRecordMaterialsStorage,
        VaultRecordBodyAssetPathLister $vaultRecordBodyAssetPathLister,
        ContentFileViewResolver $contentFileViewResolver,
        VaultDiskNeighborNavService $vaultDiskNeighborNavService,
        VaultCategoriesCsvReader $vaultCategoriesCsvReader,
        VaultBlogPostsFeedBuilder $vaultBlogPostsFeedBuilder,
        VaultDiskMediaThumbService $vaultDiskMediaThumbService,
        VaultDiskImageDerivativeService $vaultDiskImageDerivativeService,
        VaultDiskMediaDimensionsService $vaultDiskMediaDimensionsService,
        VaultDiskFileRecordSidecarListingSupport $diskFileRecordSidecarListingSupport,
        VaultShieldSecretService $vaultShieldSecretService
    ) {
        $this->vaultService = $vaultService;
        $this->vaultNodeScanner = $vaultNodeScanner;
        $this->typeViewResolver = $typeViewResolver;
        $this->vaultViewAssembler = $vaultViewAssembler;
        $this->vaultBreadcrumbBuilder = $vaultBreadcrumbBuilder;
        $this->typeSchemaRegistry = $typeSchemaRegistry;
        $this->acmsManifestPropertyBridge = $acmsManifestPropertyBridge;
        $this->vaultDiskNodeEditService = $vaultDiskNodeEditService;
        $this->vaultNodeCreator = $vaultNodeCreator;
        $this->vaultSlotFolderWriter = $vaultSlotFolderWriter;
        $this->vaultSlotTocIndexBuilder = $vaultSlotTocIndexBuilder;
        $this->slugGenerator = $slugGenerator;
        $this->acmsIdIncrementService = $acmsIdIncrementService;
        $this->vaultRecordEnvelopeCommentService = $vaultRecordEnvelopeCommentService;
        $this->vaultRecordPreviewStorage = $vaultRecordPreviewStorage;
        $this->vaultRecordAttachmentStorage = $vaultRecordAttachmentStorage;
        $this->vaultRecordMaterialsStorage = $vaultRecordMaterialsStorage;
        $this->vaultRecordBodyAssetPathLister = $vaultRecordBodyAssetPathLister;
        $this->contentFileViewResolver = $contentFileViewResolver;
        $this->vaultDiskNeighborNavService = $vaultDiskNeighborNavService;
        $this->vaultCategoriesCsvReader = $vaultCategoriesCsvReader;
        $this->vaultBlogPostsFeedBuilder = $vaultBlogPostsFeedBuilder;
        $this->vaultDiskMediaThumbService = $vaultDiskMediaThumbService;
        $this->vaultDiskImageDerivativeService = $vaultDiskImageDerivativeService;
        $this->vaultDiskMediaDimensionsService = $vaultDiskMediaDimensionsService;
        $this->diskFileRecordSidecarListingSupport = $diskFileRecordSidecarListingSupport;
        $this->vaultShieldSecretService = $vaultShieldSecretService;
    }

    /** @var list<string> */
    private const RESERVED_DISK_PATH_PREFIXES = [
        'hubs',
        'module',
        'node',
        'hub',
        'reveal-path',
        'disk-node',
    ];

    #[Route('/{slug}/disk-node/{nodePath}', name: 'vault_disk_node_legacy', requirements: ['slug' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?', 'nodePath' => '.*'], methods: ['GET'], priority: 12)]
    public function legacyRedirect(string $slug, string $nodePath): Response
    {
        return $this->redirectToRoute('vault_disk_node_show', [
            'slug' => $slug,
            'nodePath' => $nodePath,
        ], Response::HTTP_MOVED_PERMANENTLY);
    }

    #[Route('/{slug}/{nodePath}', name: 'vault_disk_file_view', requirements: ['slug' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?', 'nodePath' => '.+~view'], methods: ['GET'], priority: 4)]
    public function viewFile(string $slug, string $nodePath): Response
    {
        $vault = $this->vaultService->findBySlug($slug);
        if ($vault === null) {
            throw $this->createNotFoundException('Хранилище не найдено.');
        }

        $fileDiskPath = $this->stripViewSuffix($nodePath);
        $this->assertDiskPathAllowed($fileDiskPath);

        $absolutePath = $this->vaultNodeScanner->resolveDiskNodeAbsolutePath($vault['slug'], $fileDiskPath);
        if ($absolutePath === null || !is_file($absolutePath)) {
            $absolutePath = $this->vaultNodeScanner->resolveAbsoluteDiskPath($vault['slug'], $fileDiskPath);
        }
        if ($absolutePath === null || !is_file($absolutePath)) {
            $mainAnchorRedirect = $this->vaultNodeScanner->resolveMissingMainAnchorRedirectDiskPath($vault['slug'], $fileDiskPath);
            if ($mainAnchorRedirect !== null) {
                return $this->redirectToRoute('vault_disk_node_show', [
                    'slug' => $slug,
                    'nodePath' => $mainAnchorRedirect,
                ]);
            }
            throw $this->createNotFoundException('Файл не найден.');
        }

        $diskNode = $this->vaultNodeScanner->resolveDiskFileNodeForPath($vault['slug'], $fileDiskPath);
        if ($diskNode === null) {
            throw $this->createNotFoundException('Файл не найден.');
        }

        $vault['initials'] = $this->vaultService->initialsFromName($vault['name']);

        $fileView = $this->contentFileViewResolver->resolve($vault['slug'], $diskNode, $absolutePath);
        $editMode = $this->vaultDiskNodeEditService->resolveEditMode($diskNode);
        $rawText = $this->readDiskFileRawText($absolutePath, $fileView['mode']);

        $split = $this->splitNodeAndRelativeFilePath($fileDiskPath);
        $parentDiskPath = $split['node_disk_path'];
        $fileLabel = basename($fileDiskPath);
        if ($fileLabel === '') {
            $fileLabel = $fileDiskPath;
        }

        $hubFamily = $this->vaultViewAssembler->resolveHubFamilyForDiskPath($parentDiskPath, $vault['slug']);
        $parentTypeId = '';
        $parentLabel = $parentDiskPath;
        if ($parentDiskPath === '') {
            $parentLabel = 'Корень';
        }
        $parentNode = $this->vaultNodeScanner->readDiskNode($vault['slug'], $parentDiskPath);
        if ($parentNode !== null) {
            $parentTypeId = $this->acmsManifestPropertyBridge->stringProperty($parentNode['properties'], 'acms-type');
            $parentLabel = $this->resolveNodeLabel($parentDiskPath, $parentNode['properties']);
        }

        $crumbs = $this->vaultBreadcrumbBuilder->buildForDiskNode(
            $vault,
            $parentDiskPath,
            $parentLabel,
            $hubFamily,
            $parentTypeId
        );
        $crumbs[] = [
            'label' => $fileLabel,
            'route' => '',
            'route_params' => [],
            'current' => true,
        ];

        $body = $diskNode['body'];
        if (!is_string($body)) {
            $body = '';
        }
        if (!$fileView['show_body'] || $this->contentFileViewResolver->isBinaryBodyMode($fileView['mode'])) {
            $body = '';
        }

        $ownerTypeId = $parentTypeId;
        if ($ownerTypeId !== '') {
            $canonicalOwner = $this->typeSchemaRegistry->normalizeTypeId($ownerTypeId);
            if ($canonicalOwner !== '') {
                $ownerTypeId = $canonicalOwner;
            }
        }

        $slotOwner = $this->resolveStorageSlotOwner($vault['slug'], $fileDiskPath, $ownerTypeId);
        $slotPartition = $this->partitionDiskNodeStorageSlots(
            $vault['slug'],
            $slotOwner['disk_path'],
            $slotOwner['type_id']
        );

        $recordEnvelopeCommentsContext = $this->vaultRecordEnvelopeCommentService->buildViewContext(
            $vault['slug'],
            $fileDiskPath,
            $diskNode
        );
        if (isset($recordEnvelopeCommentsContext['record_envelope_comments_enabled'])
            && $recordEnvelopeCommentsContext['record_envelope_comments_enabled'] === true) {
            $recordEnvelopeCommentsContext['record_envelope_comments_csrf_id'] = $this->recordEnvelopeCommentCsrfId($fileDiskPath);
        }

        $neighborNavContext = $this->vaultDiskNeighborNavService->buildViewContext($vault['slug'], $fileDiskPath);

        $diskImageWidth = 0;
        $diskImageHeight = 0;
        if ($fileView['mode'] === ContentFileViewResolver::MODE_IMAGE) {
            $imageDimensions = $this->vaultDiskMediaDimensionsService->ensureDimensions($vault['slug'], $fileDiskPath, $absolutePath);
            if ($imageDimensions !== null) {
                $diskImageWidth = $imageDimensions['width'];
                $diskImageHeight = $imageDimensions['height'];
            }
        }

        return $this->render('vault/disk_file_view.html.twig', array_merge(
            $this->vaultViewAssembler->buildViewContext($vault, $fileDiskPath),
            $slotPartition,
            $recordEnvelopeCommentsContext,
            $neighborNavContext,
            [
                'disk_file' => $diskNode,
                'disk_file_path' => $fileDiskPath,
                'disk_file_label' => $fileLabel,
                'disk_file_body' => $body,
                'disk_file_raw' => $rawText,
                'disk_file_edit_mode' => $editMode,
                'disk_file_view_template' => $fileView['template'],
                'disk_file_view_mode' => $fileView['mode'],
                'disk_file_highlight_lang' => $this->contentFileViewResolver->resolveHighlightLanguage($fileLabel, $rawText),
                'disk_file_mime' => $fileView['mime'],
                'disk_file_content_type_id' => $fileView['content_type_id'],
                'disk_file_show_frontmatter' => $fileView['show_frontmatter'],
                'disk_node_path' => $fileDiskPath,
                'disk_node_parent_path' => $parentDiskPath,
                'disk_node_parent_label' => $parentLabel,
                'disk_node_storage_slots_base_path' => $slotOwner['disk_path'],
                'active_disk_node_path' => $fileDiskPath,
                'active_hub_path' => '',
                'active_hub_family' => $hubFamily,
                'active_hub_family_page' => false,
                'active_module_slug' => '',
                'vault_breadcrumbs' => $crumbs,
                'vault_toolbar' => $this->vaultBreadcrumbBuilder->buildToolbarForDiskNode($vault, $parentDiskPath),
                'disk_node_storage_slots_visible' => $this->resolveDiskNodeStorageSlotsVisible($vault['slug'], $fileDiskPath, $diskNode),
                'disk_image_width' => $diskImageWidth,
                'disk_image_height' => $diskImageHeight,
            ]
        ));
    }

    #[Route('/{slug}/{nodePath}', name: 'vault_disk_node_edit', requirements: ['slug' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?', 'nodePath' => '.+~edit'], methods: ['GET', 'POST'], priority: 4)]
    public function edit(string $slug, string $nodePath, Request $request): Response
    {
        $vault = $this->vaultService->findBySlug($slug);
        if ($vault === null) {
            throw $this->createNotFoundException('Хранилище не найдено.');
        }

        $diskPath = $this->stripEditSuffix($nodePath);
        $this->assertDiskPathAllowed($diskPath);

        $diskNode = $this->vaultNodeScanner->resolveDiskFileNodeForPath($vault['slug'], $diskPath);
        if ($diskNode === null) {
            throw $this->createNotFoundException('Узел не найден.');
        }

        $diskNode = $this->vaultDiskNodeEditService->repairPreviewInManifestIfFileOnDisk(
            $vault['slug'],
            $diskPath,
            $diskNode
        );
        $diskNode = $this->vaultShieldSecretService->revealDiskNodeForUi($vault['slug'], $diskNode);

        $vault['initials'] = $this->vaultService->initialsFromName($vault['name']);

        $editMode = $this->vaultDiskNodeEditService->resolveEditMode($diskNode);
        $csrfId = $this->vaultDiskNodeEditService->resolveCsrfTokenId($diskPath);

        $properties = $diskNode['properties'];
        $typeId = $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-type');
        if ($typeId === '' && isset($diskNode['manifest_file']) && is_string($diskNode['manifest_file'])) {
            $typeId = $this->vaultNodeScanner->resolveRootCreatableFileTypeId(
                $diskNode['manifest_file'],
                $vault['slug']
            );
        }
        $hubFamily = $this->vaultViewAssembler->resolveHubFamilyForDiskPath($diskPath, $vault['slug']);
        $nodeLabel = $this->resolveNodeLabel($diskPath, $properties);
        if ($nodeLabel === $diskPath && isset($diskNode['manifest_file']) && is_string($diskNode['manifest_file'])) {
            $nodeLabel = $diskNode['manifest_file'];
        }

        $formName = $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-name');
        if ($formName === '' && isset($properties['name']) && is_string($properties['name'])) {
            $formName = $properties['name'];
        }
        $formDescription = $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-description');
        if ($formDescription === '' && isset($properties['description']) && is_string($properties['description'])) {
            $formDescription = $properties['description'];
        }
        $formBody = $diskNode['body'];
        if (!is_string($formBody)) {
            $formBody = '';
        }
        $formStatus = $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-status');
        $formCategory = $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-category');
        $formWebUrl = $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-web-url');
        $showCategoryField = $this->resolveDiskNodeCategoryFieldVisible($editMode, $typeId, $diskNode);
        $sectionTypeEditContext = $this->buildDiskNodeSectionTypeEditContext($typeId, $vault['slug']);
        $sectionTypeEditable = false;
        if (isset($sectionTypeEditContext['disk_node_section_type_editable'])
            && $sectionTypeEditContext['disk_node_section_type_editable'] === true) {
            $sectionTypeEditable = true;
        }

        if ($request->isMethod('POST')) {
            $token = $request->request->getString('_token');
            if (!$this->isCsrfTokenValid($csrfId, $token)) {
                throw $this->createAccessDeniedException('Неверный CSRF-токен.');
            }

            $postName = trim($request->request->getString('disk_node_name'));
            $postDescription = trim($request->request->getString('disk_node_description'));
            $postStatus = trim($request->request->getString('disk_node_status'));
            $postCategory = $formCategory;
            if ($showCategoryField) {
                $postCategory = trim($request->request->getString('disk_node_category'));
            }
            $postBody = $request->request->getString('disk_node_body');
            $postRaw = $request->request->getString('disk_node_raw');

            $previewFile = null;
            if ($editMode === VaultDiskNodeEditService::MODE_NODE_MANIFEST
                || $editMode === VaultDiskNodeEditService::MODE_MARKDOWN) {
                $uploaded = $request->files->get('disk_node_preview_upload');
                if ($uploaded instanceof UploadedFile) {
                    if ($uploaded->getError() !== UPLOAD_ERR_NO_FILE) {
                        $previewFile = $uploaded;
                    }
                }
            }

            $previewError = $this->vaultDiskNodeEditService->validatePreviewUpload($previewFile);
            if ($previewError !== null) {
                $this->addFlash('error', $previewError);

                return $this->redirect($request->getRequestUri());
            }

            $postPreviewUrl = '';
            $postWebUrl = '';
            if ($editMode === VaultDiskNodeEditService::MODE_NODE_MANIFEST
                || $editMode === VaultDiskNodeEditService::MODE_MARKDOWN) {
                $postPreviewUrl = trim($request->request->getString('disk_node_preview_url'));
                $postWebUrl = trim($request->request->getString('disk_node_web_url'));
            }

            $previewUrlError = null;
            if ($previewFile === null) {
                $previewUrlError = $this->vaultDiskNodeEditService->validatePreviewExternalUrl($postPreviewUrl);
            }
            if ($previewUrlError !== null) {
                $this->addFlash('error', $previewUrlError);

                return $this->redirect($request->getRequestUri());
            }

            $webUrlError = $this->vaultDiskNodeEditService->validateWebUrl($postWebUrl);
            if ($webUrlError !== null) {
                $this->addFlash('error', $webUrlError);

                return $this->redirect($request->getRequestUri());
            }

            $removePreview = false;
            if ($previewFile === null && $request->request->getString('disk_node_preview_remove') === '1') {
                $removePreview = true;
            }

            $attachmentFiles = [];
            $removeAttachmentBasenames = [];
            if ($editMode === VaultDiskNodeEditService::MODE_NODE_MANIFEST
                || $editMode === VaultDiskNodeEditService::MODE_MARKDOWN) {
                $attachmentFiles = $this->collectAttachmentUploads($request);
                $attachmentError = $this->vaultDiskNodeEditService->validateAttachmentUploads($attachmentFiles);
                if ($attachmentError !== null) {
                    $this->addFlash('error', $attachmentError);

                    return $this->redirect($request->getRequestUri());
                }
                $removeAttachmentBasenames = $this->collectAttachmentRemoveBasenames($request);
            }

            if ($sectionTypeEditable) {
                $postAcmsType = trim($request->request->getString('disk_node_acms_type'));
                if ($postAcmsType === '') {
                    $this->addFlash('error', 'Выберите тип секции.');

                    return $this->redirect($request->getRequestUri());
                }
                if (!$this->isAllowedDiskNodeSectionTypeChoice($typeId, $postAcmsType, $vault['slug'])) {
                    $this->addFlash('error', 'Недопустимый тип секции.');

                    return $this->redirect($request->getRequestUri());
                }
                if (!isset($diskNode['properties']) || !is_array($diskNode['properties'])) {
                    $diskNode['properties'] = [];
                }
                $diskNode['properties']['acms-type'] = $postAcmsType;
                unset($diskNode['properties']['awn-type']);
            }

            try {
                $this->vaultDiskNodeEditService->save(
                    $vault['slug'],
                    $diskPath,
                    $diskNode,
                    $editMode,
                    $postName,
                    $postDescription,
                    $postBody,
                    $postRaw,
                    $postStatus,
                    $postCategory,
                    $previewFile,
                    $removePreview,
                    $postPreviewUrl,
                    $postWebUrl,
                    $attachmentFiles,
                    $removeAttachmentBasenames
                );
            } catch (\InvalidArgumentException $exception) {
                $this->addFlash('error', $exception->getMessage());

                return $this->redirect($request->getRequestUri());
            }

            $this->addFlash('success', 'Сохранено.');

            $postEditRedirect = $this->resolvePostDiskNodeEditRedirect($vault['slug'], $diskPath, $diskNode);

            return $this->redirectToRoute($postEditRedirect['route'], [
                'slug' => $slug,
                'nodePath' => $postEditRedirect['node_path'],
            ]);
        }

        $crumbs = $this->vaultBreadcrumbBuilder->buildForDiskNode(
            $vault,
            $diskPath,
            $nodeLabel,
            $hubFamily,
            $typeId
        );
        if (count($crumbs) > 0) {
            $lastIndex = count($crumbs) - 1;
            $crumbs[$lastIndex]['current'] = false;
        }
        $crumbs[] = [
            'label' => 'Редактирование',
            'route' => '',
            'route_params' => [],
            'current' => true,
        ];

        $manifestBodyLabel = $this->typeSchemaRegistry->resolveManifestBodyLabel($typeId, $vault['slug']);

        $formAcmsId = $this->acmsManifestPropertyBridge->intProperty($properties, 'acms-id');

        $bodyPasteEnabled = $this->vaultDiskNodeEditService->resolveBodyPasteEnabled($diskNode);

        return $this->render('vault/disk_node_edit.html.twig', array_merge(
            $this->vaultViewAssembler->buildViewContext($vault, $diskPath),
            $this->diskNodeEnvelopeViewFields($vault['slug'], $diskPath, $diskNode, $nodeLabel),
            [
                'disk_node' => $diskNode,
                'disk_node_path' => $diskPath,
                'disk_node_label' => $nodeLabel,
                'disk_node_type_id' => $this->typeSchemaRegistry->publicTypeId($typeId),
                'disk_node_type_label' => $this->resolveDiskNodeTypeLabel($typeId, $vault['slug']),
                'disk_node_manifest_body_label' => $manifestBodyLabel,
                'disk_node_edit_mode' => $editMode,
                'disk_node_edit_csrf_id' => $csrfId,
                'disk_node_form_name' => $formName,
                'disk_node_form_description' => $formDescription,
                'disk_node_form_status' => $formStatus,
                'disk_node_form_category' => $formCategory,
                'disk_node_show_category_field' => $showCategoryField,
                'acms_category_choices' => $showCategoryField
                    ? $this->vaultCategoriesCsvReader->listChoices($vault['slug'])
                    : [],
                'disk_node_form_web_url' => $formWebUrl,
                'disk_node_form_body' => $formBody,
                'disk_node_form_raw' => $this->resolveRawFileContents($vault['slug'], $diskPath, $diskNode, $editMode),
                'active_disk_node_path' => $diskPath,
                'active_hub_path' => '',
                'active_hub_family' => $hubFamily,
                'active_hub_family_page' => false,
                'active_module_slug' => '',
                'vault_breadcrumbs' => $crumbs,
                'vault_toolbar' => $this->vaultBreadcrumbBuilder->buildToolbarForDiskNode($vault, $diskPath),
                'disk_node_body_paste_enabled' => $bodyPasteEnabled,
            ],
            $sectionTypeEditContext,
            $this->acmsIdIncrementService->formAcmsIdContext($formAcmsId)
        ));
    }

    #[Route('/{slug}/{nodePath}', name: 'vault_disk_single_file_create', requirements: ['slug' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?', 'nodePath' => '.+~create-single-file'], methods: ['POST'], priority: 4)]
    public function createSingleFileSlot(string $slug, string $nodePath, Request $request): Response
    {
        $vault = $this->vaultService->findBySlug($slug);
        if ($vault === null) {
            throw $this->createNotFoundException('Хранилище не найдено.');
        }

        $fileDiskPath = $this->stripCreateSingleFileSuffix($nodePath);
        $this->assertDiskPathAllowed($fileDiskPath);

        $csrfId = 'disk_single_file_create_' . md5($fileDiskPath);
        $token = $request->request->getString('_token');
        if (!$this->isCsrfTokenValid($csrfId, $token)) {
            throw $this->createAccessDeniedException('Неверный CSRF-токен.');
        }

        $split = $this->splitNodeAndRelativeFilePath($fileDiskPath);
        $nodeDiskPath = $split['node_disk_path'];
        $relativePath = $split['relative_path'];

        $ownerNode = $this->vaultNodeScanner->readDiskNode($vault['slug'], $nodeDiskPath);
        if ($ownerNode === null) {
            throw $this->createNotFoundException('Узел не найден.');
        }

        if ($this->vaultNodeScanner->readFileRelativeToDiskNode($vault['slug'], $nodeDiskPath, $relativePath) !== null) {
            throw $this->createNotFoundException('Файл уже существует.');
        }

        $typeId = $this->acmsManifestPropertyBridge->stringProperty($ownerNode['properties'], 'acms-type');

        try {
            $this->vaultNodeCreator->bootstrapSingleFileSlot(
                $vault['slug'],
                $nodeDiskPath,
                $relativePath,
                $typeId
            );
        } catch (\InvalidArgumentException $exception) {
            $this->addFlash('error', $exception->getMessage());

            return $this->redirectToRoute('vault_disk_node_show', [
                'slug' => $slug,
                'nodePath' => $nodeDiskPath !== '' ? $nodeDiskPath : '_',
            ]);
        } catch (\RuntimeException $exception) {
            $this->addFlash('error', $exception->getMessage());

            return $this->redirectToRoute('vault_disk_node_show', [
                'slug' => $slug,
                'nodePath' => $nodeDiskPath !== '' ? $nodeDiskPath : '_',
            ]);
        }

        $this->addFlash('success', 'Файл слота создан.');

        return $this->redirectToRoute('vault_disk_node_show', [
            'slug' => $slug,
            'nodePath' => $nodeDiskPath !== '' ? $nodeDiskPath : '_',
        ]);
    }

    #[Route('/{slug}/{nodePath}', name: 'vault_disk_build_slot_index', requirements: ['slug' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?', 'nodePath' => '.+~build-slot-index'], methods: ['POST'], priority: 4)]
    public function buildSlotIndex(string $slug, string $nodePath, Request $request): Response
    {
        $vault = $this->vaultService->findBySlug($slug);
        if ($vault === null) {
            throw $this->createNotFoundException('Хранилище не найдено.');
        }

        $nodeDiskPath = $this->stripBuildSlotIndexSuffix($nodePath);
        $this->assertDiskPathAllowed($nodeDiskPath);

        $csrfId = 'disk_slot_index_build_' . md5($nodeDiskPath);
        $token = $request->request->getString('_token');
        if (!$this->isCsrfTokenValid($csrfId, $token)) {
            throw $this->createAccessDeniedException('Неверный CSRF-токен.');
        }

        $ownerNode = $this->vaultNodeScanner->readDiskNode($vault['slug'], $nodeDiskPath);
        if ($ownerNode === null) {
            throw $this->createNotFoundException('Узел не найден.');
        }

        $typeId = $this->acmsManifestPropertyBridge->stringProperty($ownerNode['properties'], 'acms-type');

        try {
            $indexDiskPath = $this->vaultSlotTocIndexBuilder->writeIndex($vault['slug'], $nodeDiskPath, $typeId);
        } catch (\RuntimeException $exception) {
            $this->addFlash('error', $exception->getMessage());

            return $this->redirectToRoute('vault_disk_node_show', [
                'slug' => $slug,
                'nodePath' => $nodeDiskPath !== '' ? $nodeDiskPath : '_',
            ]);
        }

        $this->addFlash('success', 'Индекс оглавлений обновлён.');

        return $this->redirectToRoute('vault_disk_file_view', [
            'slug' => $slug,
            'nodePath' => $indexDiskPath . '~view',
        ]);
    }

    #[Route('/{slug}/{nodePath}', name: 'vault_disk_slot_create', requirements: ['slug' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?', 'nodePath' => '.+~create-slot'], methods: ['POST'], priority: 4)]
    public function createStorageSlot(string $slug, string $nodePath, Request $request): Response
    {
        $vault = $this->vaultService->findBySlug($slug);
        if ($vault === null) {
            throw $this->createNotFoundException('Хранилище не найдено.');
        }

        $slotDiskPath = $this->stripCreateSlotSuffix($nodePath);
        $this->assertDiskPathAllowed($slotDiskPath);

        $csrfId = 'disk_slot_create_' . md5($slotDiskPath);
        $token = $request->request->getString('_token');
        if (!$this->isCsrfTokenValid($csrfId, $token)) {
            throw $this->createAccessDeniedException('Неверный CSRF-токен.');
        }

        $missingSlot = $this->vaultNodeScanner->resolveMissingStorageSlot($vault['slug'], $slotDiskPath);
        if ($missingSlot === null) {
            throw $this->createNotFoundException('Слот не найден или уже создан.');
        }

        $nodeDiskPath = $missingSlot['node_disk_path'];
        $slotFolder = $missingSlot['slot_folder'];
        $ownerNode = $this->vaultNodeScanner->readDiskNode($vault['slug'], $nodeDiskPath);
        if ($ownerNode === null) {
            throw $this->createNotFoundException('Узел не найден.');
        }

        $typeId = $this->acmsManifestPropertyBridge->stringProperty($ownerNode['properties'], 'acms-type');

        try {
            $this->vaultNodeCreator->bootstrapStorageSlotDirectory(
                $vault['slug'],
                $nodeDiskPath,
                $slotFolder,
                $typeId
            );
        } catch (\InvalidArgumentException $exception) {
            $this->addFlash('error', $exception->getMessage());

            return $this->redirectToRoute('vault_disk_node_show', [
                'slug' => $slug,
                'nodePath' => $slotDiskPath,
            ]);
        } catch (\RuntimeException $exception) {
            $this->addFlash('error', $exception->getMessage());

            return $this->redirectToRoute('vault_disk_node_show', [
                'slug' => $slug,
                'nodePath' => $slotDiskPath,
            ]);
        }

        $this->addFlash('success', 'Слот создан: папка и manifest.md (acms.content.folder.slot).');

        return $this->redirectToRoute('vault_disk_node_show', [
            'slug' => $slug,
            'nodePath' => $slotDiskPath,
        ]);
    }

    #[Route('/{slug}/{nodePath}', name: 'vault_disk_slot_create_category', requirements: ['slug' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?', 'nodePath' => '.+~slot-create-category'], methods: ['POST'], priority: 4)]
    public function createSlotCategory(string $slug, string $nodePath, Request $request): Response
    {
        return $this->handleSlotFolderMutation($slug, $nodePath, $request, '~slot-create-category', function (
            string $vaultSlug,
            string $folderDiskPath,
            Request $request
        ): string {
            $sectionName = $request->request->getString('section_name');
            $sectionDescription = $request->request->getString('section_description');
            $sectionTags = $request->request->getString('section_tags');
            $sectionSlug = $this->slugGenerator->resolveFromRequest(
                $request->request->getString('section_slug'),
                $sectionName,
                'section'
            );
            $acmsStatus = $this->resolvePostedAcmsStatus($request, $vaultSlug);
            $created = $this->vaultSlotFolderWriter->createCategory(
                $vaultSlug,
                $folderDiskPath,
                $sectionSlug,
                $sectionName,
                $sectionDescription,
                $sectionTags,
                $acmsStatus
            );

            return $created['disk_path'];
        }, 'Раздел создан.');
    }

    #[Route('/{slug}/{nodePath}', name: 'vault_disk_slot_create_record', requirements: ['slug' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?', 'nodePath' => '.+~slot-create-record'], methods: ['POST'], priority: 4)]
    public function createSlotRecord(string $slug, string $nodePath, Request $request): Response
    {
        return $this->handleSlotFolderMutation($slug, $nodePath, $request, '~slot-create-record', function (
            string $vaultSlug,
            string $folderDiskPath,
            Request $request
        ): string {
            $title = $request->request->getString('record_title');
            $recordDescription = $request->request->getString('record_description');
            $recordExtension = $request->request->getString('record_extension');
            $recordTags = $request->request->getString('record_tags');
            $recordSlug = $this->slugGenerator->resolveFromRequest(
                $request->request->getString('record_slug'),
                $title,
                'record'
            );
            $acmsStatus = $this->resolvePostedAcmsStatus($request, $vaultSlug);
            $acmsCategory = $this->resolvePostedAcmsCategory($request, $vaultSlug);
            $created = $this->vaultSlotFolderWriter->createRecord(
                $vaultSlug,
                $folderDiskPath,
                $title,
                $recordSlug,
                $recordDescription,
                $recordExtension,
                $recordTags,
                $acmsStatus,
                $acmsCategory
            );

            return $created['disk_path'];
        }, 'Запись создана.');
    }

    #[Route('/{slug}/{nodePath}', name: 'vault_disk_slot_upload', requirements: ['slug' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?', 'nodePath' => '.+~slot-upload'], methods: ['POST'], priority: 4)]
    public function uploadSlotFiles(string $slug, string $nodePath, Request $request): Response
    {
        $vault = $this->vaultService->findBySlug($slug);
        if ($vault === null) {
            throw $this->createNotFoundException('Хранилище не найдено.');
        }

        $folderDiskPath = $this->stripActionSuffix($nodePath, '~slot-upload');
        $this->assertDiskPathAllowed($folderDiskPath);

        $csrfId = $this->slotFolderCsrfId($folderDiskPath);
        $token = $request->request->getString('_token');
        if (!$this->isCsrfTokenValid($csrfId, $token)) {
            throw $this->createAccessDeniedException('Неверный CSRF-токен.');
        }

        $uploaded = [];
        $bag = $request->files->all();
        if (isset($bag['upload_files']) && is_array($bag['upload_files'])) {
            foreach ($bag['upload_files'] as $item) {
                if ($item instanceof UploadedFile) {
                    $uploaded[] = $item;
                }
            }
        }

        $conflictPolicies = [];
        $policyBag = $request->request->all('upload_conflict_policy');
        if (is_array($policyBag)) {
            foreach ($policyBag as $policyKey => $policyValue) {
                if (!is_string($policyValue)) {
                    continue;
                }
                if ($policyValue !== 'overwrite') {
                    continue;
                }
                if (is_int($policyKey)) {
                    $conflictPolicies[(string) $policyKey] = 'overwrite';
                } elseif (is_string($policyKey)) {
                    $conflictPolicies[$policyKey] = 'overwrite';
                }
            }
        }

        $isAjax = $this->isSlotUploadAjaxRequest($request);

        try {
            $result = $this->vaultSlotFolderWriter->uploadFiles(
                $vault['slug'],
                $folderDiskPath,
                $uploaded,
                $conflictPolicies
            );
        } catch (\InvalidArgumentException $exception) {
            if ($isAjax) {
                return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_BAD_REQUEST);
            }
            $this->addFlash('error', $exception->getMessage());

            return $this->redirectToRoute('vault_disk_node_show', [
                'slug' => $slug,
                'nodePath' => $folderDiskPath,
            ]);
        } catch (\RuntimeException $exception) {
            if ($isAjax) {
                return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_INTERNAL_SERVER_ERROR);
            }
            $this->addFlash('error', $exception->getMessage());

            return $this->redirectToRoute('vault_disk_node_show', [
                'slug' => $slug,
                'nodePath' => $folderDiskPath,
            ]);
        }

        $flashMessage = $this->buildSlotUploadFlashMessage($result);
        $this->addFlash('success', $flashMessage);

        $redirectUrl = $this->generateUrl('vault_disk_node_show', [
            'slug' => $slug,
            'nodePath' => $folderDiskPath,
        ]);

        if ($isAjax) {
            return new JsonResponse([
                'ok' => true,
                'count' => $result['count'],
                'overwritten' => $result['overwritten'],
                'renamed' => $result['renamed'],
                'redirect' => $redirectUrl,
                'message' => $flashMessage,
            ]);
        }

        return $this->redirect($redirectUrl);
    }

    #[Route('/{slug}/{nodePath}', name: 'vault_disk_envelope_attachment_upload', requirements: ['slug' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?', 'nodePath' => '.+~attachment-upload'], methods: ['POST'], priority: 4)]
    public function uploadEnvelopeAttachments(string $slug, string $nodePath, Request $request): Response
    {
        $vault = $this->vaultService->findBySlug($slug);
        if ($vault === null) {
            throw $this->createNotFoundException('Хранилище не найдено.');
        }

        $recordDiskPath = $this->stripActionSuffix($nodePath, '~attachment-upload');
        $this->assertDiskPathAllowed($recordDiskPath);

        $diskNode = $this->vaultNodeScanner->readDiskNode($vault['slug'], $recordDiskPath);
        if ($diskNode === null) {
            throw $this->createNotFoundException('Узел не найден.');
        }

        $manifestFile = '';
        if (isset($diskNode['manifest_file']) && is_string($diskNode['manifest_file'])) {
            $manifestFile = $diskNode['manifest_file'];
        }
        if ($manifestFile === '') {
            throw $this->createNotFoundException('Вложения недоступны для этого узла.');
        }

        $csrfId = $this->envelopeAttachmentUploadCsrfId($recordDiskPath);
        $token = $request->request->getString('_token');
        if (!$this->isCsrfTokenValid($csrfId, $token)) {
            throw $this->createAccessDeniedException('Неверный CSRF-токен.');
        }

        $uploaded = [];
        $bag = $request->files->all();
        if (isset($bag['upload_files']) && is_array($bag['upload_files'])) {
            foreach ($bag['upload_files'] as $item) {
                if ($item instanceof UploadedFile) {
                    $uploaded[] = $item;
                }
            }
        }

        $conflictPolicies = [];
        $policyBag = $request->request->all('upload_conflict_policy');
        if (is_array($policyBag)) {
            foreach ($policyBag as $policyKey => $policyValue) {
                if (!is_string($policyValue)) {
                    continue;
                }
                if ($policyValue !== 'overwrite') {
                    continue;
                }
                if (is_int($policyKey)) {
                    $conflictPolicies[(string) $policyKey] = 'overwrite';
                } elseif (is_string($policyKey)) {
                    $conflictPolicies[$policyKey] = 'overwrite';
                }
            }
        }

        $isAjax = $this->isSlotUploadAjaxRequest($request);

        try {
            $result = $this->vaultRecordAttachmentStorage->uploadFiles(
                $vault['slug'],
                $recordDiskPath,
                $manifestFile,
                $uploaded,
                $conflictPolicies
            );
        } catch (\InvalidArgumentException $exception) {
            if ($isAjax) {
                return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_BAD_REQUEST);
            }
            $this->addFlash('error', $exception->getMessage());

            return $this->redirectToRoute('vault_disk_node_show', [
                'slug' => $slug,
                'nodePath' => $recordDiskPath,
            ]);
        } catch (\RuntimeException $exception) {
            if ($isAjax) {
                return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_INTERNAL_SERVER_ERROR);
            }
            $this->addFlash('error', $exception->getMessage());

            return $this->redirectToRoute('vault_disk_node_show', [
                'slug' => $slug,
                'nodePath' => $recordDiskPath,
            ]);
        }

        $flashMessage = $this->buildSlotUploadFlashMessage($result);
        $this->addFlash('success', $flashMessage);

        $redirectUrl = $this->generateUrl('vault_disk_node_show', [
            'slug' => $slug,
            'nodePath' => $recordDiskPath,
        ]);

        if ($isAjax) {
            return new JsonResponse([
                'ok' => true,
                'count' => $result['count'],
                'overwritten' => $result['overwritten'],
                'renamed' => $result['renamed'],
                'redirect' => $redirectUrl,
                'message' => $flashMessage,
            ]);
        }

        return $this->redirect($redirectUrl);
    }

    #[Route('/{slug}/{nodePath}', name: 'vault_disk_folder_create_category_manifest', requirements: ['slug' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?', 'nodePath' => '.+~create-category-manifest'], methods: ['POST'], priority: 4)]
    public function createFolderCategoryManifest(string $slug, string $nodePath, Request $request): Response
    {
        $vault = $this->vaultService->findBySlug($slug);
        if ($vault === null) {
            throw $this->createNotFoundException('Хранилище не найдено.');
        }

        $diskPath = $this->stripActionSuffix($nodePath, '~create-category-manifest');
        $this->assertDiskPathAllowed($diskPath);

        $csrfId = $this->folderCategoryManifestCsrfId($diskPath);
        $token = $request->request->getString('_token');
        if (!$this->isCsrfTokenValid($csrfId, $token)) {
            throw $this->createAccessDeniedException('Неверный CSRF-токен.');
        }

        $resultDiskPath = $diskPath;
        try {
            $acmsStatus = $this->resolvePostedAcmsStatus($request, $vault['slug']);
            $result = $this->vaultSlotFolderWriter->bootstrapCategoryManifest(
                $vault['slug'],
                $diskPath,
                $request->request->getString('category_name'),
                $request->request->getString('category_description'),
                $request->request->getString('category_tags'),
                $request->request->getString('category_slug'),
                $acmsStatus
            );
            if (isset($result['disk_path']) && is_string($result['disk_path']) && $result['disk_path'] !== '') {
                $resultDiskPath = $result['disk_path'];
            }
        } catch (\InvalidArgumentException $exception) {
            $this->addFlash('error', $exception->getMessage());

            return $this->redirectToRoute('vault_disk_node_show', [
                'slug' => $slug,
                'nodePath' => $diskPath,
            ]);
        } catch (\RuntimeException $exception) {
            $this->addFlash('error', $exception->getMessage());

            return $this->redirectToRoute('vault_disk_node_show', [
                'slug' => $slug,
                'nodePath' => $diskPath,
            ]);
        }

        $this->addFlash('success', 'Manifest категории создан.');

        return $this->redirectToRoute('vault_disk_node_show', [
            'slug' => $slug,
            'nodePath' => $resultDiskPath,
        ]);
    }

    #[Route('/{slug}/{nodePath}', name: 'vault_disk_file_create_sidecar', requirements: ['slug' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?', 'nodePath' => '.+~create-sidecar'], methods: ['POST'], priority: 4)]
    public function createFileRecordSidecar(string $slug, string $nodePath, Request $request): Response
    {
        $vault = $this->vaultService->findBySlug($slug);
        if ($vault === null) {
            throw $this->createNotFoundException('Хранилище не найдено.');
        }

        $diskPath = $this->stripActionSuffix($nodePath, '~create-sidecar');
        $this->assertDiskPathAllowed($diskPath);

        $csrfId = $this->fileRecordSidecarCsrfId($diskPath);
        $token = $request->request->getString('_token');
        if (!$this->isCsrfTokenValid($csrfId, $token)) {
            throw $this->createAccessDeniedException('Неверный CSRF-токен.');
        }

        $absolutePath = $this->vaultNodeScanner->resolveDiskNodeAbsolutePath($vault['slug'], $diskPath);
        if ($absolutePath === null || !is_file($absolutePath)) {
            $absolutePath = $this->vaultNodeScanner->resolveAbsoluteDiskPath($vault['slug'], $diskPath);
        }
        if ($absolutePath === null || !is_file($absolutePath)) {
            throw $this->createNotFoundException('Файл не найден.');
        }

        $diskNode = $this->vaultNodeScanner->readDiskNode($vault['slug'], $diskPath);
        if ($diskNode === null) {
            $diskNode = [
                'properties' => [],
                'body' => '',
                'manifest_file' => basename($diskPath),
            ];
        }

        $fileView = $this->contentFileViewResolver->resolve($vault['slug'], $diskNode, $absolutePath);
        $contentTypeId = '';
        if (isset($fileView['content_type_id']) && is_string($fileView['content_type_id'])) {
            $contentTypeId = trim($fileView['content_type_id']);
        }
        if ($contentTypeId === ''
            && VaultRecordAttachmentStorage::isEnvelopeAttachmentFileDiskPath($diskPath)) {
            $ownerRecordPath = VaultRecordAttachmentStorage::resolveOwnerRecordDiskPathFromAttachmentFileDiskPath($diskPath);
            if ($ownerRecordPath !== '') {
                $ownerNode = $this->vaultNodeScanner->readDiskNode($vault['slug'], $ownerRecordPath);
                if ($ownerNode !== null && isset($ownerNode['properties']) && is_array($ownerNode['properties'])) {
                    $contentTypeId = $this->acmsManifestPropertyBridge->stringProperty(
                        $ownerNode['properties'],
                        'acms-type'
                    );
                }
            }
        }

        $attachmentReturnNodePath = '';
        if (VaultRecordAttachmentStorage::isEnvelopeAttachmentFileDiskPath($diskPath)) {
            $ownerRecordPath = VaultRecordAttachmentStorage::resolveOwnerRecordDiskPathFromAttachmentFileDiskPath($diskPath);
            if ($ownerRecordPath !== '') {
                $attachmentReturnNodePath = $ownerRecordPath . '~attachment-view~' . basename($diskPath);
            }
        }

        $sidecarEditDiskPath = $diskPath;
        try {
            $acmsStatus = $this->resolvePostedAcmsStatus($request, $vault['slug']);
            $result = $this->vaultSlotFolderWriter->bootstrapRecordSidecar(
                $vault['slug'],
                $diskPath,
                $contentTypeId,
                $request->request->getString('sidecar_name'),
                $request->request->getString('sidecar_description'),
                $request->request->getString('sidecar_tags'),
                $request->request->getString('sidecar_slug'),
                $acmsStatus
            );
            if (isset($result['disk_path']) && is_string($result['disk_path']) && $result['disk_path'] !== '') {
                $sidecarEditDiskPath = $result['disk_path'];
            }
        } catch (\InvalidArgumentException $exception) {
            $this->addFlash('error', $exception->getMessage());

            if ($attachmentReturnNodePath !== '') {
                return $this->redirectToRoute('vault_disk_node_attachment_view', [
                    'slug' => $slug,
                    'nodePath' => $attachmentReturnNodePath,
                ]);
            }

            return $this->redirectToRoute('vault_disk_node_show', [
                'slug' => $slug,
                'nodePath' => $diskPath,
            ]);
        } catch (\RuntimeException $exception) {
            $this->addFlash('error', $exception->getMessage());

            if ($attachmentReturnNodePath !== '') {
                return $this->redirectToRoute('vault_disk_node_attachment_view', [
                    'slug' => $slug,
                    'nodePath' => $attachmentReturnNodePath,
                ]);
            }

            return $this->redirectToRoute('vault_disk_node_show', [
                'slug' => $slug,
                'nodePath' => $diskPath,
            ]);
        }

        $this->addFlash('success', 'Сайдкар создан.');

        if (!isset($sidecarEditDiskPath) || $sidecarEditDiskPath === '') {
            $sidecarEditDiskPath = $diskPath;
        }

        return $this->redirectToRoute('vault_disk_node_edit', [
            'slug' => $slug,
            'nodePath' => $sidecarEditDiskPath . '~edit',
        ]);
    }

    #[Route('/{slug}/{nodePath}', name: 'vault_disk_file_create_materials', requirements: ['slug' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?', 'nodePath' => '.+~create-materials'], methods: ['POST'], priority: 4)]
    public function createFileRecordMaterials(string $slug, string $nodePath, Request $request): Response
    {
        $vault = $this->vaultService->findBySlug($slug);
        if ($vault === null) {
            throw $this->createNotFoundException('Хранилище не найдено.');
        }

        $diskPath = $this->stripActionSuffix($nodePath, '~create-materials');
        $this->assertDiskPathAllowed($diskPath);

        $csrfId = $this->fileRecordMaterialsCsrfId($diskPath);
        $token = $request->request->getString('_token');
        if (!$this->isCsrfTokenValid($csrfId, $token)) {
            throw $this->createAccessDeniedException('Неверный CSRF-токен.');
        }

        $absolutePath = $this->vaultNodeScanner->resolveDiskNodeAbsolutePath($vault['slug'], $diskPath);
        if ($absolutePath === null || !is_file($absolutePath)) {
            throw $this->createNotFoundException('Запись не найдена.');
        }

        $diskNode = $this->vaultNodeScanner->readDiskNode($vault['slug'], $diskPath);
        if ($diskNode === null) {
            throw $this->createNotFoundException('Запись не найдена.');
        }

        $contentTypeId = $this->resolveDiskNodeContentTypeId($diskNode);
        $resultDiskPath = $diskPath;
        try {
            $result = $this->vaultSlotFolderWriter->bootstrapRecordMaterials(
                $vault['slug'],
                $diskPath,
                $contentTypeId
            );
            if (isset($result['disk_path']) && is_string($result['disk_path']) && $result['disk_path'] !== '') {
                $resultDiskPath = $result['disk_path'];
            }
        } catch (\InvalidArgumentException $exception) {
            $this->addFlash('error', $exception->getMessage());

            return $this->redirectToRoute('vault_disk_node_show', [
                'slug' => $slug,
                'nodePath' => $diskPath,
            ]);
        } catch (\RuntimeException $exception) {
            $this->addFlash('error', $exception->getMessage());

            return $this->redirectToRoute('vault_disk_node_show', [
                'slug' => $slug,
                'nodePath' => $diskPath,
            ]);
        }

        $this->addFlash('success', 'Папка материалов создана.');

        return $this->redirectToRoute('vault_disk_node_show', [
            'slug' => $slug,
            'nodePath' => $resultDiskPath,
        ]);
    }

    #[Route('/{slug}/{nodePath}', name: 'vault_disk_node_add_comment', requirements: ['slug' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?', 'nodePath' => '.+~add-comment'], methods: ['POST'], priority: 4)]
    public function addRecordEnvelopeComment(string $slug, string $nodePath, Request $request): Response
    {
        $vault = $this->vaultService->findBySlug($slug);
        if ($vault === null) {
            throw $this->createNotFoundException('Хранилище не найдено.');
        }

        $diskPath = $this->stripActionSuffix($nodePath, '~add-comment');
        if ($diskPath === '_') {
            $diskPath = '';
        }
        $this->assertDiskPathAllowed($diskPath);

        $csrfId = $this->recordEnvelopeCommentCsrfId($diskPath);
        $token = $request->request->getString('_token');
        if (!$this->isCsrfTokenValid($csrfId, $token)) {
            throw $this->createAccessDeniedException('Неверный CSRF-токен.');
        }

        $diskNode = $this->vaultNodeScanner->readDiskNode($vault['slug'], $diskPath);
        if ($diskNode === null) {
            if (!$this->vaultNodeScanner->isPlainDirectoryWithoutManifest($vault['slug'], $diskPath)) {
                throw $this->createNotFoundException('Узел не найден.');
            }
            $diskNode = [
                'properties' => [],
                'body' => '',
                'manifest_file' => '',
                'disk_path' => $diskPath,
            ];
        }

        try {
            $this->vaultRecordEnvelopeCommentService->addComment(
                $vault['slug'],
                $diskPath,
                $diskNode,
                $request->request->getString('comment_body')
            );
        } catch (\InvalidArgumentException $exception) {
            $this->addFlash('error', $exception->getMessage());

            return $this->redirectToRoute('vault_disk_node_show', [
                'slug' => $slug,
                'nodePath' => $diskPath,
            ]);
        } catch (\RuntimeException $exception) {
            $this->addFlash('error', $exception->getMessage());

            return $this->redirectToRoute('vault_disk_node_show', [
                'slug' => $slug,
                'nodePath' => $diskPath,
            ]);
        }

        $this->addFlash('success', 'Комментарий сохранён.');
        $this->vaultNodeScanner->reset();

        return $this->redirectToRoute('vault_disk_node_show', [
            'slug' => $slug,
            'nodePath' => $diskPath,
        ]);
    }

    #[Route('/{slug}/{nodePath}', name: 'vault_disk_node_delete_comment', requirements: ['slug' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?', 'nodePath' => '.+~delete-comment'], methods: ['POST'], priority: 4)]
    public function deleteRecordEnvelopeComment(string $slug, string $nodePath, Request $request): Response
    {
        $vault = $this->vaultService->findBySlug($slug);
        if ($vault === null) {
            throw $this->createNotFoundException('Хранилище не найдено.');
        }

        $commentDiskPath = $this->stripActionSuffix($nodePath, '~delete-comment');
        $this->assertDiskPathAllowed($commentDiskPath);

        $csrfId = $this->vaultRecordEnvelopeCommentService->deleteCommentCsrfId($commentDiskPath);
        $token = $request->request->getString('_token');
        if (!$this->isCsrfTokenValid($csrfId, $token)) {
            throw $this->createAccessDeniedException('Неверный CSRF-токен.');
        }

        $redirectPath = trim(str_replace('\\', '/', $request->request->getString('redirect_node_path')), '/');
        if ($redirectPath === '_') {
            $redirectPath = '';
        }
        $this->assertDiskPathAllowed($redirectPath);

        try {
            $this->vaultRecordEnvelopeCommentService->deleteComment($vault['slug'], $commentDiskPath);
        } catch (\InvalidArgumentException $exception) {
            $this->addFlash('error', $exception->getMessage());

            return $this->redirectToRoute('vault_disk_node_show', [
                'slug' => $slug,
                'nodePath' => $redirectPath !== '' ? $redirectPath : '_',
            ]);
        } catch (\RuntimeException $exception) {
            $this->addFlash('error', $exception->getMessage());

            return $this->redirectToRoute('vault_disk_node_show', [
                'slug' => $slug,
                'nodePath' => $redirectPath !== '' ? $redirectPath : '_',
            ]);
        }

        $this->addFlash('success', 'Комментарий удалён.');
        $this->vaultNodeScanner->reset();

        return $this->redirectToRoute('vault_disk_node_show', [
            'slug' => $slug,
            'nodePath' => $redirectPath !== '' ? $redirectPath : '_',
        ]);
    }

    #[Route('/{slug}/{nodePath}/preview/{filename}', name: 'vault_disk_node_preview', requirements: ['slug' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?', 'nodePath' => '.+', 'filename' => '[a-zA-Z0-9._-]+'], methods: ['GET'], priority: 11)]
    public function diskNodePreview(string $slug, string $nodePath, string $filename): Response
    {
        $vault = $this->vaultService->findBySlug($slug);
        if ($vault === null) {
            throw $this->createNotFoundException('Хранилище не найдено.');
        }

        $nodePath = trim(str_replace('\\', '/', $nodePath), '/');
        $this->assertDiskPathAllowed($nodePath);

        $diskNode = $this->vaultNodeScanner->readDiskNode($vault['slug'], $nodePath);
        if ($diskNode === null) {
            throw $this->createNotFoundException('Превью: узел не найден.');
        }

        $manifestFile = '';
        if (isset($diskNode['manifest_file']) && is_string($diskNode['manifest_file'])) {
            $manifestFile = $diskNode['manifest_file'];
        }
        if ($manifestFile === '') {
            throw $this->createNotFoundException('Превью не найдено.');
        }

        $path = $this->vaultRecordPreviewStorage->resolveAbsolutePath(
            $vault['slug'],
            $nodePath,
            $manifestFile,
            $filename
        );
        if ($path === null) {
            throw $this->createNotFoundException('Превью не найдено.');
        }

        $response = new BinaryFileResponse($path);
        $response->setPublic();
        $response->setMaxAge(3600);

        return $response;
    }

    #[Route(
        '/{slug}/{nodePath}/thumb/{thumbSize}',
        name: 'vault_disk_file_thumb',
        requirements: [
            'slug' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?',
            'nodePath' => '.+',
            'thumbSize' => '128|1024',
        ],
        methods: ['GET'],
        priority: 5
    )]
    public function diskFileThumb(string $slug, string $nodePath, string $thumbSize): Response
    {
        $vault = $this->vaultService->findBySlug($slug);
        if ($vault === null) {
            throw $this->createNotFoundException('Хранилище не найдено.');
        }

        $nodePath = trim(str_replace('\\', '/', $nodePath), '/');
        $this->assertDiskPathAllowed($nodePath);

        $sourcePath = $this->vaultNodeScanner->resolveAbsoluteDiskPath($vault['slug'], $nodePath);
        if ($sourcePath === null || !is_file($sourcePath)) {
            $sourcePath = $this->vaultNodeScanner->resolveDiskNodeAbsolutePath($vault['slug'], $nodePath);
        }
        if ($sourcePath === null || !is_file($sourcePath)) {
            throw $this->createNotFoundException('Файл не найден.');
        }

        $size = VaultDiskMediaThumbService::SIZE_LISTING;
        if ($thumbSize === '1024') {
            $size = VaultDiskMediaThumbService::SIZE_MEDIUM;
        }

        $thumbPath = $this->vaultDiskMediaThumbService->ensureThumb(
            $vault['slug'],
            $nodePath,
            $sourcePath,
            $size
        );
        $cacheKey = $this->vaultDiskMediaThumbService->buildCacheKey($vault['slug'], $nodePath, $sourcePath);
        $expectedPath = $this->vaultDiskMediaThumbService->resolveThumbCachePath($cacheKey, $size);

        if ($thumbPath === null || !is_file($thumbPath)) {
            $fallback = $this->redirectToRoute('vault_disk_file_media', [
                'slug' => $slug,
                'nodePath' => $nodePath,
            ]);
            $fallback->headers->set('X-Agent-Cms-Thumb-Expected', $expectedPath);
            $fallback->headers->set('X-Agent-Cms-Thumb-Status', 'fallback-media');

            return $fallback;
        }

        $response = new BinaryFileResponse($thumbPath);
        $response->setPublic();
        $response->setMaxAge(86400);
        $response->headers->set('Content-Type', 'image/webp');
        $response->headers->set('X-Agent-Cms-Thumb-Cache', $thumbPath);

        return $response;
    }

    #[Route(
        '/{slug}/{nodePath}/derivative/{maxEdge}/{format}',
        name: 'vault_disk_file_derivative',
        requirements: [
            'slug' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?',
            'nodePath' => '.+',
            'maxEdge' => '0|\d{2,4}',
            'format' => 'webp|jpeg|png',
        ],
        methods: ['GET'],
        priority: 5
    )]
    public function diskFileDerivative(string $slug, string $nodePath, string $maxEdge, string $format, Request $request): Response
    {
        $vault = $this->vaultService->findBySlug($slug);
        if ($vault === null) {
            throw $this->createNotFoundException('Хранилище не найдено.');
        }

        $nodePath = trim(str_replace('\\', '/', $nodePath), '/');
        $this->assertDiskPathAllowed($nodePath);

        $sourcePath = $this->vaultNodeScanner->resolveAbsoluteDiskPath($vault['slug'], $nodePath);
        if ($sourcePath === null || !is_file($sourcePath)) {
            $sourcePath = $this->vaultNodeScanner->resolveDiskNodeAbsolutePath($vault['slug'], $nodePath);
        }
        if ($sourcePath === null || !is_file($sourcePath)) {
            throw $this->createNotFoundException('Файл не найден.');
        }

        $edge = (int) $maxEdge;
        if ($edge < 0) {
            $edge = 0;
        }

        $format = $this->vaultDiskImageDerivativeService->normalizeExportFormat($format);
        $derivativePath = $this->vaultDiskImageDerivativeService->ensureDerivative(
            $vault['slug'],
            $nodePath,
            $sourcePath,
            $edge,
            $format
        );

        if ($derivativePath === null || !is_file($derivativePath)) {
            $fallback = $this->redirectToRoute('vault_disk_file_media', [
                'slug' => $slug,
                'nodePath' => $nodePath,
            ]);
            $fallback->headers->set('X-Agent-Cms-Derivative-Status', 'fallback-media');

            return $fallback;
        }

        $basenameParts = VaultRecordSidecarPaths::splitSourceBasename(basename($sourcePath));
        $stem = $basenameParts['stem'];
        if ($stem === '') {
            $stem = 'image';
        }
        $ext = $this->vaultDiskImageDerivativeService->fileExtensionForFormat($format);
        if ($edge === 0) {
            $downloadName = $stem . '-original.' . $ext;
        } else {
            $downloadName = $stem . '-' . (string) $edge . '.' . $ext;
        }

        $response = new BinaryFileResponse($derivativePath);
        $response->setPublic();
        $response->setMaxAge(86400);
        $response->headers->set('Content-Type', $this->vaultDiskImageDerivativeService->contentTypeForFormat($format));

        $disposition = ResponseHeaderBag::DISPOSITION_INLINE;
        if ($request->query->getString('download') === '1') {
            $disposition = ResponseHeaderBag::DISPOSITION_ATTACHMENT;
        }
        $response->setContentDisposition($disposition, $downloadName);

        return $response;
    }

    #[Route('/{slug}/{nodePath}/media', name: 'vault_disk_file_media', requirements: ['slug' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?', 'nodePath' => '.+'], methods: ['GET'], priority: 5)]
    public function diskFileMedia(string $slug, string $nodePath, Request $request): Response
    {
        $vault = $this->vaultService->findBySlug($slug);
        if ($vault === null) {
            throw $this->createNotFoundException('Хранилище не найдено.');
        }

        $nodePath = trim(str_replace('\\', '/', $nodePath), '/');
        $this->assertDiskPathAllowed($nodePath);

        $path = $this->vaultNodeScanner->resolveAbsoluteDiskPath($vault['slug'], $nodePath);
        if ($path === null || !is_file($path)) {
            $path = $this->vaultNodeScanner->resolveDiskNodeAbsolutePath($vault['slug'], $nodePath);
        }
        if ($path === null || !is_file($path)) {
            throw $this->createNotFoundException('Файл не найден.');
        }

        $downloadName = basename($path);
        if ($downloadName === '' || $downloadName === '.' || $downloadName === '..') {
            $downloadName = 'file';
        }

        $response = new BinaryFileResponse($path);
        $response->setPublic();
        $response->setMaxAge(3600);

        $disposition = ResponseHeaderBag::DISPOSITION_INLINE;
        if ($request->query->getString('download') === '1') {
            $disposition = ResponseHeaderBag::DISPOSITION_ATTACHMENT;
        }
        $response->setContentDisposition($disposition, $downloadName);

        return $response;
    }

    #[Route('/{slug}/{nodePath}', name: 'vault_disk_node_attachment_view', requirements: ['slug' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?', 'nodePath' => '.+~attachment-view~.+'], methods: ['GET'], priority: 5)]
    public function diskNodeAttachmentView(string $slug, string $nodePath): Response
    {
        $parsed = $this->parseAttachmentViewNodePath($nodePath);
        if ($parsed === null) {
            throw $this->createNotFoundException('Вложение не найдено.');
        }

        $context = $this->resolveDiskNodeAttachmentContext($slug, $parsed['record_path'], $parsed['filename']);
        if ($context === null) {
            throw $this->createNotFoundException('Вложение не найдено.');
        }

        $vault = $context['vault'];
        $nodePath = $context['node_path'];
        $diskNode = $context['disk_node'];
        $filename = $context['filename'];
        $absolutePath = $context['absolute_path'];

        $vault['initials'] = $this->vaultService->initialsFromName($vault['name']);

        $properties = [];
        if (isset($diskNode['properties']) && is_array($diskNode['properties'])) {
            $properties = $diskNode['properties'];
        }
        $recordLabel = $this->resolveNodeLabel($nodePath, $properties);

        $hubFamily = $this->vaultViewAssembler->resolveHubFamilyForDiskPath($nodePath, $vault['slug']);
        $typeId = $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-type');

        $crumbs = $this->vaultBreadcrumbBuilder->buildForDiskNode(
            $vault,
            $nodePath,
            $recordLabel,
            $hubFamily,
            $typeId
        );
        $crumbs[] = [
            'label' => $filename,
            'route' => '',
            'route_params' => [],
            'current' => true,
        ];

        $attachmentDiskNode = [
            'manifest_file' => $filename,
            'properties' => [],
            'body' => '',
        ];

        $fileView = $this->contentFileViewResolver->resolve($vault['slug'], $attachmentDiskNode, $absolutePath);
        $rawText = $this->readDiskFileRawText($absolutePath, $fileView['mode']);

        $body = '';
        if ($fileView['show_body'] && !$this->contentFileViewResolver->isBinaryBodyMode($fileView['mode'])) {
            $body = $rawText;
        }

        $mediaUrl = $this->generateUrl('vault_disk_node_attachment', [
            'slug' => $slug,
            'nodePath' => $nodePath,
            'filename' => $filename,
        ]);
        $downloadUrl = $mediaUrl . '?download=1';

        $attachmentFileDiskPath = $this->vaultRecordAttachmentStorage->resolveAttachmentFileDiskPath(
            $vault['slug'],
            $nodePath,
            $context['manifest_file'],
            $filename
        );
        if ($attachmentFileDiskPath === '') {
            $attachmentFileDiskPath = $nodePath . '/attachments/' . $filename;
        }

        $attachmentViewContext = array_merge(
            $this->vaultViewAssembler->buildViewContext($vault, $nodePath),
            [
                'disk_file' => $attachmentDiskNode,
                'disk_file_path' => $attachmentFileDiskPath,
                'disk_file_label' => $filename,
                'disk_file_body' => $body,
                'disk_file_raw' => $rawText,
                'disk_file_view_template' => $fileView['template'],
                'disk_file_view_mode' => $fileView['mode'],
                'disk_file_highlight_lang' => $this->contentFileViewResolver->resolveHighlightLanguage($filename, $rawText),
                'disk_file_mime' => $fileView['mime'],
                'disk_file_content_type_id' => $fileView['content_type_id'],
                'disk_file_show_frontmatter' => $fileView['show_frontmatter'],
                'disk_file_media_url' => $mediaUrl,
                'disk_file_download_url' => $downloadUrl,
                'disk_record_path' => $nodePath,
                'disk_record_label' => $recordLabel,
                'disk_node_path' => $nodePath,
                'active_disk_node_path' => $nodePath,
                'active_hub_path' => '',
                'active_hub_family' => $hubFamily,
                'active_hub_family_page' => false,
                'active_module_slug' => '',
                'vault_breadcrumbs' => $crumbs,
                'vault_toolbar' => $this->vaultBreadcrumbBuilder->buildToolbarForDiskNode($vault, $nodePath),
            ]
        );
        $basenameParts = VaultRecordSidecarPaths::splitSourceBasename($filename);
        $attachmentViewContext['disk_file_basename_stem'] = $basenameParts['stem'];
        $attachmentViewContext['disk_node_path'] = $attachmentFileDiskPath;
        $attachmentViewContext['disk_node_label'] = $filename;
        $attachmentViewContext['disk_image_width'] = 0;
        $attachmentViewContext['disk_image_height'] = 0;
        if ($fileView['mode'] === ContentFileViewResolver::MODE_IMAGE) {
            $imageDimensions = $this->vaultDiskMediaDimensionsService->ensureDimensions(
                $vault['slug'],
                $attachmentFileDiskPath,
                $absolutePath
            );
            if ($imageDimensions !== null) {
                $attachmentViewContext['disk_image_width'] = $imageDimensions['width'];
                $attachmentViewContext['disk_image_height'] = $imageDimensions['height'];
            }
        }

        $attachmentViewContext = $this->appendDiskFileSidecarViewContext(
            $attachmentViewContext,
            $vault['slug'],
            $attachmentFileDiskPath,
            $absolutePath
        );
        if (isset($attachmentViewContext['disk_file_sidecar_enabled'])
            && $attachmentViewContext['disk_file_sidecar_enabled'] === true
            && isset($attachmentViewContext['disk_file_sidecar_exists'])
            && $attachmentViewContext['disk_file_sidecar_exists'] === false) {
            $attachmentViewContext = array_merge(
                $attachmentViewContext,
                $this->acmsIdIncrementService->formAcmsIdContext(0)
            );
        }

        return $this->render('vault/disk_attachment_view.html.twig', $attachmentViewContext);
    }

    #[Route('/{slug}/{nodePath}/attachment/{filename}', name: 'vault_disk_node_attachment', requirements: ['slug' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?', 'nodePath' => '.+', 'filename' => '[^/]+'], methods: ['GET'], priority: 11)]
    public function diskNodeAttachment(string $slug, string $nodePath, string $filename, Request $request): Response
    {
        $context = $this->resolveDiskNodeAttachmentContext($slug, $nodePath, $filename);
        if ($context === null) {
            throw $this->createNotFoundException('Вложение не найдено.');
        }

        $response = new BinaryFileResponse($context['absolute_path']);
        $response->setPublic();
        $response->setMaxAge(3600);

        $disposition = ResponseHeaderBag::DISPOSITION_INLINE;
        if ($request->query->getString('download') === '1') {
            $disposition = ResponseHeaderBag::DISPOSITION_ATTACHMENT;
        }
        $response->setContentDisposition($disposition, $context['filename']);

        return $response;
    }

    #[Route('/{slug}/{nodePath}', name: 'vault_disk_node_show', requirements: ['slug' => '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?', 'nodePath' => '.*'], methods: ['GET'], priority: 3)]
    public function show(string $slug, string $nodePath): Response
    {
        $vault = $this->vaultService->findBySlug($slug);
        if ($vault === null) {
            throw $this->createNotFoundException('Хранилище не найдено.');
        }

        if ($nodePath === '_') {
            $nodePath = '';
        }

        $nodePath = trim(str_replace('\\', '/', $nodePath), '/');
        if (str_ends_with($nodePath, '~edit')) {
            throw $this->createNotFoundException('Узел не найден.');
        }
        if (str_ends_with($nodePath, '~view')) {
            throw $this->createNotFoundException('Узел не найден.');
        }
        if (str_ends_with($nodePath, '~build-slot-index')) {
            throw $this->createNotFoundException('Узел не найден.');
        }
        if (str_ends_with($nodePath, '~create-category-manifest')) {
            throw $this->createNotFoundException('Узел не найден.');
        }
        if (str_ends_with($nodePath, '~create-sidecar')) {
            throw $this->createNotFoundException('Узел не найден.');
        }
        if (str_ends_with($nodePath, '~create-materials')) {
            throw $this->createNotFoundException('Узел не найден.');
        }
        $this->assertDiskPathAllowed($nodePath);
        $attachmentShowRedirect = $this->redirectToEnvelopeAttachmentViewIfApplicable($vault['slug'], $nodePath);
        if ($attachmentShowRedirect !== null) {
            return $attachmentShowRedirect;
        }
        $diskNode = $this->vaultNodeScanner->resolveDiskFileNodeForPath($vault['slug'], $nodePath);
        if ($diskNode === null) {
            $mainAnchorRedirect = $this->vaultNodeScanner->resolveMissingMainAnchorRedirectDiskPath($vault['slug'], $nodePath);
            if ($mainAnchorRedirect !== null) {
                return $this->redirectToRoute('vault_disk_node_show', [
                    'slug' => $slug,
                    'nodePath' => $mainAnchorRedirect,
                ]);
            }
        }
        if ($diskNode === null) {
            $folderListing = $this->readDiskDirectoryListingTreeForFolderPath($vault, $nodePath);
            if ($folderListing === null) {
                $missingSlot = $this->vaultNodeScanner->resolveMissingStorageSlot($vault['slug'], $nodePath);
                if ($missingSlot === null) {
                    throw $this->createNotFoundException('Узел не найден.');
                }

                return $this->renderDiskSlotMissing($vault, $missingSlot);
            }

            return $this->renderDiskFolder($vault, $nodePath, $folderListing);
        }

        $diskNode = $this->vaultDiskNodeEditService->repairPreviewInManifestIfFileOnDisk(
            $vault['slug'],
            $nodePath,
            $diskNode
        );
        $diskNode = $this->vaultShieldSecretService->revealDiskNodeForUi($vault['slug'], $diskNode);

        $sourceDiskPathForSidecar = $this->resolveSourceDiskPathForSidecarView($vault['slug'], $nodePath, $diskNode);
        if ($sourceDiskPathForSidecar !== '') {
            $attachmentSourceRedirect = $this->redirectToEnvelopeAttachmentViewIfApplicable(
                $vault['slug'],
                $sourceDiskPathForSidecar
            );
            if ($attachmentSourceRedirect !== null) {
                return $attachmentSourceRedirect;
            }

            return $this->redirectToRoute('vault_disk_node_show', [
                'slug' => $slug,
                'nodePath' => $sourceDiskPathForSidecar,
            ]);
        }

        $vault['initials'] = $this->vaultService->initialsFromName($vault['name']);

        $typeId = '';
        $properties = $diskNode['properties'];
        $typeId = $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-type');
        if ($typeId === '' && isset($diskNode['manifest_file']) && is_string($diskNode['manifest_file'])) {
            $typeId = $this->vaultNodeScanner->resolveRootCreatableFileTypeId(
                $diskNode['manifest_file'],
                $vault['slug']
            );
        }

        $hubFamily = $this->vaultViewAssembler->resolveHubFamilyForDiskPath($nodePath, $vault['slug']);
        $nodeLabel = $this->resolveNodeLabel($nodePath, $properties);
        if ($nodeLabel === $nodePath && isset($diskNode['manifest_file']) && is_string($diskNode['manifest_file'])) {
            $nodeLabel = $diskNode['manifest_file'];
        }
        $view = $this->typeViewResolver->resolveDiskNodeView($typeId, $vault['slug']);
        $slotOwner = $this->resolveStorageSlotOwner($vault['slug'], $nodePath, $typeId);
        $slotPartition = $this->partitionDiskNodeStorageSlots(
            $vault['slug'],
            $slotOwner['disk_path'],
            $slotOwner['type_id']
        );
        $manifestBodyLabel = $this->typeSchemaRegistry->resolveManifestBodyLabel($typeId, $vault['slug']);
        $slotIndexContext = $this->buildSlotIndexViewContext(
            $vault['slug'],
            $slotOwner['disk_path'],
            $slotOwner['type_id'],
            $slotPartition
        );
        $folderListingContext = $this->resolveCategoryFolderListingContext($vault, $nodePath);

        $recordMaterialsListingContext = $this->buildRecordMaterialsListingViewContext($vault, $nodePath, $diskNode);

        $defaultSlotListingsContext = $this->buildDefaultOpenSlotListingsContext(
            $vault,
            $nodePath,
            $slotOwner['disk_path'],
            $slotOwner['type_id'],
            $slotPartition['disk_node_storage_slots']
        );

        $outsideSlotsContext = $this->buildDiskNodeOutsideSlotsContext(
            $vault['slug'],
            $slotOwner['disk_path'],
            $slotOwner['type_id'],
            $slotPartition
        );

        $sectionChildrenContext = $this->buildDiskNodeSectionChildrenContext(
            $vault,
            $nodePath,
            $slotOwner['disk_path'],
            $slotOwner['type_id']
        );

        $recordEnvelopeCommentsContext = $this->vaultRecordEnvelopeCommentService->buildViewContext(
            $vault['slug'],
            $nodePath,
            $diskNode
        );
        if (isset($recordEnvelopeCommentsContext['record_envelope_comments_enabled'])
            && $recordEnvelopeCommentsContext['record_envelope_comments_enabled'] === true) {
            $recordEnvelopeCommentsContext['record_envelope_comments_csrf_id'] = $this->recordEnvelopeCommentCsrfId($nodePath);
        }

        $neighborNavContext = $this->vaultDiskNeighborNavService->buildViewContext($vault['slug'], $nodePath);

        $context = array_merge(
            $this->vaultViewAssembler->buildViewContext($vault, $nodePath),
            $neighborNavContext,
            $slotPartition,
            $slotIndexContext,
            $outsideSlotsContext,
            $sectionChildrenContext,
            $folderListingContext,
            $recordMaterialsListingContext,
            $defaultSlotListingsContext,
            $recordEnvelopeCommentsContext,
            $this->diskNodeEnvelopeViewFields($vault['slug'], $nodePath, $diskNode, $nodeLabel),
            [
                'disk_node' => $diskNode,
                'disk_node_path' => $nodePath,
                'disk_node_label' => $nodeLabel,
                'disk_node_acms_id' => $this->acmsManifestPropertyBridge->intProperty($properties, 'acms-id'),
                'disk_node_acms_status' => $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-status'),
                'disk_node_description' => $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-description'),
                'disk_node_web_url' => $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-web-url'),
                'disk_node_type_id' => $this->typeSchemaRegistry->publicTypeId($typeId),
                'disk_node_type_label' => $this->resolveDiskNodeTypeLabel($typeId, $vault['slug']),
                'disk_node_manifest_body_label' => $manifestBodyLabel,
                'disk_node_view_template' => $view['template'],
                'disk_node_storage_slots_base_path' => $slotOwner['disk_path'],
                'active_disk_node_path' => $nodePath,
                'active_hub_path' => '',
                'active_hub_family' => $hubFamily,
                'active_hub_family_page' => false,
                'active_module_slug' => '',
                'vault_breadcrumbs' => $this->vaultBreadcrumbBuilder->buildForDiskNode(
                    $vault,
                    $nodePath,
                    $nodeLabel,
                    $hubFamily,
                    $typeId
                ),
                'vault_toolbar' => $this->vaultBreadcrumbBuilder->buildToolbarForDiskNode($vault, $nodePath),
                'disk_node_storage_slots_visible' => $this->resolveDiskNodeStorageSlotsVisible($vault['slug'], $nodePath, $diskNode),
            ]
        );

        $canonicalTypeId = $this->typeSchemaRegistry->normalizeTypeId($typeId);
        $isPlainDiskMedia = false;
        if (isset($diskNode['is_plain_disk_media']) && $diskNode['is_plain_disk_media'] === true) {
            $isPlainDiskMedia = true;
        }
        $isGenericDiskFile = false;
        if (isset($diskNode['is_generic_disk_file']) && $diskNode['is_generic_disk_file'] === true) {
            $isGenericDiskFile = true;
        }
        if ($this->typeSchemaRegistry->isVaultRootDiskLeafFileType($canonicalTypeId)
            || $isPlainDiskMedia
            || $isGenericDiskFile) {
            $absolutePath = $this->vaultNodeScanner->resolveDiskNodeAbsolutePath($vault['slug'], $nodePath);
            if ($absolutePath !== null && is_file($absolutePath)) {
                $context = $this->appendDiskFileViewContext($context, $vault['slug'], $nodePath, $diskNode, $absolutePath);
                $context = $this->appendDiskFileSidecarViewContext($context, $vault['slug'], $nodePath, $absolutePath);
                $context = $this->mergeDiskRecordMaterialsViewFields($context, $vault['slug'], $nodePath, $diskNode);
                if (isset($context['disk_file_sidecar_enabled']) && $context['disk_file_sidecar_enabled'] === true
                    && isset($context['disk_file_sidecar_exists']) && $context['disk_file_sidecar_exists'] === false) {
                    $context = array_merge($context, $this->acmsIdIncrementService->formAcmsIdContext(0));
                }
                $context['disk_node_view_template'] = 'vault/disk_nodes/_file.html.twig';
                $context['disk_node_parent_path'] = $this->parentDiskPath($nodePath);
                $contentTypeLabel = '';
                if (isset($context['disk_file_content_type_id']) && is_string($context['disk_file_content_type_id'])) {
                    $contentTypeLabel = trim($context['disk_file_content_type_id']);
                }
                if ($contentTypeLabel !== '') {
                    $context['disk_node_type_id'] = $contentTypeLabel;
                }
            }
        }

        $context = $this->applyMaterialsListingHidesStorageSlots($context);

        $action = $view['action'];
        if ($action !== '' && method_exists($this, $action)) {
            return $this->$action($context);
        }

        return $this->render('vault/disk_node.html.twig', $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function showDiskNodeTopicArea(array $context): Response
    {
        return $this->renderDiskNodeView($context);
    }

    /**
     * @param array<string, mixed> $context
     */
    protected function renderDiskNodeView(array $context): Response
    {
        $template = 'vault/disk_nodes/_default.html.twig';
        if (isset($context['disk_node_view_template']) && is_string($context['disk_node_view_template'])) {
            $template = $context['disk_node_view_template'];
        }

        return $this->render('vault/disk_node.html.twig', array_merge($context, [
            'disk_node_view_template' => $template,
        ]));
    }

    /**
     * @param array<string, mixed> $vault
     * @param array{node_disk_path: string, slot_disk_path: string, slot_folder: string, slot: array<string, mixed>} $missingSlot
     */
    private function renderDiskSlotMissing(array $vault, array $missingSlot): Response
    {
        $vault['initials'] = $this->vaultService->initialsFromName($vault['name']);

        $nodeDiskPath = $missingSlot['node_disk_path'];
        $slotDiskPath = $missingSlot['slot_disk_path'];
        $slot = $missingSlot['slot'];

        $hubFamily = $this->vaultViewAssembler->resolveHubFamilyForDiskPath($nodeDiskPath, $vault['slug']);
        $nodeLabel = $nodeDiskPath;
        $ownerNode = $this->vaultNodeScanner->readDiskNode($vault['slug'], $nodeDiskPath);
        if ($ownerNode !== null) {
            $nodeLabel = $this->resolveNodeLabel($nodeDiskPath, $ownerNode['properties']);
        }

        $slotName = $slotDiskPath;
        if (isset($slot['name']) && is_string($slot['name'])) {
            $slotName = $slot['name'];
        }

        $csrfId = 'disk_slot_create_' . md5($slotDiskPath);

        return $this->render('vault/disk_slot_missing.html.twig', array_merge(
            $this->vaultViewAssembler->buildViewContext($vault, $nodeDiskPath),
            [
                'disk_slot_path' => $slotDiskPath,
                'disk_slot_name' => $slotName,
                'disk_slot_meta' => $slot,
                'disk_slot_csrf_id' => $csrfId,
                'disk_node_path' => $nodeDiskPath,
                'active_disk_node_path' => $slotDiskPath,
                'active_hub_path' => '',
                'active_hub_family' => $hubFamily,
                'active_hub_family_page' => false,
                'active_module_slug' => '',
                'vault_breadcrumbs' => $this->vaultBreadcrumbBuilder->buildForDiskFolder(
                    $vault,
                    $slotDiskPath,
                    $nodeDiskPath,
                    $nodeLabel,
                    $hubFamily
                ),
                'vault_toolbar' => $this->vaultBreadcrumbBuilder->buildToolbarForDiskNode($vault, $slotDiskPath),
            ]
        ));
    }

    /**
     * @param array<string, mixed> $vault
     * @param array<string, mixed> $folderListing
     */
    private function renderDiskFolder(array $vault, string $folderDiskPath, array $folderListing): Response
    {
        $vault['initials'] = $this->vaultService->initialsFromName($vault['name']);

        $split = VaultNodeStorage::splitFolderDiskPath($folderDiskPath);
        $nodeDiskPath = $split['node_disk_path'];

        $nodeLabel = $folderDiskPath;
        $hubFamily = $this->vaultViewAssembler->resolveHubFamilyForDiskPath($nodeDiskPath, $vault['slug']);

        $slotPartition = [
            'disk_node_storage_slots' => [],
            'disk_node_single_file_slots' => [],
        ];
        $ownerNode = null;
        if ($nodeDiskPath !== '') {
            $ownerNode = $this->vaultNodeScanner->readDiskNode($vault['slug'], $nodeDiskPath);
            if ($ownerNode !== null) {
                $nodeLabel = $this->resolveNodeLabel($nodeDiskPath, $ownerNode['properties']);
                $ownerTypeId = $this->acmsManifestPropertyBridge->stringProperty($ownerNode['properties'], 'acms-type');
                if ($ownerTypeId !== '') {
                    $canonicalTypeId = $this->typeSchemaRegistry->normalizeTypeId($ownerTypeId);
                    if ($canonicalTypeId === '') {
                        $canonicalTypeId = $ownerTypeId;
                    }
                    $splitFolder = VaultNodeStorage::splitFolderDiskPath($folderDiskPath);
                    if ($splitFolder['folder_suffix'] !== '') {
                        $slotPartition = $this->partitionDiskNodeStorageSlots(
                            $vault['slug'],
                            $nodeDiskPath,
                            $canonicalTypeId
                        );
                    }
                }
            }
        } elseif ($folderDiskPath === '') {
            $nodeLabel = 'Корень';
        }

        $folderLabel = $folderListing['label'];
        if (!is_string($folderLabel) || $folderLabel === '') {
            $folderLabel = $folderDiskPath;
        }

        $listingView = $this->buildFolderListingViewData($vault, $folderDiskPath, $folderListing);
        if (is_string($folderLabel) && $folderLabel !== '') {
            $listingView['disk_folder_listing_title'] = $folderLabel;
        }

        $folderView = $this->contentFileViewResolver->resolvePlainDirectory($vault['slug']);
        $neighborNavContext = $this->vaultDiskNeighborNavService->buildViewContext($vault['slug'], $folderDiskPath);

        $plainFolderDiskNode = [
            'properties' => [],
            'body' => '',
            'manifest_file' => '',
            'disk_path' => $folderDiskPath,
        ];
        $recordEnvelopeCommentsContext = $this->vaultRecordEnvelopeCommentService->buildViewContext(
            $vault['slug'],
            $folderDiskPath,
            $plainFolderDiskNode
        );
        if (isset($recordEnvelopeCommentsContext['record_envelope_comments_enabled'])
            && $recordEnvelopeCommentsContext['record_envelope_comments_enabled'] === true) {
            $recordEnvelopeCommentsContext['record_envelope_comments_csrf_id'] = $this->recordEnvelopeCommentCsrfId($folderDiskPath);
        }

        $canCreateCategoryManifest = $this->vaultNodeScanner->isPlainDirectoryWithoutManifest(
            $vault['slug'],
            $folderDiskPath
        );
        $categoryManifestCsrfId = '';
        if ($canCreateCategoryManifest) {
            $categoryManifestCsrfId = $this->folderCategoryManifestCsrfId($folderDiskPath);
        }

        $createParentContextPath = $nodeDiskPath;
        if ($createParentContextPath === '') {
            $createParentContextPath = $folderDiskPath;
        }

        return $this->render('vault/disk_folder.html.twig', array_merge(
            $this->vaultViewAssembler->buildViewContext($vault, $createParentContextPath),
            $slotPartition,
            $listingView,
            [
                'disk_folder_label' => $folderLabel,
                'disk_folder_content_type_id' => $folderView['content_type_id'],
                'disk_folder_mime' => $folderView['mime'],
                'disk_folder_view_template' => $folderView['template'],
                'disk_folder_view_mode' => $folderView['mode'],
                'disk_folder_can_create_category_manifest' => $canCreateCategoryManifest,
                'disk_folder_category_manifest_csrf_id' => $categoryManifestCsrfId,
                'disk_folder_listing_enabled' => true,
                'disk_node_storage_slots_visible' => $this->resolveDiskNodeStorageSlotsVisible($vault['slug'], $folderDiskPath, $ownerNode),
                'disk_node_path' => $nodeDiskPath,
                'active_disk_node_path' => $folderDiskPath,
                'active_hub_path' => '',
                'active_hub_family' => $hubFamily,
                'active_hub_family_page' => false,
                'active_module_slug' => '',
                'vault_breadcrumbs' => $this->vaultBreadcrumbBuilder->buildForDiskFolder(
                    $vault,
                    $folderDiskPath,
                    $nodeDiskPath,
                    $nodeLabel,
                    $hubFamily
                ),
                'vault_toolbar' => $this->vaultBreadcrumbBuilder->buildToolbarForDiskNode($vault, $folderDiskPath),
            ],
            $neighborNavContext,
            $recordEnvelopeCommentsContext,
            $this->acmsIdIncrementService->formAcmsIdContext(0)
        ));
    }

    /**
     * @return array{disk_path: string, type_id: string}
     */
    private function resolveStorageSlotOwner(string $vaultSlug, string $diskPath, string $fallbackTypeId): array
    {
        $split = VaultNodeStorage::splitFolderDiskPath($diskPath);
        if ($split['folder_suffix'] === '') {
            return [
                'disk_path' => $diskPath,
                'type_id' => $fallbackTypeId,
            ];
        }

        $ownerPath = $split['node_disk_path'];
        if ($ownerPath === '') {
            return [
                'disk_path' => $diskPath,
                'type_id' => $fallbackTypeId,
            ];
        }

        $ownerTypeId = $fallbackTypeId;
        $ownerNode = $this->vaultNodeScanner->readDiskNode($vaultSlug, $ownerPath);
        if ($ownerNode !== null && isset($ownerNode['properties']) && is_array($ownerNode['properties'])) {
            $typeId = $this->acmsManifestPropertyBridge->stringProperty($ownerNode['properties'], 'acms-type');
            if ($typeId !== '') {
                $canonical = $this->typeSchemaRegistry->normalizeTypeId($typeId);
                if ($canonical !== '') {
                    $ownerTypeId = $canonical;
                } else {
                    $ownerTypeId = $typeId;
                }
            }
        }

        return [
            'disk_path' => $ownerPath,
            'type_id' => $ownerTypeId,
        ];
    }

    /**
     * @return array{disk_node_storage_slots: list<array<string, mixed>>, disk_node_single_file_slots: list<array<string, mixed>>}
     */
    private function partitionDiskNodeStorageSlots(string $vaultSlug, string $diskPath, string $typeId): array
    {
        $all = $this->typeSchemaRegistry->listStorageSlotsForNodeType($typeId, $vaultSlug);
        $folderSlots = [];
        $singleFileSlots = [];
        $folderSlotDiskPaths = [];

        foreach ($all as $slot) {
            $isSingle = false;
            if (isset($slot['single_file']) && $slot['single_file'] === true) {
                $isSingle = true;
            }

            if ($isSingle) {
                $relativePath = '';
                if (isset($slot['relative_path']) && is_string($slot['relative_path'])) {
                    $relativePath = $slot['relative_path'];
                }
                $content = $this->vaultNodeScanner->readFileRelativeToDiskNode($vaultSlug, $diskPath, $relativePath);
                $slot['content'] = '';
                $slot['file_exists'] = false;
                if ($content !== null) {
                    $slot['content'] = $content;
                    $slot['file_exists'] = true;
                }
                $fileDiskPath = $diskPath;
                if ($relativePath !== '') {
                    if ($fileDiskPath !== '') {
                        $fileDiskPath = $fileDiskPath . '/' . $relativePath;
                    } else {
                        $fileDiskPath = $relativePath;
                    }
                }
                $slot['file_disk_path'] = $fileDiskPath;
                $slot['create_csrf_id'] = 'disk_single_file_create_' . md5($fileDiskPath);
                $singleFileSlots[] = $slot;
            } else {
                $relativeDir = '';
                if (isset($slot['display_path']) && is_string($slot['display_path'])) {
                    $relativeDir = rtrim($slot['display_path'], '/');
                }
                $slotDiskPath = $diskPath;
                if ($slotDiskPath !== '') {
                    $slotDiskPath = $slotDiskPath . '/' . $relativeDir;
                } else {
                    $slotDiskPath = $relativeDir;
                }
                $slotAbsolute = $this->vaultNodeScanner->resolveAbsoluteDiskPath($vaultSlug, $slotDiskPath);
                $slot['exists_on_disk'] = $this->vaultNodeScanner->storageSlotManifestExists($vaultSlug, $slotDiskPath);
                $slot['slot_dir_without_manifest'] = $slotAbsolute !== null && !$slot['exists_on_disk'];
                $slot['slot_disk_path'] = $slotDiskPath;
                $slot['create_csrf_id'] = 'disk_slot_create_' . md5($slotDiskPath);
                $slotNorm = trim(str_replace('\\', '/', $slotDiskPath), '/');
                $scanSubtreeForCount = true;
                if (isset($slot['disk_listing_max_depth']) && is_int($slot['disk_listing_max_depth'])) {
                    if ($slot['disk_listing_max_depth'] === 0) {
                        $scanSubtreeForCount = false;
                    }
                }
                if ($scanSubtreeForCount && $slotNorm !== '') {
                    $folderSlotDiskPaths[] = $slotNorm;
                }
                $folderSlots[] = $slot;
            }
        }

        $slotFileCounts = [];
        if (count($folderSlotDiskPaths) > 0) {
            $slotFileCounts = $this->vaultNodeScanner->countFilesInStorageSlotSubtreesByDiskPath(
                $vaultSlug,
                $diskPath,
                $folderSlotDiskPaths
            );
        }

        foreach ($folderSlots as $index => $slot) {
            $slotNorm = '';
            if (isset($slot['slot_disk_path']) && is_string($slot['slot_disk_path'])) {
                $slotNorm = trim(str_replace('\\', '/', $slot['slot_disk_path']), '/');
            }
            $entryCount = 0;
            $shallowListing = false;
            if (isset($slot['disk_listing_max_depth']) && is_int($slot['disk_listing_max_depth'])) {
                if ($slot['disk_listing_max_depth'] === 0) {
                    $shallowListing = true;
                }
            }
            if ($shallowListing && $slotNorm !== '') {
                $directListing = $this->vaultNodeScanner->readDiskDirectoryListing($vaultSlug, $slotNorm);
                if ($directListing !== null && isset($directListing['entries']) && is_array($directListing['entries'])) {
                    $entryCount = count($directListing['entries']);
                }
            } elseif ($slotNorm !== '' && isset($slotFileCounts[$slotNorm])) {
                $entryCount = $slotFileCounts[$slotNorm];
            }
            $folderSlots[$index]['entry_count'] = $entryCount;
        }

        return [
            'disk_node_storage_slots' => $folderSlots,
            'disk_node_single_file_slots' => $singleFileSlots,
        ];
    }

    /**
     * @param array<string, mixed> $properties
     */
    /**
     * @param array<string, mixed> $diskNode
     */
    private function resolveDiskNodeCategoryFieldVisible(string $editMode, string $typeId, array $diskNode): bool
    {
        if (!$this->typeSchemaRegistry->supportsAcmsCategoryProperty($typeId)) {
            return false;
        }

        if ($editMode === VaultDiskNodeEditService::MODE_NODE_MANIFEST) {
            return true;
        }

        if ($editMode !== VaultDiskNodeEditService::MODE_MARKDOWN) {
            return false;
        }

        if (isset($diskNode['had_yaml_frontmatter']) && $diskNode['had_yaml_frontmatter'] === false) {
            return false;
        }

        $properties = [];
        if (isset($diskNode['properties']) && is_array($diskNode['properties'])) {
            $properties = $diskNode['properties'];
        }

        return count($properties) > 0;
    }

    private function resolveDiskNodeTypeLabel(string $typeId, string $vaultSlug): string
    {
        $typeId = trim($typeId);
        if ($typeId === '') {
            return '';
        }

        $def = $this->typeSchemaRegistry->resolveType($typeId, $vaultSlug);
        if (is_array($def) && isset($def['name']) && is_string($def['name'])) {
            $name = trim($def['name']);
            if ($name !== '') {
                return $name;
            }
        }

        return $this->typeSchemaRegistry->publicTypeId($typeId);
    }

    /**
     * @return array{disk_node_section_type_editable: bool, disk_node_section_type_groups: list<array<string, mixed>>}
     */
    private function buildDiskNodeSectionTypeEditContext(string $typeId, string $vaultSlug): array
    {
        if (!$this->typeSchemaRegistry->isVaultSectionManifestType($typeId)) {
            return [
                'disk_node_section_type_editable' => false,
                'disk_node_section_type_groups' => [],
            ];
        }

        $groups = $this->typeSchemaRegistry->listCreateWizardTypeGroups($vaultSlug);
        $typeCount = 0;
        foreach ($groups as $group) {
            if (!isset($group['types']) || !is_array($group['types'])) {
                continue;
            }
            $typeCount = $typeCount + count($group['types']);
        }

        $editable = false;
        if ($typeCount > 1) {
            $editable = true;
        }

        return [
            'disk_node_section_type_editable' => $editable,
            'disk_node_section_type_groups' => $groups,
        ];
    }

    private function isAllowedDiskNodeSectionTypeChoice(string $currentTypeId, string $postedPublicId, string $vaultSlug): bool
    {
        $postedPublicId = trim($postedPublicId);
        if ($postedPublicId === '') {
            return false;
        }
        if (!$this->typeSchemaRegistry->isVaultSectionManifestType($currentTypeId)) {
            return false;
        }

        $allowed = $this->typeSchemaRegistry->listCreateWizardSectionPublicTypeIds($vaultSlug);
        foreach ($allowed as $publicId) {
            if ($publicId === $postedPublicId) {
                return true;
            }
        }

        return false;
    }

    private function resolveNodeLabel(string $nodePath, array $properties): string
    {
        $nodeLabel = $nodePath;
        if ($nodePath === '') {
            $nodeLabel = 'Корень';
        }
        $acmsName = $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-name');
        if ($acmsName !== '') {
            $nodeLabel = $acmsName;
        } elseif (isset($properties['name']) && is_string($properties['name']) && $properties['name'] !== '') {
            $nodeLabel = $properties['name'];
        }

        return $nodeLabel;
    }

    private function stripEditSuffix(string $nodePath): string
    {
        $suffix = '~edit';
        if (!str_ends_with($nodePath, $suffix)) {
            throw $this->createNotFoundException('Узел не найден.');
        }

        $diskPath = substr($nodePath, 0, -strlen($suffix));
        return trim(str_replace('\\', '/', $diskPath), '/');
    }

    private function stripViewSuffix(string $nodePath): string
    {
        $suffix = '~view';
        if (!str_ends_with($nodePath, $suffix)) {
            throw $this->createNotFoundException('Файл не найден.');
        }

        $diskPath = substr($nodePath, 0, -strlen($suffix));
        return trim(str_replace('\\', '/', $diskPath), '/');
    }

    /**
     * @return array{record_path: string, filename: string}|null
     */
    private function parseAttachmentViewNodePath(string $nodePath): ?array
    {
        $nodePath = trim(str_replace('\\', '/', $nodePath), '/');
        $marker = '~attachment-view~';
        $markerPos = strrpos($nodePath, $marker);
        if ($markerPos === false) {
            return null;
        }

        $recordPath = trim(substr($nodePath, 0, $markerPos), '/');
        $filename = substr($nodePath, $markerPos + strlen($marker));
        if ($recordPath === '' || $filename === '') {
            return null;
        }
        if (!$this->vaultRecordAttachmentStorage->isValidBasename($filename)) {
            return null;
        }

        return [
            'record_path' => $recordPath,
            'filename' => $filename,
        ];
    }

    private function stripCreateSlotSuffix(string $nodePath): string
    {
        $suffix = '~create-slot';
        if (!str_ends_with($nodePath, $suffix)) {
            throw $this->createNotFoundException('Слот не найден.');
        }

        $diskPath = substr($nodePath, 0, -strlen($suffix));
        return trim(str_replace('\\', '/', $diskPath), '/');
    }

    private function stripCreateSingleFileSuffix(string $nodePath): string
    {
        $suffix = '~create-single-file';
        if (!str_ends_with($nodePath, $suffix)) {
            throw $this->createNotFoundException('Файл не найден.');
        }

        $diskPath = substr($nodePath, 0, -strlen($suffix));
        return trim(str_replace('\\', '/', $diskPath), '/');
    }

    private function stripBuildSlotIndexSuffix(string $nodePath): string
    {
        $suffix = '~build-slot-index';
        if (!str_ends_with($nodePath, $suffix)) {
            throw $this->createNotFoundException('Узел не найден.');
        }

        $diskPath = substr($nodePath, 0, -strlen($suffix));

        return trim(str_replace('\\', '/', $diskPath), '/');
    }

    /**
     * @param array{disk_node_storage_slots: list<array<string, mixed>>, disk_node_single_file_slots: list<array<string, mixed>>} $slotPartition
     *
     * @return array{disk_node_slot_index_enabled: bool, disk_node_slot_index_exists: bool, disk_node_slot_index_path: string, disk_node_slot_index_view_path: string, disk_node_slot_index_build_csrf_id: string}
     */
    /**
     * @param array{disk_node_storage_slots: list<array<string, mixed>>, disk_node_single_file_slots: list<array<string, mixed>>} $slotPartition
     *
     * @return array{disk_node_outside_slot_entries: list<array{relative_path: string, name: string, is_dir: bool}>, disk_node_slot_check_enabled: bool}
     */
    private function buildDiskNodeOutsideSlotsContext(
        string $vaultSlug,
        string $nodeDiskPath,
        string $ownerTypeId,
        array $slotPartition
    ): array {
        $folderSlots = $slotPartition['disk_node_storage_slots'];
        $singleSlots = $slotPartition['disk_node_single_file_slots'];
        $hasSlots = false;
        if (count($folderSlots) > 0 || count($singleSlots) > 0) {
            $hasSlots = true;
        }

        $ownerCanonical = $this->typeSchemaRegistry->normalizeTypeId($ownerTypeId);
        if ($ownerCanonical === '') {
            $ownerCanonical = trim($ownerTypeId);
        }
        $isVaultRootOwner = $ownerCanonical === 'sections/root/vault';

        $outsideTitle = 'Файлы вне мест хранения (слотов)';
        if ($isVaultRootOwner) {
            $outsideTitle = 'Файлы вне мест хабов';
        }

        $entries = [];
        if ($hasSlots) {
            if ($isVaultRootOwner) {
                $hubFolders = [];
                foreach ($this->typeSchemaRegistry->listHubTreeGroups($vaultSlug) as $group) {
                    if (!is_array($group)) {
                        continue;
                    }
                    $folder = '';
                    if (isset($group['folder']) && is_string($group['folder'])) {
                        $folder = trim($group['folder'], '/');
                    }
                    if ($folder !== '') {
                        $hubFolders[] = $folder;
                    }
                }
                $entries = $this->vaultNodeScanner->findEntriesOutsideHubsAtVaultRoot(
                    $vaultSlug,
                    $hubFolders,
                    $folderSlots,
                    $singleSlots
                );
            } elseif ($nodeDiskPath !== '') {
                $entries = $this->vaultNodeScanner->findEntriesOutsideStorageSlots(
                    $vaultSlug,
                    $nodeDiskPath,
                    $folderSlots,
                    $singleSlots
                );
                if ($this->typeSchemaRegistry->sectionAllowsSectionChildren($ownerTypeId, $vaultSlug)) {
                    $entries = $this->vaultNodeScanner->filterOutsideSlotEntriesExcludingHubSectionChildren(
                        $vaultSlug,
                        $nodeDiskPath,
                        $entries
                    );
                }
            }
        }

        $dirs = [];
        $files = [];
        foreach ($entries as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $isDir = false;
            if (isset($entry['is_dir']) && $entry['is_dir'] === true) {
                $isDir = true;
            }
            if ($isDir) {
                $dirs[] = $entry;
            } else {
                $files[] = $entry;
            }
        }

        return [
            'disk_node_outside_slot_entries' => $entries,
            'disk_node_outside_slot_dirs' => $dirs,
            'disk_node_outside_slot_files' => $files,
            'disk_node_slot_check_enabled' => $hasSlots,
            'disk_node_outside_slots_title' => $outsideTitle,
        ];
    }

    private function buildSlotIndexViewContext(
        string $vaultSlug,
        string $nodeDiskPath,
        string $typeId,
        array $slotPartition
    ): array {
        $folderCount = count($slotPartition['disk_node_storage_slots']);
        $singleCount = count($slotPartition['disk_node_single_file_slots']);
        $enabled = false;
        if ($folderCount > 0 || $singleCount > 0) {
            $enabled = true;
        }

        $indexExists = false;
        if ($enabled) {
            $indexExists = $this->vaultSlotTocIndexBuilder->indexExists($vaultSlug, $nodeDiskPath);
        }

        $indexPath = VaultSlotTocIndexBuilder::INDEX_RELATIVE_PATH;
        $indexViewPath = $indexPath;
        if ($nodeDiskPath !== '') {
            $indexViewPath = $nodeDiskPath . '/' . $indexPath;
        }

        $csrfId = 'disk_slot_index_build_' . md5($nodeDiskPath);

        return [
            'disk_node_slot_index_enabled' => $enabled,
            'disk_node_slot_index_exists' => $indexExists,
            'disk_node_slot_index_path' => $indexPath,
            'disk_node_slot_index_view_path' => $indexViewPath,
            'disk_node_slot_index_build_csrf_id' => $csrfId,
        ];
    }

    private function stripActionSuffix(string $nodePath, string $suffix): string
    {
        if (!str_ends_with($nodePath, $suffix)) {
            throw $this->createNotFoundException('Папка не найдена.');
        }

        $diskPath = substr($nodePath, 0, -strlen($suffix));

        return trim(str_replace('\\', '/', $diskPath), '/');
    }

    private function resolvePostedAcmsStatus(Request $request, string $vaultSlug, string $fieldName = 'acms_status'): string
    {
        $status = trim($request->request->getString($fieldName));
        if ($status === '') {
            return '';
        }

        foreach ($this->typeSchemaRegistry->listAcmsStatusChoices($vaultSlug) as $row) {
            if (!is_array($row)) {
                continue;
            }
            if (!isset($row['key']) || !is_string($row['key'])) {
                continue;
            }
            if ($row['key'] === $status) {
                return $status;
            }
        }

        return '';
    }

    private function resolvePostedAcmsCategory(Request $request, string $vaultSlug, string $fieldName = 'acms_category'): string
    {
        $category = trim($request->request->getString($fieldName));
        if ($category === '') {
            return '';
        }

        if (!$this->vaultCategoriesCsvReader->isKnownCategorySlug($vaultSlug, $category)) {
            return '';
        }

        return $category;
    }

    private function slotFolderCsrfId(string $folderDiskPath): string
    {
        return 'disk_folder_slot_' . md5($folderDiskPath);
    }

    private function recordEnvelopeCommentCsrfId(string $diskNodePath): string
    {
        return 'record_envelope_comment_' . md5($diskNodePath);
    }

    private function envelopeAttachmentUploadCsrfId(string $diskNodePath): string
    {
        return 'record_envelope_attachment_upload_' . md5($diskNodePath);
    }

    private function folderCategoryManifestCsrfId(string $folderDiskPath): string
    {
        return 'disk_folder_category_manifest_' . md5($folderDiskPath);
    }

    private function fileRecordSidecarCsrfId(string $fileDiskPath): string
    {
        return VaultRecordSidecarPaths::recordSidecarCreateCsrfTokenId($fileDiskPath);
    }

    private function fileRecordMaterialsCsrfId(string $fileDiskPath): string
    {
        return 'disk_file_record_materials_' . md5($fileDiskPath);
    }

    /**
     * @param list<array<string, mixed>> $folderSlots
     *
     * @return array{disk_node_default_slot_listings: list<array<string, mixed>>}
     */
    private function buildDefaultOpenSlotListingsContext(
        array $vault,
        string $nodeDiskPath,
        string $sectionOwnerDiskPath,
        string $typeId,
        array $folderSlots
    ): array {
        $nodeNorm = trim(str_replace('\\', '/', $nodeDiskPath), '/');
        $ownerNorm = trim(str_replace('\\', '/', $sectionOwnerDiskPath), '/');
        if ($nodeNorm !== $ownerNorm) {
            return [
                'disk_node_default_slot_listings' => [],
            ];
        }

        $vaultSlug = '';
        if (isset($vault['slug']) && is_string($vault['slug'])) {
            $vaultSlug = $vault['slug'];
        }
        if ($vaultSlug === '') {
            return [
                'disk_node_default_slot_listings' => [],
            ];
        }

        $requestedFolders = $this->typeSchemaRegistry->listDiskDefaultOpenSlotListings($typeId, $vaultSlug);
        if (count($requestedFolders) === 0) {
            return [
                'disk_node_default_slot_listings' => [],
            ];
        }

        $listings = [];
        foreach ($requestedFolders as $listingKey) {
            $slot = $this->findStorageSlotForDefaultListingKey($folderSlots, $listingKey);
            if ($slot === null) {
                continue;
            }
            $isSingle = false;
            if (isset($slot['single_file']) && $slot['single_file'] === true) {
                $isSingle = true;
            }
            if ($isSingle) {
                continue;
            }

            $resolvedListing = $this->resolveDefaultOpenSlotListingTree($vaultSlug, $ownerNorm, $slot);
            if ($resolvedListing === null) {
                continue;
            }
            $slotDiskPath = $resolvedListing['slot_disk_path'];
            $tree = $resolvedListing['tree'];

            $listingView = $this->buildFolderListingViewData($vault, $slotDiskPath, $tree);
            $listingView = array_merge($listingView, $this->acmsIdIncrementService->formAcmsIdContext(0));
            $listingView['disk_folder_listing_enabled'] = true;
            $listingView['disk_folder_listing_title'] = $listingKey;
            if (isset($slot['name']) && is_string($slot['name']) && trim($slot['name']) !== '') {
                $listingView['disk_folder_listing_title'] = trim($slot['name']);
            }
            $displayPath = $listingKey . '/';
            if (isset($slot['display_path']) && is_string($slot['display_path']) && trim($slot['display_path']) !== '') {
                $displayPath = trim($slot['display_path']);
                if (!str_ends_with($displayPath, '/')) {
                    $displayPath = $displayPath . '/';
                }
            }
            $listingView['disk_folder_listing_display_path'] = $displayPath;
            if (isset($slot['icon']) && is_string($slot['icon']) && trim($slot['icon']) !== '') {
                $listingView['disk_folder_listing_icon'] = trim($slot['icon']);
            }
            $listings[] = $listingView;
        }

        return [
            'disk_node_default_slot_listings' => $listings,
        ];
    }

    /**
     * @param list<array<string, mixed>> $folderSlots
     *
     * @return array<string, mixed>|null
     */
    private function findStorageSlotForDefaultListingKey(array $folderSlots, string $listingKey): ?array
    {
        $listingKey = trim($listingKey);
        if ($listingKey === '') {
            return null;
        }

        foreach ($folderSlots as $slot) {
            if (!is_array($slot)) {
                continue;
            }
            $folder = '';
            if (isset($slot['folder']) && is_string($slot['folder'])) {
                $folder = trim($slot['folder']);
            }
            if ($folder !== '' && $folder === $listingKey) {
                return $slot;
            }

            $relative = '';
            if (isset($slot['relative_path']) && is_string($slot['relative_path'])) {
                $relative = trim(str_replace('\\', '/', $slot['relative_path']), '/');
            }
            if ($relative !== '' && $relative === $listingKey) {
                return $slot;
            }
            if ($folder === 'flexible') {
                if ($listingKey === VaultNodeStorage::FLEX_DIR_NAME) {
                    return $slot;
                }
                if ($listingKey === VaultNodeStorage::LEGACY_FLEX_DIR_NAME) {
                    return $slot;
                }
            }
            if ($listingKey === 'flexible') {
                if ($relative === VaultNodeStorage::FLEX_DIR_NAME) {
                    return $slot;
                }
                if ($relative === VaultNodeStorage::LEGACY_FLEX_DIR_NAME) {
                    return $slot;
                }
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $slot
     *
     * @return array{slot_disk_path: string, tree: array<string, mixed>}|null
     */
    private function resolveDefaultOpenSlotListingTree(
        string $vaultSlug,
        string $sectionOwnerDiskPath,
        array $slot
    ): ?array {
        $slotDiskPath = '';
        if (isset($slot['slot_disk_path']) && is_string($slot['slot_disk_path'])) {
            $slotDiskPath = trim(str_replace('\\', '/', $slot['slot_disk_path']), '/');
        }
        if ($slotDiskPath === '') {
            return null;
        }

        $maxDepth = VaultNodeScanner::DISK_LISTING_TREE_MAX_DEPTH_DEFAULT;
        if (isset($slot['disk_listing_max_depth']) && is_int($slot['disk_listing_max_depth'])) {
            $maxDepth = $slot['disk_listing_max_depth'];
        }

        $tree = $this->vaultNodeScanner->readDiskDirectoryListingTree($vaultSlug, $slotDiskPath, $maxDepth);
        if ($tree !== null) {
            return [
                'slot_disk_path' => $slotDiskPath,
                'tree' => $tree,
            ];
        }

        $slotFolder = '';
        if (isset($slot['folder']) && is_string($slot['folder'])) {
            $slotFolder = trim($slot['folder']);
        }
        if ($slotFolder === 'flexible') {
            $legacyCandidates = [];
            if ($sectionOwnerDiskPath !== '') {
                $legacyCandidates[] = $sectionOwnerDiskPath . '/' . VaultNodeStorage::LEGACY_FLEX_DIR_NAME;
                $storageIndex = 0;
                $storageNames = VaultNodeStorage::storageContainerDirNamesNewestFirst();
                for ($storageIndex = 0; $storageIndex < count($storageNames); $storageIndex = $storageIndex + 1) {
                    $legacyCandidates[] = $sectionOwnerDiskPath . '/' . $storageNames[$storageIndex];
                }
            } else {
                $legacyCandidates[] = VaultNodeStorage::LEGACY_FLEX_DIR_NAME;
                $storageIndex = 0;
                $storageNames = VaultNodeStorage::storageContainerDirNamesNewestFirst();
                for ($storageIndex = 0; $storageIndex < count($storageNames); $storageIndex = $storageIndex + 1) {
                    $legacyCandidates[] = $storageNames[$storageIndex];
                }
            }
            $c = 0;
            for ($c = 0; $c < count($legacyCandidates); $c = $c + 1) {
                $legacyPath = $legacyCandidates[$c];
                $legacyTree = $this->vaultNodeScanner->readDiskDirectoryListingTree($vaultSlug, $legacyPath, $maxDepth);
                if ($legacyTree !== null) {
                    return [
                        'slot_disk_path' => $legacyPath,
                        'tree' => $legacyTree,
                    ];
                }
            }
        }

        return [
            'slot_disk_path' => $slotDiskPath,
            'tree' => $this->buildEmptyFolderListingStub($slotDiskPath),
        ];
    }

    /**
     * @return array{parent_disk_path: string, entries: list<array<string, mixed>>}
     */
    /**
     * @param array<string, mixed> $vault
     *
     * @return array<string, mixed>|null
     */
    private function readDiskDirectoryListingTreeForFolderPath(array $vault, string $folderDiskPath): ?array
    {
        $vaultSlug = '';
        if (isset($vault['slug']) && is_string($vault['slug'])) {
            $vaultSlug = trim($vault['slug']);
        }
        if ($vaultSlug === '') {
            return null;
        }

        $folderDiskPath = trim(str_replace('\\', '/', $folderDiskPath), '/');
        $maxDepth = VaultNodeScanner::DISK_LISTING_TREE_MAX_DEPTH_DEFAULT;

        $split = VaultNodeStorage::splitFolderDiskPath($folderDiskPath);
        $folderSuffix = $split['folder_suffix'];
        $nodeDiskPath = $split['node_disk_path'];
        if ($folderSuffix !== '' && $nodeDiskPath !== '') {
            $ownerNode = $this->vaultNodeScanner->readDiskNode($vaultSlug, $nodeDiskPath);
            if ($ownerNode !== null) {
                $typeId = $this->acmsManifestPropertyBridge->stringProperty($ownerNode['properties'], 'acms-type');
                if ($typeId !== '') {
                    $maxDepth = $this->typeSchemaRegistry->resolveDiskListingMaxDepthForFolderSuffix(
                        $typeId,
                        $vaultSlug,
                        $folderSuffix
                    );
                }
            }
        }

        return $this->vaultNodeScanner->readDiskDirectoryListingTree($vaultSlug, $folderDiskPath, $maxDepth);
    }

    /**
     * @return array{parent_disk_path: string, entries: list<array<string, mixed>>}
     */
    private function buildEmptyFolderListingStub(string $folderDiskPath): array
    {
        $folderDiskPath = trim(str_replace('\\', '/', $folderDiskPath), '/');
        $parentDiskPath = '';
        if ($folderDiskPath !== '' && str_contains($folderDiskPath, '/')) {
            $parentDiskPath = substr($folderDiskPath, 0, strrpos($folderDiskPath, '/'));
        }

        return [
            'parent_disk_path' => $parentDiskPath,
            'entries' => [],
        ];
    }

    /**
     * @param array<string, mixed> $vault
     *
     * @return array{disk_node_section_children_enabled: bool, disk_node_section_children: list<array<string, mixed>>}
     */
    private function buildDiskNodeSectionChildrenContext(
        array $vault,
        string $nodeDiskPath,
        string $sectionOwnerDiskPath,
        string $ownerTypeId
    ): array {
        $disabled = [
            'disk_node_section_children_enabled' => false,
            'disk_node_section_children' => [],
            'disk_node_section_children_title' => 'Разделы внутри',
        ];

        $vaultSlug = '';
        if (isset($vault['slug']) && is_string($vault['slug'])) {
            $vaultSlug = trim($vault['slug']);
        }
        if ($vaultSlug === '') {
            return $disabled;
        }

        $ownerCanonical = $this->typeSchemaRegistry->normalizeTypeId($ownerTypeId);
        if ($ownerCanonical === '') {
            $ownerCanonical = trim($ownerTypeId);
        }
        $isVaultRootManifest = $ownerCanonical === 'sections/root/vault';

        if (!$this->typeSchemaRegistry->sectionAllowsSectionChildren($ownerTypeId, $vaultSlug) && !$isVaultRootManifest) {
            return $disabled;
        }

        $nodeNorm = trim(str_replace('\\', '/', $nodeDiskPath), '/');
        $ownerNorm = trim(str_replace('\\', '/', $sectionOwnerDiskPath), '/');
        if (!$isVaultRootManifest && $nodeNorm !== $ownerNorm) {
            return $disabled;
        }
        if ($isVaultRootManifest && $nodeNorm !== $ownerNorm) {
            return $disabled;
        }

        $items = [];
        if ($isVaultRootManifest) {
            $items = $this->vaultNodeScanner->listNodeFilesInHubFolder($vaultSlug, '');
        } else {
            $items = $this->vaultNodeScanner->listDirectChildHubSectionItems($vaultSlug, $ownerNorm);
        }

        return [
            'disk_node_section_children_enabled' => true,
            'disk_node_section_children' => $items,
            'disk_node_section_children_title' => $isVaultRootManifest ? 'Секции' : 'Разделы внутри',
        ];
    }

    private function resolveCategoryFolderListingContext(array $vault, string $diskPath): array
    {
        $split = VaultNodeStorage::splitFolderDiskPath($diskPath);
        if ($split['folder_suffix'] === '') {
            return [
                'disk_folder_listing_enabled' => false,
            ];
        }

        $listing = $this->readDiskDirectoryListingTreeForFolderPath($vault, $diskPath);
        if ($listing === null) {
            return [
                'disk_folder_listing_enabled' => false,
            ];
        }

        $viewData = $this->buildFolderListingViewData($vault, $diskPath, $listing);
        $viewData['disk_folder_listing_enabled'] = true;

        return array_merge($viewData, $this->acmsIdIncrementService->formAcmsIdContext(0));
    }

    /**
     * @param array<string, mixed> $vault
     * @param array<string, mixed> $folderListing
     *
     * @return array<string, mixed>
     */
    private function buildFolderListingViewData(array $vault, string $folderDiskPath, array $folderListing): array
    {
        $entries = [];
        if (isset($folderListing['entries']) && is_array($folderListing['entries'])) {
            $entries = $folderListing['entries'];
        }

        $parentDiskPath = '';
        if (isset($folderListing['parent_disk_path']) && is_string($folderListing['parent_disk_path'])) {
            $parentDiskPath = $folderListing['parent_disk_path'];
        }

        $slotActionsEnabled = $this->vaultSlotFolderWriter->isStorageFolderDiskPath($folderDiskPath);
        $slotFolderCsrfId = '';
        $recordExtensions = ['md'];
        $recordExtensionGroups = [];
        $recordAllowCustomExtension = false;
        $categoryChoices = [];
        if ($slotActionsEnabled) {
            $slotFolderCsrfId = $this->slotFolderCsrfId($folderDiskPath);
            $recordExtensions = $this->vaultSlotFolderWriter->listRecordCreateExtensions($vault['slug'], $folderDiskPath);
            $recordExtensionGroups = $this->vaultSlotFolderWriter->listRecordCreateExtensionGroups(
                $vault['slug'],
                $folderDiskPath
            );
            $recordAllowCustomExtension = $this->vaultSlotFolderWriter->allowsArbitraryRecordCreateExtension(
                $vault['slug'],
                $folderDiskPath
            );
            $categoryChoices = $this->vaultCategoriesCsvReader->listChoices($vault['slug']);
        }

        $listingOptions = $this->resolveStorageSlotFolderListingOptions($vault['slug'], $folderDiskPath);

        $viewData = array_merge([
            'disk_folder_path' => $folderDiskPath,
            'disk_folder_parent_path' => $parentDiskPath,
            'disk_folder_entries' => $entries,
            'disk_folder_listing_acms_id_pad_width' => $this->vaultService->acmsIdPadWidthForListingTree($entries),
            'disk_folder_slot_actions' => $slotActionsEnabled,
            'disk_folder_slot_csrf_id' => $slotFolderCsrfId,
            'disk_folder_record_extensions' => $recordExtensions,
            'disk_folder_record_extension_groups' => $recordExtensionGroups,
            'disk_folder_record_allow_custom_extension' => $recordAllowCustomExtension,
            'acms_category_choices' => $categoryChoices,
            'disk_folder_blog_posts' => [],
            'disk_folder_listing_acms_status_choices' => $this->typeSchemaRegistry->listAcmsStatusChoices($vault['slug']),
        ], $listingOptions);

        if (isset($viewData['disk_folder_listing_view']) && $viewData['disk_folder_listing_view'] === 'blog-feed') {
            $viewData['disk_folder_blog_posts'] = $this->vaultBlogPostsFeedBuilder->build($vault['slug'], $entries);
        }

        $entries = $this->enrichDiskFolderListingEntriesAcmsStatusEdit($vault['slug'], $entries);
        $viewData['disk_folder_entries'] = $entries;

        $uploadExistingNames = [];
        foreach ($entries as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $isDir = false;
            if (isset($entry['is_dir']) && $entry['is_dir'] === true) {
                $isDir = true;
            }
            if ($isDir) {
                continue;
            }
            $name = '';
            if (isset($entry['name']) && is_string($entry['name'])) {
                $name = trim($entry['name']);
            }
            if ($name !== '') {
                $uploadExistingNames[] = $name;
            }
        }
        $viewData['disk_folder_upload_existing_names'] = $uploadExistingNames;

        return $viewData;
    }

    /**
     * @param list<array<string, mixed>> $entries
     *
     * @return list<array<string, mixed>>
     */
    private function enrichDiskFolderListingEntriesAcmsStatusEdit(string $vaultSlug, array $entries): array
    {
        $vaultSlug = trim($vaultSlug);
        $i = 0;
        for ($i = 0; $i < count($entries); $i = $i + 1) {
            if (!is_array($entries[$i])) {
                continue;
            }
            $entry = $entries[$i];
            $editDiskPath = '';
            if (isset($entry['acms_status_edit_disk_path']) && is_string($entry['acms_status_edit_disk_path'])) {
                $editDiskPath = trim($entry['acms_status_edit_disk_path']);
            }
            if ($editDiskPath === '' && isset($entry['disk_path']) && is_string($entry['disk_path'])) {
                $editDiskPath = trim($entry['disk_path']);
            }
            $entry['acms_status_edit_disk_path'] = $editDiskPath;
            $entry['acms_status_edit_csrf_id'] = '';
            $entry['acms_status_edit_enabled'] = false;
            if ($editDiskPath !== '') {
                $entry['acms_status_edit_csrf_id'] = $this->vaultDiskNodeEditService->resolveCsrfTokenId($editDiskPath);
                $diskNode = $this->vaultNodeScanner->readDiskNode($vaultSlug, $editDiskPath);
                if ($diskNode !== null && $this->vaultDiskNodeEditService->canPatchAcmsStatus($diskNode)) {
                    $entry['acms_status_edit_enabled'] = true;
                }
            }
            $kids = [];
            if (isset($entry['children']) && is_array($entry['children'])) {
                $kids = $entry['children'];
            }
            if (count($kids) > 0) {
                $entry['children'] = $this->enrichDiskFolderListingEntriesAcmsStatusEdit($vaultSlug, $kids);
            }
            $entries[$i] = $entry;
        }

        return $entries;
    }

    /**
     * @param array{count: int, overwritten: int, renamed: int} $result
     */
    private function buildSlotUploadFlashMessage(array $result): string
    {
        $message = 'Загружено файлов: ' . (string) $result['count'] . '.';
        if ($result['overwritten'] > 0) {
            $message = $message . ' Перезаписано: ' . (string) $result['overwritten'] . '.';
        }
        if ($result['renamed'] > 0) {
            $message = $message . ' Сохранено с новым именем: ' . (string) $result['renamed'] . '.';
        }

        return $message;
    }

    private function isSlotUploadAjaxRequest(Request $request): bool
    {
        if ($request->isXmlHttpRequest()) {
            return true;
        }

        $accept = $request->headers->get('Accept');
        if (is_string($accept) && str_contains($accept, 'application/json')) {
            return true;
        }

        return false;
    }

    /**
     * @return array{disk_folder_listing_show_prefix_idea: bool, disk_folder_listing_hint: string, disk_folder_record_create_title: string, disk_folder_listing_view: string}
     */
    private function resolveStorageSlotFolderListingOptions(string $vaultSlug, string $folderDiskPath): array
    {
        $defaults = [
            'disk_folder_listing_show_prefix_idea' => true,
            'disk_folder_listing_hint' => '',
            'disk_folder_record_create_title' => '',
            'disk_folder_listing_view' => '',
        ];

        if ($this->vaultRecordMaterialsStorage->isDiskPathUnderRecordMaterialsFolder($folderDiskPath)) {
            $defaults['disk_folder_listing_show_prefix_idea'] = false;
            $defaults['disk_folder_listing_icon'] = 'materials';
            $defaults['disk_folder_listing_icon_class'] = 'text-emerald-600';

            return $defaults;
        }

        $split = VaultNodeStorage::splitFolderDiskPath($folderDiskPath);
        if ($split['folder_suffix'] === '') {
            return $defaults;
        }

        $ownerNode = $this->vaultNodeScanner->readDiskNode($vaultSlug, $split['node_disk_path']);
        if ($ownerNode === null) {
            return $defaults;
        }

        $typeId = $this->acmsManifestPropertyBridge->stringProperty($ownerNode['properties'], 'acms-type');
        if ($typeId === '') {
            return $defaults;
        }

        $slot = $this->typeSchemaRegistry->resolveMultiFileSlotContainingFolderSuffix(
            $vaultSlug,
            $typeId,
            $split['folder_suffix']
        );
        if ($slot === null) {
            return $defaults;
        }
        if (!isset($slot['folder']) || !is_string($slot['folder'])) {
            return $defaults;
        }

        $slotFolderKey = trim($slot['folder']);
        if ($slotFolderKey === '') {
            return $defaults;
        }

        $defaults['disk_folder_listing_show_prefix_idea'] = $this->typeSchemaRegistry->storageSlotListingShowPrefixIdea(
            $slotFolderKey,
            $vaultSlug
        );
        $defaults['disk_folder_listing_hint'] = $this->typeSchemaRegistry->resolveStorageSlotListingHint(
            $slotFolderKey,
            $vaultSlug
        );
        $defaults['disk_folder_record_create_title'] = $this->typeSchemaRegistry->resolveStorageSlotRecordCreateTitle(
            $slotFolderKey,
            $vaultSlug
        );
        $defaults['disk_folder_listing_view'] = $this->typeSchemaRegistry->resolveStorageSlotListingView(
            $slotFolderKey,
            $vaultSlug
        );

        return $defaults;
    }

    /**
     * @param callable(string, string, Request): string $mutate
     */
    private function handleSlotFolderMutation(
        string $slug,
        string $nodePath,
        Request $request,
        string $suffix,
        callable $mutate,
        string $successMessage
    ): Response {
        $vault = $this->vaultService->findBySlug($slug);
        if ($vault === null) {
            throw $this->createNotFoundException('Хранилище не найдено.');
        }

        $folderDiskPath = $this->stripActionSuffix($nodePath, $suffix);
        $this->assertDiskPathAllowed($folderDiskPath);

        $csrfId = $this->slotFolderCsrfId($folderDiskPath);
        $token = $request->request->getString('_token');
        if (!$this->isCsrfTokenValid($csrfId, $token)) {
            throw $this->createAccessDeniedException('Неверный CSRF-токен.');
        }

        try {
            $redirectPath = $mutate($vault['slug'], $folderDiskPath, $request);
        } catch (\InvalidArgumentException $exception) {
            $this->addFlash('error', $exception->getMessage());

            return $this->redirectToRoute('vault_disk_node_show', [
                'slug' => $slug,
                'nodePath' => $folderDiskPath,
            ]);
        } catch (\RuntimeException $exception) {
            $this->addFlash('error', $exception->getMessage());

            return $this->redirectToRoute('vault_disk_node_show', [
                'slug' => $slug,
                'nodePath' => $folderDiskPath,
            ]);
        }

        $this->addFlash('success', $successMessage);

        return $this->redirectToRoute('vault_disk_node_show', [
            'slug' => $slug,
            'nodePath' => $redirectPath,
        ]);
    }

    /**
     * @param array<string, mixed> $diskNode
     *
     * @return array{disk_node_preview: string, disk_node_initials: string, record_envelope_attachments: list<array{basename: string, size: int, size_label: string}>}
     */
    private function diskNodeEnvelopeViewFields(
        string $vaultSlug,
        string $diskPath,
        array $diskNode,
        string $nodeLabel
    ): array {
        $fields = $this->diskNodePreviewViewFields($vaultSlug, $diskPath, $diskNode, $nodeLabel);
        $fields['record_envelope_attachments'] = $this->listRecordEnvelopeAttachments($vaultSlug, $diskPath, $diskNode);
        $attachmentListingEntries = [];
        foreach ($fields['record_envelope_attachments'] as $attachmentRow) {
            if (isset($attachmentRow['listing_entry']) && is_array($attachmentRow['listing_entry'])) {
                $attachmentListingEntries[] = $attachmentRow['listing_entry'];
            }
        }
        $fields['record_envelope_attachments_acms_id_pad_width'] = $this->vaultService->acmsIdPadWidthForListingTree(
            $attachmentListingEntries
        );
        $manifestFile = '';
        if (isset($diskNode['manifest_file']) && is_string($diskNode['manifest_file'])) {
            $manifestFile = $diskNode['manifest_file'];
        }
        $fields['record_envelope_attachments_enabled'] = $manifestFile !== '';
        $attachmentExistingNames = [];
        foreach ($fields['record_envelope_attachments'] as $attachmentRow) {
            if (isset($attachmentRow['basename']) && is_string($attachmentRow['basename'])) {
                $attachmentExistingNames[] = $attachmentRow['basename'];
            }
        }
        $fields['record_envelope_attachment_upload_existing_names'] = $attachmentExistingNames;
        $fields['record_envelope_attachment_upload_csrf_id'] = '';
        if ($manifestFile !== '') {
            $fields['record_envelope_attachment_upload_csrf_id'] = $this->envelopeAttachmentUploadCsrfId($diskPath);
        }
        $fields['record_body_asset_paths'] = $this->vaultRecordBodyAssetPathLister->listForRecord(
            $vaultSlug,
            $diskPath,
            $manifestFile
        );

        return array_merge(
            $fields,
            $this->buildDiskRecordMaterialsViewFields($vaultSlug, $diskPath, $diskNode),
            $this->buildDiskNodeEnvelopeFlagsReadonlyViewFields($vaultSlug, $diskPath, $diskNode)
        );
    }

    /**
     * @param array<string, mixed> $diskNode
     *
     * @return array<string, mixed>
     */
    private function buildDiskNodeEnvelopeFlagsReadonlyViewFields(
        string $vaultSlug,
        string $diskPath,
        array $diskNode
    ): array {
        $properties = [];
        if (isset($diskNode['properties']) && is_array($diskNode['properties'])) {
            $properties = $diskNode['properties'];
        }

        return [
            'disk_node_envelope_flags_visible' => true,
            'disk_node_flag_preview' => $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-preview'),
            'disk_node_flag_attachments' => $this->acmsManifestPropertyBridge->boolProperty(
                $properties,
                AcmsManifestPropertyBridge::PROP_ATTACHMENTS_FLAG
            ),
            'disk_node_flag_materials' => $this->acmsManifestPropertyBridge->boolProperty(
                $properties,
                AcmsManifestPropertyBridge::PROP_MATERIALS_FLAG
            ),
            'disk_node_flag_comments' => $this->acmsManifestPropertyBridge->boolProperty(
                $properties,
                AcmsManifestPropertyBridge::PROP_COMMENTS_FLAG
            ),
        ];
    }

    /**
     * @param array<string, mixed> $diskNode
     *
     * @return array<string, mixed>
     */
    private function buildDiskRecordMaterialsViewFields(string $vaultSlug, string $diskPath, array $diskNode): array
    {
        $defaults = [
            'disk_record_materials_enabled' => false,
            'disk_record_materials_exists' => false,
            'disk_record_materials_disk_path' => '',
            'disk_record_materials_create_csrf_id' => '',
        ];

        $contentTypeId = $this->resolveDiskNodeContentTypeId($diskNode);
        if (!$this->typeSchemaRegistry->typeSupportsRecordMaterials($contentTypeId, $vaultSlug)) {
            return $defaults;
        }

        $diskPath = trim(str_replace('\\', '/', $diskPath), '/');
        if ($diskPath === '' || strtolower(pathinfo(basename($diskPath), PATHINFO_EXTENSION)) !== 'md') {
            return $defaults;
        }

        $materialsDiskPath = $this->vaultRecordMaterialsStorage->resolveMaterialsFolderDiskPath($vaultSlug, $diskPath);
        if ($materialsDiskPath === '') {
            return $defaults;
        }

        $exists = $this->vaultRecordMaterialsStorage->materialsFolderExists($vaultSlug, $diskPath);
        $defaults['disk_record_materials_enabled'] = true;
        $defaults['disk_record_materials_exists'] = $exists;
        $defaults['disk_record_materials_disk_path'] = $materialsDiskPath;
        if (!$exists) {
            $defaults['disk_record_materials_create_csrf_id'] = $this->fileRecordMaterialsCsrfId($diskPath);
        }

        return $defaults;
    }

    /**
     * @param array<string, mixed> $vault
     * @param array<string, mixed> $diskNode
     *
     * @return array<string, mixed>
     */
    /**
     * @param array<string, mixed>|null $diskNode
     */
    private function resolveDiskNodeStorageSlotsVisible(string $vaultSlug, string $browseDiskPath, ?array $diskNode): bool
    {
        if ($this->vaultRecordMaterialsStorage->isDiskPathUnderRecordMaterialsFolder($browseDiskPath)) {
            return false;
        }

        if ($diskNode === null) {
            return true;
        }

        $contentTypeId = $this->resolveDiskNodeContentTypeId($diskNode);
        if (!$this->typeSchemaRegistry->typeSupportsRecordMaterials($contentTypeId, $vaultSlug)) {
            return true;
        }

        $browseDiskPath = trim(str_replace('\\', '/', $browseDiskPath), '/');
        if ($browseDiskPath === '') {
            return true;
        }

        $extension = strtolower(pathinfo(basename($browseDiskPath), PATHINFO_EXTENSION));
        if ($extension !== 'md') {
            return true;
        }

        if ($this->vaultRecordMaterialsStorage->materialsFolderExists($vaultSlug, $browseDiskPath)) {
            return false;
        }

        return true;
    }

    /**
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>
     */
    private function applyMaterialsListingHidesStorageSlots(array $context): array
    {
        if (isset($context['disk_record_materials_listing_enabled']) && $context['disk_record_materials_listing_enabled'] === true) {
            $context['disk_node_storage_slots_visible'] = false;
        }

        return $context;
    }

    /**
     * @param array<string, mixed> $diskNode
     *
     * @return array<string, mixed>
     */
    private function buildRecordMaterialsListingViewContext(array $vault, string $recordDiskPath, array $diskNode): array
    {
        $disabled = [
            'disk_record_materials_listing_enabled' => false,
        ];

        $materialsMeta = $this->buildDiskRecordMaterialsViewFields($vault['slug'], $recordDiskPath, $diskNode);
        if (!$materialsMeta['disk_record_materials_exists']) {
            return $disabled;
        }

        $materialsPath = $materialsMeta['disk_record_materials_disk_path'];
        if ($materialsPath === '') {
            return $disabled;
        }

        $listing = $this->readDiskDirectoryListingTreeForFolderPath($vault, $materialsPath);
        if ($listing === null) {
            $listing = $this->buildEmptyFolderListingStub($materialsPath);
        }

        $folderView = $this->buildFolderListingViewData($vault, $materialsPath, $listing);
        $folderView['disk_folder_slot_actions'] = false;

        $title = 'Доп. материалы';
        $materialsNode = $this->vaultNodeScanner->readDiskNode($vault['slug'], $materialsPath);
        if ($materialsNode !== null && isset($materialsNode['properties']) && is_array($materialsNode['properties'])) {
            $fromName = $this->acmsManifestPropertyBridge->stringProperty($materialsNode['properties'], 'acms-name');
            if ($fromName !== '') {
                $title = $fromName;
            }
        }

        $section = array_merge($folderView, [
            'disk_folder_listing_title' => $title,
            'disk_folder_listing_icon' => 'materials',
            'disk_folder_listing_icon_class' => 'text-emerald-600',
            'disk_folder_listing_display_path' => $materialsPath,
            'disk_folder_listing_show_prefix_idea' => false,
            'disk_folder_slot_actions' => false,
            'vault' => $vault,
        ]);

        return [
            'disk_record_materials_listing_enabled' => true,
            'disk_record_materials_listing_section' => $section,
        ];
    }

    /**
     * @param array<string, mixed> $context
     * @param array<string, mixed> $diskNode
     *
     * @return array<string, mixed>
     */
    private function mergeDiskRecordMaterialsViewFields(
        array $context,
        string $vaultSlug,
        string $diskPath,
        array $diskNode
    ): array {
        return array_merge($context, $this->buildDiskRecordMaterialsViewFields($vaultSlug, $diskPath, $diskNode));
    }

    /**
     * @param array<string, mixed> $diskNode
     */
    private function resolveDiskNodeContentTypeId(array $diskNode): string
    {
        $properties = [];
        if (isset($diskNode['properties']) && is_array($diskNode['properties'])) {
            $properties = $diskNode['properties'];
        }

        $fromProps = $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-type');
        if ($fromProps !== '') {
            return $fromProps;
        }

        return '';
    }

    /**
     * @param array<string, mixed> $diskNode
     *
     * @return array{disk_node_preview: string, disk_node_initials: string}
     */
    private function diskNodePreviewViewFields(
        string $vaultSlug,
        string $diskPath,
        array $diskNode,
        string $nodeLabel
    ): array {
        $properties = [];
        if (isset($diskNode['properties']) && is_array($diskNode['properties'])) {
            $properties = $diskNode['properties'];
        }

        $manifestFile = '';
        if (isset($diskNode['manifest_file']) && is_string($diskNode['manifest_file'])) {
            $manifestFile = $diskNode['manifest_file'];
        }

        $fromManifest = $this->acmsManifestPropertyBridge->stringProperty($properties, 'acms-preview');
        $previewUrl = '';
        $preview = $fromManifest;
        if ($this->vaultRecordPreviewStorage->isExternalPreviewUrl($fromManifest)) {
            $previewUrl = $fromManifest;
            $preview = $fromManifest;
        } elseif ($manifestFile !== '') {
            $preview = $this->vaultRecordPreviewStorage->resolveDisplayBasename(
                $vaultSlug,
                $diskPath,
                $manifestFile,
                $fromManifest
            );
        }

        $previewPasteEnabled = false;
        $previewPasteCsrfId = '';
        if ($manifestFile !== '') {
            $editMode = $this->vaultDiskNodeEditService->resolveEditMode($diskNode);
            if ($editMode === VaultDiskNodeEditService::MODE_NODE_MANIFEST
                || $editMode === VaultDiskNodeEditService::MODE_MARKDOWN) {
                $previewPasteEnabled = true;
                $previewPasteCsrfId = $this->vaultDiskNodeEditService->resolveCsrfTokenId($diskPath);
            }
        }

        return [
            'disk_node_preview' => $preview,
            'disk_node_preview_url' => $previewUrl,
            'disk_node_initials' => $this->vaultService->initialsFromName($nodeLabel),
            'disk_node_preview_paste_enabled' => $previewPasteEnabled,
            'disk_node_preview_paste_csrf_id' => $previewPasteCsrfId,
        ];
    }

    /**
     * @return array{
     *     vault: array<string, mixed>,
     *     node_path: string,
     *     disk_node: array<string, mixed>,
     *     manifest_file: string,
     *     filename: string,
     *     absolute_path: string
     * }|null
     */
    private function resolveDiskNodeAttachmentContext(string $slug, string $nodePath, string $filename): ?array
    {
        if (!$this->vaultRecordAttachmentStorage->isValidBasename($filename)) {
            return null;
        }

        $vault = $this->vaultService->findBySlug($slug);
        if ($vault === null) {
            return null;
        }

        $nodePath = trim(str_replace('\\', '/', $nodePath), '/');
        $this->assertDiskPathAllowed($nodePath);

        $diskNode = $this->vaultNodeScanner->readDiskNode($vault['slug'], $nodePath);
        if ($diskNode === null) {
            return null;
        }

        $manifestFile = '';
        if (isset($diskNode['manifest_file']) && is_string($diskNode['manifest_file'])) {
            $manifestFile = $diskNode['manifest_file'];
        }
        if ($manifestFile === '') {
            return null;
        }

        $absolutePath = $this->vaultRecordAttachmentStorage->resolveAbsolutePath(
            $vault['slug'],
            $nodePath,
            $manifestFile,
            $filename
        );
        if ($absolutePath === null) {
            return null;
        }

        return [
            'vault' => $vault,
            'node_path' => $nodePath,
            'disk_node' => $diskNode,
            'manifest_file' => $manifestFile,
            'filename' => $filename,
            'absolute_path' => $absolutePath,
        ];
    }

    /**
     * @param array<string, mixed> $diskNode
     *
     * @return list<array{
     *     basename: string,
     *     size: int,
     *     size_label: string,
     *     sidecar_exists: bool,
     *     sidecar_disk_path: string,
     *     sidecar_label: string,
     *     sidecar_acms_id: int,
     *     display_label: string
     * }>
     */
    private function listRecordEnvelopeAttachments(string $vaultSlug, string $diskPath, array $diskNode): array
    {
        $manifestFile = '';
        if (isset($diskNode['manifest_file']) && is_string($diskNode['manifest_file'])) {
            $manifestFile = $diskNode['manifest_file'];
        }
        if ($manifestFile === '') {
            return [];
        }

        $items = $this->vaultRecordAttachmentStorage->listItems($vaultSlug, $diskPath, $manifestFile);
        $enriched = [];
        foreach ($items as $item) {
            $merged = $this->enrichEnvelopeAttachmentWithSidecar($vaultSlug, $diskPath, $manifestFile, $item);
            $merged['listing_entry'] = $this->buildEnvelopeAttachmentListingEntry(
                $vaultSlug,
                $diskPath,
                $manifestFile,
                $merged
            );
            $enriched[] = $merged;
        }

        return $enriched;
    }

    /**
     * @param array{
     *     basename: string,
     *     size: int,
     *     size_label: string,
     *     sidecar_exists: bool,
     *     sidecar_disk_path: string,
     *     sidecar_label: string,
     *     sidecar_acms_id: int,
     *     display_label: string
     * } $item
     *
     * @return array<string, mixed>
     */
    private function buildEnvelopeAttachmentListingEntry(
        string $vaultSlug,
        string $ownerDiskPath,
        string $manifestFile,
        array $item
    ): array {
        $basename = $item['basename'];
        $displayLabel = $item['display_label'];
        $fileDiskPath = $this->vaultRecordAttachmentStorage->resolveAttachmentFileDiskPath(
            $vaultSlug,
            $ownerDiskPath,
            $manifestFile,
            $basename
        );
        $fileExtension = '';
        $dotPos = strrpos($basename, '.');
        if ($dotPos !== false && $dotPos < strlen($basename) - 1) {
            $fileExtension = strtolower(substr($basename, $dotPos + 1));
        }

        $sidecarDiskPath = '';
        if (isset($item['sidecar_disk_path']) && is_string($item['sidecar_disk_path'])) {
            $sidecarDiskPath = $item['sidecar_disk_path'];
        }
        $sidecarAcmsId = 0;
        if (isset($item['sidecar_acms_id']) && is_int($item['sidecar_acms_id'])) {
            $sidecarAcmsId = $item['sidecar_acms_id'];
        }
        $sidecarLabel = '';
        if (isset($item['sidecar_label']) && is_string($item['sidecar_label'])) {
            $sidecarLabel = $item['sidecar_label'];
        }

        $acmsStatus = '';
        $acmsCategory = '';
        if ($sidecarDiskPath !== '') {
            $sidecarNode = $this->vaultNodeScanner->readDiskNode($vaultSlug, $sidecarDiskPath);
            if ($sidecarNode !== null && isset($sidecarNode['properties']) && is_array($sidecarNode['properties'])) {
                $sidecarProperties = $sidecarNode['properties'];
                $acmsStatus = $this->acmsManifestPropertyBridge->stringProperty($sidecarProperties, 'acms-status');
                $acmsCategory = $this->acmsManifestPropertyBridge->stringProperty($sidecarProperties, 'acms-category');
            }
        }

        $fileSizeBytes = 0;
        if (isset($item['size']) && is_int($item['size'])) {
            $fileSizeBytes = $item['size'];
        }

        $hasManifestLabel = $displayLabel !== $basename;
        $useFileMediaPreview = $this->isEnvelopeAttachmentListingImageExtension($fileExtension);

        $imageWidth = 0;
        $imageHeight = 0;
        $absolute = null;
        if ($fileDiskPath !== '') {
            $absolute = $this->vaultNodeScanner->resolveAbsoluteDiskPath($vaultSlug, $fileDiskPath);
            if ($absolute !== null && is_file($absolute)) {
                $dimensions = $this->vaultDiskMediaDimensionsService->ensureDimensions($vaultSlug, $fileDiskPath, $absolute);
                if ($dimensions !== null) {
                    $imageWidth = $dimensions['width'];
                    $imageHeight = $dimensions['height'];
                }
            }
        }

        $listingEntry = [
            'name' => $basename,
            'disk_path' => $fileDiskPath,
            'is_dir' => false,
            'has_manifest_label' => $hasManifestLabel,
            'label' => $displayLabel,
            'acms_id' => 0,
            'acms_status' => $acmsStatus,
            'acms_category' => $acmsCategory,
            'envelope_attachments_flag' => false,
            'envelope_materials_flag' => false,
            'envelope_comments_flag' => false,
            'acms_web_url' => '',
            'preview' => '',
            'use_file_media_preview' => $useFileMediaPreview,
            'initials' => '?',
            'file_extension' => $fileExtension,
            'file_size_bytes' => $fileSizeBytes,
            'sidecar_disk_path' => $sidecarDiskPath,
            'sidecar_label' => $sidecarLabel,
            'sidecar_acms_id' => $sidecarAcmsId,
            'image_width' => $imageWidth,
            'image_height' => $imageHeight,
            'envelope_attachment_owner_disk_path' => $ownerDiskPath,
            'envelope_attachment_view_node_path' => $ownerDiskPath . '~attachment-view~' . $basename,
        ];

        if ($fileDiskPath !== '' && $absolute !== null && is_file($absolute)) {
            $attachmentDiskNode = $this->vaultNodeScanner->readDiskNode($vaultSlug, $fileDiskPath);
            $this->diskFileRecordSidecarListingSupport->applyListingEntryFlags(
                $vaultSlug,
                $listingEntry,
                true,
                $absolute,
                $attachmentDiskNode
            );
            $this->vaultNodeScanner->applyListingEntryFileEditFlags($vaultSlug, $listingEntry, $fileDiskPath);
        }

        return $listingEntry;
    }

    private function isEnvelopeAttachmentListingImageExtension(string $extension): bool
    {
        if ($extension === '') {
            return false;
        }

        $allowed = [
            'png',
            'jpg',
            'jpeg',
            'gif',
            'webp',
            'avif',
            'bmp',
            'ico',
            'svg',
            'heic',
            'heif',
        ];

        return in_array($extension, $allowed, true);
    }

    /**
     * @param array{basename: string, size: int, size_label: string} $item
     *
     * @return array{
     *     basename: string,
     *     size: int,
     *     size_label: string,
     *     sidecar_exists: bool,
     *     sidecar_disk_path: string,
     *     sidecar_label: string,
     *     sidecar_acms_id: int,
     *     display_label: string
     * }
     */
    private function enrichEnvelopeAttachmentWithSidecar(
        string $vaultSlug,
        string $diskPath,
        string $manifestFile,
        array $item
    ): array {
        $basename = $item['basename'];
        $displayLabel = $basename;
        $defaults = [
            'sidecar_exists' => false,
            'sidecar_disk_path' => '',
            'sidecar_label' => '',
            'sidecar_acms_id' => 0,
            'display_label' => $displayLabel,
        ];
        $absolute = $this->vaultRecordAttachmentStorage->resolveAbsolutePath(
            $vaultSlug,
            $diskPath,
            $manifestFile,
            $basename
        );
        if ($absolute === null) {
            return array_merge($item, $defaults);
        }

        $fileDiskPath = $this->vaultRecordAttachmentStorage->resolveAttachmentFileDiskPath(
            $vaultSlug,
            $diskPath,
            $manifestFile,
            $basename
        );
        $sidecarAbsolute = VaultRecordSidecarPaths::findSidecarAbsoluteForSource($absolute);
        if ($sidecarAbsolute === null) {
            return array_merge($item, $defaults);
        }

        $sidecarDiskPath = VaultRecordSidecarPaths::sidecarDiskPathForSource($fileDiskPath);
        if ($fileDiskPath !== '') {
            $resolved = VaultRecordSidecarPaths::sidecarDiskPathFromSourceAndSidecarBasename(
                $fileDiskPath,
                basename($sidecarAbsolute)
            );
            if ($resolved !== '') {
                $sidecarDiskPath = $resolved;
            }
        }

        $sidecarLabel = basename($sidecarDiskPath);
        $sidecarAcmsId = 0;
        if ($sidecarDiskPath !== '') {
            $sidecarNode = $this->vaultNodeScanner->readDiskNode($vaultSlug, $sidecarDiskPath);
            if ($sidecarNode !== null && isset($sidecarNode['properties']) && is_array($sidecarNode['properties'])) {
                $sidecarProperties = $sidecarNode['properties'];
                $sidecarAcmsId = $this->acmsManifestPropertyBridge->intProperty($sidecarProperties, 'acms-id');
                $name = $this->acmsManifestPropertyBridge->stringProperty($sidecarProperties, 'acms-name');
                if ($name !== '') {
                    $sidecarLabel = $name;
                    $displayLabel = $name;
                }
            }
        }

        return array_merge($item, [
            'sidecar_exists' => true,
            'sidecar_disk_path' => $sidecarDiskPath,
            'sidecar_label' => $sidecarLabel,
            'sidecar_acms_id' => $sidecarAcmsId,
            'display_label' => $displayLabel,
        ]);
    }

    /**
     * @return list<UploadedFile>
     */
    private function collectAttachmentUploads(Request $request): array
    {
        $raw = $request->files->get('disk_node_attachment_upload');
        $files = [];
        if ($raw instanceof UploadedFile) {
            if ($raw->getError() !== UPLOAD_ERR_NO_FILE) {
                $files[] = $raw;
            }
        } elseif (is_array($raw)) {
            foreach ($raw as $item) {
                if ($item instanceof UploadedFile && $item->getError() !== UPLOAD_ERR_NO_FILE) {
                    $files[] = $item;
                }
            }
        }

        return $files;
    }

    /**
     * @return list<string>
     */
    private function collectAttachmentRemoveBasenames(Request $request): array
    {
        $raw = $request->request->all('disk_node_attachment_remove');
        if (!is_array($raw)) {
            return [];
        }

        $basenames = [];
        foreach ($raw as $value) {
            if (!is_string($value)) {
                continue;
            }
            $value = trim($value);
            if ($value === '') {
                continue;
            }
            if (!$this->vaultRecordAttachmentStorage->isValidBasename($value)) {
                continue;
            }
            $basenames[] = $value;
        }

        return $basenames;
    }

    /**
     * @return array{node_disk_path: string, relative_path: string}
     */
    private function splitNodeAndRelativeFilePath(string $fileDiskPath): array
    {
        $fileDiskPath = trim(str_replace('\\', '/', $fileDiskPath), '/');
        $slash = strrpos($fileDiskPath, '/');
        if ($slash === false) {
            return [
                'node_disk_path' => '',
                'relative_path' => $fileDiskPath,
            ];
        }

        return [
            'node_disk_path' => substr($fileDiskPath, 0, $slash),
            'relative_path' => substr($fileDiskPath, $slash + 1),
        ];
    }

    /**
     * @param array<string, mixed> $diskNode
     */
    private function resolveRawFileContents(string $vaultSlug, string $diskPath, array $diskNode, string $editMode): string
    {
        if ($editMode !== VaultDiskNodeEditService::MODE_TEXT) {
            return '';
        }

        $path = $this->vaultNodeScanner->resolveDiskNodeAbsolutePath($vaultSlug, $diskPath);
        if ($path === null) {
            return '';
        }

        $content = file_get_contents($path);
        if ($content === false) {
            return '';
        }

        return $this->vaultShieldSecretService->revealFileContentForUi($vaultSlug, $content);
    }

    /**
     * @param array<string, mixed> $context
     * @param array<string, mixed> $diskNode
     *
     * @return array<string, mixed>
     */
    private function appendDiskFileViewContext(
        array $context,
        string $vaultSlug,
        string $fileDiskPath,
        array $diskNode,
        string $absolutePath
    ): array {
        $fileView = $this->contentFileViewResolver->resolve($vaultSlug, $diskNode, $absolutePath);
        $rawText = $this->readDiskFileRawText($absolutePath, $fileView['mode']);
        $rawText = $this->vaultShieldSecretService->revealFileContentForUi($vaultSlug, $rawText);

        $body = '';
        if (isset($diskNode['body']) && is_string($diskNode['body'])) {
            $body = $diskNode['body'];
        }
        if (!$fileView['show_body'] || $this->contentFileViewResolver->isBinaryBodyMode($fileView['mode'])) {
            $body = '';
        }

        $context['disk_file_path'] = $fileDiskPath;
        $basenameParts = VaultRecordSidecarPaths::splitSourceBasename(basename($fileDiskPath));
        $context['disk_file_basename_stem'] = $basenameParts['stem'];
        $context['disk_file_body'] = $body;
        $context['disk_file_raw'] = $rawText;
        $context['disk_file_view_template'] = $fileView['template'];
        $context['disk_file_view_mode'] = $fileView['mode'];
        $context['disk_file_highlight_lang'] = $this->contentFileViewResolver->resolveHighlightLanguage(
            basename($fileDiskPath),
            $rawText
        );
        $context['disk_file_mime'] = $fileView['mime'];
        $context['disk_file_content_type_id'] = $fileView['content_type_id'];
        $showFrontmatter = $fileView['show_frontmatter'];
        $hadYamlFrontmatter = false;
        if (isset($diskNode['had_yaml_frontmatter']) && $diskNode['had_yaml_frontmatter'] === true) {
            $hadYamlFrontmatter = true;
        }
        if (!$hadYamlFrontmatter) {
            $showFrontmatter = false;
        }
        $context['disk_file_show_frontmatter'] = $showFrontmatter;
        if (isset($context['disk_node']) && is_array($context['disk_node'])) {
            $context['disk_node']['body'] = $body;
        }

        $context['disk_image_width'] = 0;
        $context['disk_image_height'] = 0;
        if ($fileView['mode'] === ContentFileViewResolver::MODE_IMAGE) {
            $dimensions = $this->vaultDiskMediaDimensionsService->ensureDimensions($vaultSlug, $fileDiskPath, $absolutePath);
            if ($dimensions !== null) {
                $context['disk_image_width'] = $dimensions['width'];
                $context['disk_image_height'] = $dimensions['height'];
            }
        }

        return $context;
    }

    /**
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>
     */
    private function appendDiskFileSidecarViewContext(
        array $context,
        string $vaultSlug,
        string $fileDiskPath,
        string $absolutePath
    ): array {
        $context['disk_file_sidecar_enabled'] = false;
        $context['disk_file_sidecar_exists'] = false;
        $context['disk_file_sidecar_path'] = '';
        $context['disk_file_sidecar_create_csrf_id'] = '';
        $context['disk_file_sidecar'] = null;

        $contentTypeId = '';
        if (isset($context['disk_file_content_type_id']) && is_string($context['disk_file_content_type_id'])) {
            $contentTypeId = trim($context['disk_file_content_type_id']);
        }
        if ($contentTypeId === '' && isset($context['disk_node_type_id']) && is_string($context['disk_node_type_id'])) {
            $contentTypeId = trim($context['disk_node_type_id']);
        }

        $sidecarTypeSupported = $this->typeSchemaRegistry->typeSupportsRecordSidecar($contentTypeId, $vaultSlug);
        if (!$sidecarTypeSupported
            && VaultRecordAttachmentStorage::isEnvelopeAttachmentFileDiskPath($fileDiskPath)) {
            $sidecarTypeSupported = true;
        }
        if (!$sidecarTypeSupported) {
            return $context;
        }

        $sidecarDiskPath = VaultRecordSidecarPaths::sidecarDiskPathForSource($fileDiskPath);
        if ($sidecarDiskPath === '') {
            return $context;
        }

        $sidecarAbsolute = VaultRecordSidecarPaths::findSidecarAbsoluteForSource($absolutePath);
        $exists = $sidecarAbsolute !== null;

        $context['disk_file_sidecar_enabled'] = true;
        $context['disk_file_sidecar_exists'] = $exists;
        $context['disk_file_sidecar_path'] = $sidecarDiskPath;
        if (!$exists) {
            $context['disk_file_sidecar_create_csrf_id'] = $this->fileRecordSidecarCsrfId($fileDiskPath);
        } else {
            $resolvedSidecarDiskPath = VaultRecordSidecarPaths::sidecarDiskPathFromSourceAndSidecarBasename(
                $fileDiskPath,
                basename($sidecarAbsolute)
            );
            if ($resolvedSidecarDiskPath !== '') {
                $context['disk_file_sidecar_path'] = $resolvedSidecarDiskPath;
                $sidecarDiskPath = $resolvedSidecarDiskPath;
            }
            $sidecarNode = $this->vaultNodeScanner->readDiskNode($vaultSlug, $sidecarDiskPath);
            if (is_array($sidecarNode)) {
                $sidecarProperties = [];
                if (isset($sidecarNode['properties']) && is_array($sidecarNode['properties'])) {
                    $sidecarProperties = $sidecarNode['properties'];
                }
                $sidecarBody = '';
                if (isset($sidecarNode['body']) && is_string($sidecarNode['body'])) {
                    $sidecarBody = trim($sidecarNode['body']);
                }
                $sidecarLabel = $this->acmsManifestPropertyBridge->stringProperty($sidecarProperties, 'acms-name');
                if ($sidecarLabel === '') {
                    $sidecarLabel = basename($sidecarDiskPath);
                }
                $context['disk_file_sidecar'] = [
                    'disk_path' => $sidecarDiskPath,
                    'label' => $sidecarLabel,
                    'acms_id' => $this->acmsManifestPropertyBridge->intProperty($sidecarProperties, 'acms-id'),
                    'acms_status' => $this->acmsManifestPropertyBridge->stringProperty($sidecarProperties, 'acms-status'),
                    'content_type_id' => $this->typeSchemaRegistry->publicTypeId('content/sidecar'),
                    'properties' => $sidecarProperties,
                    'body' => $sidecarBody,
                ];
            }
        }

        return $context;
    }

    /**
     * @param array<string, mixed> $diskNode
     */
    private function resolveSourceDiskPathForSidecarView(string $vaultSlug, string $nodePath, array $diskNode): string
    {
        $properties = [];
        if (isset($diskNode['properties']) && is_array($diskNode['properties'])) {
            $properties = $diskNode['properties'];
        }

        $isSidecarFile = VaultRecordSidecarPaths::isSidecarFilename(basename($nodePath));
        if (!$isSidecarFile) {
            return '';
        }

        $nodePathNormalized = trim(str_replace('\\', '/', $nodePath), '/');

        $fromProperty = $this->acmsManifestPropertyBridge->stringProperty($properties, 'awn-ocr-source');
        if ($fromProperty !== '') {
            $fromProperty = trim(str_replace('\\', '/', $fromProperty), '/');
            if ($fromProperty !== ''
                && $fromProperty !== $nodePathNormalized
                && !str_contains($fromProperty, '..')) {
                if ($this->resolveAbsolutePathForDiskFile($vaultSlug, $fromProperty) !== null) {
                    return $fromProperty;
                }
            }
        }

        $fromName = VaultRecordSidecarPaths::sourceDiskPathForSidecar($nodePath);
        if ($fromName === '' || $fromName === $nodePathNormalized) {
            return '';
        }

        if ($this->resolveAbsolutePathForDiskFile($vaultSlug, $fromName) === null) {
            return '';
        }

        return $fromName;
    }

    /**
     * @param array<string, mixed> $diskNode
     *
     * @return array{route: string, node_path: string}
     */
    private function resolvePostDiskNodeEditRedirect(string $vaultSlug, string $diskPath, array $diskNode): array
    {
        $route = 'vault_disk_node_show';
        $nodePath = $diskPath;
        if ($nodePath === '') {
            $nodePath = '_';
        }
        $basename = basename($diskPath);
        if (!VaultRecordSidecarPaths::isSidecarFilename($basename)) {
            return [
                'route' => $route,
                'node_path' => $nodePath,
            ];
        }

        $sourceDiskPath = $this->resolveSourceDiskPathForSidecarView($vaultSlug, $diskPath, $diskNode);
        if ($sourceDiskPath === '') {
            return [
                'route' => $route,
                'node_path' => $nodePath,
            ];
        }

        $attachmentNodePath = $this->resolveEnvelopeAttachmentViewNodePath($sourceDiskPath);
        if ($attachmentNodePath !== '') {
            return [
                'route' => 'vault_disk_node_attachment_view',
                'node_path' => $attachmentNodePath,
            ];
        }

        return [
            'route' => $route,
            'node_path' => $sourceDiskPath,
        ];
    }

    private function resolveAbsolutePathForDiskFile(string $vaultSlug, string $diskPath): ?string
    {
        $diskPath = trim(str_replace('\\', '/', $diskPath), '/');
        if ($diskPath === '' || str_contains($diskPath, '..')) {
            return null;
        }

        $path = $this->vaultNodeScanner->resolveDiskNodeAbsolutePath($vaultSlug, $diskPath);
        if ($path === null || !is_file($path)) {
            $path = $this->vaultNodeScanner->resolveAbsoluteDiskPath($vaultSlug, $diskPath);
        }
        if ($path === null || !is_file($path)) {
            return null;
        }

        return $path;
    }

    private function resolveEnvelopeAttachmentViewNodePath(string $attachmentFileDiskPath): string
    {
        if (!VaultRecordAttachmentStorage::isEnvelopeAttachmentFileDiskPath($attachmentFileDiskPath)) {
            return '';
        }

        $ownerRecordPath = VaultRecordAttachmentStorage::resolveOwnerRecordDiskPathFromAttachmentFileDiskPath(
            $attachmentFileDiskPath
        );
        if ($ownerRecordPath === '') {
            return '';
        }

        return $ownerRecordPath . '~attachment-view~' . basename($attachmentFileDiskPath);
    }

    private function redirectToEnvelopeAttachmentViewIfApplicable(string $vaultSlug, string $diskPath): ?Response
    {
        $nodePath = $this->resolveEnvelopeAttachmentViewNodePath($diskPath);
        if ($nodePath === '') {
            return null;
        }

        return $this->redirectToRoute('vault_disk_node_attachment_view', [
            'slug' => $vaultSlug,
            'nodePath' => $nodePath,
        ]);
    }

    private function readDiskFileRawText(string $absolutePath, string $viewMode): string
    {
        if ($this->contentFileViewResolver->isBinaryBodyMode($viewMode)) {
            return '';
        }
        if ($viewMode !== ContentFileViewResolver::MODE_MARKDOWN
            && $viewMode !== ContentFileViewResolver::MODE_MARKDOWN_PLAIN
            && $viewMode !== ContentFileViewResolver::MODE_CODE
            && $viewMode !== ContentFileViewResolver::MODE_CSV
            && $viewMode !== VaultDiskNodeEditService::MODE_TEXT) {
            return '';
        }

        $content = file_get_contents($absolutePath);
        if ($content === false) {
            return '';
        }

        return $content;
    }

    private function parentDiskPath(string $diskPath): string
    {
        $diskPath = trim(str_replace('\\', '/', $diskPath), '/');
        if ($diskPath === '') {
            return '';
        }
        $pos = strrpos($diskPath, '/');
        if ($pos === false) {
            return '';
        }

        return substr($diskPath, 0, $pos);
    }

    private function assertDiskPathAllowed(string $nodePath): void
    {
        if ($nodePath === '') {
            return;
        }

        $slash = strpos($nodePath, '/');
        if ($slash === false) {
            $first = $nodePath;
        } else {
            $first = substr($nodePath, 0, $slash);
        }

        if ($first === '') {
            return;
        }

        if (in_array($first, self::RESERVED_DISK_PATH_PREFIXES, true)) {
            throw $this->createNotFoundException('Узел не найден.');
        }
    }
}
